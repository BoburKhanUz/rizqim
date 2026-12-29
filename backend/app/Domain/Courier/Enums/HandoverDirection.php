<?php

namespace App\Domain\Courier\Enums;

/** Phase 7, K2: which way the cash of a courier_cash_handovers row went. */
enum HandoverDirection: string
{
    /** From the courier to the store */
    case IN = 'in';
    /** From the store to the courier */
    case OUT = 'out';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
