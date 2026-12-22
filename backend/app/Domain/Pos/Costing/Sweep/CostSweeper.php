<?php

namespace App\Domain\Pos\Costing\Sweep;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\CostResult;
use App\Domain\Pos\Costing\SoldLineCost;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Pos\Shifts\ShiftStatus;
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
 * row locks, under statement_timeout) and its one write is an INSERT ... ON CONFLICT DO NOTHING into its own table.
 *
 * Which lines ("the sale is final"), by indexes that exist already and stay inside the store:
 * - the lines on a PAID bill of the store's recent shifts: pos_shifts (branch_id, business_date) / (branch_id,
 *   status) -> order_bills (shift_id, status) -> order_bill_items (bill_id, order_item_id) -> order_items (id).
 *   Recent = a business day within the lookback, or a shift that is still open (a long banquet tab is found by the
 *   shift it was PAID in, not by when it was opened). The same line set as the accountant's workbook;
 * - the lines of a delivered online order whose money is in no shift (DayReport::onlineScopes, the profit report's
 *   own online part: a non-POS channel, no payment on a shift): orders (store_id, status, created_at) -> order_items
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

    public function __construct(private readonly CostBooks $books) {}

    /**
     * @param  CarbonInterface|null  $from  a repair: look back to this moment instead of the lookback windows
     * @return array{lines: int, costed: int, partial: int, no_recipe: int, batches: int, more: bool}
     */
    public function sweep(int $storeId, ?CarbonInterface $from = null, int $maxBatches = self::MAX_BATCHES): array
    {
        $done = ['lines' => 0, 'costed' => 0, 'partial' => 0, 'no_recipe' => 0, 'batches' => 0, 'more' => false];
        // A store that never wrote a recipe has nothing to cost: its report shows 0 % coverage
        if (!$this->books->storeHasRecipes($storeId)) {
            return $done;
        }

        $now = CarbonImmutable::now('UTC');
        $paidSince = $from !== null ? CarbonImmutable::instance($from)->utc() : $now->subHours(self::LOOKBACK_HOURS);
        $placedSince = $from !== null ? CarbonImmutable::instance($from)->utc() : $now->subHours(self::ONLINE_LOOKBACK_HOURS);
        $zone = StoreTimezone::orDefault(DB::table('stores')->where('id', $storeId)->value('timezone'));
        $dayStarts = DB::table('branches')->where('store_id', $storeId)->pluck('business_day_starts_at', 'id')->all();

        $previous = null;
        while ($done['batches'] < $maxBatches) {
            $ids = $this->reading(fn () => $this->candidates($storeId, $paidSince, $placedSince));
            // Nothing left, or the same lines again (their rows could not be written): never loop on them
            if ($ids === [] || $ids === $previous) {
                return $done;
            }
            $previous = $ids;

            $rows = $this->write($this->reading(fn () => $this->cost($storeId, $ids, $zone, $dayStarts, $now)));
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
                ->where('b.status', BillStatus::PAID->value))
                ->distinct()->limit(self::BATCH)->pluck('oi.id')->map(fn ($id) => (int) $id)->all();
        }
        if (count($ids) >= self::BATCH) {
            return $ids;
        }

        $online = $this->uncosted(DB::table('orders as o')
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->where('o.store_id', $storeId)
            ->where('o.status', OrderStatus::DELIVERED->value)
            ->where('o.created_at', '>=', $placedSince->format('Y-m-d H:i:s'))
            ->whereNull('o.deleted_at')
            // The very online part of the reports (DayReport::onlineScopes): a non-POS channel without a payment on
            // a shift. An order paid at the till is found through its paid bills above; an online order with a bill
            // nobody paid is still an online sale for the profit report, so it is costed here
            ->whereNotIn('o.channel', array_values(array_map(fn (OrderChannel $channel) => $channel->value, array_filter(OrderChannel::cases(), fn (OrderChannel $channel) => $channel->isPos()))))
            ->whereNotExists(fn (Builder $paid) => $paid->selectRaw('1')->from('payments as p')
                ->whereColumn('p.order_id', 'o.id')->whereNotNull('p.shift_id')->whereIn('p.status', ['paid', 'refunded'])))
            ->limit(self::BATCH - count($ids))->pluck('oi.id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([...$ids, ...$online]));
    }

    /** The live, money-carrying lines of $query (alias oi) that have no cost row. */
    private function uncosted(Builder $query): Builder
    {
        return $query
            ->whereNull('oi.deleted_at')
            ->whereNull('oi.voided_at')
            ->whereNull('oi.combo_parent_id')
            ->whereNotExists(fn (Builder $cost) => $cost->selectRaw('1')->from('order_item_costs as c')->whereColumn('c.order_item_id', 'oi.id'));
    }

    /**
     * The store's shifts a bill may have been paid in since $since: by business day (a day of slack for the time
     * zone and the day's start), and every shift that is still open.
     *
     * @return list<int>
     */
    private function shiftIds(int $storeId, CarbonImmutable $since): array
    {
        $branchIds = DB::table('branches')->where('store_id', $storeId)->pluck('id')->all();
        if ($branchIds === []) {
            return [];
        }

        return DB::table('pos_shifts')
            ->where('store_id', $storeId)
            ->whereIn('branch_id', $branchIds)
            ->where(fn (Builder $recent) => $recent
                ->where('business_date', '>=', $since->subDay()->toDateString())
                ->orWhere('status', ShiftStatus::OPEN->value))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The order_item_costs rows of the lines $ids.
     *
     * @param  list<int>  $ids
     * @param  array<int|string, mixed>  $dayStarts  branch id => business_day_starts_at
     * @return list<array<string, mixed>>
     */
    private function cost(int $storeId, array $ids, string $zone, array $dayStarts, CarbonImmutable $now): array
    {
        $columns = ['oi.id', 'oi.order_id', 'oi.product_variant_id', 'oi.quantity', 'oi.unit', 'oi.modifiers', 'oi.set_parts', 'oi.combo_parent_id', 'oi.created_at'];
        $lines = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            // The store is named again: a line of another store's order is never costed with this store's recipes
            ->where('o.store_id', $storeId)
            ->whereIn('oi.id', $ids)
            ->whereNull('oi.combo_parent_id')
            ->orderBy('oi.id')
            ->get([...$columns, 'o.branch_id', 'o.business_date', 'o.offline_created_at', 'o.created_at as order_created_at']);
        if ($lines->isEmpty()) {
            return [];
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
        foreach ($lines as $line) {
            $instant = $instants[(int) $line->id];
            $calculator = new CostCalculator($history->at($instant));
            $cost = $parts->has($line->id)
                ? self::combo($calculator, $parts->get($line->id)->all(), (string) $line->quantity)
                : self::line($calculator, $line);

            // An online order has no business day: the one it was PLACED on (as the profit report groups it), by its
            // branch's day start (02:00 with a 05:00 start is still yesterday)
            $placed = $line->order_created_at !== null ? CarbonImmutable::parse($line->order_created_at, 'UTC') : $instant;
            $rows[] = self::fitted([
                'order_item_id' => (int) $line->id,
                'order_id' => (int) $line->order_id,
                'store_id' => $storeId,
                'branch_id' => $line->branch_id !== null ? (int) $line->branch_id : null,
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
                'cost_source' => OrderItemCost::SOURCE_RECIPE_PRICE,
                'computed_at' => $now->format('Y-m-d H:i:s'),
            ]);
        }

        return $rows;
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
     * Writes the rows (idempotent: a line another worker has costed meanwhile keeps that row) and returns those that
     * were written or were there already. The batch runs in its own transaction (a savepoint inside an outer one),
     * so a refusal does not poison the caller's; a refused batch is written row by row, a refused row once more
     * without its figures, and a row refused even then is logged and skipped.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function write(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        try {
            DB::transaction(fn () => DB::table('order_item_costs')->insertOrIgnore($rows));

            return $rows;
        } catch (QueryException $e) {
            Log::warning('A batch of cost rows was refused: writing row by row', ['store_id' => $rows[0]['store_id'], 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }

        $written = [];
        foreach ($rows as $row) {
            foreach ([$row, self::withoutFigures($row)] as $attempt) {
                try {
                    DB::transaction(fn () => DB::table('order_item_costs')->insertOrIgnore([$attempt]));
                    $written[] = $attempt;

                    continue 2;
                } catch (QueryException $e) {
                    Log::warning('A cost row was refused', ['store_id' => $row['store_id'], 'order_item_id' => $row['order_item_id'], 'error' => mb_substr($e->getMessage(), 0, 300)]);
                }
            }
        }

        return $written;
    }

    /** A plain line (its variant's recipe and its modifiers) or a daily set (its parts as sold). */
    private static function line(CostCalculator $calculator, object $line): SoldLineCost
    {
        $none = new SoldLineCost(CostStatus::NO_RECIPE, null, '0.00', null, null);
        $setParts = self::json($line->set_parts);
        if ($setParts !== []) {
            $parts = [];
            foreach ($setParts as $part) {
                if (is_array($part) && isset($part['variant_id'])) {
                    $parts[] = ['variant_id' => (int) $part['variant_id'], 'quantity' => $part['quantity'] ?? 1];
                }
            }
            $cost = $calculator->soldParts($parts, (string) $line->quantity);
            if ($cost->status !== CostStatus::NO_RECIPE || $line->product_variant_id === null) {
                return $cost;
            }
        }
        // A line whose variant is gone (or a hand-typed one) has nothing to be costed by
        if ($line->product_variant_id === null) {
            return $none;
        }

        $modifiers = [];
        foreach (self::json($line->modifiers) as $modifier) {
            if (is_array($modifier) && isset($modifier['id'])) {
                $modifiers[] = ['id' => (int) $modifier['id'], 'quantity' => $modifier['quantity'] ?? 1];
            }
        }

        return $calculator->soldLine((int) $line->product_variant_id, (string) $line->quantity, $modifiers, MenuUnit::tryFrom((string) $line->unit));
    }

    /**
     * A combo line: the sum of its parts' kitchen lines (each costed by its own recipe, with its modifiers; their
     * quantities already hold the combo's quantity). `costed` when every part is; `no_recipe` when no part has a
     * recipe; `partial` otherwise (the total is then the part that could be costed).
     *
     * @param  list<object>  $parts
     */
    private static function combo(CostCalculator $calculator, array $parts, string $quantity): SoldLineCost
    {
        $total = BigDecimal::zero();
        $modifiers = BigDecimal::zero();
        $missing = [];
        $withRecipe = 0;
        $complete = true;
        foreach ($parts as $part) {
            $cost = self::line($calculator, $part);
            $complete = $complete && $cost->status === CostStatus::OK;
            $missing = array_merge($missing, $cost->missing);
            if ($cost->costTotal === null) {
                continue;
            }
            $withRecipe++;
            $total = $total->plus($cost->costTotal);
            $modifiers = $modifiers->plus($cost->modifiersCost);
        }
        if ($withRecipe === 0) {
            return new SoldLineCost(CostStatus::NO_RECIPE, null, '0.00', null, null);
        }

        $count = BigDecimal::of($quantity);

        return new SoldLineCost(
            $complete ? CostStatus::OK : CostStatus::PRICE_MISSING,
            $count->isPositive() ? $total->dividedBy($count, CostResult::UNIT_SCALE, RoundingMode::HalfUp)->__toString() : null,
            $modifiers->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString(),
            $total->toScale(CostResult::MONEY_SCALE, RoundingMode::HalfUp)->__toString(),
            null,
            array_values(array_unique($missing)),
        );
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function json(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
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
    private function reading(callable $read): mixed
    {
        if (DB::getDriverName() !== 'pgsql') {
            return $read();
        }

        return DB::transaction(function () use ($read) {
            $previous = (string) DB::selectOne("SELECT current_setting('statement_timeout') AS v")->v;
            DB::statement('SET LOCAL statement_timeout = ' . self::STATEMENT_TIMEOUT_MS);
            $result = $read();
            DB::statement("SET LOCAL statement_timeout = '" . (preg_match('/^\d+\s*(us|ms|s|min|h|d)?\z/', $previous) === 1 ? $previous : '0') . "'");

            return $result;
        });
    }
}
