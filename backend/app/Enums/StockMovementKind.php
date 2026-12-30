<?php

namespace App\Enums;

/**
 * A2 (ombor daftari): what a row of the stock ledger (stock_movements.kind) is.
 *
 * - IN: stock-in ("kirim"); quantity > 0. Its reversal (a voided receipt) is an IN row with a negative quantity.
 * - SALE: what a sold line took, by its recipe; quantity < 0.
 * - BATCH_OPEN: what a qozon took when it was opened or topped up; quantity < 0.
 * - RETURN: a posted line voided before it reached the kitchen: the exact negation of its SALE rows; quantity > 0.
 * - ADJUST (wave A3): what a posted stock count corrected: counted minus expected; either sign.
 * - WASTE (wave A3): raw ingredients written off (a manual write-off, or a line that was cooked and voided before
 *   payment); quantity < 0. The reversal of a voided write-off is a WASTE row with a positive quantity.
 *
 * Only IN changes the moving average; the others move the quantity at the average in force. One exception: an ADJUST
 * that adds stock where the branch has no average yet adopts the price it carries (AverageCost::apply).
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
            self::ADJUST => 'Sanoq tuzatishi',
            self::WASTE => 'Hisobdan chiqarildi',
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
