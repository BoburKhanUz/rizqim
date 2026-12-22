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
 */
final class CostHistory
{
    /** @var array<int, CostBook> by unix time */
    private array $books = [];

    /**
     * @param  array<int, array{kind: IngredientKind, base_unit: MenuUnit|null}>  $ingredients
     * @param  array<int, list<array{at: int, price: BigDecimal}>>  $prices  by ingredient id, oldest first
     * @param  list<array{from: int, to: int|null, recipe: RecipeData}>  $recipes
     * @param  array<int, array{product_id: int, batch_consumption: BigDecimal, unit: MenuUnit}>  $variants
     */
    public function __construct(
        public readonly int $storeId,
        public readonly int $from,
        public readonly int $to,
        private readonly array $ingredients,
        private readonly array $prices,
        private readonly array $recipes,
        private readonly array $variants,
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

    public function at(CarbonInterface $instant): CostBook
    {
        $t = $instant->getTimestamp();
        if ($t < $this->from || $t > $this->to) {
            throw new \OutOfRangeException('The cost history was loaded for another window of time.');
        }
        if (isset($this->books[$t])) {
            return $this->books[$t];
        }

        $prices = [];
        foreach ($this->prices as $ingredientId => $rows) {
            // Oldest first: the last row not later than $t wins (same second: the later id, which comes later)
            foreach ($rows as $row) {
                if ($row['at'] > $t) {
                    break;
                }
                $prices[$ingredientId] = $row['price'];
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

        return $this->books[$t] = new CostBook($this->ingredients, $prices, $recipes, $this->variants);
    }
}
