<?php

namespace App\Domain\Analytics\Customers;

use App\Domain\Analytics\Acquisition;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 13 (docs/ANALYTICS_PLAN.md rows 13, 15, 17, A.1; T4 design 0 C4/C5, 3, 4; B0 review outcomes): writes the
 * platform's customer rollup — platform_customer_stats (a row per customer with a delivered order anywhere) and
 * platform_cohort_stats (customers, orders, GMV and commission by the month of the first order, the months since and
 * the segment). Read by the admin's customer, cohort and campaign reports, as counts and sums only.
 *
 * Definitions:
 * - Customer orders, "delivered", the first order: as StoreCustomerRollup (channels telegram and mobile, currently
 *   `delivered`, not soft-deleted, by `created_at`), over every store.
 * - `signed_up_at` = users.created_at, or the first order when the account has none. `gmv_30d` / `commission_30d`: the
 *   customer's delivered orders placed before `signed_up_at + 30 days` (A.1: keyed by the sign-up, so the campaign
 *   report sums them for the customers who signed up in its period). `commission`: OrderCommission (the ledger).
 * - What brought the customer is a COPY of their first touch (user_attributions), taken here so the admin reports read
 *   the rollup alone: `campaign_id`, `attributed_store_id` (its store_id) and `acquisition` — campaign when the touch
 *   has a campaign, else store link when it has a store, else referral when it has a referrer, else organic (the
 *   precedence of AttributionRecorder). No row = organic, also after a privacy request deleted the row
 *   (AnalyticsErasure resets the copy at once). `referred` = users.referred_by IS NOT NULL (the account's own field,
 *   not statistics: it stays).
 * - Cohort month: the month of the first order in config('billing.timezone') (Asia/Tashkent). Segments: `all`, and
 *   each customer's own: `organic`, `referral`, `campaign:<id>`, `store_link`.
 *
 * - Money (review B 8, 9; OrderCommission's comment): `gmv` is GROSS (total_price of the orders delivered now, a
 *   partial refund not taken off), `commission` is NET of refunds and per order exactly CommissionStats' figure. A
 *   month's commission here is not the billing month's: the order's `created_at` and delivered telegram / mobile
 *   orders here, the ledger row's `created_at` and every channel there.
 *
 * Writes are idempotent delete + INSERT ... SELECT through the query builder, each in one transaction under
 * pg_advisory_xact_lock(LOCK_KEY) — one lock for both tables, so a nightly run, the Sunday run, a backfill and a
 * privacy request (AnalyticsErasure, which changes what a batch copies) wait for each other and the later writer reads
 * what is true then. Each write deletes and inserts one fixed set (literal ids or an id range, one order month): the
 * two statements cannot disagree about it under READ COMMITTED.
 * - Customers go in batches of BATCH user ids in id order (refreshBatch returns where the next one starts): the
 *   nightly run takes the users with an order placed since StoreCustomerRollup::since() or a first-touch row written
 *   in the last ATTRIBUTION_DAYS days; the full run every user, by id range (a row whose orders or user are gone goes
 *   with it). The commission of each order is two index probes of the ledgers (OrderCommission::ofOrder).
 * - Cohort cells go by ORDER month (refreshCohortMonth, one statement a month: `all` and the segments from the same
 *   rows): the nightly run rewrites the previous and the current month, the full run every month since the first
 *   order (cohortMonths), so no statement reads more than a month of orders.
 * - A cohort that moves (review B 2): a nightly batch compares each customer's cohort month before and after and
 *   reports the earliest one somebody left or joined (`cohort_from`: an old first order refunded, an old order
 *   delivered late, accounts merged); the run then rewrites every order month from it on (nightlyCohortMonths) — a
 *   few more one-month jobs that night, instead of wrong cells until Sunday.
 *
 * What a nightly run does NOT see, and the Sunday run (or `analytics:platform-customers-backfill`) does:
 * - a change to an order of a customer with no order in the window and no new first touch (a late refund or delivery
 *   of an old order, an old order soft-deleted): the row and the cells stay as they were;
 * - a change to an old, NOT first, order of a customer who is in the window: the row is right, the cells of that old
 *   order month are not rewritten (the cohort did not move);
 * - a change of SEGMENT without a change of cohort — a first touch that arrives after the first order, or one erased
 *   by a privacy request: the row moves at once, the previous and the current month's cells that night, the cells of
 *   older order months on Sunday (they are anonymous counts; AnalyticsErasure's comment);
 * - a first-touch row older than ATTRIBUTION_DAYS that no run copied (the runs were off or failing for a week);
 * - users.referred_by or users.created_at edited for a customer who is not in the window.
 *
 * Runs in the queue or the console as the login role (it reads every store's orders and ledgers; never inside a
 * tenant transaction). Personal data: `user_id` with order totals and the first-touch copy (AnalyticsErasure::COVERED).
 */
final class PlatformCustomerRollup
{
    public const BATCH = 5000;

    /**
     * A first-touch row this new makes the nightly run rebuild its customer. A week, not a day or two: the nightly
     * run does not happen on Sunday (the full one does) and a run that failed is looked at by a person, on a working
     * day; a touch nobody rebuilt in the window waits for the Sunday run.
     */
    public const ATTRIBUTION_DAYS = 7;

    /** pg_advisory_xact_lock(hashtext(LOCK_KEY)): every writer of the two tables (lock()) */
    public const LOCK_KEY = 'platform_customer_stats';

    public static function timezone(): string
    {
        return (string) config('billing.timezone', 'Asia/Tashkent');
    }

    /**
     * Takes the writers' lock until the end of the caller's transaction (call it inside one). Also for a writer
     * outside this class that changes what a batch copies: AnalyticsErasure deletes a first-touch row and resets its
     * copy under it, so a batch that read the row before the delete cannot write the copy back after the reset.
     */
    public static function lock(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
        }
    }

    /**
     * Rebuilds the next batch of customers after user id $afterUserId.
     *
     * @param  int  $limit  users in the batch (BATCH; the tests take smaller ones)
     * @return array{next: int|null, users: int, rows: int, cohort_from: string|null}
     *                                                                                `next`: pass it as $afterUserId for the following batch; null when this was the last one.
     *                                                                                `cohort_from` (nightly): the earliest cohort month (YYYY-MM-01) a customer of the batch left or joined — the run must
     *                                                                                rewrite the cells from that order month on (nightlyCohortMonths); null when nobody's cohort moved
     */
    public function refreshBatch(bool $full, int $afterUserId = 0, ?CarbonImmutable $now = null, int $limit = self::BATCH): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $limit = max(1, min(self::BATCH, $limit));
        $userIds = $this->batch($full, $afterUserId, $now, $limit);
        $next = count($userIds) < $limit ? null : (int) end($userIds);

        if ($full) {
            // Every user of the id range (the last batch: to the end): the statements name the range, not the ids
            // (review B 1). A row of the range whose user is gone is deleted with it and nothing writes it again
            $range = fn (Builder $rows, string $column): Builder => $rows->where($column, '>', $afterUserId)
                ->when($next !== null, fn (Builder $bounded) => $bounded->where($column, '<=', $next));
            $written = $this->write($range, $range, $now, false);

            return ['next' => $next, 'users' => count($userIds), 'rows' => $written['rows'], 'cohort_from' => null];
        }

        // Nightly: also the rows of this id range whose last order was in the window and that the batch does not hold
        // (their orders are no longer that customer's — moved to another account, deleted): nobody rebuilds them
        $since = StoreCustomerRollup::since($now, self::timezone())->format('Y-m-d H:i:s');
        $mine = fn (Builder $rows, string $column): Builder => $rows->whereIntegerInRaw($column, $userIds);
        $delete = fn (Builder $rows, string $column): Builder => $rows->where(fn (Builder $scope) => $scope
            ->whereIntegerInRaw($column, $userIds)
            ->orWhere(fn (Builder $stale) => $stale->where($column, '>', $afterUserId)
                ->when($next !== null, fn (Builder $bounded) => $bounded->where($column, '<=', $next))
                ->where('last_order_at', '>=', $since)));
        $written = $this->write($delete, $userIds === [] ? null : $mine, $now, true);

        return ['next' => $next, 'users' => count($userIds), 'rows' => $written['rows'], 'cohort_from' => $written['cohort_from']];
    }

    /**
     * Rebuilds the rows of these users from all their orders (a user without a delivered order loses the row).
     *
     * @param  list<int>  $userIds
     * @return int rows written
     */
    public function refreshUsers(array $userIds, ?CarbonImmutable $now = null): int
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return 0;
        }
        $mine = fn (Builder $rows, string $column): Builder => $rows->whereIntegerInRaw($column, $userIds);

        return $this->write($mine, $mine, ($now ?? CarbonImmutable::now())->utc(), false)['rows'];
    }

    /**
     * @param  \Closure(Builder, string): Builder  $delete  narrows platform_customer_stats to the rows to delete (by the named user id column)
     * @param  (\Closure(Builder, string): Builder)|null  $mine  narrows a query to the users to write; null: nobody
     * @param  bool  $detectMoves  compare the customers' cohort months before and after (the nightly run)
     * @return array{rows: int, cohort_from: string|null}
     */
    private function write(\Closure $delete, ?\Closure $mine, CarbonImmutable $now, bool $detectMoves): array
    {
        $computedAt = $now->format('Y-m-d H:i:s');

        return $this->locked(function () use ($delete, $mine, $computedAt, $detectMoves) {
            $cohorts = fn (\Closure $scope): array => $scope(DB::table('platform_customer_stats'), 'user_id')
                ->selectRaw("user_id, to_char(date_trunc('month', (first_order_at AT TIME ZONE 'UTC') AT TIME ZONE ?), 'YYYY-MM-DD') AS cohort", [self::timezone()])
                ->pluck('cohort', 'user_id')->map(fn ($month) => (string) $month)->all();
            $before = $detectMoves ? $cohorts($delete) : [];

            $delete(DB::table('platform_customer_stats'), 'user_id')->delete();
            if ($mine === null) {
                return ['rows' => 0, 'cohort_from' => self::earliestMove($before, [])];
            }

            // The commission of each order: two index probes of the ledgers (OrderCommission::ofOrder)
            $orders = $mine($this->deliveredOrders(), 'orders.user_id')
                ->joinLateral(OrderCommission::ofOrder('orders.id'), 'c')
                ->selectRaw('orders.user_id, orders.store_id, orders.channel, orders.created_at, orders.total_price, c.commission, '
                    . 'ROW_NUMBER() OVER (PARTITION BY orders.user_id ORDER BY orders.created_at, orders.id) AS n, '
                    . 'MIN(orders.created_at) OVER (PARTITION BY orders.user_id) AS first_at');

            $early = "o.created_at < COALESCE(u.created_at, o.first_at) + interval '30 days'";
            $rows = DB::query()->fromSub($orders, 'o')
                ->join('users as u', 'u.id', '=', 'o.user_id')
                ->leftJoin('user_attributions as a', 'a.user_id', '=', 'o.user_id')
                ->groupBy('o.user_id', 'u.created_at', 'u.referred_by', 'a.campaign_id', 'a.store_id', 'a.referrer_user_id')
                ->selectRaw('o.user_id, COALESCE(u.created_at, MIN(o.created_at)), MIN(o.created_at), MIN(o.created_at) FILTER (WHERE o.n = 2), MAX(o.created_at), '
                    . 'MAX(o.store_id) FILTER (WHERE o.n = 1), MAX(o.channel) FILTER (WHERE o.n = 1), COUNT(*), SUM(o.total_price), '
                    . "COALESCE(SUM(o.total_price) FILTER (WHERE {$early}), 0), SUM(o.commission), COALESCE(SUM(o.commission) FILTER (WHERE {$early}), 0), "
                    . 'COUNT(DISTINCT o.store_id), a.campaign_id, u.referred_by IS NOT NULL, '
                    // The enum's own integers, written into the statement (a bound value would arrive as text)
                    . sprintf(
                        'CASE WHEN a.campaign_id IS NOT NULL THEN %d WHEN a.store_id IS NOT NULL THEN %d WHEN a.referrer_user_id IS NOT NULL THEN %d ELSE %d END, ',
                        Acquisition::CAMPAIGN->value, Acquisition::STORE_LINK->value, Acquisition::REFERRAL->value, Acquisition::ORGANIC->value,
                    )
                    . 'a.store_id, ?::timestamp(0)', [$computedAt]);

            $written = DB::table('platform_customer_stats')->insertUsing([
                'user_id', 'signed_up_at', 'first_order_at', 'second_order_at', 'last_order_at', 'first_store_id', 'first_channel',
                'delivered_orders', 'gmv', 'gmv_30d', 'commission', 'commission_30d', 'stores_count', 'campaign_id', 'referred',
                'acquisition', 'attributed_store_id', 'computed_at',
            ], $rows);

            return ['rows' => $written, 'cohort_from' => $detectMoves ? self::earliestMove($before, $cohorts($mine)) : null];
        });
    }

    /**
     * Review B 2: the earliest cohort month a customer left or joined between the rows as they were and as they are.
     *
     * @param  array<int, string>  $before  cohort month by user id (a user without a row is absent)
     * @param  array<int, string>  $after
     */
    private static function earliestMove(array $before, array $after): ?string
    {
        $earliest = null;
        foreach ($before + $after as $userId => $ignored) {
            if (($before[$userId] ?? null) !== ($after[$userId] ?? null)) {
                $earliest = self::earlierMonth($earliest, self::earlierMonth($before[$userId] ?? null, $after[$userId] ?? null));
            }
        }

        return $earliest;
    }

    /** The earlier of two months (YYYY-MM-01); null is "none" */
    public static function earlierMonth(?string $a, ?string $b): ?string
    {
        return $a === null || $b === null ? ($a ?? $b) : min($a, $b);
    }

    /**
     * The order months a NIGHTLY run rewrites: the previous and the current month, and — when a batch reported that a
     * customer's cohort moved (`cohort_from` of refreshBatch; review B 2: an old first order refunded, an old order
     * delivered late, accounts merged) — every month from that cohort on, since each of them holds a cell that
     * customer left or joined.
     *
     * @param  string|null  $movedFrom  the earliest `cohort_from` of the run's batches
     * @return list<string>
     */
    public function nightlyCohortMonths(?string $movedFrom, ?CarbonImmutable $now = null): array
    {
        $months = $this->cohortMonths(false, $now);
        if ($movedFrom === null || $movedFrom >= $months[0]) {
            return $months;
        }

        $first = CarbonImmutable::createFromFormat('!Y-m-d', $movedFrom, self::timezone())->startOfMonth();
        $last = CarbonImmutable::createFromFormat('!Y-m-d', $months[0], self::timezone());
        $earlier = [];
        for ($month = $first; $month->lessThan($last); $month = $month->addMonthNoOverflow()) {
            $earlier[] = $month->format('Y-m-d');
        }

        return [...$earlier, ...$months];
    }

    /**
     * The order months (YYYY-MM-01, the platform's calendar) whose cohort cells a run rewrites, oldest first. Nightly:
     * the previous and the current month. Full: every month from the earliest first order on record to now.
     *
     * @return list<string>
     */
    public function cohortMonths(bool $full, ?CarbonImmutable $now = null): array
    {
        $current = ($now ?? CarbonImmutable::now())->setTimezone(self::timezone())->startOfMonth();
        $first = $current->subMonthNoOverflow();
        if ($full) {
            $earliest = DB::table('platform_customer_stats')->min('first_order_at');
            if ($earliest === null) {
                return [];
            }
            $first = CarbonImmutable::parse((string) $earliest, 'UTC')->setTimezone(self::timezone())->startOfMonth();
        }

        $months = [];
        for ($month = $first; $month->lessThanOrEqualTo($current); $month = $month->addMonthNoOverflow()) {
            $months[] = $month->format('Y-m-d');
        }

        return $months;
    }

    /**
     * Rewrites the cohort cells of one order month (every cohort, every segment) from that month's delivered orders
     * and the customers' rollup rows, which must be fresh (refreshBatch first).
     *
     * @param  string  $month  YYYY-MM-01
     * @return int cells written
     */
    public function refreshCohortMonth(string $month, ?CarbonImmutable $now = null): int
    {
        $timezone = self::timezone();
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $month, $timezone)->startOfMonth();
        $from = $start->utc()->format('Y-m-d H:i:s');
        $to = $start->addMonthNoOverflow()->utc()->format('Y-m-d H:i:s');
        $computedAt = ($now ?? CarbonImmutable::now())->utc()->format('Y-m-d H:i:s');

        return $this->locked(function () use ($start, $from, $to, $timezone, $computedAt) {
            DB::table('platform_cohort_stats')
                ->whereRaw('(cohort_month + make_interval(months => month_offset::int))::date = ?', [$start->format('Y-m-d')])
                ->delete();

            // One statement for `all` and the segments (review B 6, A N6): GROUPING SETS over the same rows of one
            // snapshot, so `all` is exactly the sum of the segments and the month's orders and ledgers are read once
            $segment = sprintf(
                "CASE p.acquisition WHEN %d THEN 'campaign:' || p.campaign_id WHEN %d THEN 'referral' WHEN %d THEN 'store_link' ELSE 'organic' END",
                Acquisition::CAMPAIGN->value, Acquisition::REFERRAL->value, Acquisition::STORE_LINK->value,
            );
            $orders = $this->deliveredOrders()->where('orders.created_at', '>=', $from)->where('orders.created_at', '<', $to)
                ->join('platform_customer_stats as p', 'p.user_id', '=', 'orders.user_id')
                ->joinLateral(OrderCommission::ofOrder('orders.id'), 'c')
                ->selectRaw("orders.user_id, orders.total_price, c.commission, {$segment} AS segment, "
                    . "date_trunc('month', (p.first_order_at AT TIME ZONE 'UTC') AT TIME ZONE ?) AS cohort", [$timezone]);

            $cells = DB::query()->fromSub($orders, 'o')
                // A customer row older than its orders (not rebuilt yet) would give a negative offset: left out
                ->whereRaw('o.cohort <= ?::timestamp', [$start->format('Y-m-d H:i:s')])
                ->groupByRaw('o.cohort, GROUPING SETS ((), (o.segment))')
                ->selectRaw('o.cohort::date, '
                    . '(EXTRACT(YEAR FROM age(?::timestamp, o.cohort)) * 12 + EXTRACT(MONTH FROM age(?::timestamp, o.cohort)))::smallint, '
                    . "CASE WHEN GROUPING(o.segment) = 1 THEN 'all' ELSE o.segment END, "
                    . 'COUNT(DISTINCT o.user_id), COUNT(*), SUM(o.total_price), SUM(o.commission), ?::timestamp(0)', [
                        $start->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s'), $computedAt,
                    ]);

            return DB::table('platform_cohort_stats')->insertUsing(
                ['cohort_month', 'month_offset', 'segment', 'customers', 'orders', 'gmv', 'commission', 'computed_at'],
                $cells,
            );
        });
    }

    /**
     * The end of a full run: the rows of users that are gone (the batches walk the `users` table, so every row of a
     * user that exists was rewritten or removed by one; review A N2: by that fact, not by comparing `computed_at`
     * with a clock read by another process) and the cohort cells of an order month before the first one it rewrote.
     *
     * @param  CarbonImmutable  $startedAt  when the run began (kept for the callers; the sweep no longer reads it)
     * @param  list<string>  $months  cohortMonths(true) of this run
     * @return int rows deleted
     */
    public function sweep(CarbonImmutable $startedAt, array $months): int
    {
        return $this->locked(function () use ($months) {
            $deleted = (int) DB::table('platform_customer_stats')
                ->whereNotExists(fn (Builder $users) => $users->selectRaw('1')->from('users')->whereColumn('users.id', 'platform_customer_stats.user_id'))
                ->delete();

            return $deleted + (int) DB::table('platform_cohort_stats')
                ->when($months !== [], fn (Builder $cells) => $cells->whereRaw('(cohort_month + make_interval(months => month_offset::int))::date < ?', [$months[0]]))
                ->delete();
        });
    }

    /**
     * What a full run would cover, without writing (the backfill's --dry-run).
     *
     * @return array{customers: int, delivered_orders: int, rows_now: int}
     */
    public function preview(): array
    {
        return [
            'customers' => (int) $this->deliveredOrders()->distinct()->count('orders.user_id'),
            'delivered_orders' => (int) $this->deliveredOrders()->count(),
            'rows_now' => (int) DB::table('platform_customer_stats')->count(),
        ];
    }

    /**
     * @return list<int> at most $limit user ids above $afterUserId, ascending
     */
    private function batch(bool $full, int $afterUserId, CarbonImmutable $now, int $limit): array
    {
        if ($full) {
            $ids = DB::table('users')->where('id', '>', $afterUserId)->orderBy('id')->limit($limit)->pluck('id');
        } else {
            $since = StoreCustomerRollup::since($now, self::timezone())->format('Y-m-d H:i:s');
            $touches = DB::table('user_attributions')->where('user_id', '>', $afterUserId)
                ->where('created_at', '>=', $now->subDays(self::ATTRIBUTION_DAYS)->format('Y-m-d H:i:s'))->select('user_id');
            $ids = DB::query()->fromSub(
                DB::table('orders')->where('user_id', '>', $afterUserId)->where('created_at', '>=', $since)->select('user_id')->union($touches),
                'touched',
            )->orderBy('user_id')->limit($limit)->pluck('user_id');
        }

        return $ids->map(fn ($id) => (int) $id)->all();
    }

    /** Every store's delivered customer orders (StoreCustomerRollup::CHANNELS), soft-deleted and undated ones left out */
    private function deliveredOrders(): Builder
    {
        return DB::table('orders')
            ->where('orders.status', OrderStatus::DELIVERED->value)
            ->whereIn('orders.channel', StoreCustomerRollup::CHANNELS)
            ->whereNull('orders.deleted_at')
            ->whereNotNull('orders.created_at');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function locked(callable $write): mixed
    {
        return DB::transaction(function () use ($write) {
            self::lock();

            return $write();
        });
    }
}
