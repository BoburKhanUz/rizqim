<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (partner/mobile/ALERT_NOTES.md): whose clock `received_at` of a receipt is.
 */
enum OrderAlertClock: string
{
    /** The server's time, worked out by the phone from an answer's `server_time`: good for the delay of a ring */
    case CORRECTED = 'corrected';
    /** The phone's own wall clock: kept, never used for a delay */
    case PHONE = 'phone';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
