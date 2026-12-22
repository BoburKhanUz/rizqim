<?php

namespace App\Domain\Pos\Costing\Reports;

/**
 * Wave A1: how the rows of the profit report (ProfitReport) are grouped.
 */
enum ProfitGroupBy: string
{
    case DISH = 'dish';
    case CATEGORY = 'category';
    case DAY = 'day';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
