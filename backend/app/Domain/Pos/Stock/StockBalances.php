<?php

namespace App\Domain\Pos\Stock;

use App\Enums\StockMovementKind;
use App\Models\IngredientStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A2 (ombor daftari): the balances of a store's branches (ingredient_stocks): how much of each ingredient a branch
 * holds and at what moving average. Reads, with the store always named in the query, and the rebuild.
 *
 * ingredient_stocks is a materialized figure: StockLedger::post() keeps it beside the ledger. rebuild() replays the
 * store's ledger in id order (posting order: one writer per store) through the same AverageCost::apply() and must
 * arrive at the very rows that are stored; where it does not (a bug, a hand-made change), it puts the replayed ones.
 *
 * A quantity here is not money: who may see it is decided by the stock.* permissions. `avg_cost` IS money: a caller
 * shows it only to someone who may see costs (Permission::roleMaySeeCosts() and a costs.* permission).
 */
final class StockBalances
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * The balances of a branch by ingredient id; an ingredient that never moved there is absent.
     *
     * @param  array<int, int>|null  $ingredientIds  null: every ingredient that has a row
     * @return array<int, array{quantity: numeric-string, avg_cost: numeric-string|null, last_in_at: string|null, last_movement_id: int|null}>
     */
    public function of(int $storeId, int $branchId, ?array $ingredientIds = null): array
    {
        if ($ingredientIds === []) {
            return [];
        }

        $balances = [];
        $rows = DB::table('ingredient_stocks')->where('store_id', $storeId)->where('branch_id', $branchId)
            ->when($ingredientIds !== null, fn ($query) => $query->whereIn('ingredient_id', array_values(array_unique($ingredientIds))))
            ->orderBy('ingredient_id')
            ->get(['ingredient_id', 'quantity', 'avg_cost', 'last_in_at', 'last_movement_id']);
        foreach ($rows as $row) {
            /** @var numeric-string $quantity */
            $quantity = (string) $row->quantity;
            /** @var numeric-string|null $average */
            $average = $row->avg_cost === null ? null : (string) $row->avg_cost;
            $balances[(int) $row->ingredient_id] = [
                'quantity' => $quantity,
                'avg_cost' => $average,
                'last_in_at' => $row->last_in_at === null ? null : (string) $row->last_in_at,
                'last_movement_id' => $row->last_movement_id === null ? null : (int) $row->last_movement_id,
            ];
        }

        return $balances;
    }

    /**
     * A3: what one base unit of each of these ingredients is worth in a branch now, for a row that moves stock
     * without a price of its own (a count's adjustment, a write-off): the branch's moving average; where it has none,
     * the ingredient's journal price in force; where there is none either, null. Every id asked for is a key.
     *
     * This is MONEY: never shown to somebody who may not see costs (StockView::seesMoney).
     *
     * @param  array<int, int>  $ingredientIds
     * @return array<int, numeric-string|null>
     */
    public function unitCosts(int $storeId, int $branchId, array $ingredientIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $ingredientIds)));
        if ($ids === []) {
            return [];
        }
        $costs = array_fill_keys($ids, null);
        foreach ($this->of($storeId, $branchId, $ids) as $ingredientId => $balance) {
            $costs[$ingredientId] = $balance['avg_cost'];
        }
        $unpriced = array_keys(array_filter($costs, fn (?string $cost) => $cost === null));
        foreach (array_chunk($unpriced, 5000) as $chunk) {
            // The newest journal row of each ingredient, as IngredientPrices::current()
            $rows = DB::table('ingredient_prices')->where('store_id', $storeId)->whereIn('ingredient_id', $chunk)
                ->orderBy('ingredient_id')->orderByDesc('effective_from')->orderByDesc('id')
                ->selectRaw('DISTINCT ON (ingredient_id) ingredient_id, price')
                ->get();
            foreach ($rows as $row) {
                /** @var numeric-string $price */
                $price = AverageCost::cost((string) $row->price);
                $costs[(int) $row->ingredient_id] = $price;
            }
        }

        return $costs;
    }

    /**
     * The balance rows of a branch, to filter, join and page (the owner's "Qoldiq" list).
     *
     * @return Builder<IngredientStock>
     */
    public function query(int $storeId, int $branchId): Builder
    {
        return IngredientStock::query()->where('ingredient_stocks.store_id', $storeId)->where('ingredient_stocks.branch_id', $branchId);
    }

    /**
     * Replays the store's ledger and compares the result with ingredient_stocks; with $write, makes the table what
     * the replay says (rows that differ are rewritten, a row without any ledger row is removed). Runs under the
     * store's ledger lock, so nothing is posted meanwhile.
     *
     * @return array{rows: int, changed: int} balance rows after the replay, and how many differed from what was stored
     */
    public function rebuild(int $storeId, bool $write = true): array
    {
        return $this->ledger->locked($storeId, function () use ($storeId, $write) {
            $replayed = [];
            $movements = DB::table('stock_movements')->where('store_id', $storeId)->orderBy('id')
                ->select(['id', 'branch_id', 'ingredient_id', 'kind', 'quantity', 'unit_cost', 'amount', 'avg_cost_after', 'posted_at'])
                ->cursor();
            foreach ($movements as $row) {
                $key = $row->branch_id . ':' . $row->ingredient_id;
                $before = $replayed[$key] ?? ['quantity' => '0', 'avg_cost' => null, 'last_in_at' => null];
                $kind = StockMovementKind::from((string) $row->kind);
                $after = AverageCost::apply(
                    $kind, $before['quantity'], $before['avg_cost'], (string) $row->quantity,
                    $row->amount === null ? null : (string) $row->amount,
                    $row->unit_cost === null ? null : (string) $row->unit_cost,
                    // What a void restored when its formula could not apply (B1): stored on the row, read back here
                    $row->avg_cost_after === null ? null : (string) $row->avg_cost_after,
                );
                $replayed[$key] = [
                    'branch_id' => (int) $row->branch_id,
                    'ingredient_id' => (int) $row->ingredient_id,
                    'store_id' => $storeId,
                    'quantity' => $after['quantity'],
                    'avg_cost' => $after['average'],
                    'last_in_at' => $kind === StockMovementKind::IN && !str_starts_with((string) $row->quantity, '-') ? (string) $row->posted_at : $before['last_in_at'],
                    'last_movement_id' => (int) $row->id,
                    'updated_at' => (string) $row->posted_at,
                ];
            }

            $stored = [];
            foreach (DB::table('ingredient_stocks')->where('store_id', $storeId)->get() as $row) {
                $stored[$row->branch_id . ':' . $row->ingredient_id] = $row;
            }

            $differing = [];
            foreach ($replayed as $key => $row) {
                $now = $stored[$key] ?? null;
                if ($now === null
                    || AverageCost::quantity((string) $now->quantity) !== $row['quantity']
                    || AverageCost::cost($now->avg_cost === null ? null : (string) $now->avg_cost) !== $row['avg_cost']
                    || ($now->last_in_at === null ? null : (string) $now->last_in_at) !== $row['last_in_at']
                    || ($now->last_movement_id === null ? null : (int) $now->last_movement_id) !== $row['last_movement_id']) {
                    $differing[] = $row;
                }
            }
            $orphans = array_diff_key($stored, $replayed);

            if ($write) {
                foreach (array_chunk($differing, 1000) as $chunk) {
                    DB::table('ingredient_stocks')->upsert($chunk, ['branch_id', 'ingredient_id'], ['quantity', 'avg_cost', 'last_in_at', 'last_movement_id', 'updated_at']);
                }
                foreach ($orphans as $row) {
                    DB::table('ingredient_stocks')->where('store_id', $storeId)->where('branch_id', $row->branch_id)->where('ingredient_id', $row->ingredient_id)->delete();
                }
            }

            return ['rows' => count($replayed), 'changed' => count($differing) + count($orphans)];
        });
    }
}
