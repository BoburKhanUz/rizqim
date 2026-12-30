<?php

namespace App\Domain\Pos\Costing\Sweep;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\CostResult;
use App\Domain\Pos\Costing\SoldLineCost;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Domain\Pos\Stock\Consumption;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Domain\Pos\Stock\Sweep\LineStock;
use App\Domain\Pos\Stock\Sweep\StockSweep;
use App\Enums\CostStatus;
use App\Enums\MenuUnit;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\OrderItemCost;
use App\Models\Store;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Wave A1 (tannarx kartasi, design 3.2): writes what the sold lines of ONE store cost into order_item_costs, after
 * the sale, from the `reports` queue (App\Jobs\CostSoldLines) or the console (`costing:sweep`). Nothing on the sale,
 * payment, close, receipt or sync path calls this or queues it; on the order tables it only reads (plain selects, no
 * row locks, under statement_timeout); it writes its own table and, since A2, the stock ledger (see the end).
 *
 * Which lines ("the sale is final"), by indexes that exist already and stay inside the store:
 * - the lines on a PAID bill of the store's recent shifts: pos_shifts (branch_id, business_date) / (branch_id,
 *   status) -> order_bills (shift_id, status) -> order_bill_items (bill_id, order_item_id) -> order_items (id).
 *   Recent = a business day within the lookback, or a shift that is still open (a long banquet tab is found by the
 *   shift it was PAID in, not by when it was opened). The same line set as the accountant's workbook.
 *   A bill that waits only for its receipt (CoveredOrders::sold) is taken once its shift is closed. In the open shift its
 *   money given back whole still undoes the sale: the bill is void, its lines are changed, moved or voided like any unpaid
 *   ones, and what was deducted for them would have to be put back. Until then the reports show it as revenue with its
 *   cost pending: no profit of it is counted, false or true;
 * - the lines of a delivered online order, refunded since or not, whose money is in no shift (the profit report's own online
 *   part, DayReport::onlineScopes, and the refunded ones it leaves out: a non-POS channel, no payment on a shift): orders (store_id, status, created_at) -> order_items
 *   (order_id).
 * Each without a row in order_item_costs yet (anti-join on its primary key). Not a deleted or voided line, and not
 * the kitchen line of a combo's part: the combo line carries the sum of its parts.
 *
 * What a line cost: CostCalculator on the recipe versions and prices in force at the line's SALE INSTANT (instant()),
 * so a recipe or a price changed after the sale never changes a line. A line that has a row is never looked at
 * again: a refund does not touch it (the food was served), and a line sold before its dish had a recipe stays
 * `no_recipe`.
 *
 * LIMIT (money review S5): only recipes and prices are versioned. The variant's batch_consumption and unit, its
 * dish, and an ingredient's kind and base unit are read as they are WHEN THE SWEEP RUNS (CostBooks::history). A run
 * minutes after the sale sees what the sale saw; a late run (an outage, the daily catch-up, a repair with --from)
 * that follows a change of one of those costs the line by the new value. So a late run is not guaranteed to write
 * what an on-time run would have written.
 *
 * Same-second ties (N2): instants have one-second resolution. A price or a recipe version that starts in the very
 * second of the sale counts as in force for it (effective_from / valid_from <= the sale's second).
 *
 * Windows: the five-minute run looks LOOKBACK_HOURS / ONLINE_LOOKBACK_HOURS back; once a day a catch-up run
 * (`costing:sweep --catch-up`) looks CATCH_UP_DAYS back, for what an outage of the queue, a bill paid late in an old
 * shift or an order delivered a week after it was placed left behind. The profit report calls a line without a row
 * "pending" only inside that catch-up window (pendingSince()).
 *
 * Statuses written: `costed`; `partial` (an ingredient had no price: the figures are the priced part only; also a
 * line whose figures do not fit the columns, written WITHOUT figures: see fitted()); `no_recipe` (unit_cost and
 * cost_total are null).
 *
 * One line never stops the store (money review S1): figures that do not fit are not written, and a batch the
 * database refuses is written row by row, each in its own savepoint; a row that is refused even without figures is
 * logged and left (the run ends when a batch brings nothing new).
 *
 * Wave A2 (ombor daftari, design D2: one pass, one anchor). The same run deducts stock:
 * - a line's cost row and its `sale` movements (LineStock: what the line takes from the store room, by the recipes of
 *   its sale instant) are written in ONE transaction under the store's ledger lock (StockLedger::locked). "Has a cost
 *   row" is "was deducted": there is no second candidate query. A line without a recipe, or of an order without a
 *   branch, has a cost row and no movement. In the row-by-row fallback a line's cost row and its movements still share
 *   a transaction: both are written or neither. The one exception (money review S3): a line whose movements the
 *   database refuses for an integrity reason, twice, gets its cost row alone and an error in the log (write());
 * - the price of a raw ingredient is the later of the branch's moving average and the journal price at the sale
 *   instant (CostHistory::at with the branch); `cost_source` says which the line's cost came from: `ledger_average`,
 *   `recipe_price` or `mixed`. A store that never enters stock-in keeps its A1 figures;
 * - a line whose cost row was removed for a repair but whose movements are in the ledger is costed again and NOT
 *   deducted twice;
 * - before the lines, the store's batches (qozon) are brought up to what they produced, and after them the lines
 *   voided after deduction and never sent to the kitchen get their ingredients back (StockSweep). A failure of
 *   either pass is logged and never stops the costing;
 * - A3: last, the till lines that reached the kitchen and were voided unpaid are posted as `waste` (CookedVoids: a
 *   cursor of its own, no cost row). A failure is logged and never stops the costing either;
 * - K2-S6: after them, the online orders cancelled without restocking (a failed delivery) are posted as `waste`
 *   (WastedDeliveries; no cost row either: an online order is costed when it is delivered, and only then).
 * It writes to its own table and through StockLedger only; the sale path stays untouched (SalePathUntouchedTest).
 */
final class CostSweeper
{
    /** A bill paid in a shift of a business day this far back (or in a shift still open) is looked at */
    public const LOOKBACK_HOURS = 72;

    /** A delivered online order placed this far back is looked at (an order placed for a later day) */
    public const ONLINE_LOOKBACK_HOURS = 168;

    /** The daily catch-up run looks this many days back; an uncosted line older than that is no longer "pending" */
    public const CATCH_UP_DAYS = 35;

    /** A line created at most this long after its order came with the order (one sync, one request) */
    public const SAME_SYNC_SECONDS = 10;

    /** order_item_costs: quantity decimal(12,3); unit_cost decimal(14,4); modifiers_cost and cost_total decimal(12,2) */
    private const MAX_QUANTITY = '999999999.999';

    private const MAX_MONEY = '9999999999.99';

    public const BATCH = 500;

    /** At most this many batches in one run; the next run (five minutes later) goes on */
    public const MAX_BATCHES = 40;

    public const STATEMENT_TIMEOUT_MS = 5000;

    /**
     * How far behind the line's row an offline order's own clock may be and still be believed (the till keeps
     * offline sales at most this long: PosSyncApplier::DEVICE_TIME_MAX_AGE_HOURS).
     */
    public const OFFLINE_MAX_AGE_HOURS = 48;

    /** @var array{movements: int, batch_postings: int, returns: int} what the last sweep() wrote to the stock ledger */
    private array $stock = ['movements' => 0, 'batch_postings' => 0, 'returns' => 0];

    /** @var array<string, list<int>> the shift ids of this sweep() by "store:since": read once, used by the lines and the returns pass */
    private array $shifts = [];

    /** @var array<int, true> order item ids the last write() left alone: the ledger holds them as `waste` (store()) */
    private array $wasted = [];

    public function __construct(
        private readonly CostBooks $books,
        private readonly StockLedger $ledger,
        private readonly StockSweep $stockSweep,
    ) {}

    /**
     * The ledger rows the last sweep() wrote: `sale` rows of the lines it costed, `batch_open` rows, `return` rows.
     *
     * @return array{movements: int, batch_postings: int, returns: int}
     */
    public function stock(): array
    {
        return $this->stock;
    }

    /**
     * @param  CarbonInterface|null  $from  a repair: look back to this moment instead of the lookback windows
     * @return array{lines: int, costed: int, partial: int, no_recipe: int, batches: int, more: bool}
     */
    public function sweep(int $storeId, ?CarbonInterface $from = null, int $maxBatches = self::MAX_BATCHES): array
    {
        $done = ['lines' => 0, 'costed' => 0, 'partial' => 0, 'no_recipe' => 0, 'batches' => 0, 'more' => false];
        $this->stock = ['movements' => 0, 'batch_postings' => 0, 'returns' => 0];
        $this->shifts = [];
        // A store that never wrote a recipe has nothing to cost: its report shows 0 % coverage
        if (!$this->books->storeHasRecipes($storeId)) {
            return $done;
        }

        $now = CarbonImmutable::now('UTC');
        $paidSince = $from !== null ? CarbonImmutable::instance($from)->utc() : $now->subHours(self::LOOKBACK_HOURS);
        $placedSince = $from !== null ? CarbonImmutable::instance($from)->utc() : $now->subHours(self::ONLINE_LOOKBACK_HOURS);

        // A2: the qozons first (their ingredients left when they were filled), the voided lines last
        $this->stockPass('batches', $storeId, fn () => $this->stock['batch_postings'] = $this->stockSweep->batches($storeId, $paidSince));
        $done = $this->lines($storeId, $paidSince, $placedSince, $now, $maxBatches, $done);
        // The shifts the lines pass read (wave S: one read a sweep; a run that read none, maxBatches 0, reads them here)
        $this->stockPass('returns', $storeId, fn () => $this->stock['returns'] = $this->stockSweep->returns($storeId, $this->shifts[self::shiftKey($storeId, $paidSince)] ?? self::reading(fn () => $this->shiftIds($storeId, $paidSince))));
        // A3: the lines that were cooked and voided unpaid leave the store room as waste (a run with a window: the repair)
        $this->stockPass('cooked voids', $storeId, fn () => $this->stockSweep->cookedVoids($storeId, $from !== null ? $paidSince : null));
        // K2-S6: so does the food of a delivery that failed and was cancelled (after the lines: a sale is a sale)
        $this->stockPass('wasted deliveries', $storeId, fn () => $this->stockSweep->wastedDeliveries($storeId, $paidSince));

        return $done;
    }

    /** A stock pass never stops the costing: what it could not do is logged and left for the next run. */
    private function stockPass(string $pass, int $storeId, callable $run): void
    {
        try {
            $run();
        } catch (\Throwable $e) {
            Log::error("Stock sweep: the {$pass} pass failed", ['store_id' => $storeId, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /**
     * The sold lines: their cost rows and their stock movements.
     *
     * @param  array{lines: int, costed: int, partial: int, no_recipe: int, batches: int, more: bool}  $done
     * @return array{lines: int, costed: int, partial: int, no_recipe: int, batches: int, more: bool}
     */
    private function lines(int $storeId, CarbonImmutable $paidSince, CarbonImmutable $placedSince, CarbonImmutable $now, int $maxBatches, array $done): array
    {
        $zone = null;
        $dayStarts = [];

        $previous = null;
        while ($done['batches'] < $maxBatches) {
            $ids = self::reading(fn () => $this->candidates($storeId, $paidSince, $placedSince));
            // Nothing left, or the same lines again (their rows could not be written): never loop on them
            if ($ids === [] || $ids === $previous) {
                return $done;
            }
            $previous = $ids;
            // Wave S: only a run that has lines to cost reads the store's zone and its branches' day starts
            if ($zone === null) {
                $zone = StoreTimezone::orDefault(DB::table('stores')->where('id', $storeId)->value('timezone'));
                $dayStarts = DB::table('branches')->where('store_id', $storeId)->pluck('business_day_starts_at', 'id')->all();
            }

            [$rows, $postings] = self::reading(fn () => $this->cost($storeId, $ids, $zone, $dayStarts, $now));
            $rows = $this->write($storeId, $rows, $postings);
            foreach ($rows as $row) {
                $done['lines']++;
                $done[$row['status']]++;
            }
            $done['batches']++;
            if (count($ids) < self::BATCH) {
                return $done;
            }
        }
        $done['more'] = true;

        return $done;
    }

    /** The moment since which the daily catch-up run looks (and the profit report calls an uncosted line pending). */
    public static function catchUpSince(?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? CarbonImmutable::now('UTC'))->utc()->subDays(self::CATCH_UP_DAYS)->startOfDay();
    }

    /**
     * The sale instant of a line, from stored columns only: the line's own creation time, or — for an order taken
     * offline — the moment the till's clock gave the order, when that lies in the OFFLINE_MAX_AGE_HOURS before the
     * line reached the server (a clock that is ahead, or wildly behind, is not believed).
     *
     * The till's clock is the ORDER's: it holds only for the lines that came with the order (created within
     * SAME_SYNC_SECONDS of it). A line added to the order later, online, was sold when it was created (there is no
     * per-line offline time; a line added offline in a later sync is costed at that sync's time).
     */
    public static function instant(?string $lineCreatedAt, ?string $offlineCreatedAt, ?string $orderCreatedAt): CarbonImmutable
    {
        $created = CarbonImmutable::parse($lineCreatedAt ?? $orderCreatedAt ?? '1970-01-01 00:00:00', 'UTC');
        if ($offlineCreatedAt === null) {
            return $created;
        }
        if ($lineCreatedAt !== null && $orderCreatedAt !== null
            && $created->greaterThan(CarbonImmutable::parse($orderCreatedAt, 'UTC')->addSeconds(self::SAME_SYNC_SECONDS))) {
            return $created;
        }
        $offline = CarbonImmutable::parse($offlineCreatedAt, 'UTC');

        return $offline->lessThanOrEqualTo($created) && $offline->greaterThanOrEqualTo($created->subHours(self::OFFLINE_MAX_AGE_HOURS)) ? $offline : $created;
    }

    /**
     * Up to BATCH ids of sold lines without a cost row: first those on paid bills, then those of delivered online
     * orders whose money is in no shift.
     *
     * @return list<int>
     */
    private function candidates(int $storeId, CarbonImmutable $paidSince, CarbonImmutable $placedSince): array
    {
        $ids = [];
        $shiftIds = $this->shiftIds($storeId, $paidSince);
        if ($shiftIds !== []) {
            $ids = $this->uncosted(DB::table('order_bills as b')
                ->join('order_bill_items as bi', 'bi.bill_id', '=', 'b.id')
                ->join('order_items as oi', 'oi.id', '=', 'bi.order_item_id')
                ->where('b.store_id', $storeId)
                ->whereIn('b.shift_id', $shiftIds)
                ->where(fn (Builder $sold) => $sold->where('b.status', BillStatus::PAID->value)
                    ->when(RefusedWaysOut::on(), fn (Builder $sold) => $sold->orWhere(fn (Builder $waiting) => $waiting
                        ->tap(fn (Builder $bills) => CoveredOrders::waiting($bills, 'b'))
                        ->whereNotIn('b.shift_id', fn (Builder $open) => $open->select('id')->from('pos_shifts')->where('store_id', $storeId)->where('status', ShiftStatus::OPEN->value))))), 'bi.order_item_id')
                ->distinct()->limit(self::BATCH)->pluck('oi.id')->map(fn ($id) => (int) $id)->all();
        }
        if (count($ids) >= self::BATCH) {
            return $ids;
        }

        $online = $this->uncosted(DB::table('orders as o')
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->where('o.store_id', $storeId)
            // K2-J: refunded too: only a delivered order becomes `refunded`, the food was served and nothing comes back. The reports leave
            // it out (their scope is the delivered ones), so its cost row counts in none of them
            ->whereIn('o.status', [OrderStatus::DELIVERED->value, OrderStatus::REFUNDED->value])
            ->where('o.created_at', '>=', $placedSince->format('Y-m-d H:i:s'))
            ->whereNull('o.deleted_at')
            // As in the online part of the reports (DayReport::onlineScopes): a non-POS channel without a payment on
            // a shift. An order paid at the till is found through its paid bills above; an online order with a bill
            // nobody paid is still an online sale for the profit report, so it is costed here
            ->whereNotIn('o.channel', array_values(array_map(fn (OrderChannel $channel) => $channel->value, array_filter(OrderChannel::cases(), fn (OrderChannel $channel) => $channel->isPos()))))
            ->whereNotExists(fn (Builder $paid) => $paid->selectRaw('1')->from('payments as p')
                ->whereColumn('p.order_id', 'o.id')->whereNotNull('p.shift_id')->whereIn('p.status', ['paid', 'refunded'])
                ->whereRaw("(p.status = 'paid' or not exists (select 1 from order_bills as vb where vb.id = p.bill_id and vb.status = 'void'))")))
            ->limit(self::BATCH - count($ids))->pluck('oi.id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([...$ids, ...$online]));
    }

    /**
     * The live, money-carrying lines of $query (alias oi) that have no cost row.
     *
     * $itemId (wave S): the column the cost row is looked up by, equal to oi.id in $query. The paid-bill read names
     * the bill item's order_item_id: the planner may then take the anti-join on order_item_costs' primary key (an
     * index-only probe) BEFORE it fetches the order_items row, so a run with nothing new never touches order_items.
     * With `oi.id` it must fetch every line of the window first (an anti-join's condition is not carried over the
     * equality). The same rows either way: bi.order_item_id = oi.id is the join.
     */
    private function uncosted(Builder $query, string $itemId = 'oi.id'): Builder
    {
        return $query
            ->whereNull('oi.deleted_at')
            ->whereNull('oi.voided_at')
            ->whereNull('oi.combo_parent_id')
            ->whereNotExists(fn (Builder $cost) => $cost->selectRaw('1')->from('order_item_costs as c')->whereColumn('c.order_item_id', $itemId));
    }

    /**
     * The store's shifts a bill may have been paid in since $since: by business day (a day of slack for the time
     * zone and the day's start), and every shift that is still open. Read once a sweep() (wave S): a shift opened
     * while the sweep runs is the next run's, five minutes later, as a bill paid while it runs is.
     *
     * @return list<int>
     */
    private function shiftIds(int $storeId, CarbonImmutable $since): array
    {
        $key = self::shiftKey($storeId, $since);
        if (isset($this->shifts[$key])) {
            return $this->shifts[$key];
        }
        $branchIds = DB::table('branches')->where('store_id', $storeId)->pluck('id')->all();
        if ($branchIds === []) {
            return $this->shifts[$key] = [];
        }

        return $this->shifts[$key] = DB::table('pos_shifts')
            ->where('store_id', $storeId)
            ->whereIn('branch_id', $branchIds)
            ->where(fn (Builder $recent) => $recent
                ->where('business_date', '>=', $since->subDay()->toDateString())
                ->orWhere('status', ShiftStatus::OPEN->value))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private static function shiftKey(int $storeId, CarbonImmutable $since): string
    {
        return $storeId . ':' . $since->getTimestamp();
    }

    /**
     * The order_item_costs rows of the lines $ids, and what each line takes from the store room (its `sale`
     * postings, by order item id; a line that takes nothing has no entry).
     *
     * @param  list<int>  $ids
     * @param  array<int|string, mixed>  $dayStarts  branch id => business_day_starts_at
     * @return array{0: list<array<string, mixed>>, 1: array<int, list<StockPosting>>}
     */
    private function cost(int $storeId, array $ids, string $zone, array $dayStarts, CarbonImmutable $now): array
    {
        $columns = ['oi.id', 'oi.order_id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.combo_parent_id', 'oi.batch_id', 'oi.created_at'];
        $lines = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            // The store is named again: a line of another store's order is never costed with this store's recipes
            ->where('o.store_id', $storeId)
            ->whereIn('oi.id', $ids)
            ->whereNull('oi.combo_parent_id')
            ->orderBy('oi.id')
            ->get([...$columns, 'o.branch_id', 'o.business_date', 'o.offline_created_at', 'o.created_at as order_created_at']);
        if ($lines->isEmpty()) {
            return [[], []];
        }

        // The kitchen lines of the combos' parts (index order_items.combo_parent_id): a combo costs what they cost
        $parts = DB::table('order_items as oi')
            ->whereIn('oi.combo_parent_id', $lines->pluck('id')->all())
            ->whereNull('oi.deleted_at')
            ->whereNull('oi.voided_at')
            ->orderBy('oi.id')
            ->get($columns)
            ->groupBy('combo_parent_id');

        $instants = [];
        foreach ($lines as $line) {
            $instants[(int) $line->id] = self::instant($line->created_at, $line->offline_created_at, $line->order_created_at);
        }
        $history = $this->books->history($storeId, min($instants), max($instants));

        $rows = [];
        $postings = [];
        foreach ($lines as $line) {
            $instant = $instants[(int) $line->id];
            $branchId = $line->branch_id !== null ? (int) $line->branch_id : null;
            // The book of the line's own branch: its moving average where it has one, else the journal price
            $book = $history->at($instant, $branchId);
            $calculator = new CostCalculator($book);
            $consumption = new Consumption($book);
            [$cost, $taken, $priced] = $parts->has($line->id)
                ? self::combo($calculator, $consumption, $parts->get($line->id)->all(), (string) $line->quantity)
                : self::line($calculator, $consumption, $line);
            // Stock is kept per branch: a line of an order without one is costed and not deducted
            if ($branchId !== null) {
                $moves = LineStock::postings($book, $branchId, (int) $line->id, $instant, $taken);
                if ($moves !== []) {
                    $postings[(int) $line->id] = $moves;
                }
            }

            // An online order has no business day: the one it was PLACED on (as the profit report groups it), by its
            // branch's day start (02:00 with a 05:00 start is still yesterday)
            $placed = $line->order_created_at !== null ? CarbonImmutable::parse($line->order_created_at, 'UTC') : $instant;
            $rows[] = self::fitted([
                'order_item_id' => (int) $line->id,
                'order_id' => (int) $line->order_id,
                'store_id' => $storeId,
                'branch_id' => $branchId,
                'product_variant_id' => $line->product_variant_id !== null ? (int) $line->product_variant_id : null,
                'business_date' => $line->business_date !== null
                    ? (string) $line->business_date
                    : PosSettings::businessDate($placed, $zone, PosSettings::timeOf($dayStarts[$line->branch_id ?? 0] ?? null)),
                'sold_at' => $instant->format('Y-m-d H:i:s'),
                'quantity' => (string) $line->quantity,
                'unit_cost' => $cost->unitCost,
                'modifiers_cost' => $cost->modifiersCost,
                'cost_total' => $cost->costTotal,
                'recipe_id' => $cost->recipeId,
                'status' => match ($cost->status) {
                    CostStatus::OK => OrderItemCost::COSTED,
                    CostStatus::PRICE_MISSING => OrderItemCost::PARTIAL,
                    CostStatus::NO_RECIPE => OrderItemCost::NO_RECIPE,
                },
                // Which prices the cost came from: the branch's average, the journal, or both
                'cost_source' => $book->costSource($priced),
                'computed_at' => $now->format('Y-m-d H:i:s'),
            ]);
        }

        return [$rows, $postings];
    }

    /**
     * The row as the table can hold it. Figures that do not fit the columns (a recipe written in kg instead of g
     * times a banquet's quantity) are not a cost anybody should read: the row is written as `partial` WITHOUT
     * figures, so its revenue is shown as not covered, the line is never tried again, and the store's other lines
     * are costed. Logged, so the recipe can be found.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function fitted(array $row): array
    {
        $fits = true;
        foreach (['unit_cost' => self::MAX_MONEY, 'modifiers_cost' => self::MAX_MONEY, 'cost_total' => self::MAX_MONEY] as $column => $max) {
            $fits = $fits && ($row[$column] === null || !BigDecimal::of((string) $row[$column])->abs()->isGreaterThan($max));
        }
        $fits = $fits && ($row['cost_total'] === null || !BigDecimal::of((string) $row['cost_total'])->isNegative());
        if (BigDecimal::of($row['quantity'])->abs()->isGreaterThan(self::MAX_QUANTITY)) {
            $fits = false;
            $row['quantity'] = BigDecimal::of($row['quantity'])->isNegative() ? '-' . self::MAX_QUANTITY : self::MAX_QUANTITY;
        }
        if ($fits) {
            return $row;
        }

        Log::warning('A sold line\'s cost does not fit order_item_costs: written without figures', [
            'store_id' => $row['store_id'], 'order_item_id' => $row['order_item_id'], 'recipe_id' => $row['recipe_id'],
            'unit_cost' => $row['unit_cost'], 'cost_total' => $row['cost_total'],
        ]);

        return self::withoutFigures($row);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function withoutFigures(array $row): array
    {
        return ['unit_cost' => null, 'modifiers_cost' => '0.00', 'cost_total' => null, 'status' => $row['status'] === OrderItemCost::NO_RECIPE ? OrderItemCost::NO_RECIPE : OrderItemCost::PARTIAL] + $row;
    }

    /**
     * Writes the rows and the lines' stock movements, and returns the rows that were written or were there already.
     * Idempotent: a line another worker has costed meanwhile keeps that row and its movements. The batch runs in ONE
     * transaction under the store's ledger lock (a savepoint inside an outer transaction), so a refusal does not
     * poison the caller's and never leaves a cost row without its movements. A refused batch is written line by
     * line, each line's cost row and movements in a transaction of their own (both or neither); a refused line once
     * more without its figures (its movements need no price). A line refused even then: when the refusal was an
     * integrity one (isIntegrityRefusal(): the same rows would be refused for ever) and the line has movements, its
     * cost row is written ALONE and an error is logged (the one case of a cost row without its deduction); after a
     * passing failure (a deadlock, a timeout) nothing is written and the next run takes the line whole.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, list<StockPosting>>  $postings  by order item id
     * @return list<array<string, mixed>>
     */
    private function write(int $storeId, array $rows, array $postings): array
    {
        if ($rows === []) {
            return [];
        }
        $this->wasted = [];
        try {
            $this->stock['movements'] += $this->ledger->locked($storeId, fn () => $this->store($storeId, $rows, $postings));

            return $this->kept($rows);
        } catch (QueryException $e) {
            Log::warning('A batch of cost rows was refused: writing row by row', ['store_id' => $storeId, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }

        $written = [];
        foreach ($rows as $row) {
            $refusal = null;
            foreach ([$row, self::withoutFigures($row)] as $attempt) {
                try {
                    $this->stock['movements'] += $this->ledger->locked($storeId, fn () => $this->store($storeId, [$attempt], $postings));
                    $written[] = $attempt;

                    continue 2;
                } catch (QueryException $e) {
                    $refusal = $e;
                    Log::warning('A cost row was refused', ['store_id' => $storeId, 'order_item_id' => $row['order_item_id'], 'error' => mb_substr($e->getMessage(), 0, 300)]);
                }
            }
            // Money review S3: a line whose MOVEMENTS the database refuses for good (an integrity rule) must not stay
            // uncosted for ever: its cost row is written alone, and the missing deduction is an error for a person
            if (isset($postings[(int) $row['order_item_id']]) && self::isIntegrityRefusal($refusal)) {
                foreach ([$row, self::withoutFigures($row)] as $attempt) {
                    try {
                        $this->ledger->locked($storeId, fn () => $this->store($storeId, [$attempt], []));
                        $written[] = $attempt;
                        Log::error('A sold line was costed WITHOUT its stock movements: the ledger refused them', [
                            'store_id' => $storeId, 'order_item_id' => $row['order_item_id'], 'error' => mb_substr($refusal->getMessage(), 0, 300),
                        ]);

                        continue 2;
                    } catch (QueryException $e) {
                        Log::warning('A cost row was refused without its movements too', ['store_id' => $storeId, 'order_item_id' => $row['order_item_id'], 'error' => mb_substr($e->getMessage(), 0, 300)]);
                    }
                }
            }
        }

        return $this->kept($written);
    }

    /**
     * The rows without the lines store() left alone because the ledger holds them as `waste`: nothing was written
     * for those.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function kept(array $rows): array
    {
        return $this->wasted === [] ? $rows : array_values(array_filter($rows, fn (array $row) => !isset($this->wasted[(int) $row['order_item_id']])));
    }

    /**
     * Whether the database refused the DATA (SQLSTATE class 22: data exception, 23: integrity constraint violation):
     * the same rows will be refused again. Anything else (a deadlock 40P01, a serialization failure 40001, a lock or
     * statement timeout 55P03 / 57014, a lost connection 08xxx) is of the moment: the next run tries the line whole.
     */
    private static function isIntegrityRefusal(QueryException $e): bool
    {
        $state = (string) ($e->errorInfo[0] ?? $e->getCode());

        return preg_match('/^(22|23)[0-9A-Z]{3}\z/', $state) === 1;
    }

    /**
     * Inside the store's ledger lock: the cost rows of the lines that have none yet, and their movements. Every
     * sweeper of the store waits for this lock, so what is read here cannot change before the commit:
     * - a line that has a cost row by now is left alone, row and movements (another worker was first);
     * - a line that has `sale` rows in the ledger but no cost row (the row was removed for a repair) gets its cost
     *   row back and is not deducted again;
     * - a line that has `waste` rows (wave S) is left alone, row and movements. The candidates were read without the
     *   lock: the line was paid and not voided then. Since then it was cancelled and a pass that does not wait for
     *   the settle window (CookedVoids::unsettled, before a stock count is approved) posted the plate as waste. A
     *   `sale` on top would take it from the store room twice. Only a voided line has such rows, and a voided line
     *   is never costed (candidates()): no cost row either, as when the void had come before the read. The reverse
     *   is CookedVoids::store(), which stands back from a line that has `sale` rows.
     * Returns the number of ledger rows written.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, list<StockPosting>>  $postings
     */
    private function store(int $storeId, array $rows, array $postings): int
    {
        $ids = array_map(fn (array $row) => (int) $row['order_item_id'], $rows);
        $costed = array_flip(DB::table('order_item_costs')->whereIn('order_item_id', $ids)->pluck('order_item_id')->map(fn ($id) => (int) $id)->all());
        $fresh = array_values(array_filter($rows, fn (array $row) => !isset($costed[(int) $row['order_item_id']])));
        if ($fresh === []) {
            return 0;
        }
        // One read on the ledger's unique key (source_type, source_id, kind)
        $wasted = array_flip($this->ledger->wastedIds($storeId, array_map(fn (array $row) => (int) $row['order_item_id'], $fresh)));
        if ($wasted !== []) {
            foreach (array_keys($wasted) as $id) {
                $this->wasted[(int) $id] = true;
            }
            Log::info('Cost sweep: lines voided and written off as waste since they were read are neither costed nor deducted', ['store_id' => $storeId, 'order_item_ids' => array_keys($wasted)]);
            $fresh = array_values(array_filter($fresh, fn (array $row) => !isset($wasted[(int) $row['order_item_id']])));
            if ($fresh === []) {
                return 0;
            }
        }
        // A plain insert: a row that is there after all raises, and the cost rows and movements roll back together
        DB::table('order_item_costs')->insert($fresh);

        $moving = array_values(array_filter(array_map(fn (array $row) => (int) $row['order_item_id'], $fresh), fn (int $id) => isset($postings[$id])));
        if ($moving === []) {
            return 0;
        }
        $deducted = $this->ledger->saleRows($storeId, $moving);
        $moves = [];
        foreach ($moving as $id) {
            if (!$deducted->has($id)) {
                $moves = [...$moves, ...$postings[$id]];
            }
        }

        return $moves === [] ? 0 : count($this->ledger->post($storeId, $moves));
    }

    /**
     * A plain line (its variant's recipe and its modifiers) or a daily set (its parts as sold): what it cost, what it
     * takes from the store room (Consumption::quantities) and the raw ingredients its cost was priced by.
     *
     * @return array{0: SoldLineCost, 1: array<int, string>, 2: list<int>}
     */
    private static function line(CostCalculator $calculator, Consumption $consumption, object $line): array
    {
        [$cost, $taken, $priced] = self::exact($calculator, $consumption, $line);

        return [$cost, Consumption::quantities($taken), $priced];
    }

    /**
     * line() before its quantities are rounded (a combo sums its parts exactly and rounds once).
     *
     * @return array{0: SoldLineCost, 1: array<int, \Brick\Math\BigRational>, 2: list<int>}
     */
    private static function exact(CostCalculator $calculator, Consumption $consumption, object $line): array
    {
        $none = new SoldLineCost(CostStatus::NO_RECIPE, null, '0.00', null, null);
        $setParts = LineStock::setParts($line->set_parts);
        if ($setParts !== []) {
            $cost = $calculator->soldParts($setParts, (string) $line->quantity);
            if ($cost->status !== CostStatus::NO_RECIPE || $line->product_variant_id === null) {
                return [$cost, ...LineStock::line($consumption, $line, true)];
            }
        }
        // A line whose variant is gone (or a hand-typed one) has nothing to be costed by
        if ($line->product_variant_id === null) {
            return [$none, [], []];
        }

        return [
            $calculator->soldLine((int) $line->product_variant_id, (string) $line->quantity, LineStock::modifiers($line->modifiers), MenuUnit::tryFrom((string) $line->unit)),
            ...LineStock::line($consumption, $line, false),
        ];
    }

    /**
     * A combo line: the sum of its parts' kitchen lines (each costed by its own recipe, with its modifiers; their
     * quantities already hold the combo's quantity). `costed` when every part is; `no_recipe` when no part has a
     * recipe; `partial` otherwise (the total is then the part that could be costed). Its consumption is the sum of
     * the parts' (a part served from a qozon gives nothing).
     *
     * @param  list<object>  $parts
     * @return array{0: SoldLineCost, 1: array<int, string>, 2: list<int>}
     */
    private static function combo(CostCalculator $calculator, Consumption $consumption, array $parts, string $quantity): array
    {
        $total = BigDecimal::zero();
        $modifiers = BigDecimal::zero();
        $missing = [];
        $withRecipe = 0;
        $complete = true;
        $taken = [];
        $priced = [];
        foreach ($parts as $part) {
            [$cost, $takes, $by] = self::exact($calculator, $consumption, $part);
            $taken[] = $takes;
            $priced = [...$priced, ...$by];
            $complete = $complete && $cost->status === CostStatus::OK;
            $missing = array_merge($missing, $cost->missing);
            if ($cost->costTotal === null) {
                continue;
            }
            $withRecipe++;
            $total = $total->plus($cost->costTotal);
            $modifiers = $modifiers->plus($cost->modifiersCost);
        }
        $taken = Consumption::quantities(...$taken);
        $priced = array_values(array_unique($priced));
        if ($withRecipe === 0) {
            return [new SoldLineCost(CostStatus::NO_RECIPE, null, '0.00', null, null), $taken, $priced];
        }

        $count = BigDecimal::of($quantity);

        return [new SoldLineCost(
            $complete ? CostStatus::OK : CostStatus::PRICE_MISSING,
            $count->isPositive() ? $total->dividedBy($count, CostResult::UNIT_SCALE, RoundingMode::HalfUp)->__toString() : null,
            $modifiers->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString(),
            $total->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString(),
            null,
            array_values(array_unique($missing)),
        ), $taken, $priced];
    }

    /**
     * $read in a transaction whose statements may run at most STATEMENT_TIMEOUT_MS (SET LOCAL: a pooled connection
     * keeps nothing of it; inside an outer transaction the earlier value is put back).
     *
     * @template T
     *
     * @param  callable(): T  $read
     * @return T
     */
    public static function reading(callable $read): mixed
    {
        if (DB::getDriverName() !== 'pgsql') {
            return $read();
        }

        return DB::transaction(function () use ($read) {
            // Wave S: a transaction of its own ends with the SET LOCAL: nothing to read first, nothing to put back
            if (DB::transactionLevel() === 1) {
                DB::statement('SET LOCAL statement_timeout = ' . self::STATEMENT_TIMEOUT_MS);

                return $read();
            }
            $previous = (string) DB::selectOne("SELECT current_setting('statement_timeout') AS v")->v;
            DB::statement('SET LOCAL statement_timeout = ' . self::STATEMENT_TIMEOUT_MS);
            $result = $read();
            DB::statement("SET LOCAL statement_timeout = '" . (preg_match('/^\d+\s*(us|ms|s|min|h|d)?\z/', $previous) === 1 ? $previous : '0') . "'");

            return $result;
        });
    }
}
