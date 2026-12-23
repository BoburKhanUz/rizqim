<?php

namespace App\Domain\Pos\Costing;

use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Models\IngredientPrice;
use App\Models\Recipe;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A1: loads a store's recipes and prices for the cost calculator. Reads only, always with the store named in the
 * query (it runs in tenant requests and in queue workers alike), a handful of queries per store whatever the size of
 * the menu:
 *
 *   ingredients, the price rows (one per ingredient at the window's start + those inside it), the recipe versions in
 *   force in the window with their lines, the store's variants.
 *
 * current() / at() answer one instant; history() a window (the sweeper costs each sold line at its own instant).
 *
 * What "at an instant" covers (money review S5): the RECIPE VERSIONS and the PRICES in force then. The rest is read
 * as it is now and has no history: a variant's batch_consumption, unit and dish, an ingredient's kind and base unit.
 * A book of a past instant therefore answers with today's values of those; a late sweep or a repair after such a
 * change may differ from what an on-time sweep wrote.
 *
 * Ties (N2): instants are whole seconds. A price whose effective_from, or a version whose valid_from, is the very
 * second asked for is in force; of two price rows of one ingredient in the same second the later row (id) wins.
 * current() is remembered for the life of this object and the store's CostingRevision: resolve the service once per
 * request and reuse it.
 *
 * A2 (ombor daftari): history() also loads the moving averages of the store's branches from the stock ledger (the
 * rows that set one: two more reads on a partial index). A book asked FOR A BRANCH (the $branchId of at() and
 * calculator(), CostHistory::at()) prices a raw ingredient the branch has an average for at the later of that
 * average and the last price TYPED BY HAND (ingredient_prices.source = manual); a journal row written by a receipt
 * (of this or another branch, or put back by a void) never outprices a branch's average and prices only the
 * branches that have none (money review B2). Without a branch every answer is what it was in A1 (current() never
 * names one: the menu table, what-if and the recipe editor keep the journal price, the last purchase price).
 */
final class CostBooks
{
    /** @var array<string, CostBook> */
    private array $current = [];

    /** The book in force now. */
    public function current(int $storeId): CostBook
    {
        $key = $storeId . ':' . CostingRevision::of($storeId);

        return $this->current[$key] ??= $this->at($storeId, now());
    }

    /**
     * The book in force at $instant (the recipe versions and prices valid then); with $branchId, priced by that
     * branch's moving averages where they are the later figure.
     */
    public function at(int $storeId, CarbonInterface $instant, ?int $branchId = null): CostBook
    {
        return $this->history($storeId, $instant, $instant)->at($instant, $branchId);
    }

    public function calculator(int $storeId, ?CarbonInterface $instant = null, ?int $branchId = null): CostCalculator
    {
        return new CostCalculator($instant === null && $branchId === null ? $this->current($storeId) : $this->at($storeId, $instant ?? now(), $branchId));
    }

    /**
     * Everything in force anywhere between $from and $to (both included).
     */
    public function history(int $storeId, CarbonInterface $from, CarbonInterface $to): CostHistory
    {
        $from = Carbon::instance($from)->startOfSecond();
        $to = Carbon::instance($to)->startOfSecond();

        $ingredients = [];
        foreach (DB::table('ingredients')->where('store_id', $storeId)->get(['id', 'kind', 'base_unit']) as $row) {
            $ingredients[(int) $row->id] = [
                'kind' => IngredientKind::from((string) $row->kind),
                'base_unit' => $row->base_unit === null ? null : MenuUnit::from((string) $row->base_unit),
            ];
        }

        $prices = [];
        $row = fn (object $row) => ['at' => Carbon::parse($row->effective_from)->getTimestamp(), 'price' => BigDecimal::of((string) $row->price), 'manual' => (string) $row->source === IngredientPrice::SOURCE_MANUAL];
        // The price each ingredient had when the window starts: its latest row up to then. And its latest row typed
        // BY HAND up to then, when that is an older one: only a hand-typed price competes with a branch's average
        // (CostHistory::at), so the book needs it even when a receipt has written the journal since
        $opening = DB::table('ingredient_prices')->where('store_id', $storeId)->where('effective_from', '<=', $from)
            ->selectRaw('DISTINCT ON (ingredient_id) id, ingredient_id, price, effective_from, source')
            ->orderBy('ingredient_id')->orderByDesc('effective_from')->orderByDesc('id')
            ->get()->keyBy('ingredient_id');
        $typed = DB::table('ingredient_prices')->where('store_id', $storeId)->where('effective_from', '<=', $from)->where('source', IngredientPrice::SOURCE_MANUAL)
            ->selectRaw('DISTINCT ON (ingredient_id) id, ingredient_id, price, effective_from, source')
            ->orderBy('ingredient_id')->orderByDesc('effective_from')->orderByDesc('id')
            ->get();
        foreach ($typed as $manual) {
            if ((int) $manual->id !== (int) $opening[$manual->ingredient_id]->id) {
                $prices[(int) $manual->ingredient_id][] = $row($manual);
            }
        }
        foreach ($opening as $latest) {
            $prices[(int) $latest->ingredient_id][] = $row($latest);
        }
        if ($to->gt($from)) {
            $later = DB::table('ingredient_prices')->where('store_id', $storeId)
                ->where('effective_from', '>', $from)->where('effective_from', '<=', $to)
                ->orderBy('effective_from')->orderBy('id')
                ->get(['ingredient_id', 'price', 'effective_from', 'source']);
            foreach ($later as $next) {
                $prices[(int) $next->ingredient_id][] = $row($next);
            }
        }

        $recipes = [];
        $versions = Recipe::query()->where('store_id', $storeId)
            ->where('valid_from', '<=', $to)
            ->where(fn ($open) => $open->whereNull('valid_to')->orWhere('valid_to', '>', $from))
            ->with('lines')
            ->orderBy('id')
            ->get();
        foreach ($versions as $version) {
            $recipes[] = [
                'from' => $version->valid_from->getTimestamp(),
                'to' => $version->valid_to?->getTimestamp(),
                'recipe' => RecipeData::fromModel($version),
            ];
        }

        $variants = [];
        // Deleted variants and dishes too: a line sold last week may name one
        $rows = DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.store_id', $storeId)
            ->get(['product_variants.id', 'product_variants.product_id', 'product_variants.batch_consumption', 'product_variants.unit', 'products.batch_tracked']);
        foreach ($rows as $row) {
            $variants[(int) $row->id] = [
                'product_id' => (int) $row->product_id,
                'batch_consumption' => BigDecimal::of((string) ($row->batch_consumption ?? '1')),
                'unit' => MenuUnit::tryFrom((string) $row->unit) ?? MenuUnit::PIECE,
                'batch_tracked' => (bool) $row->batch_tracked,
            ];
        }

        return new CostHistory($storeId, $from->getTimestamp(), $to->getTimestamp(), $ingredients, $prices, $recipes, $variants, $this->averages($storeId, $from, $to));
    }

    /**
     * A2: the moving averages of the store's branches over the window, from the ledger rows that set one
     * (stock_movements.avg_cost_after, index stock_movements_average_index): the last one of each branch and
     * ingredient up to the window's start, and those posted inside it. By posting time: an average is in force from
     * the moment its row was written (stock-in is never backdated).
     *
     * @return array<int, array<int, list<array{at: int, price: BigDecimal}>>> by branch id, then ingredient id, oldest first
     */
    private function averages(int $storeId, Carbon $from, Carbon $to): array
    {
        $averages = [];
        $opening = DB::table('stock_movements')->where('store_id', $storeId)->whereNotNull('avg_cost_after')->where('posted_at', '<=', $from)
            ->selectRaw('DISTINCT ON (branch_id, ingredient_id) branch_id, ingredient_id, avg_cost_after, posted_at')
            ->orderBy('branch_id')->orderBy('ingredient_id')->orderByDesc('posted_at')->orderByDesc('id')
            ->get();
        foreach ($opening as $row) {
            $averages[(int) $row->branch_id][(int) $row->ingredient_id][] = ['at' => Carbon::parse($row->posted_at)->getTimestamp(), 'price' => BigDecimal::of((string) $row->avg_cost_after)];
        }
        if ($to->gt($from)) {
            $later = DB::table('stock_movements')->where('store_id', $storeId)->whereNotNull('avg_cost_after')
                ->where('posted_at', '>', $from)->where('posted_at', '<=', $to)
                ->orderBy('posted_at')->orderBy('id')
                ->get(['branch_id', 'ingredient_id', 'avg_cost_after', 'posted_at']);
            foreach ($later as $row) {
                $averages[(int) $row->branch_id][(int) $row->ingredient_id][] = ['at' => Carbon::parse($row->posted_at)->getTimestamp(), 'price' => BigDecimal::of((string) $row->avg_cost_after)];
            }
        }

        return $averages;
    }

    /** Whether the store has written any recipe at all (the sweeper skips the stores that have none). */
    public function storeHasRecipes(int $storeId): bool
    {
        return DB::table('recipes')->where('store_id', $storeId)->exists();
    }

    /**
     * The stores that have at least one recipe.
     *
     * @return list<int>
     */
    public function storesWithRecipes(): array
    {
        return DB::table('recipes')->distinct()->orderBy('store_id')->pluck('store_id')->map(fn ($id) => (int) $id)->all();
    }
}
