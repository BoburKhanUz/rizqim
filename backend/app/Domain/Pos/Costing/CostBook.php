<?php

namespace App\Domain\Pos\Costing;

use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use Brick\Math\BigDecimal;

/**
 * A1: everything the cost calculator needs about ONE store at ONE instant, in memory: the ingredients (kind and base
 * unit), the price of each raw ingredient in force at that instant, the recipe version of each target in force at that
 * instant, and the variants (their dish, batch_consumption and sale unit). Immutable; no database in here: CostBooks
 * loads it, tests build it from arrays (of()).
 */
final class CostBook
{
    /**
     * @param  array<int, array{kind: IngredientKind, base_unit: MenuUnit|null}>  $ingredients  by ingredient id
     * @param  array<int, BigDecimal>  $prices  so'm per base unit, by raw ingredient id
     * @param  array<string, RecipeData>  $recipes  by RecipeData::key(target, id)
     * @param  array<int, array{product_id: int, batch_consumption: BigDecimal, unit: MenuUnit}>  $variants  by variant id
     */
    public function __construct(
        private readonly array $ingredients,
        private readonly array $prices,
        private readonly array $recipes,
        private readonly array $variants,
    ) {}

    /**
     * From plain arrays (tests, what-if):
     *
     * @param  array<int, array{kind?: IngredientKind|string, base_unit?: MenuUnit|string|null, price?: int|string|null}>  $ingredients
     * @param  list<array{id?: int, target: RecipeTarget|string, target_id: int, version_no?: int, yield?: int|string, lines: list<array{ingredient_id: int, quantity: int|string, unit: \App\Enums\RecipeUnit|string, loss_percent?: int|string|null}>}>  $recipes
     * @param  array<int, array{product_id: int, batch_consumption?: int|string, unit?: MenuUnit|string}>  $variants
     */
    public static function of(array $ingredients, array $recipes = [], array $variants = []): self
    {
        $known = [];
        $prices = [];
        foreach ($ingredients as $id => $ingredient) {
            $kind = $ingredient['kind'] ?? IngredientKind::RAW;
            $unit = $ingredient['base_unit'] ?? null;
            $known[(int) $id] = [
                'kind' => $kind instanceof IngredientKind ? $kind : IngredientKind::from($kind),
                'base_unit' => $unit === null || $unit instanceof MenuUnit ? $unit : MenuUnit::from($unit),
            ];
            if (($ingredient['price'] ?? null) !== null) {
                $prices[(int) $id] = BigDecimal::of((string) $ingredient['price']);
            }
        }

        $byTarget = [];
        foreach ($recipes as $recipe) {
            $data = RecipeData::of($recipe);
            $byTarget[RecipeData::key($data->target, $data->targetId)] = $data;
        }

        $sold = [];
        foreach ($variants as $id => $variant) {
            $unit = $variant['unit'] ?? MenuUnit::PIECE;
            $sold[(int) $id] = [
                'product_id' => (int) $variant['product_id'],
                'batch_consumption' => BigDecimal::of((string) ($variant['batch_consumption'] ?? '1')),
                'unit' => $unit instanceof MenuUnit ? $unit : MenuUnit::from($unit),
            ];
        }

        return new self($known, $prices, $byTarget, $sold);
    }

    /**
     * "Nima bo'lsa": the same book with other prices for some raw ingredients. Nothing is stored.
     *
     * @param  array<int, int|string>  $prices  so'm per base unit, by ingredient id
     */
    public function withPrices(array $prices): self
    {
        $changed = $this->prices;
        foreach ($prices as $id => $price) {
            $changed[(int) $id] = BigDecimal::of((string) $price);
        }

        return new self($this->ingredients, $changed, $this->recipes, $this->variants);
    }

    /**
     * @return array{kind: IngredientKind, base_unit: MenuUnit|null}|null
     */
    public function ingredient(int $id): ?array
    {
        return $this->ingredients[$id] ?? null;
    }

    /** The journal price of a raw ingredient, so'm per base unit; null: none yet. */
    public function price(int $ingredientId): ?BigDecimal
    {
        return $this->prices[$ingredientId] ?? null;
    }

    public function recipe(RecipeTarget $target, int $targetId): ?RecipeData
    {
        return $this->recipes[RecipeData::key($target, $targetId)] ?? null;
    }

    /**
     * @return array{product_id: int, batch_consumption: BigDecimal, unit: MenuUnit}|null
     */
    public function variant(int $id): ?array
    {
        return $this->variants[$id] ?? null;
    }

    /**
     * @return list<RecipeData>
     */
    public function recipes(): array
    {
        return array_values($this->recipes);
    }

    public function hasRecipes(): bool
    {
        return $this->recipes !== [];
    }

    /**
     * @return list<int>
     */
    public function variantIds(): array
    {
        return array_keys($this->variants);
    }
}
