<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Stock\StockView;
use App\Enums\RecipeTarget;
use App\Enums\StockMovementKind;
use App\Models\OrderItemCost;
use App\Models\StockMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Wave A3 (nazorat, design 3.8): the dishes that were sold without a recipe ("retseptsiz taomlar"): nothing was
 * deducted for them and they have no cost, so the stock figures and the profit report are blind to them. Read only.
 *
 * - `dishes`: the sold lines the cost sweeper marked `no_recipe` (order_item_costs) on the business days $from..$to
 *   in the branch, by dish as sold: how much, on how many lines, when last. A line with an ingredient that has no
 *   price (`partial`) is not here: it was deducted. A line not costed yet is not here either. A line without a
 *   variant (a combo, a daily set) is left out: it has no recipe of its own to write.
 * - `batches`: the qozons started in the period that took nothing from the store room (no `batch_open` row) and
 *   whose dish still has no recipe today, by dish, with how many.
 * - `store_has_recipes` false: nobody has written a recipe yet, so the sweeper never looked at this store and both
 *   lists are empty; the page says "write the first recipe" instead.
 *
 * Money: `revenue` (what those lines were sold for, before discount: the profit report's "retseptsiz" figure by
 * dish) is put into a row only when `$money` is true (StockView::seesMoney); the key is ABSENT otherwise.
 */
final class NoRecipeDishes
{
    /** The days of a period when none is asked for */
    public const DEFAULT_DAYS = 30;

    /** The most rows of each list */
    public const MAX_ROWS = 500;

    public function __construct(private readonly CostBooks $books) {}

    /**
     * @return array{store_has_recipes: bool, dishes: list<array<string, mixed>>, batches: list<array<string, mixed>>}
     */
    public function list(int $storeId, int $branchId, string $from, string $to, string $timezone, bool $money): array
    {
        if (!$this->books->storeHasRecipes($storeId)) {
            return ['store_has_recipes' => false, 'dishes' => [], 'batches' => []];
        }

        return ['store_has_recipes' => true, 'dishes' => $this->dishes($storeId, $branchId, $from, $to, $money), 'batches' => $this->batches($storeId, $branchId, $from, $to, $timezone)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dishes(int $storeId, int $branchId, string $from, string $to, bool $money): array
    {
        // On (store_id, business_date); an order item has no store of its own: the cost row names it
        $sold = DB::table('order_item_costs as c')
            ->join('order_items as oi', 'oi.id', '=', 'c.order_item_id')
            ->where('c.store_id', $storeId)->where('c.branch_id', $branchId)
            ->where('c.status', OrderItemCost::NO_RECIPE)
            ->whereBetween('c.business_date', [$from, $to])
            ->whereNotNull('c.product_variant_id')
            // Voided after its bill was paid: not a sale (as the profit report)
            ->whereNull('oi.voided_at')
            ->groupBy('c.product_variant_id')
            ->selectRaw('c.product_variant_id, sum(c.quantity) as quantity, count(*) as lines, max(c.sold_at) as last_sold_at, coalesce(sum(oi.total_price), 0) as revenue, max(oi.id) as last_item_id')
            ->orderByRaw('sum(c.quantity) desc')->orderBy('c.product_variant_id')
            ->limit(self::MAX_ROWS)
            ->get();
        // The names as they were last sold under (the line's own snapshot: the dish may have been renamed or deleted)
        $names = DB::table('order_items')->whereIn('id', $sold->pluck('last_item_id')->all())->get(['id', 'product_name', 'variant_name'])->keyBy('id');

        $rows = [];
        foreach ($sold as $dish) {
            $name = $names->get($dish->last_item_id);
            $row = [
                'product_variant_id' => (int) $dish->product_variant_id,
                'product_name' => (string) ($name->product_name ?? ''),
                'variant_name' => ($name->variant_name ?? null) === null || $name->variant_name === '' ? null : (string) $name->variant_name,
                'quantity' => (string) BigDecimal::of((string) $dish->quantity)->toScale(3, RoundingMode::HalfUp),
                'lines' => (int) $dish->lines,
                'last_sold_at' => StockView::time($dish->last_sold_at),
            ];
            if ($money) {
                $row['revenue'] = StockView::money($dish->revenue);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function batches(int $storeId, int $branchId, string $from, string $to, string $timezone): array
    {
        $first = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc()->format('Y-m-d H:i:s');
        $end = CarbonImmutable::parse($to, $timezone)->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s');

        $started = DB::table('menu_batches as mb')
            ->leftJoin('products as p', fn ($join) => $join->on('p.id', '=', 'mb.product_id')->on('p.store_id', '=', 'mb.store_id'))
            ->leftJoin('product_variants as v', 'v.id', '=', 'mb.product_variant_id')
            ->where('mb.store_id', $storeId)->where('mb.branch_id', $branchId)
            ->where('mb.started_at', '>=', $first)->where('mb.started_at', '<', $end)
            ->whereNotExists(fn ($posted) => $posted->from('stock_movements as m')
                ->where('m.store_id', $storeId)->where('m.source_type', StockMovement::SOURCE_MENU_BATCH)->whereColumn('m.source_id', 'mb.id')
                ->where('m.kind', StockMovementKind::BATCH_OPEN->value))
            ->groupBy('mb.product_id', 'mb.product_variant_id', 'p.name', 'v.name')
            ->selectRaw('mb.product_id, mb.product_variant_id, p.name as product_name, v.name as variant_name, count(*) as batches')
            ->orderByRaw('count(*) desc')->orderBy('mb.product_id')->orderBy('mb.product_variant_id')
            ->limit(self::MAX_ROWS)
            ->get();
        if ($started->isEmpty()) {
            return [];
        }

        // A qozon whose dish has a recipe by now is deducted by the sweep (also one started before the recipe was
        // written, or before the ledger went live, which is never deducted): it is not "without a recipe"
        $book = $this->books->current($storeId);
        $rows = [];
        foreach ($started as $batch) {
            $variantId = $batch->product_variant_id === null ? null : (int) $batch->product_variant_id;
            if ($book->recipe(RecipeTarget::PRODUCT, (int) $batch->product_id) !== null || ($variantId !== null && $book->recipe(RecipeTarget::VARIANT, $variantId) !== null)) {
                continue;
            }
            $rows[] = [
                'product_id' => (int) $batch->product_id,
                'product_variant_id' => $variantId,
                'product_name' => (string) ($batch->product_name ?? ''),
                'variant_name' => $batch->variant_name === null || $batch->variant_name === '' ? null : (string) $batch->variant_name,
                'batches' => (int) $batch->batches,
            ];
        }

        return $rows;
    }
}
