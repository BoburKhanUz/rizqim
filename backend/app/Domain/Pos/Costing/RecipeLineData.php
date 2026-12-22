<?php

namespace App\Domain\Pos\Costing;

use App\Enums\RecipeUnit;
use Brick\Math\BigDecimal;

/**
 * A1: one line of a recipe version as the calculator reads it (no model, no database).
 */
final class RecipeLineData
{
    public function __construct(
        public readonly int $ingredientId,
        public readonly BigDecimal $quantity,
        public readonly RecipeUnit $unit,
        public readonly BigDecimal $lossPercent,
    ) {}

    /**
     * @param  array{ingredient_id: int, quantity: int|string, unit: RecipeUnit|string, loss_percent?: int|string|null}  $line
     */
    public static function of(array $line): self
    {
        return new self(
            (int) $line['ingredient_id'],
            BigDecimal::of((string) $line['quantity']),
            $line['unit'] instanceof RecipeUnit ? $line['unit'] : RecipeUnit::from($line['unit']),
            BigDecimal::of((string) ($line['loss_percent'] ?? '0')),
        );
    }
}
