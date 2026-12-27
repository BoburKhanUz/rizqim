<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (4.5): the priority a push had when the phone got it. FCM may lower HIGH to normal: such a ring comes late.
 */
enum OrderAlertPriority: string
{
    case HIGH = 'high';
    case NORMAL = 'normal';
    case UNKNOWN = 'unknown';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
