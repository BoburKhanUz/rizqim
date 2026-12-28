<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7: where a row of delivery_events came from.
 */
enum DeliveryEventSource: string
{
    /** The courier app (accept, decline, sync) */
    case APP = 'app';
    /** The order routes of the Mini App, Telegram and the panel (status, complete, assign-courier) */
    case LEGACY = 'legacy';
    /** A /dispatch/* route */
    case DISPATCH = 'dispatch';
    /** A scheduled job or the order's own move (expiry, shift end, cancellation) */
    case SYSTEM = 'system';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
