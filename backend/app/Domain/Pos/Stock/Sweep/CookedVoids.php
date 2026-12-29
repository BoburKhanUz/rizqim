<?php

namespace App\Domain\Pos\Stock\Sweep;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\Consumption;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\CostStatus;
use App\Enums\StockMovementKind;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Wave A3 (nazorat, design D6 and 3.4): the fourth pass of the stock sweep. A till line that reached the kitchen and
 * was voided before it was paid is cooked food nobody paid for: its ingredients leave the store room as `waste` rows
 * (source `order_item`, seq 0; reason "Pishgan taom bekor qilindi" in the waste report). Called only through
 * StockSweep::cookedVoids, from the `reports` queue or the console: nothing on the sale, void, payment, close,
 * receipt or sync path calls this. On the order tables it only reads; it writes through StockLedger, under the
 * store's ledger lock, and its own cursor row.
 *
 * Which lines: order_items of the store's orders with voided_at, sent_at and a fire_mode (a till line; an online
 * order's line has none: a cancelled online order is not known to be cooked, except the one whose delivery failed,
 * which is WastedDeliveries' own), not a combo's part (the combo line
 * carries its parts), of an order with a branch, not voided with restock (below), voided not before the floor (below),
 * and without a `sale` or a `waste` row in the ledger. A line that was paid and deducted and voided afterwards keeps
 * its `sale` row (the A2 rule) and is not waste.
 *
 * RESTOCKED LINES (design 3.4, risk 7; supervisor's decision). A manager may void a sent line with `restock: true`
 * ("it was not cooked yet"). The void writes that on the line, in the UPDATE that sets voided_at:
 * order_items.void_restock (PosOrderService; the value of the audit row's `restocked`). True: nothing was cooked and
 * an unpaid line was never deducted, so the line gives NOTHING here. False: it was cooked — waste. Null: a line
 * voided before the column existed (no backfill) — waste, the rule this pass had before it. order_items.stock_taken
 * is not used: it is null from the start for every variant outside the variant stock counter, so it cannot tell.
 *
 * THE FLOOR (supervisor's decision): no cooked void from before A3 went live for the store is ever posted, by the
 * walk or by the nightly repair. Go-live is the store's first walk: it makes the store's stock_sweep_cursors row,
 * and that row's created_at is the floor. A store whose ledger is weeks old gets none of its old voids written off.
 * Money review NIT5: the floor never moves. A row from before the column has no created_at: the first walk that
 * meets it writes its last write (updated_at) there, once; until then that is read as the floor. And the moment the
 * store's ledger went live is no part of it: for a store without a ledger row that moment follows the clock
 * (StockSweep::liveSince), which would carry the floor past voids the repair still owes.
 *
 * What is posted: Consumption of the line by the recipes in force when it was SENT (when it was cooked), by the same
 * rules as a sale (LineStock: a qozon portion gives its modifiers only, a daily set its parts, a combo the sum of its
 * SENT parts' kitchen lines; no recipe gives nothing), as StockPosting::cookedVoid: occurred_at = voided_at,
 * unit_cost from the book of sent_at and the line's branch. No order_item_costs row: the profit report is untouched.
 *
 * walk() (every five minutes): a line without a recipe writes no row, so rows alone cannot say "done". The pass
 * walks forward from the store's cursor (stock_sweep_cursors: the (voided_at, id) of the last line looked at) up to
 * now - SETTLE_SECONDS (a void commits within its request), at most BATCH lines a run, and moves the cursor in the
 * transaction of the postings. The first walk only makes the row; the walk after it starts at the floor.
 *
 * repair() (the nightly catch-up, or a repair with --from): reads the window again, by the ledger alone (no `waste`
 * row), for what the cursor walked past: a void whose transaction committed late, a line the database refused. It
 * never moves the cursor, never reaches back before the floor, and does nothing for a store no walk has visited.
 * unsettled() (before a stock count is reviewed or approved) is the same reading from the cursor up to NOW, the
 * settle window included, so that a count never adjusts for a void the ledger has not seen yet.
 * A line without a recipe never gets a row, so it is read again every night: a batch that has nothing to post does
 * not count against REPAIR_BATCHES (it costs one read), only against REPAIR_SCAN_BATCHES, so such lines cannot keep
 * the repair from the lines behind them.
 *
 * Idempotent twice over, like the other passes: the ledger is read again under the lock, and its unique key
 * (order_item, line, waste, ingredient, 0) refuses a second posting. A line the database refuses is logged and left
 * to the nightly run; it never holds the cursor or the other lines.
 */
final class CookedVoids
{
    /** At most this many voided lines are looked at in one five-minute run; the next run goes on */
    public const BATCH = 200;

    /** A void is looked at only this long after its voided_at: its transaction has committed by then */
    public const SETTLE_SECONDS = 120;

    /** The nightly run posts for at most this many batches of lines that have no waste row */
    public const REPAIR_BATCHES = 50;

    /** The nightly run reads at most this many batches in all, those with nothing to post (no recipe) included */
    public const REPAIR_SCAN_BATCHES = 1000;

    public function __construct(
        private readonly CostBooks $books,
        private readonly StockLedger $ledger,
    ) {}

    /**
     * The five-minute run: the next lines after the store's cursor. Returns the number of ledger rows written.
     */
    public function walk(int $storeId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('UTC');
        $until = $now->utc()->subSeconds(self::SETTLE_SECONDS)->startOfSecond();
        $cursor = $this->cursor($storeId);
        if ($cursor === null) {
            // The first walk: A3 goes live for the store now. Nothing voided before this moment is ever posted
            $at = $now->utc()->startOfSecond()->format('Y-m-d H:i:s');
            DB::transaction(fn () => DB::table('stock_sweep_cursors')->insertOrIgnore(['store_id' => $storeId, 'created_at' => $at, 'updated_at' => $at]));
            $cursor = $this->cursor($storeId);
        } elseif ($cursor->created_at === null && $cursor->updated_at !== null) {
            // A row from before created_at existed: its last write becomes its creation, once, before this walk
            // writes the row again (the floor must not follow updated_at)
            DB::transaction(fn () => DB::table('stock_sweep_cursors')->where('store_id', $storeId)->whereNull('created_at')->update(['created_at' => $cursor->updated_at]));
            $cursor = $this->cursor($storeId);
        }
        $floor = self::floor($cursor);
        if ($cursor !== null && $cursor->void_cursor_at !== null) {
            $from = [CarbonImmutable::parse((string) $cursor->void_cursor_at, 'UTC'), (int) ($cursor->void_cursor_id ?? 0)];
        } else {
            // No line looked at yet: no further back than the regular sweep looks
            $from = [$now->utc()->subHours(CostSweeper::LOOKBACK_HOURS)->startOfSecond(), 0];
        }
        // Nothing from before the floor; the line voided in that very second is in
        if ($floor === null || $from[0]->lessThan($floor)) {
            $from = [$floor ?? $now->utc()->startOfSecond(), 0];
        }
        if ($from[0]->greaterThan($until) || ($from[0]->equalTo($until) && $from[1] === PHP_INT_MAX)) {
            return 0;
        }

        $lines = CostSweeper::reading(fn () => $this->candidates($storeId, $from[0], $from[1], $until)->get());
        $last = $lines->last();
        // A full batch: the next run goes on after its last line. Else everything up to $until was looked at
        $next = $lines->count() >= self::BATCH && $last !== null
            ? [CarbonImmutable::parse((string) $last->voided_at, 'UTC')->format('Y-m-d H:i:s'), (int) $last->id]
            : [$until->format('Y-m-d H:i:s'), PHP_INT_MAX];

        // No line: nothing to plan (wave S: no read transaction for it), the cursor alone moves
        return $this->write($storeId, $lines->isEmpty() ? [] : CostSweeper::reading(fn () => $this->plan($storeId, $lines)), $next);
    }

    /**
     * The nightly run: every line voided since $since (and not before the floor) that has no ledger row. Returns the number
     * of ledger rows written.
     */
    public function repair(int $storeId, CarbonImmutable $since, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('UTC');
        $until = $now->utc()->subSeconds(self::SETTLE_SECONDS)->startOfSecond();
        // No walk has visited the store yet: A3 is not live for it, there is nothing to repair
        $floor = self::floor($this->cursor($storeId));
        if ($floor === null) {
            return 0;
        }

        return $this->catchUp($storeId, [($since->lessThan($floor) ? $floor : $since)->utc()->startOfSecond(), 0], $until);
    }

    /**
     * Before a stock count is reviewed or approved (StockCounts::sweepFirst, wave R): the cooked voids the walk has
     * not looked at yet, those of the last SETTLE_SECONDS included, up to $now. Returns the number of ledger rows
     * written.
     *
     * Why: a count's `expected` is the balance minus what happened after counted_at. A void from before the count
     * that the walk still leaves to settle is missing from the balance, so the approval would adjust the cooked food
     * away, and the walk would then post the same plate as `waste` stamped BEFORE the count: deducted twice.
     *
     * Why posting early is safe: the settle window only protects the CURSOR (it must not walk past a void whose
     * transaction has not committed). This pass never moves the cursor, so the walk and the nightly repair still
     * look at everything they would have looked at; what is posted here they skip by the ledger (candidates(),
     * store(), the unique key). A void this pass can read is committed, and voided_at and void_restock are written
     * by ONE statement (PosOrderService::void, cancel), never changed afterwards: there is no later "restock"
     * decision to wait for. Nothing from before the floor, and nothing for a store no walk has visited.
     *
     * Not covered: a void whose transaction is still open at this moment (milliseconds), and a line the cursor
     * walked past (the nightly repair's): docs/STOCK.md section 15.
     */
    public function unsettled(int $storeId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('UTC');
        $cursor = $this->cursor($storeId);
        $floor = self::floor($cursor);
        if ($cursor === null || $floor === null) {
            return 0;
        }
        // From where the walk stands (a walk that has looked at nothing yet: from the floor)
        $from = $cursor->void_cursor_at !== null
            ? [CarbonImmutable::parse((string) $cursor->void_cursor_at, 'UTC'), (int) ($cursor->void_cursor_id ?? 0)]
            : [$floor, 0];
        if ($from[0]->lessThan($floor)) {
            $from = [$floor, 0];
        }

        return $this->catchUp($storeId, $from, $now->utc()->startOfSecond());
    }

    /**
     * Posts every candidate after $from up to $until, batch by batch, by the ledger alone; the cursor is not moved.
     *
     * @param  array{0: CarbonImmutable, 1: int}  $from  the (voided_at, id) to read after
     */
    private function catchUp(int $storeId, array $from, CarbonImmutable $until): int
    {
        $written = 0;
        $posting = 0;
        for ($batch = 0; $batch < self::REPAIR_SCAN_BATCHES && $posting < self::REPAIR_BATCHES && !$from[0]->greaterThan($until); $batch++) {
            $lines = CostSweeper::reading(fn () => $this->candidates($storeId, $from[0], $from[1], $until)->get());
            if ($lines->isEmpty()) {
                break;
            }
            $plan = CostSweeper::reading(fn () => $this->plan($storeId, $lines));
            // A batch of lines that take nothing (no recipe) is passed without counting: it must not starve the rest
            if ($plan !== []) {
                $posting++;
                $written += $this->write($storeId, $plan, null);
            }
            if ($lines->count() < self::BATCH) {
                break;
            }
            $last = $lines->last();
            $from = [CarbonImmutable::parse((string) $last->voided_at, 'UTC'), (int) $last->id];
        }

        return $written;
    }

    /** The store's floor: no food cooked and given up before this moment is posted (null: no walk has visited the store). */
    public function liveSince(int $storeId): ?CarbonImmutable
    {
        return self::floor($this->cursor($storeId));
    }

    /** The store's cursor row; null: no walk has visited the store. */
    private function cursor(int $storeId): ?object
    {
        return DB::table('stock_sweep_cursors')->where('store_id', $storeId)->first(['void_cursor_at', 'void_cursor_id', 'created_at', 'updated_at']);
    }

    /**
     * The moment before which no cooked void is posted: the creation of the store's cursor row, which never changes
     * (a row from before that column, until a walk has written it: its last write). Null: no row, or a row that
     * says neither.
     */
    private static function floor(?object $cursor): ?CarbonImmutable
    {
        $created = $cursor === null ? null : ($cursor->created_at ?? $cursor->updated_at);

        return $created === null ? null : CarbonImmutable::parse((string) $created, 'UTC')->utc()->startOfSecond();
    }

    /**
     * The sent-and-voided till lines of the store after ($afterAt, $afterId) up to $until that the ledger does not
     * know, in (voided_at, id) order (the partial index order_items_voided_at_partial_index), at most BATCH. The
     * first position of a walk is ($floor, 0): the lines voided in that second are in.
     */
    private function candidates(int $storeId, CarbonImmutable $afterAt, int $afterId, CarbonImmutable $until): Builder
    {
        $at = $afterAt->format('Y-m-d H:i:s');

        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            // The store is named: a line of another store's order is never posted with this store's recipes
            ->where('o.store_id', $storeId)
            // Stock is kept per branch
            ->whereNotNull('o.branch_id')
            ->whereNotNull('oi.voided_at')
            ->whereNotNull('oi.sent_at')
            ->whereNotNull('oi.fire_mode')
            ->whereNull('oi.combo_parent_id')
            ->whereNull('oi.deleted_at')
            // Voided with restock: it was not cooked (null: voided before the mark existed, the old rule)
            ->where(fn (Builder $cooked) => $cooked->whereNull('oi.void_restock')->orWhere('oi.void_restock', false))
            ->where(fn (Builder $after) => $after->where('oi.voided_at', '>', $at)
                ->orWhere(fn (Builder $same) => $same->where('oi.voided_at', '=', $at)->where('oi.id', '>', $afterId)))
            ->where('oi.voided_at', '<=', $until->format('Y-m-d H:i:s'))
            // Sold and deducted (it keeps its sale row), or posted as waste already (seq 0: not food lost before it, WastedDeliveries)
            ->whereNotExists(fn (Builder $rows) => $rows->selectRaw('1')->from('stock_movements as m')
                ->where('m.source_type', StockMovement::SOURCE_ORDER_ITEM)->whereColumn('m.source_id', 'oi.id')->where('m.seq', 0)
                ->whereIn('m.kind', [StockMovementKind::SALE->value, StockMovementKind::WASTE->value]))
            ->orderBy('oi.voided_at')->orderBy('oi.id')
            ->limit(self::BATCH)
            ->select(['oi.id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.batch_id', 'oi.sent_at', 'oi.voided_at', 'o.branch_id']);
    }

    /**
     * What each line takes from the store room, as its `waste` postings by order item id. A line that takes nothing
     * (no recipe, a qozon portion without modifiers) has no entry.
     *
     * @param  Collection<int, \stdClass>  $lines
     * @return array<int, list<StockPosting>>
     */
    private function plan(int $storeId, Collection $lines): array
    {
        if ($lines->isEmpty()) {
            return [];
        }
        // The kitchen lines of the combos' parts that were sent (a part held back was not cooked)
        $parts = DB::table('order_items as oi')
            ->whereIn('oi.combo_parent_id', $lines->pluck('id')->all())
            ->whereNull('oi.deleted_at')
            ->whereNotNull('oi.sent_at')
            ->orderBy('oi.id')
            ->get(['oi.id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.batch_id', 'oi.combo_parent_id'])
            ->groupBy('combo_parent_id');

        $sent = [];
        foreach ($lines as $line) {
            $sent[(int) $line->id] = CarbonImmutable::parse((string) $line->sent_at, 'UTC');
        }
        $history = $this->books->history($storeId, min($sent), max($sent));

        $plan = [];
        foreach ($lines as $line) {
            $id = (int) $line->id;
            $branchId = (int) $line->branch_id;
            // The recipes and prices of the moment it was cooked, in the line's own branch
            $book = $history->at($sent[$id], $branchId);
            $postings = self::postings($storeId, $book, $branchId, $id, $parts->get($line->id)?->all() ?? [$line], CarbonImmutable::parse((string) $line->voided_at, 'UTC'));
            if ($postings !== []) {
                $plan[$id] = $postings;
            }
        }

        return $plan;
    }

    /**
     * The `waste` postings of one line of cooked food nobody paid for, by the book it was cooked with. $lines: the line
     * itself, or the kitchen lines of a combo's parts. K2-S6: the lines of a delivery that failed too (WastedDeliveries, which alone
     * gives a $seq: StockPosting::cookedVoid).
     *
     * @param  array<int, object>  $lines  order_items columns: product_variant_id, quantity, unit, modifiers, set_parts, batch_id
     * @return list<StockPosting>
     */
    public static function postings(int $storeId, CostBook $book, int $branchId, int $orderItemId, array $lines, CarbonImmutable $at, int $seq = 0): array
    {
        $calculator = new CostCalculator($book);
        $consumption = new Consumption($book);
        $quantities = Consumption::quantities(...array_map(fn (object $line) => self::taken($calculator, $consumption, $line), array_values($lines)));
        ksort($quantities);

        $postings = [];
        foreach ($quantities as $ingredientId => $quantity) {
            if (!LineStock::fits($quantity)) {
                Log::warning('A cooked void\'s consumption does not fit stock_movements: not written off', ['store_id' => $storeId, 'order_item_id' => $orderItemId, 'ingredient_id' => $ingredientId, 'quantity' => $quantity]);

                continue;
            }
            $postings[] = StockPosting::cookedVoid($branchId, (int) $ingredientId, $quantity, $orderItemId, $at, LineStock::unitCost($book, (int) $ingredientId), $seq);
        }

        return $postings;
    }

    /**
     * What one line (or one part of a combo) takes, exact: by its set parts when those have a recipe (or the line
     * has no variant), else by its variant and modifiers — the cost sweeper's own choice for a sold line.
     *
     * @return array<int, \Brick\Math\BigRational>
     */
    private static function taken(CostCalculator $calculator, Consumption $consumption, object $line): array
    {
        $setParts = LineStock::setParts($line->set_parts);
        if ($setParts !== [] && ($line->product_variant_id === null || $calculator->soldParts($setParts, (string) $line->quantity)->status !== CostStatus::NO_RECIPE)) {
            return LineStock::line($consumption, $line, true)[0];
        }

        return $line->product_variant_id === null ? [] : LineStock::line($consumption, $line, false)[0];
    }

    /**
     * Posts the plan and moves the cursor in ONE transaction under the store's ledger lock. When the database
     * refuses it: line by line, each in its own transaction (a line is all of its rows or none), then the cursor by
     * itself; a refused line is logged and left to the nightly run. Returns the number of ledger rows written.
     *
     * @param  array<int, list<StockPosting>>  $plan  by order item id
     * @param  array{0: string, 1: int}|null  $cursor  the position to move the store's cursor to (null: leave it)
     */
    private function write(int $storeId, array $plan, ?array $cursor): int
    {
        if ($plan === []) {
            // Nothing to post: the cursor alone, without the ledger lock (it never moves back: advance())
            if ($cursor !== null) {
                DB::transaction(fn () => $this->advance($storeId, $cursor));
            }

            return 0;
        }
        try {
            return (int) $this->ledger->locked($storeId, fn () => $this->store($storeId, $plan, $cursor));
        } catch (QueryException $e) {
            Log::warning('Stock sweep: the cooked void postings were refused together: posting one by one', ['store_id' => $storeId, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }

        $written = 0;
        foreach ($plan as $id => $postings) {
            try {
                $written += (int) $this->ledger->locked($storeId, fn () => $this->store($storeId, [$id => $postings], null));
            } catch (QueryException $e) {
                Log::warning('Stock sweep: a cooked void posting was refused', ['store_id' => $storeId, 'source_id' => $id, 'error' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }
        if ($cursor !== null) {
            DB::transaction(fn () => $this->advance($storeId, $cursor));
        }

        return $written;
    }

    /**
     * Inside the store's ledger lock: the postings of the lines the ledger still does not know (another worker may
     * have posted them meanwhile, or the line was sold and deducted), and the cursor.
     *
     * @param  array<int, list<StockPosting>>  $plan
     * @param  array{0: string, 1: int}|null  $cursor
     */
    private function store(int $storeId, array $plan, ?array $cursor): int
    {
        $known = array_flip(DB::table('stock_movements')
            ->where('store_id', $storeId)
            ->where('source_type', StockMovement::SOURCE_ORDER_ITEM)
            ->whereIn('source_id', array_keys($plan))
            ->where('seq', 0)
            ->whereIn('kind', [StockMovementKind::SALE->value, StockMovementKind::WASTE->value])
            ->distinct()->pluck('source_id')->map(fn ($id) => (int) $id)->all());
        $postings = [];
        foreach ($plan as $id => $rows) {
            if (!isset($known[$id])) {
                $postings = [...$postings, ...$rows];
            }
        }
        $written = $postings === [] ? 0 : count($this->ledger->post($storeId, $postings));
        if ($cursor !== null) {
            $this->advance($storeId, $cursor);
        }

        return $written;
    }

    /**
     * Moves the store's cursor forward to ($at, $id); a cursor that is already there or further is left alone.
     *
     * @param  array{0: string, 1: int}  $cursor
     */
    private function advance(int $storeId, array $cursor): void
    {
        $row = $this->cursor($storeId);
        if ($row !== null && $row->void_cursor_at !== null
            && [CarbonImmutable::parse((string) $row->void_cursor_at, 'UTC')->format('Y-m-d H:i:s'), (int) ($row->void_cursor_id ?? 0)] >= $cursor) {
            return;
        }
        DB::table('stock_sweep_cursors')->upsert(
            // created_at is written by an insert alone (the row is the walk's: walk()), never by the update
            [['store_id' => $storeId, 'void_cursor_at' => $cursor[0], 'void_cursor_id' => $cursor[1], 'created_at' => $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'), 'updated_at' => $now]],
            ['store_id'],
            ['void_cursor_at', 'void_cursor_id', 'updated_at'],
        );
    }
}
