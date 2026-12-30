<?php

namespace App\Domain\Fleet\Enums;

/** What came of FleetAssignments::offer(). */
enum FleetOffer
{
    case OFFERED;
    /** The order is not for a RIZQIM courier, or not any more: nobody else is to be asked */
    case ORDER_REFUSED;
    /** Not this courier (off shift, blocked, busy, declined it before): the next one may be asked */
    case COURIER_REFUSED;
}
