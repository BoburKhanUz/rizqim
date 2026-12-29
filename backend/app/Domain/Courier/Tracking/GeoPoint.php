<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Delivery\Geometry;

/** Phase 7, K3: one place of a courier. $at: the server's clock, milliseconds. $accuracy: metres. */
final readonly class GeoPoint
{
    public function __construct(
        public float $lat,
        public float $lng,
        public float $accuracy,
        public int $at,
    ) {}

    public function ageSeconds(int $now): int
    {
        return max(0, $now - intdiv($this->at, 1000));
    }

    public function metresTo(float $lat, float $lng): float
    {
        return Geometry::haversineKm($this->lat, $this->lng, $lat, $lng) * 1000;
    }
}
