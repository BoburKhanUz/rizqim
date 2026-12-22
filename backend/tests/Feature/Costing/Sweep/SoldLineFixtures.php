<?php

namespace Tests\Feature\Costing\Sweep;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Recipes;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\PosShift;
use App\Models\Recipe;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Tests\Feature\MenuFixtures;
use Tests\Feature\PosOwnerReports\OwnerReportFixtures;

/**
 * A1 (F3): the POS billing store with ingredients, prices and recipes written at chosen moments, and paid bills whose
 * lines were sold at chosen moments (UTC), for the sweeper, the profit report and the workbook's cost columns.
 */
trait SoldLineFixtures
{
    use MenuFixtures;
    use OwnerReportFixtures;

    protected Ingredient $meat;

    protected Ingredient $bun;

    /**
     * 2026-12-10 06:00 UTC: go'sht 100 000 so'm/kg, bulochka 2 000 so'm/dona, and the Cheeseburger variant's recipe
     * (150 g + 1 bun = 17 000 so'm). The clock is left at 2026-12-14 12:00 UTC.
     */
    protected function setUpCostedMenu(): void
    {
        $this->setUpPosBilling();
        $this->at('2026-12-10 06:00:00');
        $this->meat = $this->ingredient("Go'sht", 'kg', '100000');
        $this->bun = $this->ingredient('Bulochka', 'piece', '2000');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 150, 'g'], [$this->bun, 1, 'piece']]);
        $this->at('2026-12-14 12:00:00');
    }

    protected function at(string $utc): void
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));
    }

    protected function ingredient(string $name, ?string $unit = 'kg', ?string $price = null, string $kind = 'raw', ?Store $store = null): Ingredient
    {
        $ingredient = Ingredient::create(['store_id' => ($store ?? $this->store)->id, 'name' => $name, 'base_unit' => $unit, 'kind' => $kind]);
        if ($price !== null) {
            app(IngredientPrices::class)->set($ingredient, $price);
        }

        return $ingredient;
    }

    /**
     * Saves a recipe now (a new version when the target has one): lines as [ingredient, quantity, unit, loss %].
     *
     * @param  list<array{0: Ingredient, 1: int|float|string, 2: string, 3?: int|float|string}>  $lines
     */
    protected function recipe(RecipeTarget $target, int $id, array $lines, int|float|string $yield = 1, ?Store $store = null): Recipe
    {
        $storeId = (int) ($store ?? $this->store)->id;
        $current = app(Recipes::class)->current($storeId, $target, $id);

        return app(Recipes::class)->save($storeId, $target, $id, [
            'yield_quantity' => $yield,
            'lines' => array_map(fn (array $line) => ['ingredient_id' => $line[0]->id, 'quantity' => $line[1], 'unit' => $line[2], 'loss_percent' => $line[3] ?? null], $lines),
        ], $current?->version_no ?? 0, $this->owner);
    }

    /**
     * A paid bill of $shift whose lines were sold (created) at $soldAt: [name, quantity, amount, variant id, extra
     * order_items columns]. Returns the bill and its lines in order.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3?: int|null, 4?: array<string, mixed>}>  $lines
     * @return array{0: OrderBill, 1: list<OrderItem>}
     */
    protected function sold(PosShift $shift, array $lines, string $soldAt, array $order = []): array
    {
        $bill = $this->sale($shift, array_map(fn (array $line) => array_slice($line, 0, 4), $lines), $soldAt);
        $items = OrderItem::where('order_id', $bill->order_id)->orderBy('id')->get()->all();
        foreach ($items as $k => $item) {
            $item->forceFill(($lines[$k][4] ?? []) + ['created_at' => Carbon::parse($soldAt, 'UTC')])->saveQuietly();
        }
        Order::whereKey($bill->order_id)->update($order + ['created_at' => Carbon::parse($soldAt, 'UTC'), 'business_date' => $shift->business_date->toDateString(), 'shift_id' => $shift->id]);

        return [$bill, $items];
    }

    /**
     * @return array{lines: int, costed: int, partial: int, no_recipe: int, batches: int, more: bool}
     */
    protected function sweep(?Store $store = null): array
    {
        return app(CostSweeper::class)->sweep((int) ($store ?? $this->store)->id);
    }

    /**
     * The cost row of a line as [status, unit_cost, modifiers_cost, cost_total]; null when it has none.
     *
     * @return array{0: string, 1: string|null, 2: string, 3: string|null}|null
     */
    protected function costOf(OrderItem|int $item): ?array
    {
        $row = OrderItemCost::find($item instanceof OrderItem ? $item->id : $item);

        return $row === null ? null : [$row->status, $row->unit_cost, $row->modifiers_cost, $row->cost_total];
    }
}
