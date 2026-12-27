<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (Q5): ending a shift with the store's money in hand (courier_settings.end_shift_with_cash; K2).
 */
enum EndShiftWithCash: string
{
    case WARN = 'warn';
    case BLOCK = 'block';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
