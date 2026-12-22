<?php

namespace App\Domain\Pos\Costing;

use App\Enums\RecipeTarget;
use App\Models\Recipe;
use App\Models\RecipeLine;
use Brick\Math\BigDecimal;

/**
 * A1: one recipe version as the calculator reads it (no model, no database). `yield` is what the lines make (1
 * portion, 1 kg, 50 portions of a qozon, 3 l of a sauce): unit cost = sum of the lines / yield.
 */
final class RecipeData
{
    /**
     * @param  list<RecipeLineData>  $lines
     */
    public function __construct(
        public readonly int $id,
        public readonly RecipeTarget $target,
        public readonly int $targetId,
        public readonly int $versionNo,
        public readonly BigDecimal $yield,
        public readonly array $lines,
    ) {}

    /**
     * @param  array{id?: int, target: RecipeTarget|string, target_id: int, version_no?: int, yield?: int|string, lines: array<int, array{ingredient_id: int, quantity: int|string, unit: \App\Enums\RecipeUnit|string, loss_percent?: int|string|null}>}  $recipe
     */
    public static function of(array $recipe): self
    {
        return new self(
            (int) ($recipe['id'] ?? 0),
            $recipe['target'] instanceof RecipeTarget ? $recipe['target'] : RecipeTarget::from($recipe['target']),
            (int) $recipe['target_id'],
            (int) ($recipe['version_no'] ?? 1),
            BigDecimal::of((string) ($recipe['yield'] ?? '1')),
            array_map(fn (array $line) => RecipeLineData::of($line), array_values($recipe['lines'])),
        );
    }

    /** The version with its lines (loaded, or read now). */
    public static function fromModel(Recipe $recipe): self
    {
        return new self(
            (int) $recipe->id,
            $recipe->target(),
            $recipe->targetId(),
            (int) $recipe->version_no,
            BigDecimal::of((string) $recipe->yield_quantity),
            $recipe->lines->map(fn (RecipeLine $line) => new RecipeLineData(
                (int) $line->ingredient_id,
                BigDecimal::of((string) $line->quantity),
                $line->unit,
                BigDecimal::of((string) $line->loss_percent),
            ))->values()->all(),
        );
    }

    public static function key(RecipeTarget $target, int $targetId): string
    {
        return $target->value . ':' . $targetId;
    }
}
