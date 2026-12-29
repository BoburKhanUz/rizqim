<?php

namespace App\Domain\Pos\Stock\Sweep;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostHistory;
use App\Domain\Pos\Costing\RecipeData;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\Consumption;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\RecipeTarget;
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
 * Wave A2 (ombor daftari, design 2): the stock passes of the cost sweeper that are not a sold line's own
 * deduction (that one is written with the line's cost row: CostSweeper::write). Called only by CostSweeper, from the
 * `reports` queue or the console: nothing on the sale, payment, close, receipt or sync path calls this. On the order
 * and batch tables it only reads; it writes through StockLedger alone, under the store's ledger lock.
 *
 * batches(): a qozon's ingredients leave the store room when it is filled. A batch is a menu_batches row whose
 * quantity_produced only grows (open, then top-ups), so the ledger is brought up to that total: what was produced
 * minus what was already posted for the batch (the highest source_quantity), times the unit recipe in force when the
 * batch was started, as `batch_open` rows (seq = the number of earlier postings, occurred_at = started_at). Write-offs
 * and closing move nothing. A batch whose dish had no recipe then follows the first recipe written after it was
 * started, and posts nothing until one is written (batchBook()). A batch started before the store's ledger went live
 * is never posted (liveSince()).
 *
 * returns(): a line voided AFTER it was deducted and before it ever reached the kitchen (a POS line, fire_mode IS NOT
 * NULL, with sent_at IS NULL: the test PosOrderService::cancelRefunded uses to give a qozon portion back) gets its
 * ingredients back: the exact negation of its `sale` rows, once. A line that was sent stays deducted (it was cooked),
 * and so does a line without a fire_mode (an online order's: in the kitchen from the start); a refund moves nothing.
 *
 * cookedVoids() (A3): a till line that reached the kitchen and was voided before it was paid is posted as `waste`
 * (CookedVoids: which lines, the cursor, the nightly repair). Never before A3 went live for the store (its first walk).
 *
 * wastedDeliveries() (K2-S6): an online order cancelled without restocking (its delivery failed) is posted as `waste`
 * (WastedDeliveries: which orders and lines, why once).
 *
 * The candidate reads of all run under the sweeper's statement_timeout (CostSweeper::reading), like the lines'.
 *
 * All are idempotent twice over: the state is read again under the lock before anything is written, and the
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
     * $since; none started before the store's ledger went live (liveSince()). Returns the number of ledger rows
     * written.
     */
    public function batches(int $storeId, CarbonImmutable $since): int
    {
        $now = CarbonImmutable::now('UTC');
        $batches = CostSweeper::reading(fn () => DB::table('menu_batches as mb')
            ->where('mb.store_id', $storeId)
            ->where(fn (Builder $recent) => $recent->whereNull('mb.closed_at')->orWhere('mb.started_at', '>=', $since->format('Y-m-d H:i:s')))
            // Only what the ledger is behind on (the ledger's unique key starts with source_type, source_id, kind)
            ->whereRaw('mb.quantity_produced > coalesce((select max(m.source_quantity) from stock_movements as m where m.source_type = ? and m.source_id = mb.id and m.kind = ?), 0)', [StockMovement::SOURCE_MENU_BATCH, StockMovementKind::BATCH_OPEN->value])
            ->orderBy('mb.id')
            ->get(['mb.id', 'mb.branch_id', 'mb.product_id', 'mb.product_variant_id', 'mb.quantity_produced', 'mb.started_at']));
        if ($batches->isEmpty()) {
            return 0;
        }
        // None started before the ledger went live. Wave S: that moment is read only when a batch is behind (a run
        // with nothing to post, nearly every one, does not ask the ledger for it), and the same rule is applied here
        $live = $this->liveSince($storeId, $now)->startOfSecond();
        $batches = $batches->filter(fn (object $batch) => CarbonImmutable::parse((string) $batch->started_at, 'UTC')->greaterThanOrEqualTo($live))->values();
        if ($batches->isEmpty()) {
            return 0;
        }

        $ids = $batches->pluck('id')->map(fn ($id) => (int) $id)->all();
        $posted = $this->ledger->batchPosted($storeId, $ids);
        $starts = [];
        foreach ($batches as $batch) {
            $starts[(int) $batch->id] = CarbonImmutable::parse((string) $batch->started_at, 'UTC');
        }
        // Up to now: a qozon started before its dish had a recipe follows the first version written after (S4)
        $history = $this->books->history($storeId, min($starts), max($now, max($starts)));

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
            $book = $this->batchBook($history, $starts[$id], (int) $batch->branch_id, (int) $batch->product_id, $batch->product_variant_id !== null ? (int) $batch->product_variant_id : null);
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
     * Money review S2: the moment the store's stock ledger went live: the earliest event of its first posting (the
     * opening count typed as a stock-in: that moment; a first sweep: the earliest sale or qozon start it posted). A
     * qozon started before that left the store room before the ledger knew the store: deducting it later (the daily
     * catch-up looks 35 days back) would take from the opening balance what was never in it. Such a qozon is never
     * posted, its later top-ups neither.
     *
     * A store without a ledger row yet: the five-minute window (CostSweeper::LOOKBACK_HOURS), whatever the run: the
     * catch-up reaches no further back for it than the regular run does.
     */
    private function liveSince(int $storeId, CarbonImmutable $now): CarbonImmutable
    {
        $first = null;
        // Per branch, on the index (store_id, branch_id, posted_at): its first posting, and the events of that posting
        foreach (DB::table('branches')->where('store_id', $storeId)->pluck('id') as $branchId) {
            $rows = fn () => DB::table('stock_movements')->where('store_id', $storeId)->where('branch_id', $branchId);
            $posted = $rows()->min('posted_at');
            if ($posted === null) {
                continue;
            }
            $occurred = $rows()->where('posted_at', $posted)->min('occurred_at');
            foreach ([(string) $posted, (string) ($occurred ?? $posted)] as $moment) {
                $first = $first === null || $moment < $first ? $moment : $first;
            }
        }

        return $first !== null ? CarbonImmutable::parse($first, 'UTC') : $now->subHours(CostSweeper::LOOKBACK_HOURS);
    }

    /**
     * The book a qozon is deducted by: the one in force when it was started. Money review S4: when its dish had no
     * recipe at all then (the qozon was opened before anybody wrote one), the book of the first moment a recipe of
     * the dish (or of the batch's variant) existed, so that the qozon and its top-ups are deducted once the recipe
     * is written, always by that same first version. The rows still say the qozon left when it was started.
     */
    private function batchBook(CostHistory $history, CarbonImmutable $startedAt, int $branchId, int $productId, ?int $variantId): CostBook
    {
        $book = $history->at($startedAt, $branchId);
        if ($book->recipe(RecipeTarget::PRODUCT, $productId) !== null || ($variantId !== null && $book->recipe(RecipeTarget::VARIANT, $variantId) !== null)) {
            return $book;
        }
        $keys = [RecipeData::key(RecipeTarget::PRODUCT, $productId), ...($variantId !== null ? [RecipeData::key(RecipeTarget::VARIANT, $variantId)] : [])];
        $first = $history->firstRecipeAfter($startedAt, $keys);

        return $first === null ? $book : $history->at(CarbonImmutable::createFromTimestampUTC($first), $branchId);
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
        $ids = CostSweeper::reading(fn () => DB::table('order_bills as b')
            ->join('order_bill_items as bi', 'bi.bill_id', '=', 'b.id')
            ->join('order_items as oi', 'oi.id', '=', 'bi.order_item_id')
            ->where('b.store_id', $storeId)
            ->whereIn('b.shift_id', $shiftIds)
            ->where('b.status', BillStatus::PAID->value)
            ->whereNotNull('oi.voided_at')
            // Never reached the kitchen: a POS line (it has a fire_mode) that was not sent. A line without a
            // fire_mode (an online order's) is in the kitchen from the start (OrderItem::isSent()): it stays deducted
            ->whereNull('oi.sent_at')
            ->whereNotNull('oi.fire_mode')
            ->whereNull('oi.combo_parent_id')
            ->whereExists($movement(StockMovementKind::SALE))
            ->whereNotExists($movement(StockMovementKind::RETURN))
            ->distinct()->limit(self::RETURNS_BATCH)->pluck('oi.voided_at', 'oi.id')->all());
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
     * A3 (design 3.4): the cooked voids of the store, as `waste` rows. $repairSince null: the five-minute run, forward
     * from the store's cursor. A moment (the nightly catch-up, a repair with --from): every sent-and-voided line since
     * then that has no ledger row. Returns the number of ledger rows written.
     */
    public function cookedVoids(int $storeId, ?CarbonImmutable $repairSince = null): int
    {
        $now = CarbonImmutable::now('UTC');
        // Resolved when the pass runs: a pass that cannot even be built fails as a pass (CostSweeper::stockPass)
        $voids = app(CookedVoids::class);

        return $repairSince !== null ? $voids->repair($storeId, $repairSince, $now) : $voids->walk($storeId, $now);
    }

    /**
     * K2-S6: the food of the orders cancelled since $since that nothing was given back for (a failed delivery), as `waste`
     * rows. Returns the number of ledger rows written. Under the store's lock the ledger is asked again: a line another
     * worker posted meanwhile, or the cost sweeper took as a `sale`, is left alone. Then the foods of an order that another one
     * left the store after, since $since: they were cooked beside the one the order ended with (its sale is no reason to leave them out).
     */
    public function wastedDeliveries(int $storeId, CarbonImmutable $since): int
    {
        $post = fn (int $seq) => fn (array $plan): int => (int) $this->ledger->locked($storeId, function () use ($storeId, $plan, $seq) {
            $ids = array_keys($plan);
            $owed = array_diff_key($plan, array_flip($this->ledger->wastedIds($storeId, $ids, $seq)), $seq === 0 ? $this->ledger->saleRows($storeId, $ids)->all() : []);

            return $owed === [] ? 0 : count($this->ledger->post($storeId, array_merge(...array_values($owed))));
        });

        $written = 0;
        // Resolved when the pass runs, as the cooked voids'
        $wasted = app(WastedDeliveries::class);
        // One read of the audit for both: a run with neither, nearly every one, asks nothing more
        $orders = $wasted->orders($storeId, $since);
        foreach ($orders['cancelled'] !== [] ? $wasted->plans($storeId, $since) : [] as $plan) {
            $written += $this->each($storeId, $plan, $post(0), 'wasted delivery');
        }
        foreach ($wasted->replaced($storeId, $orders['replaced']) as $seq => $plan) {
            $written += $this->each($storeId, $plan, $post($seq), 'replaced food');
        }

        return $written;
    }

    /**
     * Wave R: the cooked voids the five-minute run still leaves to settle, posted now (CookedVoids::unsettled: why
     * that is safe). Only for a stock count about to be reviewed or approved; the cursor of the walk does not move.
     * Returns the number of ledger rows written.
     */
    public function unsettledCookedVoids(int $storeId): int
    {
        return app(CookedVoids::class)->unsettled($storeId, CarbonImmutable::now('UTC'));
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
