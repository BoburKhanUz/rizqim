<?php

namespace App\Enums;

/**
 * Who cancelled or rejected an order, as the owner's cancellation report groups it (derived from orders.cancelled_by and
 * the cancel reason; nothing is stored): the customer themselves, the restaurant's staff, the RIZQIM team, the system
 * (an unpaid online order that expired), or unknown (a cancellation made before the actor was recorded).
 */
enum CancelActor: string
{
    case CUSTOMER = 'customer';
    case STORE = 'store';
    case PLATFORM = 'platform';
    case SYSTEM = 'system';
    case UNKNOWN = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER => 'Mijoz',
            self::STORE => 'Restoran',
            self::PLATFORM => 'RIZQIM jamoasi',
            self::SYSTEM => 'Tizim (to\'lanmadi)',
            self::UNKNOWN => "Noma'lum",
        };
    }
}
