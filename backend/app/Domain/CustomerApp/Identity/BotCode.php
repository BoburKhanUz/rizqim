<?php

namespace App\Domain\CustomerApp\Identity;

use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Models\User;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\PhoneOtpService;
use App\Services\Telegram\TelegramBotApi;
use App\Support\RedisAway\StandIn;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The owner's rule of 31.12.2026 (PHASE9 plan, H3a): the customer app's sign-in code goes through the Telegram bot when
 * the phone has one account and that account's Telegram takes the message; otherwise by SMS, as ever.
 *
 * Such a code proves the account's Telegram, not the phone's SIM, and it opens the account whole, without the
 * confirmation of H3. So it is a kind of its own among the codes (phone_verifications.purpose), and the kind names the
 * account AND its Telegram: a code fits only while the phone still has that one account with that one Telegram. An SMS
 * code is never one, nor the other way round.
 *
 * Telegram is asked while the app waits (the app must be told where the code went), for customer_app.bot_code.timeout
 * seconds at most, and the code is kept only once Telegram took it: one that the app was not told of opens nothing. When
 * Telegram does not answer, nobody asks it for a while (leaveAlone).
 */
class BotCode
{
    /** POST /auth/phone/send-code `channel` in the answer, and POST /auth/phone/verify `channel` */
    public const TELEGRAM = 'telegram';

    public const SMS = 'sms';

    private const SENT = 1;

    private const FAILED = 2;

    /** Telegram's own word that the bot cannot write to this person */
    private const UNREACHABLE = 3;

    /** Telegram did not answer a moment ago: nobody waits for it now */
    private const DOWN = 'auth:bot-code:telegram-down';

    private const PLATFORM_MINUTE = 'auth:bot-code:platform-minute';

    private const PLATFORM_DAY = 'auth:bot-code:platform-day';

    public function __construct(
        protected PhoneOtpService $otp,
        protected AccountLinkingService $linking,
        protected TelegramBotApi $api,
    ) {}

    public static function enabled(): bool
    {
        return CustomerAppServiceProvider::enabled() && config('customer_app.bot_code.enabled') === true;
    }

    /**
     * Sends a code to the Telegram of the phone's one account. False: nothing usable was sent, for whatever reason, and
     * the code goes by SMS.
     */
    public function send(string $phone): bool
    {
        if (!self::enabled() || !$this->api->isConfigured() || StandIn::memory()->has(self::DOWN)) {
            return false;
        }

        // Read only: whoever asks has proved nothing yet
        $user = $this->addressee($phone);
        if ($user === null || $user->blocked_at !== null) {
            return false;
        }
        $purpose = self::purpose($user);
        // (With the day's guesses used up the code could not fit: the SMS)
        if (!$this->otp->guessesLeft($purpose, $phone) || !$this->withinLimits($user)) {
            return false;
        }

        $code = PhoneOtpService::newCode();
        $outcome = $this->deliver((string) $user->telegram_id, $code);

        // What Telegram said last is what counts for the SMS code that follows (takeUnreachable)
        if ($outcome === self::UNREACHABLE) {
            StandIn::memory()->put(self::unreachableKey($user, $phone), true, PhoneOtpService::CODE_TTL_SECONDS);
            // No code went, so none counts: or a stranger who asks again and again leaves the holder of a blocked bot with
            // a confirmation in that bot for the rest of the day, and everybody else without the bot
            self::giveBack(self::hourKey($user), self::dayKey($user), self::PLATFORM_MINUTE, self::PLATFORM_DAY);
        } elseif ($outcome === self::SENT) {
            // (Only then: a timeout or an error is no word about the holder)
            StandIn::memory()->forget(self::unreachableKey($user, $phone));
        }
        if ($outcome !== self::SENT) {
            return false;
        }

        $this->otp->keep($phone, $code, $purpose);
        $this->otp->rememberAsk($phone, self::TELEGRAM);

        return true;
    }

    /**
     * The account a code from the bot is for: the only one that holds the phone's proof, with a Telegram of its own.
     */
    public function addressee(string $phone): ?User
    {
        /** @var Collection<int, User> $holders */
        $holders = $this->linking->currentCandidates($phone);
        $user = $holders->count() === 1 ? $holders->first() : null;

        return $user !== null && AccountLinkingService::hasTelegram($user) && $user->getAttribute('erased_at') === null ? $user : null;
    }

    /**
     * Whether $code is a live code the bot sent to $user (addressee()) for $phone; it is spent then. Every refusal is
     * counted and costs the work of checking one code, whether or not there is an account.
     */
    public function fits(?User $user, string $phone, string $code): bool
    {
        if ($user !== null && self::enabled()) {
            $fits = $this->otp->spend(self::purpose($user), $phone, $code);
        } else {
            Hash::make($code);
            $fits = false;
        }

        $fits ? $this->otp->forgetAsk($phone, self::TELEGRAM) : $this->otp->countRefusal($phone, self::TELEGRAM);

        return $fits;
    }

    /**
     * Why the code was refused, for the app's screen (PhoneOtpService::refusalReason: from what the caller did, never
     * from what is there). With the switch off no code of the bot can fit, whoever asks.
     */
    public function refusalReason(string $phone): string
    {
        return self::enabled() ? $this->otp->refusalReason($phone, self::TELEGRAM) : PhoneOtpService::CODE_EXPIRED;
    }

    /**
     * An SMS code goes to the phone and Telegram had no new word: what it said last (takeUnreachable) lives as long as
     * this code does. Nothing is remembered that was not.
     */
    public function smsGoes(string $phone): void
    {
        $user = self::enabled() ? $this->addressee($phone) : null;
        if ($user !== null && StandIn::memory()->has(self::unreachableKey($user, $phone))) {
            StandIn::memory()->put(self::unreachableKey($user, $phone), true, PhoneOtpService::CODE_TTL_SECONDS);
        }
    }

    /**
     * For a correct SMS code: Telegram said, when this code was asked for, that the bot cannot write to the account's
     * holder (they blocked it, or are gone), so a confirmation there would never come. Told once, and forgotten with the
     * code. Not when the holder has just refused a sign-in: then the SMS codes are likely in other hands, and it is the
     * holder who must be asked (SignInApproval, SignInNotices call holderRefused).
     */
    public function takeUnreachable(User $user, string $phone): bool
    {
        $unreachable = StandIn::memory()->pull(self::unreachableKey($user, $phone)) === true;

        return $unreachable && self::enabled() && !StandIn::memory()->has(self::refusedKey((int) $user->id));
    }

    /**
     * The account's holder said "this was not me" (in the bot or in the app).
     */
    public static function holderRefused(int $userId): void
    {
        StandIn::memory()->put(self::refusedKey($userId), true, max(1, (int) config('customer_app.approval.device_block_hours', 24)) * 3600);
    }

    /**
     * An account's codes an hour and a day, whoever asks for them, and everybody's together.
     */
    private function withinLimits(User $user): bool
    {
        // Counted with an atomic increment, so parallel requests cannot go past the limit; the hour first, so what it
        // refuses takes nothing from the day
        if (RateLimiter::hit(self::hourKey($user), 3600) > max(0, (int) config('customer_app.bot_code.per_hour', 5))
            || RateLimiter::hit(self::dayKey($user), 86400) > max(0, (int) config('customer_app.bot_code.per_day', 10))) {
            return false;
        }
        if ($this->withinCeiling()) {
            return true;
        }
        self::giveBack(self::hourKey($user), self::dayKey($user));

        return false;
    }

    /**
     * The platform's codes a minute and a day: the end of what guesses at everybody's codes together can come to. Nobody
     * waits for a code because of it (it goes by SMS), so the log hears of it and not the people on call.
     */
    private function withinCeiling(): bool
    {
        $perMinute = max(0, (int) config('customer_app.bot_code.platform_per_minute', 60));
        $perDay = max(0, (int) config('customer_app.bot_code.platform_per_day', 1000));

        $now = RateLimiter::hit(self::PLATFORM_MINUTE, 60);
        if ($now > $perMinute) {
            if ($now === $perMinute + 1) {
                Log::warning('customer_app.bot_code: the codes of the minute are used up, SMS instead', ['per_minute' => $perMinute]);
            }

            return false;
        }

        $today = RateLimiter::hit(self::PLATFORM_DAY, 86400);
        // (Once: a count given back comes here again)
        if ($today === (int) ceil($perDay * 0.8) && StandIn::memory()->add('auth:bot-code:platform-day-warned', true, 86400)) {
            Log::warning('customer_app.bot_code: 80% of the daily codes of the bot are used', ['used' => $today, 'per_day' => $perDay]);
        }
        if ($today === $perDay + 1) {
            Log::warning('customer_app.bot_code: the codes of the day are used up, SMS instead', ['per_day' => $perDay]);
        }

        return $today <= $perDay;
    }

    private static function giveBack(string ...$keys): void
    {
        foreach ($keys as $key) {
            // (Not when the window ended meanwhile)
            if (RateLimiter::attempts($key) > 0) {
                RateLimiter::decrement($key);
            }
        }
    }

    /**
     * The code with its button; when it is the button that Telegram refuses, the text alone once more, in what is left of
     * the time.
     *
     * @return self::SENT|self::FAILED|self::UNREACHABLE
     */
    private function deliver(string $chatId, string $code): int
    {
        $message = ['chat_id' => $chatId, 'text' => BotMessages::signInCode($code), 'entities' => json_encode(BotMessages::signInCodeEntities($code))];
        $buttons = BotMessages::signInCodeButtons($code);
        $timeout = max(1.0, (float) config('customer_app.bot_code.timeout', 2.5));
        $began = microtime(true);
        $plain = false;

        try {
            $response = $this->api->call('sendMessage', $message + ($buttons === [] ? [] : ['reply_markup' => json_encode(['inline_keyboard' => $buttons])]), null, $timeout);
            $left = $timeout - (microtime(true) - $began);
            // (In less than a second Telegram may well not answer)
            if ($buttons !== [] && self::refusesTheButton($response) && $left >= 1.0) {
                // Without Telegram's words: they may quote the button's link, which holds the code
                Log::warning('Telegram refused the button under a sign-in code, sent again without it (is LINKS_URL a public address?)');
                $plain = true;
                $response = $this->api->call('sendMessage', $message, null, $left);
            }
        } catch (\Throwable $e) {
            // No chat, text or token in the log (a transport error quotes the URL with the token)
            Log::warning('A sign-in code could not be handed to Telegram: ' . $e::class);
            // (The plain text had less than the whole time, and Telegram had answered just before)
            if ($e instanceof ConnectionException && !$plain) {
                $this->leaveAlone(null);
            }

            return self::FAILED;
        }

        if ($response->successful() && $response->json('ok') === true) {
            return self::SENT;
        }
        if (self::saysUnreachable($response)) {
            return self::UNREACHABLE;
        }
        Log::warning('Telegram did not take a sign-in code', ['status' => $response->status()]);
        if ($this->api->isRetryable($response)) {
            $this->leaveAlone($response->status() === 429 ? $this->api->retryAfter($response) : null);
        }

        return self::FAILED;
    }

    /**
     * A 400 about the keyboard (BUTTON_URL_INVALID, "inline keyboard button URL ... is invalid", REPLY_MARKUP_INVALID):
     * nothing was delivered, and it is no word about the holder.
     */
    private static function refusesTheButton(Response $response): bool
    {
        return $response->status() === 400 && $response->json('ok') === false
            && preg_match('/button|keyboard|reply.?markup/i', (string) $response->json('description')) === 1;
    }

    /**
     * Telegram is down (or has had too much of the bot): for a while the codes go by SMS without asking it. That says
     * nothing about any one holder, so what is known of them stays as it is.
     */
    private function leaveAlone(?int $seconds): void
    {
        $seconds = min($seconds ?? (int) config('customer_app.bot_code.down_for', 45), (int) config('customer_app.bot_code.down_at_most', 60));

        StandIn::memory()->put(self::DOWN, true, max(1, $seconds));
    }

    /**
     * Only Telegram's own words, one by one: the Telegram confirmation of an account is given up for them, so neither a
     * 403 of a proxy in between nor an error nobody has seen yet counts.
     */
    private static function saysUnreachable(Response $response): bool
    {
        if ($response->json('ok') !== false) {
            return false;
        }
        $words = match ($response->status()) {
            403 => "/bot was blocked by the user|user is deactivated|bot can.t initiate conversation with a user/i",
            400 => '/chat not found/i',
            default => null,
        };

        return $words !== null && preg_match($words, (string) $response->json('description')) === 1;
    }

    /**
     * The kind of the code (phone_verifications.purpose, 32 characters): the account and its Telegram, as a keyed hash.
     */
    private static function purpose(User $user): string
    {
        return 'bot:' . substr(self::binding($user), 0, 28);
    }

    private static function binding(User $user): string
    {
        return hash_hmac('sha256', 'bot-code|' . $user->id . '|' . $user->telegram_id, (string) config('app.key'));
    }

    private static function unreachableKey(User $user, string $phone): string
    {
        return 'auth:bot-code:unreachable:' . self::binding($user) . ':' . PhoneOtpService::phoneKey($phone);
    }

    private static function hourKey(User $user): string
    {
        return 'auth:bot-code:hour:' . $user->id;
    }

    private static function dayKey(User $user): string
    {
        return 'auth:bot-code:day:' . $user->id;
    }

    private static function refusedKey(int $userId): string
    {
        return 'auth:bot-code:refused:' . $userId;
    }
}
