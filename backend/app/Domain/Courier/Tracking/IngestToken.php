<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Courier\Models\CourierShift;
use Illuminate\Support\Carbon;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md 5.1): the token of POST /courier/locations, `ingest.token` of GET /courier/me. It opens
 * that one route and nothing else, so the phone's location service never holds the courier's session.
 *
 *     v1.<shift>.<courier>.<store>.<device>.<expires, unix seconds>.<HMAC-SHA256 of what is before it, base64url>
 *
 * Signed with a key of its own (COURIER_INGEST_KEY). For the app it is opaque; nginx reads the shift and the courier out of
 * it for the rate limit (backend/docker/nginx.conf, $rizqim_geo_token): change the form there too. It lives as long as
 * the shift's permission key at most (`courier.shift.key_ttl_hours`), and it is worth nothing without that key
 * (EnsureIngest): ending the shift, blocking the courier or revoking the device kills it at once.
 */
final class IngestToken
{
    private const VERSION = 'v1';

    /**
     * @return array{token: string, expires_at: Carbon}
     */
    public static function issue(CourierShift $shift): array
    {
        $expires = now()->addHours((int) config('courier.shift.key_ttl_hours'))->startOfSecond();
        $body = implode('.', [self::VERSION, (int) $shift->id, (int) $shift->courier_id, (int) $shift->store_id, (int) $shift->device_id, $expires->getTimestamp()]);

        return ['token' => $body . '.' . self::sign($body), 'expires_at' => $expires];
    }

    /**
     * `ingest` of GET /courier/me and POST /courier/shift/start: for the phone the shift is open on, in a tracked store, while
     * nobody signed the courier out. Null: the app tracks nothing.
     *
     * @return array{token: string, expires_at: string|null, url: string}|null
     */
    public static function forPhone(CourierShift $shift, ?int $deviceId): ?array
    {
        if ($deviceId === null || $shift->device_id !== $deviceId || !$shift->isOpen() || $shift->needs_reassign || !Gps::enabledFor((int) $shift->store_id)) {
            return null;
        }
        $token = self::issue($shift);

        return ['token' => $token['token'], 'expires_at' => $token['expires_at']->toJSON(), 'url' => url('/api/v1/courier/locations')];
    }

    /** Null: not a token of ours, changed, or past its time. */
    public static function read(string $token): ?IngestClaims
    {
        if (preg_match('/^(v1\.(\d{1,18})\.(\d{1,18})\.(\d{1,18})\.(\d{1,18})\.(\d{1,12}))\.([A-Za-z0-9_-]{43})$/D', $token, $m) !== 1
            || !Gps::serverEnabled()
            || !hash_equals(self::sign($m[1]), $m[7])
            || (int) $m[6] <= now()->getTimestamp()) {
            return null;
        }

        return new IngestClaims((int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6]);
    }

    private static function sign(string $body): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $body, (string) config('courier.gps.ingest_key'), true)), '+/', '-_'), '=');
    }
}
