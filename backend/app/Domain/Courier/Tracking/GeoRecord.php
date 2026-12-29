<?php

namespace App\Domain\Courier\Tracking;

/** Phase 7, K3: what the store holds of one courier: `courier:hb:{courier}` and `courier:pos:{courier}`. */
final readonly class GeoRecord
{
    public function __construct(
        public int $shiftId,
        /** The last batch of the phone, or the start of the shift; null: a phone that never tracked */
        public ?int $located,
        /** The last request of the app from the shift's phone */
        public ?int $seen,
        /** The newest point the phone sent came from a mock provider */
        public bool $mock,
        public ?GeoPoint $point,
        /** The pace the phone was told with its last batch (upload_s); null: not known */
        public ?int $pace = null,
    ) {}

    /** When the phone was last heard of (unix seconds); null: nothing is known, which is never "silent". */
    public function lastHeard(): ?int
    {
        return $this->located !== null ? max($this->located, $this->seen ?? 0) : null;
    }
}
