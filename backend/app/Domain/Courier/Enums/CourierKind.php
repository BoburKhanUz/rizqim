<?php

namespace App\Domain\Courier\Enums;

/**
 * Whose courier carries the delivery: the store's own, or RIZQIM's (`fleet`, docs/PHASE8_COURIERS_PLAN.md stage 2).
 */
enum CourierKind: string
{
    case OWN = 'own';
    case FLEET = 'fleet';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
