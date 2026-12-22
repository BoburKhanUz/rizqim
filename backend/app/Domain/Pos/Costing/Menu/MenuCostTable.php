<?php

namespace App\Domain\Pos\Costing\Menu;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\CostingRevision;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Enums\CostStatus;
use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A1 (design 3.3): "Taomlar foydasi", the menu as the owner's margin table: every dish on sale (an active product's
 * active variants) with its price, what one unit costs by today's recipe and today's prices, food cost %, margin and
 * the status (ok, no_recipe, price_missing); the modifiers that have a recipe; a summary. And "Nima bo'lsa": the same
 * table with other prices for some ingredients, nothing stored.
 *
 * Reads only. Every figure comes from CostCalculator (decimal strings, no float). The table of a store is remembered
 * for CACHE_SECONDS; its key carries the store's CostingRevision, so a price or recipe write shows at once (a change
 * of the menu itself, a new dish or a new selling price, shows within the minute).
 *
 * Not in the table: combos and daily sets (they have no recipe of their own: what they cost is the sum of their
 * parts, per sale), inactive and deleted dishes and variants.
 */
final class MenuCostTable
{
    public const CACHE_SECONDS = 60;

    /** The most ingredient prices one "Nima bo'lsa" changes */
    public const MAX_WHAT_IF = 20;

    private const FIGURES = ['unit_cost', 'food_cost_percent', 'margin', 'margin_percent'];

    public function __construct(private readonly CostBooks $books) {}

    /**
     * - `rows[]`: {product_id, product_name, category_id, category_name, variant_id, variant_name, unit, price,
     *   status, unit_cost, food_cost_percent, margin, margin_percent, loss_making, missing (ingredient ids without a
     *   price), inherited (costed by the dish's recipe x batch_consumption), recipe_target (`variant`, `product` or
     *   null: where its recipe is written), recipe_target_id, version_no, shared_recipe_warning (the dish's variants
     *   sell at different prices but share one recipe with the same batch_consumption)}. Money: 2 decimals; percents:
     *   1 decimal; all null unless status = ok.
     * - `modifiers[]` (those with a recipe): {modifier_id, name, group_id, group_name, price_delta, status, unit_cost,
     *   margin, missing, version_no}. A modifier's cost may be negative (it takes something away).
     * - `summary`: {dishes (rows), with_recipe, no_recipe, price_missing, loss_making, avg_food_cost_percent (plain
     *   mean of the rows with status ok and a price above 0; null when there is none)}.
     * - `missing_ingredients[]`: {id, name} of every ingredient named by `missing`.
     *
     * @return array{rows: list<array<string, mixed>>, modifiers: list<array<string, mixed>>, summary: array<string, mixed>, missing_ingredients: list<array{id: int, name: string}>, generated_at: string}
     */
    public function table(int $storeId): array
    {
        return Cache::remember(
            "costing:menu:{$storeId}:" . CostingRevision::of($storeId),
            self::CACHE_SECONDS,
            function () use ($storeId): array {
                $calculator = new CostCalculator($this->books->current($storeId));
                $rows = $this->rows($storeId, $calculator);
                $modifiers = $this->modifiers($storeId, $calculator);

                return [
                    'rows' => $rows,
                    'modifiers' => $modifiers,
                    'summary' => self::summary($rows),
                    'missing_ingredients' => $this->names($storeId, array_merge(...array_column($rows, 'missing'), ...array_column($modifiers, 'missing'))),
                    'generated_at' => now()->toJSON(),
                ];
            },
        );
    }

    /**
     * "Nima bo'lsa": the table at today's prices beside the table with `$prices` in their place. Nothing is stored.
     *
     * - `prices[]`: {ingredient_id, name, base_unit, price_now, price_if} (4 decimals; price_now null: not priced).
     * - `rows[]`: the identity fields of table() and, for each of status, unit_cost, food_cost_percent, margin and
     *   margin_percent, a `_now` and an `_if` field; `delta` = unit_cost_if - unit_cost_now (null unless both are
     *   known); `affected`: anything differs.
     * - `modifiers[]`: {modifier_id, name, group_id, group_name, price_delta, status_now, status_if, unit_cost_now,
     *   unit_cost_if, delta, affected}.
     * - `summary`: {now, if} (each as table()'s) and `affected` (how many rows change).
     *
     * @param  array<int, array{ingredient_id: int|string, price: int|string}>  $prices
     * @return array{prices: list<array<string, mixed>>, rows: list<array<string, mixed>>, modifiers: list<array<string, mixed>>, summary: array<string, mixed>}
     *
     * @throws ValidationException 422 `prices`, `prices.N.ingredient_id`, `prices.N.price`
     */
    public function whatIf(int $storeId, array $prices): array
    {
        $prices = array_values($prices);
        if ($prices === [] || count($prices) > self::MAX_WHAT_IF) {
            throw ValidationException::withMessages(['prices' => 'Bittadan ' . self::MAX_WHAT_IF . ' tagacha masalliq narxini kiriting.']);
        }
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', array_map(fn (array $row) => (int) $row['ingredient_id'], $prices))->get()->keyBy('id');

        $book = $this->books->current($storeId);
        $changed = [];
        $shown = [];
        foreach ($prices as $i => $row) {
            $ingredient = $ingredients->get((int) $row['ingredient_id']);
            if (!$ingredient instanceof Ingredient) {
                throw ValidationException::withMessages(["prices.{$i}.ingredient_id" => 'Masalliq topilmadi.']);
            }
            if (isset($changed[$ingredient->id])) {
                throw ValidationException::withMessages(["prices.{$i}.ingredient_id" => "{$ingredient->name} ikki marta kiritilgan."]);
            }
            if ($ingredient->isPrepared()) {
                throw ValidationException::withMessages(["prices.{$i}.ingredient_id" => "{$ingredient->name}: yarim tayyor mahsulot narxi uning retseptidan hisoblanadi."]);
            }
            if ($ingredient->base_unit === null) {
                throw ValidationException::withMessages(["prices.{$i}.ingredient_id" => "{$ingredient->name}: avval o'lchov birligini tanlang (kg, l yoki dona)."]);
            }
            $price = IngredientPrices::parse($row['price'], "prices.{$i}.price")->__toString();
            $changed[(int) $ingredient->id] = $price;
            $shown[] = [
                'ingredient_id' => (int) $ingredient->id,
                'name' => (string) $ingredient->name,
                'base_unit' => $ingredient->base_unit->value,
                'price_now' => $book->price((int) $ingredient->id)?->toScale(IngredientPrices::SCALE, RoundingMode::HalfUp)->__toString(),
                'price_if' => $price,
            ];
        }

        $now = new CostCalculator($book);
        $if = new CostCalculator($book->withPrices($changed));

        $rowsNow = $this->rows($storeId, $now);
        $rowsIf = $this->rows($storeId, $if);
        $rows = [];
        $affected = 0;
        foreach ($rowsNow as $i => $row) {
            $other = $rowsIf[$i];
            $merged = array_diff_key($row, array_flip([...self::FIGURES, 'status', 'loss_making', 'missing', 'shared_recipe_warning']));
            foreach (['status', ...self::FIGURES] as $field) {
                $merged["{$field}_now"] = $row[$field];
                $merged["{$field}_if"] = $other[$field];
            }
            $merged['delta'] = self::delta($row['unit_cost'], $other['unit_cost']);
            $merged['affected'] = $row['status'] !== $other['status'] || $row['unit_cost'] !== $other['unit_cost'];
            $affected += $merged['affected'] ? 1 : 0;
            $rows[] = $merged;
        }

        $modifiersIf = $this->modifiers($storeId, $if);
        $modifiers = [];
        foreach ($this->modifiers($storeId, $now) as $i => $row) {
            $other = $modifiersIf[$i];
            $modifiers[] = array_diff_key($row, array_flip(['status', 'unit_cost', 'margin', 'missing'])) + [
                'status_now' => $row['status'],
                'status_if' => $other['status'],
                'unit_cost_now' => $row['unit_cost'],
                'unit_cost_if' => $other['unit_cost'],
                'delta' => self::delta($row['unit_cost'], $other['unit_cost']),
                'affected' => $row['status'] !== $other['status'] || $row['unit_cost'] !== $other['unit_cost'],
            ];
        }

        return [
            'prices' => $shown,
            'rows' => $rows,
            'modifiers' => $modifiers,
            'summary' => ['now' => self::summary($rowsNow), 'if' => self::summary($rowsIf), 'affected' => $affected],
        ];
    }

    /**
     * The dishes on sale, in the menu's order, each with its figures by $calculator's book.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(int $storeId, CostCalculator $calculator): array
    {
        $variants = DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('products.store_id', $storeId)
            ->whereNull('products.deleted_at')->whereNull('product_variants.deleted_at')
            ->where('products.status', 'active')->where('product_variants.is_active', true)
            // A combo or a daily set costs what its parts cost: no recipe, no row
            ->whereNotIn('products.id', DB::table('combos')->where('store_id', $storeId)->select('product_id'))
            ->whereNotIn('products.id', DB::table('daily_sets')->where('store_id', $storeId)->select('product_id'))
            ->orderBy('categories.sort_order')->orderBy('categories.name')
            ->orderBy('products.sort_order')->orderBy('products.name')->orderBy('products.id')
            ->orderBy('product_variants.price')->orderBy('product_variants.id')
            ->get([
                'product_variants.id', 'product_variants.name', 'product_variants.price', 'product_variants.unit', 'product_variants.batch_consumption',
                'products.id as product_id', 'products.name as product_name', 'products.category_id', 'categories.name as category_name',
            ]);

        $book = $calculator->book();
        $rows = [];
        // Per dish: the variants that take the dish's recipe, to warn when they differ in price but not in consumption
        $sharing = [];
        foreach ($variants as $variant) {
            $cost = $calculator->variant((int) $variant->id);
            $figures = CostCalculator::figures($cost, (string) $variant->price);
            $own = $book->recipe(RecipeTarget::VARIANT, (int) $variant->id) !== null;
            $target = match (true) {
                $own => RecipeTarget::VARIANT,
                $cost->hasRecipe() => RecipeTarget::PRODUCT,
                default => null,
            };
            if ($target === RecipeTarget::PRODUCT) {
                $sharing[(int) $variant->product_id][(string) $variant->batch_consumption][(string) $variant->price] = true;
            }

            $rows[] = [
                'product_id' => (int) $variant->product_id,
                'product_name' => (string) $variant->product_name,
                'category_id' => $variant->category_id === null ? null : (int) $variant->category_id,
                'category_name' => $variant->category_name,
                'variant_id' => (int) $variant->id,
                'variant_name' => $variant->name,
                'unit' => (string) $variant->unit,
                'price' => $figures['price'],
                'status' => $figures['status'],
                'unit_cost' => $figures['unit_cost'],
                'food_cost_percent' => $figures['food_cost_percent'],
                'margin' => $figures['margin'],
                'margin_percent' => $figures['margin_percent'],
                'loss_making' => $figures['margin'] !== null && BigDecimal::of($figures['margin'])->isNegative(),
                'missing' => $figures['missing'],
                'inherited' => $figures['inherited'],
                'recipe_target' => $target?->value,
                'recipe_target_id' => match ($target) {
                    RecipeTarget::VARIANT => (int) $variant->id,
                    RecipeTarget::PRODUCT => (int) $variant->product_id,
                    default => null,
                },
                'version_no' => $cost->versionNo,
                'shared_recipe_warning' => false,
                '_consumption' => (string) $variant->batch_consumption,
            ];
        }

        foreach ($rows as $i => $row) {
            $rows[$i]['shared_recipe_warning'] = $row['recipe_target'] === RecipeTarget::PRODUCT->value
                && count($sharing[$row['product_id']][$row['_consumption']] ?? []) > 1;
            unset($rows[$i]['_consumption']);
        }

        return $rows;
    }

    /**
     * The modifiers that have a recipe now, each with what one take costs.
     *
     * @return list<array<string, mixed>>
     */
    private function modifiers(int $storeId, CostCalculator $calculator): array
    {
        $ids = [];
        foreach ($calculator->book()->recipes() as $recipe) {
            if ($recipe->target === RecipeTarget::MODIFIER) {
                $ids[] = $recipe->targetId;
            }
        }
        if ($ids === []) {
            return [];
        }

        $modifiers = DB::table('modifiers')
            ->join('modifier_groups', 'modifier_groups.id', '=', 'modifiers.modifier_group_id')
            ->where('modifier_groups.store_id', $storeId)
            ->whereNull('modifiers.deleted_at')->whereNull('modifier_groups.deleted_at')
            ->whereIn('modifiers.id', $ids)
            ->orderBy('modifier_groups.sort_order')->orderBy('modifier_groups.name')->orderBy('modifiers.sort_order')->orderBy('modifiers.id')
            ->get(['modifiers.id', 'modifiers.name', 'modifiers.price_delta', 'modifier_groups.id as group_id', 'modifier_groups.name as group_name']);

        $rows = [];
        foreach ($modifiers as $modifier) {
            $cost = $calculator->modifier((int) $modifier->id);
            $price = BigDecimal::of((string) $modifier->price_delta)->toScale(2, RoundingMode::HalfUp);
            // Not clamped at 0: "piyozsiz" makes the dish cheaper to cook
            $unit = $cost->isComplete() ? $cost->total() : null;

            $rows[] = [
                'modifier_id' => (int) $modifier->id,
                'name' => (string) $modifier->name,
                'group_id' => (int) $modifier->group_id,
                'group_name' => (string) $modifier->group_name,
                'price_delta' => $price->__toString(),
                'status' => $cost->status->value,
                'unit_cost' => $unit,
                'margin' => $unit === null ? null : $price->minus($unit)->__toString(),
                'missing' => $cost->missing,
                'version_no' => $cost->versionNo,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{dishes: int, with_recipe: int, no_recipe: int, price_missing: int, loss_making: int, avg_food_cost_percent: string|null}
     */
    private static function summary(array $rows): array
    {
        $summary = ['dishes' => count($rows), 'with_recipe' => 0, 'no_recipe' => 0, 'price_missing' => 0, 'loss_making' => 0, 'avg_food_cost_percent' => null];
        $sum = BigDecimal::zero();
        $counted = 0;
        foreach ($rows as $row) {
            if ($row['status'] === CostStatus::NO_RECIPE->value) {
                $summary['no_recipe']++;

                continue;
            }
            $summary['with_recipe']++;
            if ($row['status'] === CostStatus::PRICE_MISSING->value) {
                $summary['price_missing']++;
            }
            if ($row['loss_making']) {
                $summary['loss_making']++;
            }
            if ($row['food_cost_percent'] !== null) {
                $sum = $sum->plus($row['food_cost_percent']);
                $counted++;
            }
        }
        if ($counted > 0) {
            $summary['avg_food_cost_percent'] = $sum->dividedBy($counted, 1, RoundingMode::HalfUp)->__toString();
        }

        return $summary;
    }

    private static function delta(?string $now, ?string $if): ?string
    {
        return $now === null || $if === null ? null : BigDecimal::of($if)->minus($now)->__toString();
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<array{id: int, name: string}>
     */
    private function names(int $storeId, array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        return DB::table('ingredients')->where('store_id', $storeId)->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row) => ['id' => (int) $row->id, 'name' => (string) $row->name])->all();
    }
}
