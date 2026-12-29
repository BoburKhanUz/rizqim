<?php

namespace App\Domain\Pos\Stock\Sweep;

use App\Domain\Courier\Deliveries\DeliveryWriter;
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
 *
 * FOOD COOKED AGAIN (replaced()): an order may see more than one food (App\Domain\Courier\Deliveries\DeliveryFoods), and it has one end:
 * its sale, or the seq 0 above. That is one food. Each time another one left the store after food n (it was lost, or turned out to be with
 * another courier), the move wrote so in its own transaction: the audit line `delivery.food_replaced` with `food_no` n and `gone_at`. Food n is
 * a `waste` of its own under the same line: seq = n, occurred_at = when it was gone. That record alone says it: no journal is read, and which
 * of the foods the customer got in the end changes nothing, for as many were cooked.
 */
final class WastedDeliveries
{
    /** Lines read at once */
    public const BATCH = 200;

    /** At most this many batches in one run; the next run goes on */
    public const MAX_BATCHES = 50;

    private const CANCELLED = 'order.cancelled';

    public function __construct(
        private readonly CostBooks $books,
        private readonly CookedVoids $voids,
    ) {}

    /**
     * The orders of this pass: cancelled since $since with nothing given back, and those that got another food since then (when each former
     * one was gone, by its number and the order's id). The audit of the window is read once for both (store_id, created_at).
     *
     * @return array{cancelled: list<int>, replaced: array<int, array<int, CarbonImmutable>>}
     */
    public function orders(int $storeId, CarbonImmutable $since): array
    {
        $rows = CostSweeper::reading(fn () => DB::table('audit_logs as a')
            ->where('a.store_id', $storeId)
            ->where('a.created_at', '>=', $since->format('Y-m-d H:i:s'))
            ->where('a.model_type', (new Order())->getMorphClass())
            ->where(fn (Builder $either) => $either->where('a.action', DeliveryWriter::REPLACED)->orWhere(self::cancelledForNothing(...)))
            ->distinct()->orderBy('a.model_id')->selectRaw("a.action, a.model_id, a.payload_json->>'food_no' as food_no, a.payload_json->>'gone_at' as gone_at")->get());
        [$replaced, $cancelled] = $rows->partition(fn (object $row) => $row->action === DeliveryWriter::REPLACED);
        $foods = [];
        foreach ($replaced as $row) {
            $foods[(int) $row->food_no][(int) $row->model_id] = CarbonImmutable::parse((string) $row->gone_at)->utc()->startOfSecond();
        }
        ksort($foods);

        return ['cancelled' => array_values($cancelled->map(fn (object $row) => (int) $row->model_id)->unique()->all()), 'replaced' => $foods];
    }

    /** The audit lines (alias a) of a cancellation that restocked nothing. */
    private static function cancelledForNothing(Builder $audit): void
    {
        $audit->where('a.action', self::CANCELLED)->whereRaw("a.payload_json->>'no_restock' = 'true'");
    }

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
     * The foods of the orders (orders()) that were cooked for nothing: the postings by order item id, under their seq.
     *
     * @param  array<int, array<int, CarbonImmutable>>  $replaced
     * @return \Generator<int, array<int, list<StockPosting>>>
     */
    public function replaced(int $storeId, array $replaced): \Generator
    {
        if ($replaced === [] || ($floor = $this->voids->liveSince($storeId)) === null) {
            return;
        }
        foreach ($replaced as $seq => $goneAt) {
            foreach (array_chunk(array_filter($goneAt, fn (CarbonImmutable $at) => !$at->lessThan($floor)), self::BATCH, true) as $some) {
                $lines = CostSweeper::reading(fn () => $this->lostLines($storeId, $some, $seq));
                $plan = $lines->isEmpty() ? [] : CostSweeper::reading(fn () => $this->plan($storeId, $lines, $seq));
                if ($plan !== []) {
                    yield $seq => $plan;
                }
            }
        }
    }

    /**
     * The lines the lost food was made of that the ledger does not have under $seq yet: those of the order that were not voided by then.
     *
     * @param  array<int, CarbonImmutable>  $lostAt  by order id
     * @return Collection<int, \stdClass>
     */
    private function lostLines(int $storeId, array $lostAt, int $seq): Collection
    {
        return DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.store_id', $storeId)->whereIn('oi.order_id', array_keys($lostAt))
            ->whereNotNull('o.branch_id')
            ->whereNull('oi.combo_parent_id')
            ->tap(self::sent(...))
            ->whereNotExists(fn (Builder $rows) => $rows->selectRaw('1')->from('stock_movements as m')
                ->where('m.source_type', StockMovement::SOURCE_ORDER_ITEM)->whereColumn('m.source_id', 'oi.id')
                ->where('m.kind', StockMovementKind::WASTE->value)->where('m.seq', $seq))
            ->orderBy('oi.id')
            ->get(['oi.id', 'oi.order_id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.batch_id', 'oi.created_at', 'oi.voided_at', 'oi.kitchen_status',
                'o.branch_id', 'o.offline_created_at', 'o.created_at as order_created_at'])
            ->each(fn (object $line) => $line->cancelled_at = $lostAt[(int) $line->order_id]->format('Y-m-d H:i:s'))
            ->filter(fn (object $line) => self::wasThere($line, $line->cancelled_at))->values();
    }

    private static function wasThere(object $line, string $lostAt): bool
    {
        return $line->voided_at === null ? $line->kitchen_status !== KitchenItemStatus::VOID->value
            : CarbonImmutable::parse((string) $line->voided_at, 'UTC')->greaterThan(CarbonImmutable::parse($lostAt, 'UTC'));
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
            ->tap(self::cancelledForNothing(...))
            ->where('a.model_type', (new Order())->getMorphClass())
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
                ->where('m.source_type', StockMovement::SOURCE_ORDER_ITEM)->whereColumn('m.source_id', 'oi.id')->where('m.seq', 0)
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
        $lines->tap(self::sent(...))
            ->whereNull('oi.voided_at')
            ->where('oi.kitchen_status', '!=', KitchenItemStatus::VOID->value);
    }

    /** The lines (alias oi) the kitchen got, voided since or not. */
    private static function sent(Builder $lines): void
    {
        $lines->whereNull('oi.deleted_at')
            ->where(fn (Builder $sent) => $sent->whereNotNull('oi.sent_at')->orWhereNull('oi.fire_mode'));
    }

    /**
     * @param  Collection<int, \stdClass>  $lines
     * @param  int  $seq  0: the last food; else which of the lost ones ($lines are lostLines())
     * @return array<int, list<StockPosting>>  by order item id; a line that takes nothing has no entry
     */
    private function plan(int $storeId, Collection $lines, int $seq = 0): array
    {
        $lostAt = $lines->pluck('cancelled_at', 'id');
        $parts = DB::table('order_items as oi')
            ->whereIn('oi.combo_parent_id', $lines->pluck('id')->all())
            ->tap($seq === 0 ? self::cooked(...) : self::sent(...))
            ->orderBy('oi.id')
            ->get(['oi.id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.batch_id', 'oi.combo_parent_id', 'oi.voided_at', 'oi.kitchen_status'])
            ->filter(fn (object $part) => $seq === 0 || self::wasThere($part, (string) $lostAt->get($part->combo_parent_id)))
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
            $postings = CookedVoids::postings($storeId, $history->at($instants[$id], $branchId), $branchId, $id, $parts->get($line->id)?->all() ?? [$line], self::cancelledAt($line), $seq);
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
