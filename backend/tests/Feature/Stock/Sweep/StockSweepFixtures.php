<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use App\Models\MenuBatch;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;

/**
 * A2 (F2): the costed menu of SoldLineFixtures plus the stock ledger: stock-in at the current (travelled) moment,
 * qozon batches at chosen moments, and what the ledger holds for a line, a batch or an ingredient.
 */
trait StockSweepFixtures
{
    use SoldLineFixtures;

    /**
     * A stock-in of one ingredient now: $quantity base units bought for $amount (null: an opening balance).
     */
    protected function stockIn(Ingredient $ingredient, string $quantity, ?string $amount, ?int $branchId = null): StockReceipt
    {
        $branchId ??= (int) $this->branch->id;
        $storeId = (int) $ingredient->store_id;
        $receipt = StockReceipt::create([
            'store_id' => $storeId, 'branch_id' => $branchId, 'total_amount' => $amount ?? '0', 'idempotency_key' => (string) Str::uuid(),
            'received_at' => now(), 'created_by' => $this->owner->id,
        ]);
        $ledger = app(StockLedger::class);
        $ledger->locked($storeId, fn () => $ledger->post($storeId, [StockPosting::in($branchId, (int) $ingredient->id, $quantity, $amount, (int) $receipt->id, now(), 0, (int) $this->owner->id)]));

        return $receipt;
    }

    /**
     * An open qozon of a dish (or of one variant of it) that produced $produced, started at $startedAt (UTC).
     *
     * @param  array<string, mixed>  $extra
     */
    protected function qozon(Product $product, ?ProductVariant $variant, string $produced, string $startedAt, array $extra = [], ?int $branchId = null): MenuBatch
    {
        return MenuBatch::create($extra + [
            'store_id' => $product->store_id, 'branch_id' => $branchId ?? $this->branch->id, 'product_id' => $product->id, 'product_variant_id' => $variant?->id,
            'quantity_produced' => $produced, 'quantity_left' => $produced, 'started_at' => Carbon::parse($startedAt, 'UTC'), 'opened_by' => $this->owner->id,
        ]);
    }

    /**
     * The ledger rows of a sold line of one kind, as [ingredient id => [quantity, unit_cost]].
     *
     * @return array<int, array{0: string, 1: string|null}>
     */
    protected function moves(OrderItem|int $line, StockMovementKind $kind = StockMovementKind::SALE): array
    {
        $rows = [];
        foreach (DB::table('stock_movements')->where('source_type', StockMovement::SOURCE_ORDER_ITEM)->where('source_id', $line instanceof OrderItem ? $line->id : $line)->where('kind', $kind->value)->orderBy('ingredient_id')->get() as $row) {
            $rows[(int) $row->ingredient_id] = [(string) $row->quantity, $row->unit_cost === null ? null : (string) $row->unit_cost];
        }

        return $rows;
    }

    /**
     * The ledger rows of a qozon in posting order, as [seq, ingredient id, quantity, source_quantity].
     *
     * @return list<array{0: int, 1: int, 2: string, 3: string}>
     */
    protected function qozonMoves(MenuBatch $batch): array
    {
        return DB::table('stock_movements')->where('source_type', StockMovement::SOURCE_MENU_BATCH)->where('source_id', $batch->id)->orderBy('seq')->orderBy('ingredient_id')->get()
            ->map(fn (object $row) => [(int) $row->seq, (int) $row->ingredient_id, (string) $row->quantity, (string) $row->source_quantity])->all();
    }

    /** What the branch has of an ingredient by the materialized balance; null: no row. */
    protected function onHand(Ingredient $ingredient, ?int $branchId = null): ?string
    {
        $quantity = DB::table('ingredient_stocks')->where('branch_id', $branchId ?? $this->branch->id)->where('ingredient_id', $ingredient->id)->value('quantity');

        return $quantity === null ? null : (string) $quantity;
    }

    protected function ledgerRows(): int
    {
        return DB::table('stock_movements')->count();
    }

    /**
     * Sweeps and returns what the sweep wrote to the ledger.
     *
     * @return array{movements: int, batch_postings: int, returns: int}
     */
    protected function sweepStock(): array
    {
        $sweeper = app(CostSweeper::class);
        $sweeper->sweep((int) $this->store->id);

        return $sweeper->stock();
    }
}
