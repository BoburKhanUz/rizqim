<?php

namespace App\Domain\Stores;

/**
 * What a row of the availability journal (store_availability_events) says happened on its track: the owner's switch
 * closed / opened, the store's status or a branch paused / resumed.
 */
enum AvailabilityKind: string
{
    case CLOSED = 'closed';
    case OPENED = 'opened';
    case PAUSED = 'paused';
    case RESUMED = 'resumed';

    /** True when the track is unavailable from this row on */
    public function unavailable(): bool
    {
        return $this === self::CLOSED || $this === self::PAUSED;
    }
}
