<?php

namespace App\Domain\Courier\Tracking;

/** Phase 7, K3: an answer of GeoStore::read(). */
final readonly class GeoState
{
    /**
     * @param  array<int, GeoRecord>  $records  by courier; who is not in it is not known
     * @param  int|null  $pressure  the pace asked for under pressure (upload_s); null: none
     */
    public function __construct(public array $records = [], public ?int $pressure = null) {}

    /** The record of the courier in this shift: another shift's says nothing about it. */
    public function of(int $courierId, int $shiftId): ?GeoRecord
    {
        $record = $this->records[$courierId] ?? null;

        return $record?->shiftId === $shiftId ? $record : null;
    }

    /** `upload_s` for the phones. */
    public function uploadSeconds(): int
    {
        return max((int) config('courier.gps.active.upload_s'), $this->pressure ?? 0);
    }
}
