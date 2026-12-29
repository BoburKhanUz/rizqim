<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Delivery\Geometry;

/**
 * Phase 7, K3: one place of a courier. $at: until when it is known to be true, the server's clock, milliseconds: a `still`
 * moves it on. $measuredAt: when it was measured. $accuracy: metres.
 */
final readonly class GeoPoint
{
    public int $measuredAt;

    public function __construct(
        public float $lat,
        public float $lng,
        public float $accuracy,
        public int $at,
        ?int $measuredAt = null,
    ) {
        $this->measuredAt = $measuredAt ?? $at;
    }

    /**
     * Since when the courier may have left it (milliseconds). A `still` says what the phone saw at its last sample, which is
     * up to `paused.sample_s` older than the batch that says it.
     */
    public function mayHaveLeftAt(): int
    {
        return max($this->measuredAt, $this->at - 1000 * (int) config('courier.gps.paused.sample_s'));
    }

    public function ageSeconds(int $now): int
    {
        return max(0, $now - intdiv($this->at, 1000));
    }

    public function metresTo(float $lat, float $lng): float
    {
        return Geometry::haversineKm($this->lat, $this->lng, $lat, $lng) * 1000;
    }
}
