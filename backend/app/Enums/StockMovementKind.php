<?php

namespace App\Enums;

/**
 * A2 (ombor daftari): what a row of the stock ledger (stock_movements.kind) is.
 *
 * - IN: stock-in ("kirim"); quantity > 0. Its reversal (a voided receipt) is an IN row with a negative quantity.
 * - SALE: what a sold line took, by its recipe; quantity < 0.
 * - BATCH_OPEN: what a qozon took when it was opened or topped up; quantity < 0.
 * - RETURN: a posted line voided before it reached the kitchen: the exact negation of its SALE rows; quantity > 0.
 * - ADJUST, WASTE: reserved for the stock count and the write-off (wave A3). The table accepts them, nothing in A2
 *   writes them.
 *
 * Only IN changes the moving average; the others move the quantity at the average in force.
 */
enum StockMovementKind: string
{
    case IN = 'in';
    case SALE = 'sale';
    case BATCH_OPEN = 'batch_open';
    case RETURN = 'return';
    case ADJUST = 'adjust';
    case WASTE = 'waste';

    public function label(): string
    {
        return match ($this) {
            self::IN => 'Kirim',
            self::SALE => 'Sotuv',
            self::BATCH_OPEN => 'Qozon',
            self::RETURN => 'Qaytarildi',
            self::ADJUST => 'Tuzatish',
            self::WASTE => 'Chiqit',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }
}
