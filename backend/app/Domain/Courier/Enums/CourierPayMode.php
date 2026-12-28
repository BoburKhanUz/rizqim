<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (section 4 "Haq", 5.5): the courier's pay (courier_settings.pay_mode, copied to the delivery at pickup).
 */
enum CourierPayMode: string
{
    case NONE = 'none';
    /** pay_amount per delivered order, paid by the store */
    case PER_DELIVERY = 'per_delivery';
    /** The order's delivery fee is the courier's */
    case DELIVERY_FEE = 'delivery_fee';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
