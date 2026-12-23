<?php

namespace App\Domain\Pos\Stock;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostResult;
use App\Domain\Pos\Costing\RecipeData;
use App\Domain\Pos\Costing\RecipeLineData;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * A2 (ombor daftari, design 2): what a sold line, or a qozon, takes out of the store room, in RAW ingredients and
 * their base units. Pure: no database, no clock, no float. It reads the very CostBook the cost calculator reads and
 * follows the very rules of App\Domain\Pos\Costing\CostCalculator, so that (quantity taken x price) summed over the
 * ingredients is what the calculator says the line cost:
 *
 *   a recipe line takes  quantity / (1 - loss % / 100), converted to the ingredient's base unit, / the recipe's yield
 *
 * - A variant uses its own recipe; without one, its dish's recipe x the variant's batch_consumption.
 * - A weighed line: the recipe is per `yield` kg sold; x the line's weight.
 * - A prepared ingredient is not kept in stock: its own recipe is followed ONE level and its raw ingredients leave
 *   (its recipe / its yield x the gross quantity). A prepared ingredient inside that recipe is not followed.
 * - A line that took from a qozon (order_items.batch_id), or whose dish is batch_tracked, takes NOTHING for the dish:
 *   the ingredients left when the qozon was filled (batch()). Its modifiers still do.
 * - Modifiers: the modifier's recipe x taken, x the line's quantity for a piece line, once for a weighed one. Their
 *   lines may be negative ("piyozsiz") and then subtract.
 * - Where a price would be missing for the calculator, NOTHING is missing here: a quantity needs no price. What cannot
 *   be told gives no movement for that part: a dish without a recipe, an ingredient without a base unit or typed in
 *   a unit of another family, a prepared ingredient without a recipe.
 *
 * Every method answers EXACT fractions per raw ingredient id. quantities() sums any number of such maps (a combo's
 * parts, a dish and its modifiers) and rounds ONCE to 6 decimals, half-up; an ingredient whose sum is below zero
 * counts as 0 and is left out, as is one that rounds to 0.
 */
final class Consumption
{
    public function __construct(private readonly CostBook $book) {}

    public function book(): CostBook
    {
        return $this->book;
    }

    /**
     * One unit of a sold variant: its own recipe, else its dish's recipe x batch_consumption. Null: no recipe.
     *
     * @return array<int, BigRational>|null
     */
    public function variant(int $variantId): ?array
    {
        $own = $this->book->recipe(RecipeTarget::VARIANT, $variantId);
        if ($own !== null) {
            return $this->perUnit($own, 0);
        }

        $variant = $this->book->variant($variantId);
        $ofDish = $variant === null ? null : $this->book->recipe(RecipeTarget::PRODUCT, $variant['product_id']);
        if ($variant === null || $ofDish === null) {
            return null;
        }

        return self::times($this->perUnit($ofDish, 0), $variant['batch_consumption']);
    }

    /**
     * One take of a modifier (may hold negative quantities). Null: nobody wrote a recipe for it.
     *
     * @return array<int, BigRational>|null
     */
    public function modifier(int $modifierId): ?array
    {
        $recipe = $this->book->recipe(RecipeTarget::MODIFIER, $modifierId);

        return $recipe === null ? null : $this->perUnit($recipe, 0);
    }

    /**
     * What a sold line took.
     *
     * `$modifiers` and `$unit` exactly as CostCalculator::soldLine() takes them (order_items.modifiers, order_items.unit).
     * `$fromBatch`: the line took from a qozon (order_items.batch_id is set). A dish that is batch_tracked in the
     * book counts as from a batch whatever the line says (an oversold or closed-qozon portion too).
     *
     * @param  list<array{id: int|string, quantity?: int|string|float|null}>  $modifiers
     * @return array<int, BigRational>
     */
    public function soldLine(int $variantId, BigNumber|int|string $quantity, array $modifiers = [], ?MenuUnit $unit = null, bool $fromBatch = false): array
    {
        $quantity = CostResult::number($quantity);
        $variant = $this->book->variant($variantId);
        $unit ??= $variant['unit'] ?? MenuUnit::PIECE;
        $times = $unit->isMeasured() ? BigDecimal::one() : $quantity;

        $taken = [];
        if (!$fromBatch && !($variant['batch_tracked'] ?? false)) {
            $taken = self::times($this->variant($variantId) ?? [], $quantity);
        }
        foreach ($modifiers as $modifier) {
            $extra = $this->modifier((int) $modifier['id']);
            if ($extra !== null) {
                $taken = self::add($taken, self::times($extra, self::quantityOf($modifier['quantity'] ?? 1)->multipliedBy($times)));
            }
        }

        return $taken;
    }

    /**
     * A line made of parts with no recipe of its own (a daily set: order_items.set_parts): the parts' variants x
     * their quantity x the line's quantity. A part whose dish is batch_tracked gives nothing.
     *
     * @param  list<array{variant_id: int|string, quantity?: int|string|float|null}>  $parts
     * @return array<int, BigRational>
     */
    public function soldParts(array $parts, BigNumber|int|string $quantity = 1): array
    {
        $quantity = CostResult::number($quantity);
        $taken = [];
        foreach ($parts as $part) {
            $variantId = (int) $part['variant_id'];
            if ($this->book->variant($variantId)['batch_tracked'] ?? false) {
                continue;
            }
            $taken = self::add($taken, self::times($this->variant($variantId) ?? [], self::quantityOf($part['quantity'] ?? 1)->multipliedBy($quantity)));
        }

        return $taken;
    }

    /**
     * A qozon: `$produced` units of output (menu_batches.quantity_produced, or the part of it not posted yet) x the
     * unit recipe — the variant's own recipe for a variant batch, else the dish's recipe / its yield (x the variant's
     * batch_consumption for a variant batch).
     *
     * @return array<int, BigRational>
     */
    public function batch(int $productId, ?int $variantId, BigNumber|int|string $produced): array
    {
        $unit = null;
        if ($variantId !== null) {
            $unit = $this->variant($variantId);
            // A variant the book does not know (deleted for good): its dish's recipe as it is
            if ($unit === null && $this->book->variant($variantId) === null) {
                $variantId = null;
            }
        }
        if ($variantId === null) {
            $ofDish = $this->book->recipe(RecipeTarget::PRODUCT, $productId);
            $unit = $ofDish === null ? null : $this->perUnit($ofDish, 0);
        }

        return self::times($unit ?? [], CostResult::number($produced));
    }

    /**
     * The sum of exact maps as ledger quantities: per raw ingredient, base unit, 6 decimals, rounded once half-up.
     * An ingredient whose sum is zero or below (after rounding) is left out: it moves nothing.
     *
     * @param  array<int, BigRational>  ...$taken
     * @return array<int, numeric-string>
     */
    public static function quantities(array ...$taken): array
    {
        $sum = [];
        foreach ($taken as $map) {
            $sum = self::add($sum, $map);
        }

        $quantities = [];
        foreach ($sum as $ingredientId => $quantity) {
            $rounded = $quantity->toScale(AverageCost::QUANTITY_SCALE, RoundingMode::HalfUp);
            if ($rounded->isPositive()) {
                /** @var numeric-string $text */
                $text = $rounded->__toString();
                $quantities[$ingredientId] = $text;
            }
        }
        ksort($quantities);

        return $quantities;
    }

    /**
     * What ONE unit of the recipe's yield takes.
     *
     * @param  int  $depth  0: a dish, variant or modifier recipe; 1: inside a prepared ingredient's recipe
     * @return array<int, BigRational>
     */
    private function perUnit(RecipeData $recipe, int $depth): array
    {
        // Cannot happen with the table's CHECK; a broken version takes nothing rather than dividing by zero
        if (!$recipe->yield->isPositive()) {
            return [];
        }

        $taken = [];
        foreach ($recipe->lines as $line) {
            $taken = self::add($taken, $this->line($line, $depth));
        }

        return self::times($taken, BigRational::of(1)->dividedBy($recipe->yield));
    }

    /**
     * @return array<int, BigRational>
     */
    private function line(RecipeLineData $line, int $depth): array
    {
        $hundred = BigDecimal::of(100);
        if (!$line->lossPercent->isLessThan($hundred) || $line->lossPercent->isNegative()) {
            return [];
        }
        $ingredient = $this->book->ingredient($line->ingredientId);
        if ($ingredient === null || $ingredient['base_unit'] === null || !$line->unit->fits($ingredient['base_unit'])) {
            return [];
        }
        // Gross, in the ingredient's base unit
        $gross = $line->quantity->toBigRational()->multipliedBy(100)->dividedBy($hundred->minus($line->lossPercent))->multipliedBy($line->unit->toBase());

        if ($ingredient['kind'] === IngredientKind::RAW) {
            return [$line->ingredientId => $gross];
        }

        // A prepared ingredient: its raw ingredients leave, one level only
        $own = $depth > 0 ? null : $this->book->recipe(RecipeTarget::INGREDIENT, $line->ingredientId);

        return $own === null ? [] : self::times($this->perUnit($own, 1), $gross);
    }

    /**
     * @param  array<int, BigRational>  $a
     * @param  array<int, BigRational>  $b
     * @return array<int, BigRational>
     */
    private static function add(array $a, array $b): array
    {
        foreach ($b as $ingredientId => $quantity) {
            $a[$ingredientId] = isset($a[$ingredientId]) ? $a[$ingredientId]->plus($quantity) : $quantity;
        }

        return $a;
    }

    /**
     * @param  array<int, BigRational>  $taken
     * @return array<int, BigRational>
     */
    private static function times(array $taken, BigNumber $factor): array
    {
        return array_map(fn (BigRational $quantity) => $quantity->multipliedBy($factor), $taken);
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
