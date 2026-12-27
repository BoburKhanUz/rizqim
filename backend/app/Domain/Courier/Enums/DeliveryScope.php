<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (7.2): `scope` of GET /courier/deliveries.
 */
enum DeliveryScope: string
{
    /** Everything that is neither final nor released, and the cancelled ones whose food is still out (the default) */
    case ACTIVE = 'active';
    /** Final deliveries by the day they ended, newest first, without the customer and the address */
    case HISTORY = 'history';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
