<?php

namespace App\Domain\Courier\Enums;

/** Phase 7, K2: whose hands the cash of a courier_cash_handovers row went through at the store. */
enum HandoverSource: string
{
    /** A till: in its open shift, as a movement of its drawer */
    case TILL = 'till';
    /** A manager, outside any till */
    case STAFF = 'staff';
    /** A holder of courier_cash.manage who delivered it themselves: the money is with the store already */
    case SELF = 'self';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
