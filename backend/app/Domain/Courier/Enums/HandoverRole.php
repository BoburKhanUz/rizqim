<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.2 move 13): `handover.role` of a Delivery that was given to another courier on the way and is not confirmed
 * yet: which side of the hand-over the person named in `handover` is.
 */
enum HandoverRole: string
{
    /** The food comes from them: what the new courier (and the staff) read */
    case FROM = 'from';
    /** The food goes to them: what the former courier reads */
    case TO = 'to';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
