<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.2 move 12, 5.4): what became of the food that came back (POST /dispatch/deliveries/{uuid}/returned).
 */
enum ReturnResult: string
{
    /** The store took it back */
    case RECEIVED = 'received';
    /** It did not come back: the courier owes its price (courier_cash.manage; K2) */
    case LOST = 'lost';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
