<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (Z4, Q2): what confirms a hand-over (courier_settings.confirmation, copied to deliveries.confirm_mode).
 */
enum ConfirmationMode: string
{
    /** The button is enough; the point of the hand-over is recorded */
    case NONE = 'none';
    /** The customer's 4-digit code */
    case CODE = 'code';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
