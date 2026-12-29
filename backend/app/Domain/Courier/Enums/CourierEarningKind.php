<?php

namespace App\Domain\Courier\Enums;

/** Phase 7, K2 (docs/PHASE7_PLAN.md 5.5): what a courier_earnings row is for. */
enum CourierEarningKind: string
{
    /** One delivery, once */
    case DELIVERY = 'delivery';
    /** A correction by hand */
    case ADJUSTMENT = 'adjustment';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
