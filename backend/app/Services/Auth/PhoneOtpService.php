<?php

namespace App\Services\Auth;

use App\Models\PhoneVerification;
use App\Services\Sms\SmsFailures;
use App\Services\Sms\SmsServiceInterface;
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

    /** A code's lifetime, in seconds: also how long it may wait in an SMS gateway's queue */
    public const CODE_TTL_SECONDS = 300;

    /**
     * `rate_limited`: not sent because the platform-wide budget is used up, or because the SMS gateway's own limit
     * refused it (429); the endpoints answer it like their own throttle.
     *
     * @return array{sent: bool, code: string, rate_limited: bool}
     */
    public function send(string $phone): array
    {
        $prepared = $this->prepare($phone);
        if ($prepared['rate_limited']) {
            return ['sent' => false, 'code' => $prepared['code'], 'rate_limited' => true];
        }

        return ['code' => $prepared['code']] + $this->deliver($phone, $prepared['code']);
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
    public function answerWithoutSms(): array
    {
        Hash::make((string) random_int(100000, 999999));

        [$perMinute, $perDay] = $this->globalBudget();

        return [
            'code' => '',
            'rate_limited' => RateLimiter::attempts('otp-global:minute') >= $perMinute || RateLimiter::attempts('otp-global:day') >= $perDay,
        ];
    }

    /**
     * Takes the code out of the platform-wide budget and keeps it (hashed) for the phone.
     *
     * @return array{code: string, rate_limited: bool}
     */
    private function prepare(string $phone): array
    {
        $code = (string) random_int(100000, 999999);

        // Review 17 M3 / audit S3: the platform-wide budget (the gateway takes 60 requests a minute per key and its
        // SIMs have monthly packages). Counted here, for a code about to be handed to the gateway, and nowhere else:
        // a request the validation or another limit refused, or one that sends nothing, cannot use it up
        if (!$this->withinGlobalBudget()) {
            return ['code' => $code, 'rate_limited' => true];
        }

        // Older codes go, except the newest still-live one: it stays usable next to the new code until it expires
        $previous = $this->liveCodes($phone)->value('id');
        PhoneVerification::where('phone', $phone)
            ->whereNull('verified_at')
            ->when($previous, fn ($query, $id) => $query->whereKeyNot($id))
            ->delete();

        PhoneVerification::create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS),
            'attempts' => 0,
        ]);

        return ['code' => $code, 'rate_limited' => false];
    }

    /**
     * Hands the code to the SMS gateway.
     *
     * @return array{sent: bool, rate_limited: bool}
     */
    private function deliver(string $phone, string $code): array
    {
        $failures = app(SmsFailures::class);
        $failures->clearLast();
        $sent = $this->sms->send($phone, "RIZQIM tasdiqlash kodi: {$code}", self::CODE_TTL_SECONDS);

        return ['sent' => $sent, 'rate_limited' => !$sent && $failures->last() === SmsFailures::RATE_LIMITED];
    }

    /**
     * Takes one SMS out of the platform-wide budget (every caller and phone together), a minute and a day. Counted
     * first (an atomic increment), so parallel requests cannot go past it.
     */
    private function withinGlobalBudget(): bool
    {
        [$perMinute, $perDay] = $this->globalBudget();

        return RateLimiter::hit('otp-global:minute', 60) <= $perMinute
            && RateLimiter::hit('otp-global:day', 86400) <= $perDay;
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
        $live = $this->liveCodes($phone)->limit(2)->get();

        if ($live->isEmpty()) {
            // Round 2 (R4): as long as checking a real code takes, so the time does not say whether one was sent
            Hash::make($code);

            return 'Tasdiqlash kodi muddati tugagan yoki noto\'g\'ri.';
        }

        // Counted before any check (atomic increment), so parallel requests cannot go past the daily cap either
        $today = RateLimiter::hit('otp-verify-day:' . self::phoneKey($phone), 86400);
        if ($today > max(1, (int) config('auth.phone_verification.max_attempts_per_day', 30))) {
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
            PhoneVerification::where('phone', $phone)->whereNull('verified_at')->delete();

            return null;
        }

        if (!$claimedAny) {
            Hash::make($code);
        }

        return $claimedAny
            ? 'Tasdiqlash kodi noto\'g\'ri.'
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
    private function liveCodes(string $phone): \Illuminate\Database\Eloquent\Builder
    {
        return PhoneVerification::where('phone', $phone)
            ->whereNull('verified_at')
            ->where('expires_at', '>', now())
            ->latest('id');
    }
}
