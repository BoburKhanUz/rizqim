<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostingIngredients;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Recipes;
use App\Enums\RecipeTarget;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\Store;
use Tests\Feature\MenuFixtures;
use Tests\Feature\OrderLifecycleFixtures;

/**
 * A1: the lifecycle store (a dish "Cheeseburger" with one variant) plus helpers for ingredients, prices and recipes.
 */
trait CostingFixtures
{
    use OrderLifecycleFixtures;
    use MenuFixtures;

    protected function recipes(): Recipes
    {
        return app(Recipes::class);
    }

    protected function prices(): IngredientPrices
    {
        return app(IngredientPrices::class);
    }

    protected function costingIngredients(): CostingIngredients
    {
        return app(CostingIngredients::class);
    }

    protected function books(): CostBooks
    {
        return app(CostBooks::class);
    }

    /**
     * An ingredient of the store ($store: another store's), with a price when given.
     */
    protected function ingredient(string $name, ?string $unit = 'kg', ?string $price = null, string $kind = 'raw', ?Store $store = null): Ingredient
    {
        $ingredient = Ingredient::create(['store_id' => ($store ?? $this->store)->id, 'name' => $name, 'base_unit' => $unit, 'kind' => $kind]);
        if ($price !== null) {
            $this->prices()->set($ingredient, $price);
        }

        return $ingredient;
    }

    /**
     * Saves a recipe: lines as [ingredient, quantity, unit, loss %].
     *
     * @param  list<array{0: Ingredient, 1: int|float|string, 2: string, 3?: int|float|string}>  $lines
     */
    protected function saveRecipe(RecipeTarget $target, int $id, array $lines, int $expected = 0, int|float|string $yield = 1, ?string $note = null): Recipe
    {
        return $this->recipes()->save($this->store->id, $target, $id, [
            'yield_quantity' => $yield,
            'note' => $note,
            'lines' => array_map(fn (array $line) => ['ingredient_id' => $line[0]->id, 'quantity' => $line[1], 'unit' => $line[2], 'loss_percent' => $line[3] ?? null], $lines),
        ], $expected, $this->owner);
    }

    /**
     * @return list<string>
     */
    protected function auditActions(string $prefix): array
    {
        return AuditLog::where('store_id', $this->store->id)->where('action', 'like', $prefix . '%')->orderBy('id')->pluck('action')->all();
    }

    protected function assertInvalid(string $field, callable $call, ?string $containing = null): void
    {
        try {
            $call();
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), 'errors: ' . json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            if ($containing !== null) {
                $this->assertStringContainsString($containing, $e->errors()[$field][0]);
            }

            return;
        }
        $this->fail("Expected a validation error on {$field}.");
    }

    protected function assertRefused(string $reason, int $status, callable $call): \App\Domain\Pos\Billing\PosActionException
    {
        try {
            $call();
        } catch (\App\Domain\Pos\Billing\PosActionException $e) {
            $this->assertSame([$reason, $status], [$e->reason, $e->status]);

            return $e;
        }
        $this->fail("Expected the refusal {$reason}.");
    }
}
