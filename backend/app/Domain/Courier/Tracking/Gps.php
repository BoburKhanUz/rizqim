<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Courier\Models\CourierSettings;
use App\Features\Features;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md 5.1, 7.5): whether couriers are tracked, and the numbers the phone is told.
 *
 * Two switches, both off by default, and both must be on: the server's (`courier.gps.enabled` with a key for the ingest
 * tokens) and the store's (the `courier_gps` flag beside `courier_app`, Superadmin > Feature flaglar). Either one off is the mode "GPS o'chiq"
 * of 5.1, and exactly what waves K1 and K2 do: `ingest` and `gps` are null, online = on shift, no shift ends by itself
 * for want of a signal.
 */
final class Gps
{
    /** The shortest ingest key taken for one: a word typed in its place must not sign tokens */
    public const MIN_KEY_LENGTH = 32;

    /** The server's own switch: read by the location route, which never opens PostgreSQL and so cannot ask the store's. */
    public static function serverEnabled(): bool
    {
        return config('courier.gps.enabled') === true && strlen((string) config('courier.gps.ingest_key')) >= self::MIN_KEY_LENGTH;
    }

    public static function enabledFor(int $storeId): bool
    {
        return self::serverEnabled() && Features::enabledInRequest(Features::COURIER_APP, $storeId) && Features::enabledInRequest(Features::COURIER_GPS, $storeId);
    }

    /**
     * How old a point may be shown to a customer, from a phone that was told to send every $pace seconds (upload_s): two of
     * its batches and one poll of the page. A phone slowed down by the pressure would else come and go on the map.
     */
    public static function visibleSeconds(int $pace): int
    {
        return (int) config('courier.gps.tracking.visible_s') + self::slowed($pace);
    }

    /** How long such a point is stored: a little longer than it may be shown. */
    public static function keepSeconds(int $pace): int
    {
        return (int) config('courier.gps.position_ttl_s') + self::slowed($pace);
    }

    private static function slowed(int $pace): int
    {
        return 2 * max(0, $pace - (int) config('courier.gps.active.upload_s'));
    }

    /**
     * `gps` of GET /courier/me and POST /courier/shift/start.
     *
     * @return array{active: array{sample_s: int, min_distance_m: int, upload_s: int}, idle: array{sample_s: int, min_distance_m: int, upload_s: int}|null, paused: array{sample_s: int, heartbeat_s: int}, max_batch: int, max_age_s: int}
     */
    public static function rules(CourierSettings $settings): array
    {
        /** @var array{active: array{sample_s: int, min_distance_m: int, upload_s: int}, idle: array{sample_s: int, min_distance_m: int, upload_s: int}, paused: array{sample_s: int, heartbeat_s: int}, max_batch: int, max_age_s: int} $gps */
        $gps = config('courier.gps');

        return [
            'active' => $gps['active'],
            'idle' => $settings->track_idle ? $gps['idle'] : null,
            'paused' => $gps['paused'],
            'max_batch' => $gps['max_batch'],
            'max_age_s' => $gps['max_age_s'],
        ];
    }
}
