<?php

namespace App\Support\RedisAway;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * The `throttle` middleware. While Redis is away a limit that only keeps the load even (OPEN) lets every request
 * through; the others, which hold back guessing, paid messages and mass sends (COUNTED), go on counting in the database.
 * A limit in neither list is counted (LimitersWithoutRedisTest asks for a decision).
 */
final class ThrottleWithoutRedis extends ThrottleRequests
{
    public const OPEN = [
        'api', 'terminal', 'devices', 'pos-sync', 'pos-releases', 'payment-webhooks',
        'order-preview', 'order-payment-link', 'order-cancel', 'store-ratings', 'pickup-slots', 'delivery-zones', 'delivery-quote', 'geocode',
        'checkout-attempts', 'customer-app-config', 'courier', 'order-tracking', 'broadcast-auth',
        'analytics-events', 'landing-visits', 'client-errors', 'pos-client-errors',
        'statement-view', 'audit-logs', 'admin-api', 'admin-search', 'agents', 'agents-photo',
    ];

    public const COUNTED = [
        // Sign-in, codes, PINs
        'telegram-auth', 'otp-send', 'otp-verify', 'auth-refresh', 'auth-logout', 'admin-auth', 'device-pair', 'pairing-code', 'staff-session',
        'pos-approvals', 'staff-admin', 'account-deletion-code', 'customer-phone-change',
        // A field agent's launch, what they may learn of other places and phones a day, orders that ring at a restaurant, messages to the office
        'agents-session', 'agents-similar', 'agents-submit', 'agents-test-order', 'agents-dispute',
        // Codes and phone numbers that can be guessed; POST /orders takes a promo code
        'promo', 'pos-promo', 'orders', 'pos-banquet-search',
        // Messages to people, forms open to anybody, exports
        'partner-alert-test', 'store-applications', 'complaints', 'admin-store-broadcast', 'admin-complaint-reply', 'report-export', 'report-csv', 'admin-export',
    ];

    /** `throttle:90,1` and more a minute is a screen that asks again and again, not a guess */
    private const OPEN_FROM = 60;

    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        $outage = $this->limiter instanceof StandInLimiter ? $this->limiter->outage() : null;
        if ($outage?->state() !== null && self::open($maxAttempts, $decayMinutes)) {
            $outage->letThrough();

            return $next($request);
        }

        // As it was called: the parent tells a named limit by the number of arguments
        return parent::handle(...func_get_args());
    }

    private static function open(mixed $maxAttempts, mixed $decayMinutes): bool
    {
        return is_numeric($maxAttempts)
            ? (int) $maxAttempts >= self::OPEN_FROM * max(1, (int) $decayMinutes)
            : in_array($maxAttempts, self::OPEN, true);
    }
}
