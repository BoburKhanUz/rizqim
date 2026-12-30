<?php

namespace App\Domain\Fleet\Chain;

/** Why the store brings an order that RIZQIM was to bring (deliveries.provider_reason). */
enum ChainReason: string
{
    /** Nobody of the zone was free, or nobody took it in time */
    case NOBODY = 'nobody';
    /** The courier who had accepted fell out before the pickup */
    case GONE = 'gone';
    /** They accepted and did not come for the food in time */
    case LATE = 'late';
    /** The store takes its payments itself and is at its debt limit: it could not be charged the fee */
    case DEBT = 'debt';
    /** The owner has chosen to deliver themself since the order was placed: no news to them */
    case OWN = 'own';

    /** Whether the staff have to be told that the order is theirs after all. */
    public function isNews(): bool
    {
        return $this !== self::OWN;
    }
}
