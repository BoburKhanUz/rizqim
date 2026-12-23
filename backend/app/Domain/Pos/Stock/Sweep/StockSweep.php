<?php

namespace App\Domain\Pos\Stock\Sweep;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Stock\Consumption;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\StockMovementKind;
use App\Models\StockMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Wave A2 (ombor daftari, design 2): the two stock passes of the cost sweeper that are not a sold line's own
 * deduction (that one is written with the line's cost row: CostSweeper::write). Called only by CostSweeper, from the
 * `reports` queue or the console: nothing on the sale, payment, close, receipt or sync path calls this. On the order
 * and batch tables it only reads; it writes through StockLedger alone, under the store's ledger lock.
 *
 * batches(): a qozon's ingredients leave the store room when it is filled. A batch is a menu_batches row whose
 * quantity_produced only grows (open, then top-ups), so the ledger is brought up to that total: what was produced
 * minus what was already posted for the batch (the highest source_quantity), times the unit recipe in force when the
 * batch was started, as `batch_open` rows (seq = the number of earlier postings, occurred_at = started_at). Write-offs
 * and closing move nothing. A batch whose dish had no recipe then posts nothing.
 *
 * returns(): a line voided AFTER it was deducted and before it ever reached the kitchen (sent_at IS NULL: the very
 * test PosOrderService::cancelRefunded uses to give a qozon portion back) gets its ingredients back: the exact
 * negation of its `sale` rows, once. A line that was sent stays deducted (it was cooked); a refund moves nothing.
 *
 * Both are idempotent twice over: the state is read again under the lock before anything is written, and the
 * ledger's unique key refuses a second posting (the transaction then rolls back: nothing is counted twice). A
 * posting the database refuses is logged and left for the next run; it never stops the store's costing.
 */
final class StockSweep
{
    /** At most this many voided lines get their ingredients back in one run; the next run goes on */
    public const RETURNS_BATCH = 500;

    public function __construct(
        private readonly CostBooks $books,
        private readonly StockLedger $ledger,
    ) {}

    /**
     * Brings the ledger up to what the store's batches have produced: those still open, and those started since
     * $since. Returns the number of ledger rows written.
     */
    public function batches(int $storeId, CarbonImmutable $since): int
    {
        $batches = DB::table('menu_batches as mb')
            ->where('mb.store_id', $storeId)
            ->where(fn (Builder $live) => $live->whereNull('mb.closed_at')->orWhere('mb.started_at', '>=', $since->format('Y-m-d H:i:s')))
            // Only what the ledger is behind on (the ledger's unique key starts with source_type, source_id, kind)
            ->whereRaw('mb.quantity_produced > coalesce((select max(m.source_quantity) from stock_movements as m where m.source_type = ? and m.source_id = mb.id and m.kind = ?), 0)', [StockMovement::SOURCE_MENU_BATCH, StockMovementKind::BATCH_OPEN->value])
            ->orderBy('mb.id')
            ->get(['mb.id', 'mb.branch_id', 'mb.product_id', 'mb.product_variant_id', 'mb.quantity_produced', 'mb.started_at']);
        if ($batches->isEmpty()) {
            return 0;
        }

        $ids = $batches->pluck('id')->map(fn ($id) => (int) $id)->all();
        $posted = $this->ledger->batchPosted($storeId, $ids);
        $starts = [];
        foreach ($batches as $batch) {
            $starts[(int) $batch->id] = CarbonImmutable::parse((string) $batch->started_at, 'UTC');
        }
        $history = $this->books->history($storeId, min($starts), max($starts));

        // Per batch: the state the postings were computed from, and the postings
        $plan = [];
        foreach ($batches as $batch) {
            $id = (int) $batch->id;
            $state = $posted[$id] ?? ['quantity' => '0', 'postings' => 0];
            $produced = BigDecimal::of((string) $batch->quantity_produced);
            $more = $produced->minus($state['quantity']);
            if (!$more->isPositive()) {
                continue;
            }
            $book = $history->at($starts[$id], (int) $batch->branch_id);
            $quantities = Consumption::quantities((new Consumption($book))->batch((int) $batch->product_id, $batch->product_variant_id !== null ? (int) $batch->product_variant_id : null, $more));
            ksort($quantities);
            $postings = [];
            foreach ($quantities as $ingredientId => $quantity) {
                if (!LineStock::fits($quantity)) {
                    Log::warning('A batch\'s consumption does not fit stock_movements: not deducted', ['store_id' => $storeId, 'batch_id' => $id, 'ingredient_id' => $ingredientId, 'quantity' => $quantity]);

                    continue;
                }
                $postings[] = StockPosting::batchOpen((int) $batch->branch_id, (int) $ingredientId, $quantity, $id, $starts[$id], (int) $state['postings'], $produced->toScale(3, RoundingMode::HalfUp)->__toString(), LineStock::unitCost($book, (int) $ingredientId));
            }
            if ($postings !== []) {
                $plan[$id] = ['state' => $state, 'postings' => $postings];
            }
        }

        $post = function (array $plan) use ($storeId): int {
            if ($plan === []) {
                return 0;
            }

            return (int) $this->ledger->locked($storeId, function () use ($storeId, $plan) {
                // Under the lock: a batch another worker has posted for meanwhile is left to the next run
                $now = $this->ledger->batchPosted($storeId, array_keys($plan));
                $postings = [];
                foreach ($plan as $id => $entry) {
                    $state = $now[$id] ?? ['quantity' => '0', 'postings' => 0];
                    if ((int) $state['postings'] === (int) $entry['state']['postings'] && BigDecimal::of((string) $state['quantity'])->isEqualTo((string) $entry['state']['quantity'])) {
                        $postings = [...$postings, ...$entry['postings']];
                    }
                }

                return $postings === [] ? 0 : count($this->ledger->post($storeId, $postings));
            });
        };

        return $this->each($storeId, $plan, $post, 'batch');
    }

    /**
     * Gives back the ingredients of the lines on paid bills of the shifts $shiftIds (the cost sweeper's own set) that
     * were voided after they were deducted and never reached the kitchen. Returns the number of ledger rows written.
     *
     * @param  list<int>  $shiftIds
     */
    public function returns(int $storeId, array $shiftIds): int
    {
        if ($shiftIds === []) {
            return 0;
        }
        $movement = fn (StockMovementKind $kind) => fn (Builder $rows) => $rows->selectRaw('1')->from('stock_movements as m')
            ->where('m.source_type', StockMovement::SOURCE_ORDER_ITEM)->whereColumn('m.source_id', 'oi.id')->where('m.kind', $kind->value);
        $ids = DB::table('order_bills as b')
            ->join('order_bill_items as bi', 'bi.bill_id', '=', 'b.id')
            ->join('order_items as oi', 'oi.id', '=', 'bi.order_item_id')
            ->where('b.store_id', $storeId)
            ->whereIn('b.shift_id', $shiftIds)
            ->where('b.status', BillStatus::PAID->value)
            ->whereNotNull('oi.voided_at')
            ->whereNull('oi.sent_at')
            ->whereNull('oi.combo_parent_id')
            ->whereExists($movement(StockMovementKind::SALE))
            ->whereNotExists($movement(StockMovementKind::RETURN))
            ->distinct()->limit(self::RETURNS_BATCH)->pluck('oi.voided_at', 'oi.id')->all();
        if ($ids === []) {
            return 0;
        }

        $sales = $this->ledger->saleRows($storeId, array_map(fn ($id) => (int) $id, array_keys($ids)));
        // Per line: when it was voided, and the rows to negate
        $plan = [];
        foreach ($ids as $id => $voidedAt) {
            $rows = $sales->get((int) $id);
            if ($rows !== null && $rows->isNotEmpty()) {
                $plan[(int) $id] = ['at' => CarbonImmutable::parse((string) $voidedAt, 'UTC'), 'rows' => $rows->all()];
            }
        }

        $post = function (array $plan) use ($storeId): int {
            if ($plan === []) {
                return 0;
            }

            return (int) $this->ledger->locked($storeId, function () use ($storeId, $plan) {
                // Under the lock: a line another worker has returned meanwhile is not returned twice
                $returned = array_flip($this->ledger->returnedIds($storeId, array_keys($plan)));
                $postings = [];
                foreach ($plan as $id => $entry) {
                    if (!isset($returned[$id])) {
                        foreach ($entry['rows'] as $row) {
                            $postings[] = StockPosting::returned($row, $entry['at']);
                        }
                    }
                }

                return $postings === [] ? 0 : count($this->ledger->post($storeId, $postings));
            });
        };

        return $this->each($storeId, $plan, $post, 'return');
    }

    /**
     * Posts the whole plan in one transaction; when the database refuses it, entry by entry, each in its own (an
     * entry is all of one batch's or one line's rows: never a part of them). A refused entry is logged and left.
     *
     * @template T
     *
     * @param  array<int, T>  $plan  by batch id or order item id
     * @param  callable(array<int, T>): int  $post
     */
    private function each(int $storeId, array $plan, callable $post, string $what): int
    {
        try {
            return $post($plan);
        } catch (QueryException $e) {
            Log::warning("Stock sweep: the {$what} postings were refused together: posting one by one", ['store_id' => $storeId, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }

        $written = 0;
        foreach ($plan as $id => $entry) {
            try {
                $written += $post([$id => $entry]);
            } catch (QueryException $e) {
                Log::warning("Stock sweep: a {$what} posting was refused", ['store_id' => $storeId, 'source_id' => $id, 'error' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }

        return $written;
    }
}
