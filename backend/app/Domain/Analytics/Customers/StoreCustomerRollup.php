<?php

namespace App\Domain\Analytics\Customers;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 13 (docs/ANALYTICS_PLAN.md rows 13-14, 4.3, A.1; T4 design 3, 4): writes one store's customer rollup from
 * its orders — store_customer_stats (a row per customer with a delivered order at the store) and store_cohort_stats
 * (customers, orders and revenue by the month of the first order and the months since).
 *
 * Definitions (the plan leaves them open, the design fixes them):
 * - A CUSTOMER ORDER is one the customer placed themselves: `orders.channel` telegram or mobile (CHANNELS).
 *   `orders.user_id` is NOT NULL and on a POS order (pos_hall, pos_takeaway) it is the cashier or waiter who opened it
 *   (PosOrderService), on an aggregator order nobody RIZQIM knows: those orders have no customer. They are the
 *   "anonymous" bucket of the customer report (delivered orders of the other channels), never a row here; with them the
 *   report's revenue adds up to the sales report's.
 * - Counted: orders currently `delivered`, not soft-deleted, by `created_at` (revenue = SUM(total_price), as
 *   OwnerAnalyticsService). The first order is the earliest of them (ties by id); a refunded first order is not one.
 * - `canceled_orders`: the customer's `canceled` and `rejected` orders at the store (customers with no delivered
 *   order have no row).
 * - Cohort month: the month of the first order in the store's own timezone (StoreTimezone); `month_offset` = whole
 *   months from it to the month of the order. Offset 0 holds every customer of the cohort.
 *
 * - Money (review B 9): `revenue` is GROSS — SUM(total_price) of the orders that are `delivered` now. A partial
 *   refund leaves the order delivered and is not taken off (as OwnerAnalyticsService); a full refund takes the order
 *   out. So revenue and LTV here are a little above what the store kept after partial refunds.
 *
 * A run is idempotent: inside one transaction, under pg_advisory_xact_lock('store_customer_stats:<store>'), the scope
 * is deleted and inserted again with INSERT ... SELECT (the query builder: RevisionQueryBuilder sees it). Two runs of a
 * store wait for each other and the later one reads what is true then.
 * - full (Sunday, the backfill): every row of the store.
 * - incremental (nightly): the customers with an order placed since `since()` (35 days, or the start of the previous
 *   month when that is earlier), and those whose row says their last order was then, are rebuilt from ALL their orders
 *   at the store, and the cohort cells whose order month is the previous or the current month are rebuilt.
 *   The customers' ids are read ONCE, into the process (review A S2): the transaction is READ COMMITTED, the DELETE
 *   and the INSERT each see what is committed when they start, and a customer who orders between the two must be in
 *   both or in neither (a subquery evaluated twice put a dormant customer into the INSERT alone: a primary key
 *   violation that failed the store). REPEATABLE READ is not used: the snapshot would be taken by the statement that
 *   waits for the advisory lock, before the run it waited for committed. Such a customer is rebuilt the next night.
 * - a cohort that moves (review B 2): when a rebuilt customer's first order is now in another month than their row
 *   said and one of the two months is before the nightly cells' window (their OLD first order was refunded, an old
 *   order was delivered late, another account's orders became theirs), the cells of months this run would not rewrite
 *   changed too: the run then rewrites ALL the store's cells, as the full run does.
 *
 * What a nightly run does NOT see, and the Sunday run (or `analytics:customers-backfill --store=<id>`) does:
 * - a change to an order of a customer who placed no order in the window: a late refund or a late delivery of an old
 *   order (their row and their cells stay as they were), an old order soft-deleted;
 * - a change to an old, NOT first, order of a customer who is in the window: their row is right (rebuilt from all
 *   their orders), the cell of that old order's month is not rewritten;
 * - orders moved to another account when neither account has an order or a row in the window;
 * - a store whose timezone was changed: every cohort month is computed anew only by a full run.
 *
 * Runs in the queue or the console: the login role, which sees every store's rows of the tables under the policy
 * `tenant` (TenantRls::TABLES holds both tables). No personal data but `user_id` is stored (AnalyticsErasure::KEPT).
 */
final class StoreCustomerRollup
{
    /** The nightly run rebuilds the customers who ordered in this many days */
    public const RECENT_DAYS = 35;

    /**
     * The channels of an order a customer placed themselves: its user_id is the customer. Every other channel's order
     * is anonymous for the customer reports (the class comment says why).
     *
     * @var list<string>
     */
    public const CHANNELS = [OrderChannel::TELEGRAM->value, OrderChannel::MOBILE->value];

    /**
     * @return array{customers: int, cohort_cells: int} the rows written
     */
    public function refreshStore(int $storeId, bool $full, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $timezone = StoreTimezone::orDefault(DB::table('stores')->where('id', $storeId)->value('timezone'));
        $since = $full ? null : self::since($now, $timezone);
        $computedAt = $now->format('Y-m-d H:i:s');

        return DB::transaction(function () use ($storeId, $timezone, $since, $computedAt) {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['store_customer_stats:' . $storeId]);
            }

            [$customers, $cohortMoved] = $this->writeCustomers($storeId, $timezone, $since, $computedAt);

            return [
                'customers' => $customers,
                // A cohort that moved changes cells of months the nightly run does not rewrite: all of them, then
                'cohort_cells' => $this->writeCohorts($storeId, $timezone, $cohortMoved ? null : $since, $computedAt),
            ];
        });
    }

    /**
     * The stores a run covers. Full: every store. Nightly: the stores with an order placed in the nightly window (any
     * store whose orders changed lately has one; read by orders(store_id, created_at, id), one probe per store).
     *
     * @return list<int>
     */
    public function dueStoreIds(bool $full, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        // A day earlier than any store's own window (a timezone is at most 14 hours from UTC)
        $since = self::since($now, 'UTC')->subDay()->format('Y-m-d H:i:s');

        return DB::table('stores')
            ->when(!$full, fn (Builder $stores) => $stores->whereExists(fn (Builder $orders) => $orders->selectRaw('1')->from('orders')
                ->whereColumn('orders.store_id', 'stores.id')->where('orders.created_at', '>=', $since)))
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * What a full run would cover, without writing (the backfill's --dry-run).
     *
     * @return array{customers: int, delivered_orders: int, rows_now: int}
     */
    public function preview(int $storeId): array
    {
        $delivered = $this->customerOrders($storeId)->where('orders.status', OrderStatus::DELIVERED->value);

        return [
            'customers' => (int) (clone $delivered)->distinct()->count('orders.user_id'),
            'delivered_orders' => (int) $delivered->count(),
            'rows_now' => (int) DB::table('store_customer_stats')->where('store_id', $storeId)->count(),
        ];
    }

    /**
     * The start of the nightly window (UTC): RECENT_DAYS ago, or the start of the previous month in $timezone when
     * that is earlier, so every order of the cohort cells a nightly run rewrites belongs to a customer it rebuilt.
     */
    public static function since(CarbonImmutable $now, string $timezone): CarbonImmutable
    {
        $recent = $now->utc()->subDays(self::RECENT_DAYS);
        $previousMonth = self::previousMonthStart($now, $timezone)->utc();

        return $previousMonth->lessThan($recent) ? $previousMonth : $recent;
    }

    /** 00:00 of the first day of the month before $now's month, in $timezone */
    public static function previousMonthStart(CarbonImmutable $now, string $timezone): CarbonImmutable
    {
        return $now->setTimezone($timezone)->startOfMonth()->subMonthNoOverflow();
    }

    /** The store's orders that have a customer (CHANNELS), soft-deleted and undated ones left out */
    private function customerOrders(int $storeId): Builder
    {
        return DB::table('orders')
            ->where('orders.store_id', $storeId)
            ->whereIn('orders.channel', self::CHANNELS)
            ->whereNull('orders.deleted_at')
            ->whereNotNull('orders.created_at');
    }

    /**
     * @return array{int, bool} the rows written; whether a customer's cohort month moved to or from a month the
     *                          nightly run does not rewrite (always false in a full run, which rewrites every cell)
     */
    private function writeCustomers(int $storeId, string $timezone, ?CarbonImmutable $since, string $computedAt): array
    {
        // The customers this (nightly) run rebuilds, read ONCE (review A S2: the DELETE and the INSERT below are two
        // statements with a snapshot each; a customer who orders between them must be in both sets or in neither):
        // those with an order (of any status) placed in the window, and those whose row says their last order was in
        // it (when the orders are no longer theirs — moved to another account, deleted — the row just goes)
        $userIds = $since === null ? null : $this->touchedUserIds($storeId, $since);
        $mine = fn (Builder $rows, string $column): Builder => $userIds === null ? $rows : $rows->whereIntegerInRaw($column, $userIds);
        $cohortsBefore = $userIds === null ? [] : $this->cohortMonths($storeId, $userIds, $timezone);

        $mine(DB::table('store_customer_stats')->where('store_id', $storeId), 'user_id')->delete();

        $delivered = OrderStatus::DELIVERED->value;
        // One pass over the customers' delivered, canceled and rejected orders; `n` numbers each customer's delivered
        // orders from the first (and, apart, the others)
        $orders = $mine($this->customerOrders($storeId), 'orders.user_id')
            ->whereIn('orders.status', [$delivered, OrderStatus::CANCELED->value, OrderStatus::REJECTED->value])
            ->selectRaw('orders.store_id, orders.user_id, orders.created_at, orders.total_price, orders.channel, orders.branch_id, (orders.status = ?) AS is_delivered, '
                . 'ROW_NUMBER() OVER (PARTITION BY orders.user_id, (orders.status = ?) ORDER BY orders.created_at, orders.id) AS n', [$delivered, $delivered]);

        $rows = DB::query()->fromSub($orders, 'o')
            ->groupBy('o.store_id', 'o.user_id')
            ->havingRaw('COUNT(*) FILTER (WHERE o.is_delivered) > 0')
            ->selectRaw('o.store_id, o.user_id, '
                . 'MIN(o.created_at) FILTER (WHERE o.is_delivered), '
                . 'MIN(o.created_at) FILTER (WHERE o.is_delivered AND o.n = 2), '
                . 'MAX(o.created_at) FILTER (WHERE o.is_delivered), '
                . 'COUNT(*) FILTER (WHERE o.is_delivered), '
                . 'COALESCE(SUM(o.total_price) FILTER (WHERE o.is_delivered), 0), '
                . 'COUNT(*) FILTER (WHERE NOT o.is_delivered), '
                . 'MAX(o.channel) FILTER (WHERE o.is_delivered AND o.n = 1), '
                . 'MAX(o.branch_id) FILTER (WHERE o.is_delivered AND o.n = 1), '
                . '?::timestamp(0)', [$computedAt]);

        $written = $userIds === [] ? 0 : DB::table('store_customer_stats')->insertUsing([
            'store_id', 'user_id', 'first_order_at', 'second_order_at', 'last_order_at', 'delivered_orders', 'revenue',
            'canceled_orders', 'first_channel', 'first_branch_id', 'computed_at',
        ], $rows);

        if ($userIds === null || $userIds === []) {
            return [$written, false];
        }

        // Review B 2: the cells of a cohort month before the nightly window are rewritten only by a full run, so a
        // customer who left or joined such a cohort (an old first order refunded, an old order delivered late, orders
        // merged from another account) would leave them wrong until Sunday
        $cohortsAfter = $this->cohortMonths($storeId, $userIds, $timezone);
        $firstRewritten = self::previousMonthStart(CarbonImmutable::parse($computedAt, 'UTC'), $timezone)->format('Y-m-d');
        foreach ($cohortsBefore + $cohortsAfter as $userId => $ignored) {
            $before = $cohortsBefore[$userId] ?? null;
            $after = $cohortsAfter[$userId] ?? null;
            if ($before !== $after && min($before ?? $after, $after ?? $before) < $firstRewritten) {
                return [$written, true];
            }
        }

        return [$written, false];
    }

    /**
     * @return list<int>
     */
    private function touchedUserIds(int $storeId, CarbonImmutable $since): array
    {
        $from = $since->format('Y-m-d H:i:s');

        return DB::table('orders')->where('store_id', $storeId)->where('created_at', '>=', $from)->select('user_id')
            ->union(DB::table('store_customer_stats')->where('store_id', $storeId)->where('last_order_at', '>=', $from)->select('user_id'))
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The cohort month (YYYY-MM-DD, the store's calendar) of these customers' rows as they are now.
     *
     * @param  list<int>  $userIds
     * @return array<int, string> by user id; a customer without a row is absent
     */
    private function cohortMonths(int $storeId, array $userIds, string $timezone): array
    {
        return DB::table('store_customer_stats')->where('store_id', $storeId)->whereIntegerInRaw('user_id', $userIds)
            ->selectRaw("user_id, to_char(date_trunc('month', (first_order_at AT TIME ZONE 'UTC') AT TIME ZONE ?), 'YYYY-MM-DD') AS cohort", [$timezone])
            ->pluck('cohort', 'user_id')->map(fn ($month) => (string) $month)->all();
    }

    private function writeCohorts(int $storeId, string $timezone, ?CarbonImmutable $since, string $computedAt): int
    {
        // Nightly: the cells whose order month is the previous or the current month of the store's calendar
        $fromMonth = $since === null ? null : self::previousMonthStart(CarbonImmutable::parse($computedAt, 'UTC'), $timezone);

        DB::table('store_cohort_stats')->where('store_id', $storeId)
            ->when($fromMonth !== null, fn (Builder $cells) => $cells
                ->whereRaw('(cohort_month + make_interval(months => month_offset::int))::date >= ?', [$fromMonth->format('Y-m-d')]))
            ->delete();

        $local = fn (string $column): string => "date_trunc('month', ({$column} AT TIME ZONE 'UTC') AT TIME ZONE ?)";
        $orders = $this->customerOrders($storeId)
            ->where('orders.status', OrderStatus::DELIVERED->value)
            ->join('store_customer_stats as s', fn ($join) => $join->on('s.store_id', '=', 'orders.store_id')->on('s.user_id', '=', 'orders.user_id'))
            ->when($fromMonth !== null, fn (Builder $rows) => $rows->where('orders.created_at', '>=', $fromMonth->utc()->format('Y-m-d H:i:s')))
            ->selectRaw("orders.store_id, orders.user_id, orders.total_price, {$local('s.first_order_at')} AS cohort, {$local('orders.created_at')} AS placed", [$timezone, $timezone]);

        $cells = DB::query()->fromSub($orders, 'o')
            // An order placed before the customer's first one is impossible (the first is the minimum): a guard only
            ->whereRaw('o.placed >= o.cohort')
            ->groupByRaw('1, 2, 3')
            ->selectRaw('o.store_id, o.cohort::date, '
                . "(EXTRACT(YEAR FROM age(o.placed, o.cohort)) * 12 + EXTRACT(MONTH FROM age(o.placed, o.cohort)))::smallint, "
                . 'COUNT(DISTINCT o.user_id), COUNT(*), SUM(o.total_price), ?::timestamp(0)', [$computedAt]);

        return DB::table('store_cohort_stats')->insertUsing(
            ['store_id', 'cohort_month', 'month_offset', 'customers', 'orders', 'revenue', 'computed_at'],
            $cells,
        );
    }
}
