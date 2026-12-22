<?php

namespace App\Domain\Pos\Costing\Sweep;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\CostResult;
use App\Domain\Pos\Costing\SoldLineCost;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Enums\CostStatus;
use App\Enums\MenuUnit;
use App\Enums\OrderStatus;
use App\Models\OrderItemCost;
use App\Models\Store;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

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
 * - the lines of a delivered order that has no bill (an online order that did not pass the till): orders (store_id,
 *   status, created_at) -> order_items (order_id).
 * Each without a row in order_item_costs yet (anti-join on its primary key). Not a deleted or voided line, and not
 * the kitchen line of a combo's part: the combo line carries the sum of its parts.
 *
 * What a line cost: CostCalculator on the recipe versions and prices in force at the line's SALE INSTANT (instant()),
 * which is made of stored columns only. So a run today and a run next week write the same figures (deterministic),
 * and a recipe or a price changed after the sale never changes a line. A line that has a row is never looked at
 * again: a refund does not touch it (the food was served), and a line sold before its dish had a recipe stays
 * `no_recipe`.
 *
 * Statuses written: `costed`; `partial` (an ingredient had no price: the figures are the priced part only);
 * `no_recipe` (unit_cost and cost_total are null).
 */
final class CostSweeper
{
    /** A bill paid in a shift of a business day this far back (or in a shift still open) is looked at */
    public const LOOKBACK_HOURS = 72;

    /** A delivered online order placed this far back is looked at (an order placed for a later day) */
    public const ONLINE_LOOKBACK_HOURS = 168;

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

        $previous = null;
        while ($done['batches'] < $maxBatches) {
            $ids = $this->reading(fn () => $this->candidates($storeId, $paidSince, $placedSince));
            // Nothing left, or the same lines again (their rows could not be written): never loop on them
            if ($ids === [] || $ids === $previous) {
                return $done;
            }
            $previous = $ids;

            $rows = $this->reading(fn () => $this->cost($storeId, $ids, $zone, $now));
            if ($rows !== []) {
                // Idempotent: a line another worker has costed meanwhile keeps that row
                DB::table('order_item_costs')->insertOrIgnore($rows);
            }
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

    /**
     * The sale instant of a line, from stored columns only: the line's own creation time, or — for an order taken
     * offline — the moment the till's clock gave the order, when that lies in the OFFLINE_MAX_AGE_HOURS before the
     * line reached the server (a clock that is ahead, or wildly behind, is not believed).
     */
    public static function instant(?string $lineCreatedAt, ?string $offlineCreatedAt, ?string $orderCreatedAt): CarbonImmutable
    {
        $created = CarbonImmutable::parse($lineCreatedAt ?? $orderCreatedAt ?? '1970-01-01 00:00:00', 'UTC');
        if ($offlineCreatedAt === null) {
            return $created;
        }
        $offline = CarbonImmutable::parse($offlineCreatedAt, 'UTC');

        return $offline->lessThanOrEqualTo($created) && $offline->greaterThanOrEqualTo($created->subHours(self::OFFLINE_MAX_AGE_HOURS)) ? $offline : $created;
    }

    /**
     * Up to BATCH ids of sold lines without a cost row: first those on paid bills, then those of delivered orders
     * without a bill.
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
            // An order with a bill is found through its paid bills above (only what was paid is final)
            ->whereNotExists(fn (Builder $bill) => $bill->selectRaw('1')->from('order_bills as ob')
                ->whereColumn('ob.order_id', 'o.id')->where('ob.status', '!=', BillStatus::VOID->value)))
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
     * @return list<array<string, mixed>>
     */
    private function cost(int $storeId, array $ids, string $zone, CarbonImmutable $now): array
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

            $rows[] = [
                'order_item_id' => (int) $line->id,
                'order_id' => (int) $line->order_id,
                'store_id' => $storeId,
                'branch_id' => $line->branch_id !== null ? (int) $line->branch_id : null,
                'product_variant_id' => $line->product_variant_id !== null ? (int) $line->product_variant_id : null,
                // An online order has no business day: the local day of the sale in the store's zone
                'business_date' => $line->business_date !== null ? (string) $line->business_date : $instant->setTimezone($zone)->toDateString(),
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
            ];
        }

        return $rows;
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
            DB::statement("SET LOCAL statement_timeout = '" . (preg_match('/^\d+\s*(us|ms|s|min|h|d)?$/', $previous) === 1 ? $previous : '0') . "'");

            return $result;
        });
    }
}
