<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (7.2, Z7, Z8): the delivery actions of POST /courier/sync, the only ones a phone queues offline.
 */
enum CourierOpType: string
{
    case PICKED_UP = 'picked_up';
    case ARRIVED = 'arrived';
    case DELIVERED = 'delivered';
    case FAILED = 'failed';
    case RETURNED = 'returned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
