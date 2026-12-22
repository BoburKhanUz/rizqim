<?php

namespace App\Domain\Pos\Costing\Reports;

/**
 * Wave A1: which cost the profit report (ProfitReport) uses.
 *
 * - RECORDED: what each sold line cost when it was sold (order_item_costs, written by the sweeper); lines sold before
 *   their dish had a recipe are not covered.
 * - CURRENT: an ESTIMATE — the quantities sold x what a unit costs by today's recipe and today's prices. The answer
 *   for a store that wrote its recipes after the sales happened; never the recorded history.
 */
enum ProfitBasis: string
{
    case RECORDED = 'recorded';
    case CURRENT = 'current';

    public function label(): string
    {
        return match ($this) {
            self::RECORDED => 'Sotuv paytidagi tannarx',
            self::CURRENT => 'Bugungi retsept va narxda (taxminiy)',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
