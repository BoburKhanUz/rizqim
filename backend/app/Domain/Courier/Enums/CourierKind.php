<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7: whose courier carries the delivery. 7A knows the store's own couriers only; the column also accepts
 * `fleet` (RIZQIM's network, 7B), which nothing writes yet.
 */
enum CourierKind: string
{
    case OWN = 'own';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
