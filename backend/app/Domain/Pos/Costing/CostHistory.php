<?php

namespace App\Domain\Pos\Costing;

use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;

/**
 * A1: a store's recipes and prices over a WINDOW of time, in memory, so that many sold lines with different instants
 * are costed without a query each: at($instant) gives the CostBook in force at that instant (the recipe version with
 * valid_from <= t < valid_to, the latest price row with effective_from <= t). Loaded by CostBooks::history(); an
 * instant outside the window it was loaded for is refused.
 *
 * A2 (ombor daftari): at($instant, $branchId) prices a raw ingredient at the later of (a) the branch's last moving
 * average posted up to the instant (stock_movements.avg_cost_after, posted_at <= t) and (b) the journal row in force
 * (effective_from <= t); when both are of the same second the average wins. Deterministic for the instant: a late
 * sweep reads the rows an on-time sweep read. Without a branch the book holds journal prices only, as in A1.
 */
final class CostHistory
{
    /** @var array<string, CostBook> by unix time and branch */
    private array $books = [];

    /**
     * @param  array<int, array{kind: IngredientKind, base_unit: MenuUnit|null}>  $ingredients
     * @param  array<int, list<array{at: int, price: BigDecimal}>>  $prices  by ingredient id, oldest first
     * @param  list<array{from: int, to: int|null, recipe: RecipeData}>  $recipes
     * @param  array<int, array{product_id: int, batch_consumption: BigDecimal, unit: MenuUnit, batch_tracked?: bool}>  $variants
     * @param  array<int, array<int, list<array{at: int, price: BigDecimal}>>>  $averages  by branch id, then ingredient id, oldest first
     */
    public function __construct(
        public readonly int $storeId,
        public readonly int $from,
        public readonly int $to,
        private readonly array $ingredients,
        private readonly array $prices,
        private readonly array $recipes,
        private readonly array $variants,
        private readonly array $averages = [],
    ) {}

    public function covers(CarbonInterface $instant): bool
    {
        return $instant->getTimestamp() >= $this->from && $instant->getTimestamp() <= $this->to;
    }

    /** Whether the store had any recipe version in force somewhere in the window. */
    public function hasRecipes(): bool
    {
        return $this->recipes !== [];
    }

    /**
     * @param  int|null  $branchId  the branch whose moving averages price the book; null: journal prices only
     */
    public function at(CarbonInterface $instant, ?int $branchId = null): CostBook
    {
        $t = $instant->getTimestamp();
        if ($t < $this->from || $t > $this->to) {
            throw new \OutOfRangeException('The cost history was loaded for another window of time.');
        }
        // A branch that never received stock reads the very book of "no branch"
        if ($branchId !== null && !isset($this->averages[$branchId])) {
            $branchId = null;
        }
        $key = $t . ':' . ($branchId ?? '');
        if (isset($this->books[$key])) {
            return $this->books[$key];
        }

        $prices = [];
        $since = [];
        foreach ($this->prices as $ingredientId => $rows) {
            // Oldest first: the last row not later than $t wins (same second: the later id, which comes later)
            foreach ($rows as $row) {
                if ($row['at'] > $t) {
                    break;
                }
                $prices[$ingredientId] = $row['price'];
                $since[$ingredientId] = $row['at'];
            }
        }

        $averaged = [];
        foreach ($branchId === null ? [] : $this->averages[$branchId] as $ingredientId => $rows) {
            $last = null;
            foreach ($rows as $row) {
                if ($row['at'] > $t) {
                    break;
                }
                $last = $row;
            }
            // The later of the two rows; a tie goes to the average (a receipt writes both in one second)
            if ($last !== null && $last['at'] >= ($since[$ingredientId] ?? PHP_INT_MIN)) {
                $prices[$ingredientId] = $last['price'];
                $averaged[$ingredientId] = true;
            }
        }

        $recipes = [];
        foreach ($this->recipes as $version) {
            if ($version['from'] <= $t && ($version['to'] === null || $version['to'] > $t)) {
                $recipes[RecipeData::key($version['recipe']->target, $version['recipe']->targetId)] = $version['recipe'];
            }
        }

        // A few books are kept (lines of one order share an instant); the memo never grows without bound
        if (count($this->books) >= 256) {
            $this->books = [];
        }

        return $this->books[$key] = new CostBook($this->ingredients, $prices, $recipes, $this->variants, $averaged);
    }
}
