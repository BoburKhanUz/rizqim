<?php

namespace App\Domain\Pos\Costing;

use App\Enums\CostStatus;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * A1 (tannarx kartasi): THE cost calculator. Pure: no database, no clock, no float. It reads one CostBook (a store's
 * recipes and prices in force at one instant) and answers what a unit of a dish, a variant, a modifier or a prepared
 * ingredient costs.
 *
 *   gross quantity of a line = quantity / (1 - loss_percent / 100), converted to the ingredient's base unit
 *                              (g and kg to kg, ml and l to l, piece to piece: never across families)
 *   line cost                = gross quantity x price per base unit
 *   unit cost of a recipe    = sum of its line costs / yield
 *
 * - A raw ingredient's price is the journal price of the book; a prepared ingredient's price is the unit cost of its
 *   own recipe, whose lines may be raw only: exactly ONE nesting level. A prepared ingredient inside a prepared
 *   ingredient's recipe is not followed (it counts as missing), so a cycle cannot loop however the data looks.
 * - A variant uses its own recipe; without one, its dish's recipe x the variant's batch_consumption (default 1).
 * - A weighed dish: the recipe is for `yield` kg sold, the line's quantity is in kg: cost = unit cost x quantity.
 * - A qozon: the dish's recipe is what goes into one qozon, yield = what it gives (50 portions, 18 kg).
 * - A modifier's recipe is per one take; its lines may be negative. In a sold line the modifiers follow the price rule
 *   of docs/MENU.md 3: x quantity for a piece dish, once per line for a weighed one.
 * - A sold line never costs less than 0.
 *
 * Arithmetic is exact (fractions) until a figure leaves: unit cost with 4 decimals, money with 2, rounded once,
 * half-up. A line whose ingredient has no price makes the result incomplete (status PRICE_MISSING, `missing`), never
 * an exception: the sweeper and the menu table go on.
 */
final class CostCalculator
{
    public function __construct(private readonly CostBook $book) {}

    public function book(): CostBook
    {
        return $this->book;
    }

    /**
     * The unit cost of any target by its own recipe (no fallback to the dish for a variant: variant() does that).
     */
    public function target(RecipeTarget $target, int $targetId): CostResult
    {
        $recipe = $this->book->recipe($target, $targetId);

        return $recipe === null ? CostResult::noRecipe() : $this->recipe($recipe);
    }

    /**
     * The unit cost of a recipe version (also one that is not in the book: the editor's unsaved form, an old version).
     */
    public function recipe(RecipeData $recipe): CostResult
    {
        return $this->cost($recipe, $recipe->target === RecipeTarget::INGREDIENT ? 1 : 0);
    }

    /**
     * One unit of a sold variant: its own recipe, else its dish's recipe x batch_consumption.
     */
    public function variant(int $variantId): CostResult
    {
        $own = $this->book->recipe(RecipeTarget::VARIANT, $variantId);
        if ($own !== null) {
            return $this->recipe($own);
        }

        $variant = $this->book->variant($variantId);
        $ofDish = $variant === null ? null : $this->book->recipe(RecipeTarget::PRODUCT, $variant['product_id']);
        if ($variant === null || $ofDish === null) {
            return CostResult::noRecipe();
        }

        return $this->recipe($ofDish)->scaled($variant['batch_consumption'], true);
    }

    /** One take of a modifier; NO_RECIPE for the (many) modifiers nobody wrote a recipe for. */
    public function modifier(int $modifierId): CostResult
    {
        return $this->target(RecipeTarget::MODIFIER, $modifierId);
    }

    /**
     * What one BASE unit (kg, l, piece) of an ingredient costs: the journal price of a raw one, the recipe's unit cost
     * of a prepared one. NO_RECIPE: a prepared ingredient without a recipe; PRICE_MISSING: a raw one without a price.
     */
    public function ingredient(int $ingredientId): CostResult
    {
        $ingredient = $this->book->ingredient($ingredientId);
        if ($ingredient === null) {
            return new CostResult(CostStatus::PRICE_MISSING, BigRational::of(0), [$ingredientId]);
        }
        if ($ingredient['kind'] === IngredientKind::PREPARED) {
            return $this->target(RecipeTarget::INGREDIENT, $ingredientId);
        }

        $price = $this->book->price($ingredientId);

        return $price === null
            ? new CostResult(CostStatus::PRICE_MISSING, BigRational::of(0), [$ingredientId])
            : new CostResult(CostStatus::OK, $price->toBigRational());
    }

    /**
     * Each line of a recipe version with its gross quantity, the ingredient's price and the line's cost.
     *
     * @return list<LineCost>
     */
    public function lines(RecipeData $recipe): array
    {
        $depth = $recipe->target === RecipeTarget::INGREDIENT ? 1 : 0;

        return array_map(fn (RecipeLineData $line) => $this->line($line, $depth)[0], $recipe->lines);
    }

    /**
     * What a sold line cost.
     *
     * `$modifiers`: the line's modifiers as sold (order_items.modifiers: [{id, quantity}], quantity default 1).
     * `$unit`: the unit the line was sold in (order_items.unit); null: the variant's unit in the book. A piece line
     * takes its modifiers once per piece, a weighed one once per line (docs/MENU.md 3).
     *
     * @param  list<array{id: int|string, quantity?: int|string|float|null}>  $modifiers
     */
    public function soldLine(int $variantId, BigNumber|int|string $quantity, array $modifiers = [], ?MenuUnit $unit = null): SoldLineCost
    {
        $quantity = CostResult::number($quantity);
        $dish = $this->variant($variantId);
        $unit ??= $this->book->variant($variantId)['unit'] ?? MenuUnit::PIECE;
        $times = $unit->isMeasured() ? BigDecimal::one() : $quantity;

        $missing = $dish->missing;
        $complete = $dish->isComplete();
        $extras = BigRational::of(0);
        foreach ($modifiers as $modifier) {
            $cost = $this->modifier((int) $modifier['id']);
            if (!$cost->hasRecipe()) {
                continue;
            }
            $taken = self::quantityOf($modifier['quantity'] ?? 1);
            $extras = $extras->plus($cost->exact()->multipliedBy($taken)->multipliedBy($times));
            $missing = array_merge($missing, $cost->missing);
            $complete = $complete && $cost->isComplete();
        }
        $modifiersCost = $extras->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString();

        if (!$dish->hasRecipe()) {
            return new SoldLineCost(CostStatus::NO_RECIPE, null, $modifiersCost, null, null, array_values(array_unique($missing)));
        }

        $total = $dish->exact()->multipliedBy($quantity)->plus($extras);
        if ($total->isNegative()) {
            $total = BigRational::of(0);
        }

        return new SoldLineCost(
            $complete ? CostStatus::OK : CostStatus::PRICE_MISSING,
            $dish->unitCost(),
            $modifiersCost,
            $total->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString(),
            $dish->recipeId,
            array_values(array_unique($missing)),
        );
    }

    /**
     * A line made of parts with no recipe of its own (a daily set: order_items.set_parts): the sum of the parts'
     * variants x their quantity, x the line's quantity. NO_RECIPE when no part has a recipe; PRICE_MISSING when some
     * part has none or lacks a price (the total is then the part that could be costed).
     *
     * @param  list<array{variant_id: int|string, quantity?: int|string|float|null}>  $parts
     */
    public function soldParts(array $parts, BigNumber|int|string $quantity = 1): SoldLineCost
    {
        $sum = BigRational::of(0);
        $missing = [];
        $costed = 0;
        $complete = true;
        foreach ($parts as $part) {
            $cost = $this->variant((int) $part['variant_id']);
            if (!$cost->hasRecipe()) {
                $complete = false;

                continue;
            }
            $costed++;
            $sum = $sum->plus($cost->exact()->multipliedBy(self::quantityOf($part['quantity'] ?? 1)));
            $missing = array_merge($missing, $cost->missing);
            $complete = $complete && $cost->isComplete();
        }
        if ($costed === 0) {
            return new SoldLineCost(CostStatus::NO_RECIPE, null, '0.00', null, null);
        }

        if ($sum->isNegative()) {
            $sum = BigRational::of(0);
        }

        return new SoldLineCost(
            $complete ? CostStatus::OK : CostStatus::PRICE_MISSING,
            $sum->toScale(CostResult::UNIT_SCALE, RoundingMode::HalfUp)->__toString(),
            '0.00',
            $sum->multipliedBy(CostResult::number($quantity))->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString(),
            null,
            array_values(array_unique($missing)),
        );
    }

    /**
     * The menu table's figures of one sold unit at a price: cost, food cost % (cost / price x 100, 1 decimal), margin
     * (price - cost) and margin % (1 decimal). Figures only for a complete cost; otherwise nulls with the status.
     * The cost is the money figure (2 decimals, never below 0), and the percents are computed from it.
     *
     * @return array{status: string, unit_cost: string|null, price: string, food_cost_percent: string|null, margin: string|null, margin_percent: string|null, missing: list<int>, inherited: bool}
     */
    public static function figures(CostResult $cost, BigNumber|int|string $price): array
    {
        $price = CostResult::number($price)->toBigDecimal()->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp);
        $figures = [
            'status' => $cost->status->value,
            'unit_cost' => null,
            'price' => $price->__toString(),
            'food_cost_percent' => null,
            'margin' => null,
            'margin_percent' => null,
            'missing' => $cost->missing,
            'inherited' => $cost->inherited,
        ];
        if (!$cost->isComplete()) {
            return $figures;
        }

        $unit = $cost->exact()->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp);
        if ($unit->isNegative()) {
            $unit = BigDecimal::zero()->toScale(CostResult::MONEY_SCALE);
        }
        $margin = $price->minus($unit);
        $figures['unit_cost'] = $unit->__toString();
        $figures['margin'] = $margin->__toString();
        if ($price->isPositive()) {
            $figures['food_cost_percent'] = $unit->multipliedBy(100)->dividedBy($price, 1, RoundingMode::HalfUp)->__toString();
            $figures['margin_percent'] = $margin->multipliedBy(100)->dividedBy($price, 1, RoundingMode::HalfUp)->__toString();
        }

        return $figures;
    }

    /**
     * @param  int  $depth  0: a dish, variant or modifier recipe; 1: inside a prepared ingredient's recipe
     */
    private function cost(RecipeData $recipe, int $depth): CostResult
    {
        $sum = BigRational::of(0);
        $missing = [];
        foreach ($recipe->lines as $line) {
            [$cost, $lacking] = $this->line($line, $depth);
            if ($cost->exact() !== null) {
                $sum = $sum->plus($cost->exact());
            }
            $missing = array_merge($missing, $lacking);
        }

        if (!$recipe->yield->isPositive()) {
            // Cannot happen with the table's CHECK; a broken version is incomplete, not a division by zero
            return new CostResult(CostStatus::PRICE_MISSING, BigRational::of(0), array_values(array_unique($missing)), $recipe->id, $recipe->versionNo);
        }

        return new CostResult(
            $missing === [] ? CostStatus::OK : CostStatus::PRICE_MISSING,
            $sum->dividedBy($recipe->yield),
            array_values(array_unique($missing)),
            $recipe->id,
            $recipe->versionNo,
        );
    }

    /**
     * @return array{0: LineCost, 1: list<int>} the line's cost and the ingredients it lacks a price for
     */
    private function line(RecipeLineData $line, int $depth): array
    {
        $gross = null;
        $hundred = BigDecimal::of(100);
        if ($line->lossPercent->isLessThan($hundred) && !$line->lossPercent->isNegative()) {
            $gross = $line->quantity->toBigRational()->multipliedBy(100)->dividedBy($hundred->minus($line->lossPercent));
        }

        [$price, $lacking] = $this->price($line, $depth);
        $cost = $gross === null || $price === null ? null : $gross->multipliedBy($line->unit->toBase())->multipliedBy($price);
        if ($cost === null && $lacking === []) {
            $lacking = [$line->ingredientId];
        }

        return [
            new LineCost($line->ingredientId, $line->quantity->__toString(), $line->unit, $line->lossPercent->__toString(), $gross, $price, $cost),
            $lacking,
        ];
    }

    /**
     * The price of the line's ingredient per base unit, and which ingredients lack a price when it has none.
     *
     * @return array{0: BigRational|null, 1: list<int>}
     */
    private function price(RecipeLineData $line, int $depth): array
    {
        $ingredient = $this->book->ingredient($line->ingredientId);
        // Unknown, not priced in a unit yet, or typed in a unit of another family (the service refuses both)
        if ($ingredient === null || $ingredient['base_unit'] === null || !$line->unit->fits($ingredient['base_unit'])) {
            return [null, [$line->ingredientId]];
        }

        if ($ingredient['kind'] === IngredientKind::RAW) {
            $price = $this->book->price($line->ingredientId);

            return $price === null ? [null, [$line->ingredientId]] : [$price->toBigRational(), []];
        }

        // A prepared ingredient: one level only. Inside a prepared ingredient's own recipe it is not followed
        $own = $depth > 0 ? null : $this->book->recipe(RecipeTarget::INGREDIENT, $line->ingredientId);
        if ($own === null) {
            return [null, [$line->ingredientId]];
        }
        $made = $this->cost($own, 1);

        // An incomplete semi-finished product: its known part is used, and what it lacks is reported
        return [$made->exact(), $made->missing];
    }

    private static function quantityOf(int|string|float|null $value): BigDecimal
    {
        if ($value === null || $value === '') {
            return BigDecimal::one();
        }

        // order_items.modifiers / set_parts are JSON: a quantity may have been decoded to a float (1.5)
        return BigDecimal::of(is_float($value) ? rtrim(rtrim(sprintf('%.3F', $value), '0'), '.') : (string) $value);
    }
}
