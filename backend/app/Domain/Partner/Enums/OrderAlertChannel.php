<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (4.4): order_alert_deliveries.channel.
 */
enum OrderAlertChannel: string
{
    case PUSH = 'push';
    case TELEGRAM = 'telegram';
    case SMS = 'sms';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
