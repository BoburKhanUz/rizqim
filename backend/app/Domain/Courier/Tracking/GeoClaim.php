<?php

namespace App\Domain\Courier\Tracking;

/** Phase 7, K3-S5: what is said once about a courier's silence (GeoStore::claim). */
enum GeoClaim: string
{
    /** The push `location_lost` to the courier */
    case COURIER = 'pushed';
    /** The notice to the staff */
    case STAFF = 'told';
}
