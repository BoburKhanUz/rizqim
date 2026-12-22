<?php

namespace App\Domain\Pos\Costing;

use App\Enums\RecipeUnit;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * A1: what one recipe line costs at the book's prices (the recipe editor shows it beside the line).
 */
final class LineCost
{
    public function __construct(
        public readonly int $ingredientId,
        public readonly string $quantity,
        public readonly RecipeUnit $unit,
        public readonly string $lossPercent,
        // quantity / (1 - loss / 100): what leaves the store room, in the line's unit; null when it cannot be computed
        private readonly ?BigRational $gross,
        // So'm per BASE unit of the ingredient (kg, l, piece); null: no price (or a prepared ingredient without a recipe)
        private readonly ?BigRational $unitPrice,
        private readonly ?BigRational $cost,
    ) {}

    public function isMissing(): bool
    {
        return $this->cost === null;
    }

    public function exact(): ?BigRational
    {
        return $this->cost;
    }

    /** In the line's unit, 3 decimals half-up: "176.471". */
    public function grossQuantity(): ?string
    {
        return $this->gross?->toScale(3, RoundingMode::HalfUp)->__toString();
    }

    /** So'm per base unit, 4 decimals. */
    public function unitPrice(): ?string
    {
        return $this->unitPrice?->toScale(CostResult::UNIT_SCALE, RoundingMode::HalfUp)->__toString();
    }

    /** The line's cost as money, 2 decimals half-up (may be negative in a modifier's recipe). */
    public function cost(): ?string
    {
        return $this->cost?->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString();
    }

    /**
     * @return array{ingredient_id: int, quantity: string, unit: string, loss_percent: string, gross_quantity: string|null, unit_price: string|null, cost: string|null, price_missing: bool}
     */
    public function toArray(): array
    {
        return [
            'ingredient_id' => $this->ingredientId,
            'quantity' => $this->quantity,
            'unit' => $this->unit->value,
            'loss_percent' => $this->lossPercent,
            'gross_quantity' => $this->grossQuantity(),
            'unit_price' => $this->unitPrice(),
            'cost' => $this->cost(),
            'price_missing' => $this->isMissing(),
        ];
    }
}
