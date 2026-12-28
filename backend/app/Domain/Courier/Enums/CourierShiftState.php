<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (7.1): `Shift.state`. Not a column: a shift is open while courier_shifts.ended_at is null.
 */
enum CourierShiftState: string
{
    case OPEN = 'open';
    case ENDED = 'ended';
}
