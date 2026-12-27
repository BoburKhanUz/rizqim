<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.2 moves 9 and 11): what staff decide about a failed delivery (POST /dispatch/deliveries/{uuid}/resolve-failure).
 */
enum FailureDecision: string
{
    /** Send the courier again: back to picked_up */
    case RETRY = 'retry';
    /** Cancel the order (orders.cancel); the food comes back to the store */
    case CANCEL = 'cancel';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
