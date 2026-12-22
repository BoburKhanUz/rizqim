<?php

namespace App\Domain\Pos\Costing;

use App\Enums\CostStatus;

/**
 * A1: what one sold line cost (the shape of an order_item_costs row). Decimal strings; money rounded once, half-up.
 *
 * With status PRICE_MISSING the figures are the part that could be priced only; with NO_RECIPE the dish has no recipe:
 * unitCost and costTotal are null (a modifier's cost alone is not a line's cost).
 */
final class SoldLineCost
{
    /**
     * @param  list<int>  $missing  ingredient ids without a price
     */
    public function __construct(
        public readonly CostStatus $status,
        // Per unit of the variant, 4 decimals
        public readonly ?string $unitCost,
        // All modifiers of the line, 2 decimals (may be negative)
        public readonly string $modifiersCost,
        // unit cost x quantity + modifiers, 2 decimals, never below 0
        public readonly ?string $costTotal,
        public readonly ?int $recipeId,
        public readonly array $missing = [],
    ) {}

    /**
     * @return array{status: string, unit_cost: string|null, modifiers_cost: string, cost_total: string|null, recipe_id: int|null, missing: list<int>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'unit_cost' => $this->unitCost,
            'modifiers_cost' => $this->modifiersCost,
            'cost_total' => $this->costTotal,
            'recipe_id' => $this->recipeId,
            'missing' => $this->missing,
        ];
    }
}
