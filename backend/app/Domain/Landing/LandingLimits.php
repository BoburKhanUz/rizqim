<?php

namespace App\Domain\Landing;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

/**
 * Wave P, step 5 (docs/ANALYTICS_PLAN.md 4.2): the limits of POST /api/v1/landing/visits (config analytics.landing).
 *
 * The `landing-visits` rate limiter (AppServiceProvider) allows 120 requests a minute (many visitors share a carrier NAT address) per address. The address is never
 * stored: its limiter key is an HMAC of it with the app key (as AnalyticsLimits::ipKey, under another prefix), so the
 * key in Redis cannot be turned back into the address by hashing every IPv4 address. The route's own limiter only:
 * the shared `api` limit is never spent by a page visit.
 */
final class LandingLimits
{
    /**
     * @return list<Limit>
     */
    public static function forRequest(Request $request): array
    {
        return [Limit::perMinute((int) config('analytics.landing.requests_per_minute_ip', 30))->by(self::ipKey((string) $request->ip()))];
    }

    public static function ipKey(string $ip): string
    {
        return 'landing-ip:' . hash_hmac('sha256', 'landing-ip|' . $ip, (string) config('app.key'));
    }

    /** The day's counter of new dimension rows (the cardinality guard) */
    public static function newRowsKey(string $date): string
    {
        return 'landing-new-rows:' . $date;
    }

    /**
     * One address's count of the day's new dimension rows (the sub-budget of the cardinality guard). Under the same
     * HMAC as ipKey (never the address itself), so a flood from one address cannot use up the whole day's budget.
     */
    public static function newByIpKey(string $date, string $ip): string
    {
        return 'landing-new:' . $date . ':' . hash_hmac('sha256', 'landing-ip|' . $ip, (string) config('app.key'));
    }

    /** Marks a dimension tuple already counted today (so only its first request spends the guard) */
    public static function seenKey(string $date, string $tupleHash): string
    {
        return 'landing-seen:' . $date . ':' . $tupleHash;
    }
}
