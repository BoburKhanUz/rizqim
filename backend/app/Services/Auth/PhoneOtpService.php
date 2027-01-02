<?php

namespace App\Services\Auth;

use App\Domain\ClientErrors\ClientErrorLimits;
use App\Models\PhoneVerification;
use App\Services\Sms\SmsFailures;
use App\Services\Sms\SmsServiceInterface;
use App\Support\RedisAway\StandIn;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * SMS one-time codes: proving a phone for a signed-in user (POST /phone/*) and signing in by phone (POST /auth/phone/*).
 * Codes are bcrypt-hashed, live 5 minutes and allow auth.phone_verification.max_attempts guesses each; a phone gets
 * auth.phone_verification.max_attempts_per_day guesses in all, however many codes are requested.
 *
 * Asking for a new code keeps the previous one usable until it expires (the last two live codes are accepted, each
 * with its own attempt count), so somebody re-requesting codes for a victim's phone cannot cancel the code the victim
 * is typing. A success spends both.
 *
 * Phase 8, H2: a code may have a `purpose` (phone_verifications.purpose): a number a store wants the alarm's SMS sent to
 * (PURPOSE_PARTNER_SMS_PHONE). Each kind sees only its own codes, wherever they are looked for, spent, cleaned up or
 * counted: such a code signs nobody in and proves no account's phone, a sign-in code confirms no number of a store, and
 * guesses at one kind take none from the other. Without a purpose: signing in and proving a phone, as ever.
 * The customer app's codes that the Telegram bot sends (CustomerApp\Identity\BotCode) are such kinds too, one an account;
 * and a restaurant owner's consent to RIZQIM's field agent (Agents\Consent\OwnerConsent), one a place.
 */
class PhoneOtpService
{
    public function __construct(
        protected SmsServiceInterface $sms,
    ) {}

    /**
     * Round 2 (R4): the one refusal of POST /auth/phone/verify while the sign-in route texts only phones that hold
     * an account: a wrong code, a used-up one and a code that was never sent read the same.
     */
    public const SIGN_IN_REFUSAL = "Tasdiqlash kodi noto'g'ri yoki muddati tugagan. Tekshirib qayta kiriting yoki yangi kod so'rang.";

    /** The same while every phone is texted: a code that was sent and does not fit */
    public const WRONG_CODE = 'Tasdiqlash kodi noto\'g\'ri.';

    /** The customer app's `data.reason` of a refused code (refusalReason): try again, or ask for a new code */
    public const CODE_INVALID = 'code_invalid';

    public const CODE_EXPIRED = 'code_expired';

    /** POST /partner/alert-settings/sms-phones */
    public const PURPOSE_PARTNER_SMS_PHONE = 'partner_sms_phone';

    /** How long an asker is told that the code is over rather than wrong, in seconds */
    private const ASK_MEMORY_SECONDS = 3600;

    /** A code's lifetime, in seconds: also how long it may wait in an SMS gateway's queue */
    public const CODE_TTL_SECONDS = 300;

    /**
     * `rate_limited`: not sent because the platform-wide budget is used up, or because the SMS gateway's own limit
     * refused it (429); the endpoints answer it like their own throttle.
     *
     * @param  (\Closure(string): string)|null  $text  the whole SMS with the code in it, where the code needs words of its own
     *                                                 (the consent of a restaurant's owner, App\Domain\Agents\Consent\ConsentText)
     * @return array{sent: bool, code: string, rate_limited: bool}
     */
    public function send(string $phone, ?string $purpose = null, ?\Closure $text = null): array
    {
        $prepared = $this->prepare($phone, $purpose);
        if ($prepared['rate_limited']) {
            return ['sent' => false, 'code' => $prepared['code'], 'rate_limited' => true];
        }

        return ['code' => $prepared['code']] + $this->deliver($phone, $prepared['code'], $purpose, $text);
    }

    /**
     * Wave X round 2 (R4), the sign-in route while it texts only phones that hold an account: the code is made and
     * kept now, the SMS is handed to the gateway once the response has gone out. The answer then says nothing about
     * the gateway (its latency, its limit, a failure), so it cannot differ from the answer for a phone that gets no
     * SMS (answerWithoutSms). A send that fails is counted by SmsFailures (the `sms_failures` alert) as always; the
     * caller asks for a new code after the cooldown.
     *
     * @return array{code: string, rate_limited: bool} rate_limited: the platform-wide budget is used up, nothing is sent
     */
    public function sendAfterResponse(string $phone): array
    {
        $prepared = $this->prepare($phone);
        if (!$prepared['rate_limited']) {
            $code = $prepared['code'];
            \Illuminate\Support\defer(function () use ($phone, $code): void {
                try {
                    $this->deliver($phone, $code);
                } catch (\Throwable $e) {
                    // The response is gone: nothing to answer. No phone and no code in the log
                    \Illuminate\Support\Facades\Log::error('A sign-in code could not be handed to the SMS gateway: ' . $e::class);
                }
            })->always();
        }

        return $prepared;
    }

    /**
     * Round 2 (R4): what the sign-in route answers for a phone it sends nothing to, shaped and timed like a real
     * send: refused while the platform-wide budget is used up (read, never spent: a request that sends nothing must
     * not use it up), and one throwaway hash, as a real code costs.
     *
     * @return array{code: string, rate_limited: bool}
     */
    public function answerWithoutSms(string $phone): array
    {
        Hash::make((string) random_int(100000, 999999));

        [$perMinute, $perDay] = $this->globalBudget();
        $limited = RateLimiter::attempts('otp-global:minute') >= $perMinute || RateLimiter::attempts('otp-global:day') >= $perDay;
        if (!$limited) {
            $this->rememberAsk($phone);
        }

        return ['code' => '', 'rate_limited' => $limited];
    }

    /**
     * Takes the code out of the platform-wide budget and keeps it (hashed) for the phone.
     *
     * @return array{code: string, rate_limited: bool}
     */
    private function prepare(string $phone, ?string $purpose = null): array
    {
        $code = self::newCode();

        // Review 17 M3 / audit S3: the platform-wide budget (the gateway takes 60 requests a minute per key and its
        // SIMs have monthly packages). Counted here, for a code about to be handed to the gateway, and nowhere else:
        // a request the validation or another limit refused, or one that sends nothing, cannot use it up
        if (!$this->withinGlobalBudget()) {
            return ['code' => $code, 'rate_limited' => true];
        }

        $this->keep($phone, $code, $purpose);
        if ($purpose === null) {
            $this->rememberAsk($phone);
        }

        return ['code' => $code, 'rate_limited' => false];
    }

    public static function newCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    /**
     * Keeps a code (hashed) for the phone; from now on it can be typed. Outside this class only for a code that somebody
     * else delivers (CustomerApp\Identity\BotCode).
     */
    public function keep(string $phone, string $code, ?string $purpose): void
    {
        // Older codes go, except the newest still-live one: it stays usable next to the new code until it expires
        $previous = $this->liveCodes($phone, $purpose)->value('id');
        $this->unspent($phone, $purpose)
            ->when($previous, fn ($query, $id) => $query->whereKeyNot($id))
            ->delete();

        PhoneVerification::create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS),
            'attempts' => 0,
        ]);
    }

    /**
     * Hands the code to the SMS gateway.
     *
     * @return array{sent: bool, rate_limited: bool}
     */
    private function deliver(string $phone, string $code, ?string $purpose = null, ?\Closure $words = null): array
    {
        // Whoever holds the phone reads what the code is for before saying it to anybody (6.8)
        $text = match (true) {
            $words !== null => $words($code),
            $purpose === self::PURPOSE_PARTNER_SMS_PHONE => "RIZQIM: raqamingizga buyurtma haqida SMS kelishi uchun kod: {$code}. O'zingiz so'ramagan bo'lsangiz, hech kimga aytmang.",
            default => "RIZQIM tasdiqlash kodi: {$code}",
        };
        $failures = app(SmsFailures::class);
        $failures->clearLast();
        $sent = $this->sms->send($phone, $text, self::CODE_TTL_SECONDS);

        return ['sent' => $sent, 'rate_limited' => !$sent && $failures->last() === SmsFailures::RATE_LIMITED];
    }

    /**
     * Takes one SMS out of the platform-wide budget (every caller and phone together), a minute and a day. Counted
     * first (an atomic increment), so parallel requests cannot go past it.
     */
    private function withinGlobalBudget(): bool
    {
        [$perMinute, $perDay] = $this->globalBudget();
        if (RateLimiter::hit('otp-global:minute', 60) <= $perMinute && RateLimiter::hit('otp-global:day', 86400) <= $perDay) {
            return true;
        }
        // People are refused a sign-in: the `sms_failures` alert
        app(SmsFailures::class)->record(SmsFailures::BUDGET);

        return false;
    }

    /**
     * @return array{0: int, 1: int} SMS a minute and a day, platform-wide
     */
    private function globalBudget(): array
    {
        return [
            max(1, (int) config('auth.phone_verification.global_per_minute', 40)),
            max(1, (int) config('auth.phone_verification.global_per_day', 1000)),
        ];
    }

    /**
     * Local development aid only: requires APP_ENV=local AND SMS_EXPOSE_CODE_IN_RESPONSE=true.
     */
    public static function exposeCode(string $code): ?string
    {
        return app()->environment('local') && config('auth.phone_verification.expose_code_in_response') === true ? $code : null;
    }

    /**
     * Check a code against the phone's live codes (the last two) and spend them. Returns null on success, else the
     * Uzbek reason.
     */
    public function verify(string $phone, string $code): ?string
    {
        $refused = $this->check($phone, $code);
        if ($refused === null) {
            $this->forgetAsk($phone);
        } else {
            $this->countRefusal($phone);
        }

        return $refused;
    }

    /**
     * verify() for a code with a purpose. The caller is signed in and asked for the code, so the reason is said as it is:
     * CODE_EXPIRED when nothing that was sent can fit any more (over, tried out, never asked for), else CODE_INVALID.
     *
     * @return self::CODE_INVALID|self::CODE_EXPIRED|null null: right, and spent
     *
     * @throws ThrottleRequestsException the day's guesses at this phone are used up
     */
    public function verifyFor(string $purpose, string $phone, string $code): ?string
    {
        $day = self::guessesKey($phone, $purpose);
        if (RateLimiter::attempts($day) >= $this->guessesPerDay() && $this->liveCodes($phone, $purpose)->exists()) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => max(1, RateLimiter::availableIn($day))]);
        }
        if ($this->check($phone, $code, $purpose) === null) {
            return null;
        }
        $left = $this->liveCodes($phone, $purpose)->where('attempts', '<', (int) config('auth.phone_verification.max_attempts', 5))->exists();

        return $left ? self::CODE_INVALID : self::CODE_EXPIRED;
    }

    /**
     * Whether the code is a live one of this kind; it is spent then. The caller counts the refusal and words it.
     */
    public function spend(string $purpose, string $phone, string $code): bool
    {
        return $this->check($phone, $code, $purpose) === null;
    }

    /**
     * Whether the day still has guesses for this kind of code of the phone.
     */
    public function guessesLeft(string $purpose, string $phone): bool
    {
        return RateLimiter::attempts(self::guessesKey($phone, $purpose)) < $this->guessesPerDay();
    }

    /**
     * Phase 9: why the customer app's code was refused, for its screen: `code_expired` when it can fit no more
     * (5 minutes over, or its tries used up: ask for a new one), else `code_invalid`.
     *
     * Said only from what the caller did, never from what is in the database (R4): the same for a phone that was
     * texted, for one that holds no account and was not, and for the reviewers'. And only to the address that asked
     * for the code: to any other it is always `code_invalid`, or a stranger could learn that somebody signs in with
     * this phone. (An address that changed in between is told `code_invalid`; the message names both causes.)
     *
     * @param  string|null  $channel here and below: the way the code went when it was not an SMS (BotCode::TELEGRAM);
     *                               asks and refusals of the two are counted apart
     */
    public function refusalReason(string $phone, ?string $channel = null): string
    {
        $askedAt = StandIn::memory()->get(self::askKey($phone, $channel));
        if (!is_int($askedAt)) {
            return self::CODE_INVALID;
        }

        $usedUp = (int) StandIn::memory()->get(self::refusalsKey($phone, $channel), 0) >= (int) config('auth.phone_verification.max_attempts', 5);

        return $usedUp || now()->getTimestamp() - $askedAt >= self::CODE_TTL_SECONDS ? self::CODE_EXPIRED : self::CODE_INVALID;
    }

    /**
     * One more refused code since the last ask. verify() counts its own; the reviewers' sign-in, which has its own
     * code, calls it so that its answers are the same.
     */
    public function countRefusal(string $phone, ?string $channel = null): void
    {
        StandIn::memory()->add(self::refusalsKey($phone, $channel), 0, self::ASK_MEMORY_SECONDS);
        StandIn::memory()->increment(self::refusalsKey($phone, $channel));
    }

    /**
     * A code was asked for from this address, whether an SMS goes out or not.
     */
    public function rememberAsk(string $phone, ?string $channel = null): void
    {
        StandIn::memory()->put(self::askKey($phone, $channel), now()->getTimestamp(), self::ASK_MEMORY_SECONDS);
        StandIn::memory()->put(self::refusalsKey($phone, $channel), 0, self::ASK_MEMORY_SECONDS);
    }

    /**
     * The code asked for from this address was right.
     */
    public function forgetAsk(string $phone, ?string $channel = null): void
    {
        StandIn::memory()->forget(self::askKey($phone, $channel));
    }

    private static function askKey(string $phone, ?string $channel = null): string
    {
        return 'otp-asked:' . ($channel !== null ? "{$channel}:" : '') . self::phoneKey($phone) . ':' . ClientErrorLimits::ipKey((string) request()->ip());
    }

    private static function refusalsKey(string $phone, ?string $channel = null): string
    {
        return 'otp-refused:' . ($channel !== null ? "{$channel}:" : '') . self::phoneKey($phone);
    }

    private static function guessesKey(string $phone, ?string $purpose = null): string
    {
        return 'otp-verify-day:' . self::phoneKey($phone) . ($purpose !== null ? ":{$purpose}" : '');
    }

    private function guessesPerDay(): int
    {
        return max(1, (int) config('auth.phone_verification.max_attempts_per_day', 30));
    }

    private function check(string $phone, string $code, ?string $purpose = null): ?string
    {
        $live = $this->liveCodes($phone, $purpose)->limit(2)->get();

        if ($live->isEmpty()) {
            // Round 2 (R4): as long as checking a real code takes, so the time does not say whether one was sent
            Hash::make($code);

            return 'Tasdiqlash kodi muddati tugagan yoki noto\'g\'ri.';
        }

        // Counted before any check (atomic increment), so parallel requests cannot go past the daily cap either
        $today = RateLimiter::hit(self::guessesKey($phone, $purpose), 86400);
        if ($today > $this->guessesPerDay()) {
            // (Phase 9 review, m7: every refusal costs the work of checking one code)
            Hash::make($code);

            return 'Bugun urinishlar soni tugadi. Iltimos, keyinroq qayta urinib ko\'ring.';
        }

        $maxAttempts = (int) config('auth.phone_verification.max_attempts', 5);
        $claimedAny = false;

        foreach ($live as $verification) {
            // Atomic check-and-increment so parallel requests cannot exceed the per-code attempt limit
            $attemptClaimed = PhoneVerification::whereKey($verification->id)
                ->where('attempts', '<', $maxAttempts)
                ->increment('attempts');

            if (!$attemptClaimed) {
                continue;
            }
            $claimedAny = true;

            if (!Hash::check($code, $verification->code_hash)) {
                continue;
            }

            // Spent atomically: a code verified by two parallel requests counts once
            $spent = PhoneVerification::whereKey($verification->id)->whereNull('verified_at')->update(['verified_at' => now()]);
            if (!$spent) {
                return 'Tasdiqlash kodi muddati tugagan yoki noto\'g\'ri.';
            }

            // The other live code is spent with it
            $this->unspent($phone, $purpose)->delete();

            return null;
        }

        if (!$claimedAny) {
            Hash::make($code);
        }

        return $claimedAny
            ? self::WRONG_CODE
            : 'Urinishlar soni tugadi. Iltimos, kodni qaytadan so\'rang.';
    }

    /**
     * A phone as part of a limiter, cache or lock key: a keyed hash (Phase 9 review, m13). A plain hash of a +998
     * number is the number to anybody who can read the cache (a billion candidates).
     */
    public static function phoneKey(string $phone): string
    {
        return hash_hmac('sha256', $phone, (string) config('app.key'));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<PhoneVerification>
     */
    private function liveCodes(string $phone, ?string $purpose = null): \Illuminate\Database\Eloquent\Builder
    {
        return $this->unspent($phone, $purpose)
            ->where('expires_at', '>', now())
            ->latest('id');
    }

    /**
     * Of this purpose only; null is one too (`purpose IS NULL`).
     *
     * @return \Illuminate\Database\Eloquent\Builder<PhoneVerification>
     */
    private function unspent(string $phone, ?string $purpose): \Illuminate\Database\Eloquent\Builder
    {
        return PhoneVerification::where('phone', $phone)->where('purpose', $purpose)->whereNull('verified_at');
    }
}
