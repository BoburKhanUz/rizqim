<?php

namespace App\Enums;

/**
 * A1: how far a cost could be computed (App\Domain\Pos\Costing\CostCalculator).
 *
 * - OK: every line has a price.
 * - PRICE_MISSING: there is a recipe, but an ingredient has no price yet (or a prepared ingredient has no recipe); the
 *   cost is only the part that could be priced and must not be shown as the dish's cost.
 * - NO_RECIPE: nothing is written for the dish.
 */
enum CostStatus: string
{
    case OK = 'ok';
    case PRICE_MISSING = 'price_missing';
    case NO_RECIPE = 'no_recipe';

    public function label(): string
    {
        return match ($this) {
            self::OK => 'Hisoblandi',
            self::PRICE_MISSING => 'Narx kiritilmagan',
            self::NO_RECIPE => 'Retseptsiz',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
