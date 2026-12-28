<?php

namespace App\Domain\Pos\Stock\Sweep;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\KitchenItemStatus;
use App\Enums\OrderStatus;
use App\Enums\StockMovementKind;
use App\Models\Order;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K2-S6: the fifth pass of the stock sweep. Food that was cooked, left the kitchen and was never sold: an
 * online order whose cancellation gave NOTHING back to the stock. Its ingredients leave the store room as `waste` rows
 * (source `order_item`, seq 0; under "Pishgan taom bekor qilindi" in the waste report). Read and planned here, posted
 * by StockSweep::wastedDeliveries, from the `reports` queue or the console: the order's move neither calls nor queues
 * this, so nothing here can fail or delay a cancellation. The courier's money is not touched and not read.
 *
 * WHICH ORDERS: `canceled`, with the record its cancellation wrote in its own transaction: the audit line
 * `order.cancelled` with `no_restock` (OrderStatusService: a delivery_failed_* reason, or an order whose delivery had
 * failed and that was cancelled with any reason, by any path). That record alone says what the cancellation really
 * did: the reason does not (an ordinary reason after a failed delivery), nor does the delivery's row (a store that
 * switched the courier app off meanwhile restocks). An ordinary cancellation restocks and is nothing here. A cancelled
 * order never leaves `canceled`, so it is never sold later; the line is written once, at the cancellation.
 *
 * WHICH LINES: not voided, not deleted, not a combo's part (the combo line carries its parts), not a till line that was
 * never sent, not on a paid bill (that line is the cost sweeper's `sale`, whatever happened to the order), and without
 * a `sale` or a `waste` row in the ledger.
 *
 * WHAT IS POSTED: what the sale of the line would have taken (LineStock: a qozon portion gives its modifiers only, no
 * recipe gives nothing), by the recipes and prices of the line's sale instant, as for a delivered online line;
 * occurred_at = the cancellation, so the loss is of the business day the food was given up. No order_item_costs row:
 * it was not sold, the profit report is untouched.
 *
 * No cursor and no settle window: the window is read again every run by what the ledger does not hold yet, so a
 * cancellation that committed late, or a line the database refused, is simply the next run's. The floor is that of the
 * cooked voids (CookedVoids::liveSince): nothing cancelled before the ledger's control went live for the store.
 */
final class WastedDeliveries
{
    /** Lines read at once */
    public const BATCH = 200;

    /** At most this many batches in one run; the next run goes on */
    public const MAX_BATCHES = 50;

    public function __construct(
        private readonly CostBooks $books,
        private readonly CookedVoids $voids,
    ) {}

    /**
     * What the orders cancelled since $since still owe the ledger, batch by batch: the `waste` postings by order item
     * id. A batch of lines that take nothing (no recipe) gives no plan and does not keep the lines behind it.
     *
     * @return \Generator<int, array<int, list<StockPosting>>>
     */
    public function plans(int $storeId, CarbonImmutable $since): \Generator
    {
        $after = 0;
        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $lines = CostSweeper::reading(fn () => $this->candidates($storeId, $since, $after)->get());
            // Asked only when there is a line: a run with nothing new reads once
            if ($lines->isEmpty() || ($floor ??= $this->voids->liveSince($storeId)) === null) {
                return;
            }
            $after = (int) $lines->max('id');
            $live = $lines->filter(fn (object $line) => !self::cancelledAt($line)->lessThan($floor))->values();
            $plan = $live->isEmpty() ? [] : CostSweeper::reading(fn () => $this->plan($storeId, $live));
            if ($plan !== []) {
                yield $plan;
            }
            if ($lines->count() < self::BATCH) {
                return;
            }
        }
    }

    /**
     * The lines after $after of the store's orders whose cancellation since $since restocked nothing and that the
     * ledger does not know: audit_logs (store_id, created_at), pruned to the months of the window -> orders ->
     * order_items (order_id).
     */
    private function candidates(int $storeId, CarbonImmutable $since, int $after): Builder
    {
        return DB::table('audit_logs as a')
            ->join('orders as o', 'o.id', '=', 'a.model_id')
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->where('a.store_id', $storeId)
            ->where('a.created_at', '>=', $since->format('Y-m-d H:i:s'))
            ->where('a.action', 'order.cancelled')
            ->where('a.model_type', (new Order())->getMorphClass())
            ->whereRaw("a.payload_json->>'no_restock' = 'true'")
            // The store is named again: a line of another store's order is never posted with this store's recipes
            ->where('o.store_id', $storeId)
            ->where('o.status', OrderStatus::CANCELED->value)
            // Stock is kept per branch
            ->whereNotNull('o.branch_id')
            ->where('oi.id', '>', $after)
            ->whereNull('oi.combo_parent_id')
            ->tap(self::cooked(...))
            // Paid at the till: a sale, and the cost sweeper's
            ->whereNotExists(fn (Builder $paid) => $paid->selectRaw('1')->from('order_bill_items as bi')->join('order_bills as b', 'b.id', '=', 'bi.bill_id')
                ->whereColumn('bi.order_item_id', 'oi.id')->where('b.status', BillStatus::PAID->value))
            ->whereNotExists(fn (Builder $rows) => $rows->selectRaw('1')->from('stock_movements as m')
                ->where('m.source_type', StockMovement::SOURCE_ORDER_ITEM)->whereColumn('m.source_id', 'oi.id')
                ->whereIn('m.kind', [StockMovementKind::SALE->value, StockMovementKind::WASTE->value]))
            ->orderBy('oi.id')
            ->limit(self::BATCH)
            ->select([
                'oi.id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.batch_id', 'oi.created_at',
                'o.branch_id', 'o.offline_created_at', 'o.created_at as order_created_at', 'a.created_at as cancelled_at',
            ]);
    }

    /** The lines (alias oi) that were cooked: OrderStatusService's own wasted items, without a till line never sent. */
    private static function cooked(Builder $lines): void
    {
        $lines->whereNull('oi.deleted_at')
            ->whereNull('oi.voided_at')
            ->where('oi.kitchen_status', '!=', KitchenItemStatus::VOID->value)
            ->where(fn (Builder $sent) => $sent->whereNotNull('oi.sent_at')->orWhereNull('oi.fire_mode'));
    }

    /**
     * @param  Collection<int, \stdClass>  $lines
     * @return array<int, list<StockPosting>>  by order item id; a line that takes nothing has no entry
     */
    private function plan(int $storeId, Collection $lines): array
    {
        $parts = DB::table('order_items as oi')
            ->whereIn('oi.combo_parent_id', $lines->pluck('id')->all())
            ->tap(self::cooked(...))
            ->orderBy('oi.id')
            ->get(['oi.id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.batch_id', 'oi.combo_parent_id'])
            ->groupBy('combo_parent_id');

        $instants = [];
        foreach ($lines as $line) {
            $instants[(int) $line->id] = CostSweeper::instant($line->created_at, $line->offline_created_at, $line->order_created_at);
        }
        $history = $this->books->history($storeId, min($instants), max($instants));

        $plan = [];
        foreach ($lines as $line) {
            $id = (int) $line->id;
            $branchId = (int) $line->branch_id;
            $postings = CookedVoids::postings($storeId, $history->at($instants[$id], $branchId), $branchId, $id, $parts->get($line->id)?->all() ?? [$line], self::cancelledAt($line));
            if ($postings !== []) {
                $plan[$id] = $postings;
            }
        }

        return $plan;
    }

    private static function cancelledAt(object $line): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $line->cancelled_at, 'UTC')->startOfSecond();
    }
}
