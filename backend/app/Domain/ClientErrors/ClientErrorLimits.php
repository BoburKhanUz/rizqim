<?php

namespace App\Domain\ClientErrors;

use App\Models\Device;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md A.4): the request limits of the error report endpoints (config
 * client_errors.limits). Their own limiters: a broken screen reporting in a loop never spends the shared `api` budget
 * of an order or a payment call, and a 429 here never reaches them.
 *
 * - `client-errors` (POST /client-errors): a signed-in caller per user, a minute and a day; anybody else (the sign-in
 *   page) per address, stricter a minute, and a day. Separate buckets, so reports without a token from an address
 *   cannot use up the budget of the signed-in people behind it.
 * - `pos-client-errors` (POST /pos/client-errors): per terminal a minute.
 *
 * The address is never stored: its limiter key is an HMAC of it with the app key (as AnalyticsLimits).
 */
final class ClientErrorLimits
{
    /**
     * @return list<Limit>
     */
    public static function forWeb(Request $request): array
    {
        $caller = ClientErrorCaller::ofWeb($request);
        if ($caller->userId !== null) {
            return [
                Limit::perMinute((int) config('client_errors.limits.user_per_minute', 30))->by('minute:user:' . $caller->userId),
                Limit::perDay((int) config('client_errors.limits.user_per_day', 300))->by('day:user:' . $caller->userId),
            ];
        }
        $ip = self::ipKey((string) $request->ip());

        return [
            Limit::perMinute((int) config('client_errors.limits.anonymous_per_minute', 10))->by('minute:' . $ip),
            Limit::perDay((int) config('client_errors.limits.anonymous_per_day', 300))->by('day:' . $ip),
        ];
    }

    public static function forDevice(Request $request): Limit
    {
        $device = $request->user('device');

        return Limit::perMinute((int) config('client_errors.limits.device_per_minute', 60))
            ->by($device instanceof Device ? 'device:' . $device->getKey() : self::ipKey((string) $request->ip()));
    }

    public static function ipKey(string $ip): string
    {
        return 'ip:' . hash_hmac('sha256', 'client-errors-ip|' . $ip, (string) config('app.key'));
    }
}
