<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (4.3): order_alerts.ack_via, where the answer came from, read from the request itself (guard, device type,
 * route name) by the listener that closes the alert.
 */
enum OrderAlertAckVia: string
{
    case PARTNER_APP = 'partner_app';
    /** A till, a waiter's phone or a kitchen display */
    case POS = 'pos';
    case WEB = 'web';
    case MINIAPP = 'miniapp';
    case TELEGRAM = 'telegram';
    case SYSTEM = 'system';
    /** The request could not be told: written rather than guessed */
    case UNKNOWN = 'unknown';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
