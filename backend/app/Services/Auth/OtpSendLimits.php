<?php

namespace App\Services\Auth;

use App\Domain\ClientErrors\ClientErrorLimits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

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
 */
final class OtpSendLimits
{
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

        return [
            Limit::perMinute(1)->by('cooldown:' . $phone),
            ...($user !== null ? self::forUser('user:' . $user->id) : self::forAddress(ClientErrorLimits::ipKey((string) $request->ip()))),
            Limit::perHour(5)->by('hourly:' . $phone),
        ];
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
