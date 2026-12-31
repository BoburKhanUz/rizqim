<?php

namespace App\Services\Auth;

use App\Domain\ClientErrors\ClientErrorLimits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The `otp-send` limiter: how often a code may be asked for.
 *
 * A phone: one a minute and five an hour, whoever asks and from wherever. A signed-in caller: the same.
 *
 * A caller without a session is only an address (POST /auth/phone/send-code: the customer app, the partner and courier
 * apps, the partner panel), and an address is not a person: a mobile operator puts thousands of phones behind one, a
 * store's couriers and managers share its Wi-Fi. So it has a wide limit of its own (config
 * auth.phone_verification.address_per_*): enough for the people behind it, and a daily end to what one address can make
 * the platform send. An IPv6 caller is its /64 network (audit S3). Not here, because they count the SMS really sent:
 * the platform's budget (PhoneOtpService) and the budgets for phones that hold no account (UnknownPhoneSms).
 *
 * The phone's minute is one SMS. The customer app may ask for its code through the Telegram bot (`channel: auto`, BotCode):
 * that has a minute of its own, so whoever cannot open Telegram asks for the SMS at once. Whether such a request ends in an
 * SMS is known only once Telegram answered, so for a request with `channel` the limiter only looks whether the minute is
 * free, and the route takes it when it comes to that (takeBotMinute, takeSmsMinute): an atomic count, of several at
 * once one goes on. The SMS minute is the same counter for everybody, with `channel` or without.
 */
final class OtpSendLimits
{
    private const LIMITER = 'otp-send';

    private const SMS_MINUTE = 'cooldown:';

    private const BOT_MINUTE = 'cooldown:bot:';

    private const HOUR = 'hourly:';

    /**
     * In this order: each limit counts a request before the next one is asked. The phone's own minute comes first, so
     * somebody pressing "again" takes nothing from the others at the address; its hour comes last, so a refusal
     * because of the others takes nothing from the phone's five.
     *
     * @return list<Limit>
     */
    public static function forRequest(Request $request): array
    {
        $phone = 'phone:' . (is_scalar($request->input('phone')) ? (string) $request->input('phone') : '');
        $user = $request->user();
        $minute = match (self::channel($request)) {
            'auto' => Limit::perMinute(1)->by(self::BOT_MINUTE . $phone)->after(fn () => false),
            'sms' => Limit::perMinute(1)->by(self::SMS_MINUTE . $phone)->after(fn () => false),
            default => Limit::perMinute(1)->by(self::SMS_MINUTE . $phone),
        };

        return [
            $minute,
            ...($user !== null ? self::forUser('user:' . $user->id) : self::forAddress(ClientErrorLimits::ipKey((string) $request->ip()))),
            Limit::perHour(5)->by(self::HOUR . $phone),
        ];
    }

    /**
     * The one code of the bot that the phone gets in a minute.
     *
     * @throws ThrottleRequestsException
     */
    public static function takeBotMinute(string $phone): void
    {
        self::take($phone, self::BOT_MINUTE);
    }

    /**
     * The one SMS that the phone gets in a minute: for a request with `channel`, before anything is decided about the SMS
     * (the answer must be the same for a phone that gets none).
     *
     * @param  bool  $afterBot the request took the bot's minute first: refused here, it goes through only when both are over
     *
     * @throws ThrottleRequestsException
     */
    public static function takeSmsMinute(string $phone, bool $afterBot): void
    {
        self::take($phone, self::SMS_MINUTE, $afterBot ? [self::BOT_MINUTE] : []);
    }

    /**
     * @param  list<string>  $also the other minutes the same request has to wait for
     */
    private static function take(string $phone, string $minute, array $also = []): void
    {
        if (RateLimiter::hit(self::key($minute, $phone), 60) > 1) {
            $wait = max(1, ...array_map(fn (string $limit) => RateLimiter::availableIn(self::key($limit, $phone)), [$minute, ...$also]));
            // The middleware let the request through and counted it in the phone's hour: a refused one costs none of the
            // five. (The address keeps its count: it holds back who asks, not who waits for a code)
            if (RateLimiter::attempts(self::key(self::HOUR, $phone)) > 0) {
                RateLimiter::decrement(self::key(self::HOUR, $phone));
            }

            throw new ThrottleRequestsException('Too Many Attempts.', null, [
                'X-RateLimit-Limit' => 1, 'X-RateLimit-Remaining' => 0, 'Retry-After' => $wait, 'X-RateLimit-Reset' => now()->addSeconds($wait)->getTimestamp(),
            ]);
        }
    }

    /** The counter of the `throttle` middleware itself (ThrottleRequests names it so) */
    private static function key(string $limit, string $phone): string
    {
        return md5(self::LIMITER . $limit . 'phone:' . $phone);
    }

    /**
     * `channel` as the one route that knows it takes it; anywhere else the word changes nothing.
     */
    private static function channel(Request $request): ?string
    {
        $channel = $request->input('channel');

        return $request->is('api/v1/auth/phone/send-code') && $request->input('client') === 'customer_mobile' && in_array($channel, ['auto', 'sms'], true) ? $channel : null;
    }

    /**
     * @return list<Limit>
     */
    private static function forUser(string $user): array
    {
        return [
            Limit::perMinute(1)->by('cooldown:' . $user),
            Limit::perHour(5)->by('hourly:' . $user),
        ];
    }

    /**
     * @return list<Limit>
     */
    private static function forAddress(string $address): array
    {
        return [
            Limit::perMinute(self::setting('address_per_minute', 10))->by('address-minute:' . $address),
            Limit::perHour(self::setting('address_per_hour', 60))->by('address-hour:' . $address),
            Limit::perDay(self::setting('address_per_day', 200))->by('address-day:' . $address)
                ->response(function (Request $request, array $headers) use ($address): never {
                    // Once a day an address: a busy operator's address to give more, or an attack. Without the address
                    if (Cache::add('otp-send:address-day-warned:' . $address, true, 86400)) {
                        Log::warning('otp-send: an address used up its codes of the day (auth.phone_verification.address_per_day)', ['per_day' => self::setting('address_per_day', 200)]);
                    }

                    throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
                }),
        ];
    }

    private static function setting(string $key, int $default): int
    {
        return max(1, (int) config("auth.phone_verification.{$key}", $default));
    }
}
