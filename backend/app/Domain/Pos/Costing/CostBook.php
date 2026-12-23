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
 *
 * A2 (ombor daftari): a book loaded FOR A BRANCH (CostHistory::at($instant, $branchId)) prices a raw ingredient at the
 * later of the branch's moving average and the journal price (a tie goes to the average); priceSource() says which
 * one a price is, costSource() what that makes of a sold line (order_item_costs.cost_source). A book without a branch
 * holds journal prices only, as in A1.
 */
final class CostBook
{
    /** priceSource(): the branch's moving average (stock ledger) / the price journal */
    public const PRICE_AVERAGE = 'average';

    public const PRICE_JOURNAL = 'journal';

    /** costSource(): every priced ingredient came from an average / some did / none did */
    public const SOURCE_LEDGER_AVERAGE = 'ledger_average';

    public const SOURCE_MIXED = 'mixed';

    public const SOURCE_RECIPE_PRICE = 'recipe_price';

    /**
     * @param  array<int, array{kind: IngredientKind, base_unit: MenuUnit|null}>  $ingredients  by ingredient id
     * @param  array<int, BigDecimal>  $prices  so'm per base unit, by raw ingredient id
     * @param  array<string, RecipeData>  $recipes  by RecipeData::key(target, id)
     * @param  array<int, array{product_id: int, batch_consumption: BigDecimal, unit: MenuUnit, batch_tracked?: bool}>  $variants  by variant id
     * @param  array<int, true>  $averaged  the raw ingredients whose price is the branch's moving average
     */
    public function __construct(
        private readonly array $ingredients,
        private readonly array $prices,
        private readonly array $recipes,
        private readonly array $variants,
        private readonly array $averaged = [],
    ) {}

    /**
     * From plain arrays (tests, what-if):
     *
     * @param  array<int, array{kind?: IngredientKind|string, base_unit?: MenuUnit|string|null, price?: int|string|null, average?: bool}>  $ingredients  `average`: the price is a ledger average
     * @param  list<array{id?: int, target: RecipeTarget|string, target_id: int, version_no?: int, yield?: int|string, lines: list<array{ingredient_id: int, quantity: int|string, unit: \App\Enums\RecipeUnit|string, loss_percent?: int|string|null}>}>  $recipes
     * @param  array<int, array{product_id: int, batch_consumption?: int|string, unit?: MenuUnit|string, batch_tracked?: bool}>  $variants
     */
    public static function of(array $ingredients, array $recipes = [], array $variants = []): self
    {
        $known = [];
        $prices = [];
        $averaged = [];
        foreach ($ingredients as $id => $ingredient) {
            $kind = $ingredient['kind'] ?? IngredientKind::RAW;
            $unit = $ingredient['base_unit'] ?? null;
            $known[(int) $id] = [
                'kind' => $kind instanceof IngredientKind ? $kind : IngredientKind::from($kind),
                'base_unit' => $unit === null || $unit instanceof MenuUnit ? $unit : MenuUnit::from($unit),
            ];
            if (($ingredient['price'] ?? null) !== null) {
                $prices[(int) $id] = BigDecimal::of((string) $ingredient['price']);
                if ($ingredient['average'] ?? false) {
                    $averaged[(int) $id] = true;
                }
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
                'batch_tracked' => (bool) ($variant['batch_tracked'] ?? false),
            ];
        }

        return new self($known, $prices, $byTarget, $sold, $averaged);
    }

    /**
     * "Nima bo'lsa": the same book with other prices for some raw ingredients. Nothing is stored.
     *
     * @param  array<int, int|string>  $prices  so'm per base unit, by ingredient id
     */
    public function withPrices(array $prices): self
    {
        $changed = $this->prices;
        $averaged = $this->averaged;
        foreach ($prices as $id => $price) {
            $changed[(int) $id] = BigDecimal::of((string) $price);
            unset($averaged[(int) $id]);
        }

        return new self($this->ingredients, $changed, $this->recipes, $this->variants, $averaged);
    }

    /**
     * @return array{kind: IngredientKind, base_unit: MenuUnit|null}|null
     */
    public function ingredient(int $id): ?array
    {
        return $this->ingredients[$id] ?? null;
    }

    /**
     * The price of a raw ingredient, so'm per base unit; null: none yet. The journal price, or (a book loaded for a
     * branch) the branch's moving average when that is the later of the two.
     */
    public function price(int $ingredientId): ?BigDecimal
    {
        return $this->prices[$ingredientId] ?? null;
    }

    /** Where price() comes from: PRICE_AVERAGE or PRICE_JOURNAL; null: the ingredient has no price. */
    public function priceSource(int $ingredientId): ?string
    {
        if (!isset($this->prices[$ingredientId])) {
            return null;
        }

        return isset($this->averaged[$ingredientId]) ? self::PRICE_AVERAGE : self::PRICE_JOURNAL;
    }

    /**
     * What the prices of these raw ingredients make of a cost (order_item_costs.cost_source): SOURCE_LEDGER_AVERAGE
     * when every PRICED one is a moving average, SOURCE_RECIPE_PRICE when none is (also when none has a price),
     * SOURCE_MIXED otherwise.
     *
     * @param  array<int, int>  $ingredientIds  the raw ingredients a sold line took (Consumption)
     */
    public function costSource(array $ingredientIds): string
    {
        $average = 0;
        $journal = 0;
        foreach (array_unique($ingredientIds) as $id) {
            match ($this->priceSource((int) $id)) {
                self::PRICE_AVERAGE => $average++,
                self::PRICE_JOURNAL => $journal++,
                default => null,
            };
        }
        if ($average === 0) {
            return self::SOURCE_RECIPE_PRICE;
        }

        return $journal === 0 ? self::SOURCE_LEDGER_AVERAGE : self::SOURCE_MIXED;
    }

    public function recipe(RecipeTarget $target, int $targetId): ?RecipeData
    {
        return $this->recipes[RecipeData::key($target, $targetId)] ?? null;
    }

    /**
     * `batch_tracked`: the variant's dish is sold from a qozon (products.batch_tracked, read as it is now).
     *
     * @return array{product_id: int, batch_consumption: BigDecimal, unit: MenuUnit, batch_tracked: bool}|null
     */
    public function variant(int $id): ?array
    {
        $variant = $this->variants[$id] ?? null;

        return $variant === null ? null : $variant + ['batch_tracked' => false];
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
