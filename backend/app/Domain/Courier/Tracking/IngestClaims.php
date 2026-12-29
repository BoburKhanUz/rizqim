<?php

namespace App\Domain\Courier\Tracking;

/**
 * Whose points a batch carries: what a valid ingest token names (IngestToken). The `courier.ingest` middleware leaves it
 * in the request's attributes under this class's name.
 */
final readonly class IngestClaims
{
    public function __construct(
        public int $shiftId,
        public int $courierId,
        public int $storeId,
        public int $deviceId,
        public int $expiresAt,
    ) {}
}
