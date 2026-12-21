<?php

namespace App\Services\Order;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\CustomerOrdersBucket;
use App\Enums\OrderStatus;
use App\Enums\ReportBasis;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\StoreCohortStat;
use App\Models\StoreCustomerStat;
use App\Support\Money;
use App\Support\PiiMask;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 14 (docs/ANALYTICS_PLAN.md 4.3, A.1; T4 design 2, 4, 5, owner decision Q3): the store's customer report for
 * the partner web "Mijozlar" — new and returning customers of a period, the period's months, how many orders a customer
 * placed, and the all-time list of regulars.
 *
 * ONE BASIS: orders by `orders.created_at` in the store's time zone, currently `delivered`, exactly the builder of
 * /owner/reports/sales (OwnerAnalyticsService::ordersBetween), so `summary.revenue + anonymous.revenue` is that
 * report's revenue for the same period and branch.
 *
 * Definitions:
 * - A CUSTOMER ORDER is one the customer placed themselves (StoreCustomerRollup::CHANNELS: Telegram, the mobile app);
 *   its `user_id` is the customer. Every other delivered order (the till, where `user_id` is the cashier, and the
 *   aggregators) has no customer: the `anonymous` block.
 * - The period's figures are LIVE (the period's delivered customer orders), joined to the store's customer rollup
 *   (store_customer_stats, written at night) for each customer's first and second order at the store. A customer is
 *   `new` when their first order is in the period and `returning` when it is before it; a customer the rollup has
 *   not seen yet (they ordered after the night run) counts by their earliest order of the period.
 * - New and returning are about the STORE, also when a branch is asked for: the first order at any branch. So they
 *   are given to a caller who may see the whole store only: for a caller bound to one branch (`$storeFigures` false)
 *   `new`, `returning`, `repeat_rate`, `new_revenue`, `returning_revenue` and the months' `new`, `returning` and
 *   `returned_30d` are null (they would tell what the customer did at the other branches). The same fields are null
 *   while the rollup has never been written for the store (`computed_at` null): without it every customer of the
 *   period would look new. `collecting` stays true: "not counted yet", not "switched off".
 * - `months`: the period's days of each calendar month (a month the period only touches is that part of it).
 *   A new customer is new in their first month of the period, a returning one in every month they ordered.
 *   `returned_30d`: the share of the month's new customers whose second order came less than 30 days after the first
 *   (exactly 30 days later is not within; the rule of the platform's reports);
 *   null (and `complete` false) until 30 days after the month's last day, and null without a new customer.
 * - `top`: the 20 customers with the most delivered orders of all time (at least TOP_MIN_ORDERS), the whole store:
 *   null for one branch. Never the store's own staff, a RIZQIM team member or a deleted account.
 *
 * Personal data (T4 design 2): a customer leaves this class as a short name (PiiMask::shortName), a masked phone
 * (PiiMask::phone) and an opaque `key` (HMAC of the store and the customer under its own label, different per store, so two
 * stores cannot match their customers; it starts with a letter, so a spreadsheet never reads it as a number). No id, Telegram id, address or full name; the files have no phone at all
 * (SalesInsightsExport). Every read names the store on top of StoreScope and the policy `tenant`.
 *
 * Switched off (analytics.customers.enabled): the same shape with zeros, `collecting` false, and nothing is read.
 */
final class CustomerReportService
{
    public const CACHE_SECONDS = 120;

    public const TOP_LIMIT = 20;

    /** A regular has at least this many delivered orders */
    public const TOP_MIN_ORDERS = 2;

    /** A new customer "came back" when their second order was placed less than this many days after the first */
    public const RETURN_DAYS = 30;

    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: \App\Enums\ReportBasis}, branch_id: int|null, collecting: bool, computed_at: string|null, '
        . 'summary: array{active: int, new: int|null, returning: int|null, repeat_rate: string|null, delivered_orders: int, frequency: string|null, revenue: string, new_revenue: string|null, returning_revenue: string|null, partially_refunded: string}, '
        . 'anonymous: array{orders: int, revenue: string}, '
        . 'months: list<array{month: string, new: int|null, returning: int|null, active: int, returned_30d: string|null, complete: bool}>, '
        . 'histogram: list<array{bucket: \App\Enums\CustomerOrdersBucket, customers: int}>, '
        . 'top: list<array{key: string, name: string, phone: string|null, orders: int, revenue: string, last_order_on: string}>|null}';

    public function __construct(
        private readonly OwnerAnalyticsService $analytics,
        private readonly SalesReportService $reports,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('analytics.customers.enabled', false);
    }

    /** The HMAC's own label: no other use of the application key signs a text that starts with it */
    private const KEY_LABEL = 'customer-key';

    /**
     * The opaque name of a customer in one store's report: stable for the store, different in every other store.
     * 12 characters: "c" and 11 hex digits (never all digits: a spreadsheet would turn those into a number).
     */
    public static function key(int $storeId, int $userId): string
    {
        return 'c' . substr(hash_hmac('sha256', self::KEY_LABEL . '|' . $storeId . '|' . $userId, (string) config('app.key')), 0, 11);
    }

    /**
     * When the store's rollup was last written (ISO 8601, UTC); null before the first run. Both tables are written in
     * one transaction with one time; the cohort table is the small one.
     */
    public static function computedAt(int $storeId): ?string
    {
        $at = StoreCohortStat::query()->where('store_cohort_stats.store_id', $storeId)->toBase()->max('computed_at')
            ?? StoreCustomerStat::query()->where('store_customer_stats.store_id', $storeId)->toBase()->max('computed_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC')->toIso8601String();
    }

    /**
     * @param  bool  $storeFigures  false for a caller bound to one branch: no figure about the whole store (new and
     *                              returning) leaves, see the class comment
     * @return array<string, mixed> self::SHAPE
     */
    public function report(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, bool $storeFigures = true): array
    {
        if (!self::enabled()) {
            return $this->build($store, $branchId, $first, $last, false, $storeFigures);
        }
        $today = CarbonImmutable::now($this->reports->timezone($store))->toDateString();
        $key = sprintf('customers-report:%d:%s:%s:%s:%s:%s', $store->id, $branchId ?? 'all', $storeFigures ? 'store' : 'branch', $first->toDateString(), $last->toDateString(), $today);

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->build($store, $branchId, $first, $last, true, $storeFigures));
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, bool $collecting, bool $storeFigures): array
    {
        $storeId = (int) $store->id;
        $computedAt = $collecting ? self::computedAt($storeId) : null;
        // New and returning are known when the caller may see the whole store and the rollup has been written at least
        // once (switched off: the zeros of the empty shape)
        $known = !$collecting || ($storeFigures && $computedAt !== null);
        $summary = $collecting ? $this->summary($storeId, $branchId, $first, $last) : [];
        $anonymous = $collecting ? $this->anonymous($storeId, $branchId, $first, $last) : [];

        $active = (int) ($summary['active'] ?? 0);
        $new = (int) ($summary['new_customers'] ?? 0);
        $orders = (int) ($summary['orders'] ?? 0);
        $revenue = Money::of($summary['revenue'] ?? null);
        $newRevenue = Money::of($summary['new_revenue'] ?? null);

        $histogram = [];
        foreach (CustomerOrdersBucket::cases() as $index => $bucket) {
            $histogram[] = ['bucket' => $bucket->value, 'customers' => (int) ($summary['bucket_' . $index] ?? 0)];
        }

        return [
            'period' => [...$this->reports->period($store, $first, $last), 'basis' => ReportBasis::CreatedAt->value],
            'branch_id' => $branchId,
            'collecting' => $collecting,
            'computed_at' => $computedAt,
            'summary' => [
                'active' => $active,
                'new' => $known ? $new : null,
                'returning' => $known ? $active - $new : null,
                'repeat_rate' => $known ? SalesInsightsService::rate($active - $new, $active) : null,
                'delivered_orders' => $orders,
                'frequency' => $active > 0 ? (string) BigDecimal::of($orders)->dividedBy($active, 2, RoundingMode::HalfUp) : null,
                'revenue' => $revenue->toString(),
                'new_revenue' => $known ? $newRevenue->toString() : null,
                'returning_revenue' => $known ? $revenue->minus($newRevenue)->toString() : null,
                'partially_refunded' => $collecting ? $this->partiallyRefunded($storeId, $branchId, $first, $last) : Money::zero()->toString(),
            ],
            'anonymous' => ['orders' => (int) ($anonymous['orders'] ?? 0), 'revenue' => Money::of($anonymous['revenue'] ?? null)->toString()],
            'months' => $this->months($storeId, $branchId, $first, $last, $collecting, $known),
            'histogram' => $histogram,
            // The list is the whole store's and all time: a request for one branch has none
            'top' => $branchId !== null ? null : ($collecting ? $this->top($store) : []),
        ];
    }

    /** The period's delivered orders of the store (branch): the sales report's own builder */
    private function delivered(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): Builder
    {
        return $this->analytics->ordersBetween($storeId, $branchId, $first, $last)->where('orders.status', OrderStatus::DELIVERED->value);
    }

    /**
     * The period's delivered customer orders, each with its customer's row of the store's rollup (`s`; none for a
     * customer the night run has not seen yet).
     */
    private function customerOrders(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): Builder
    {
        return $this->delivered($storeId, $branchId, $first, $last)
            ->whereIn('orders.channel', StoreCustomerRollup::CHANNELS)
            ->leftJoin('store_customer_stats as s', fn (JoinClause $join) => $join
                ->on('s.user_id', '=', 'orders.user_id')
                ->where('s.store_id', '=', $storeId));
    }

    /**
     * One row: the period's customers (all, and the new ones), their orders and revenue, and the customers by how
     * many orders they placed in the period (bucket_0 .. bucket_4, CustomerOrdersBucket's order). Counted by the
     * database; no customer row is read into PHP.
     *
     * @return array<string, mixed>
     */
    private function summary(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        // A customer's first order at the store: the rollup's, or the earliest of the period when that is earlier or
        // the rollup has no row (LEAST skips a NULL)
        $customers = $this->customerOrders($storeId, $branchId, $first, $last)
            ->groupBy('orders.user_id')
            ->selectRaw('orders.user_id, COUNT(*) AS n, SUM(orders.total_price) AS revenue, LEAST(MIN(orders.created_at), MIN(s.first_order_at)) AS first_at');

        $start = $first->startOfDay()->utc()->format('Y-m-d H:i:s');
        $select = 'COUNT(*) AS active, COUNT(*) FILTER (WHERE c.first_at >= ?) AS new_customers, COALESCE(SUM(c.n), 0) AS orders, '
            . 'COALESCE(SUM(c.revenue), 0) AS revenue, COALESCE(SUM(c.revenue) FILTER (WHERE c.first_at >= ?), 0) AS new_revenue';
        $bindings = [$start, $start];
        // The buckets are the enum's own rule (one definition for the store's and the platform's histogram)
        $bucket = CustomerOrdersBucket::sql('c.n');
        foreach (CustomerOrdersBucket::cases() as $index => $case) {
            $select .= ", COUNT(*) FILTER (WHERE {$bucket} = ?) AS bucket_{$index}";
            $bindings[] = $case->value;
        }

        return (array) DB::query()->fromSub($customers, 'c')->selectRaw($select, $bindings)->first();
    }

    /**
     * The period's delivered orders without a customer: the till's and the aggregators'.
     *
     * @return array<string, mixed>
     */
    private function anonymous(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        return (array) $this->delivered($storeId, $branchId, $first, $last)
            ->where(fn (Builder $orders) => $orders->whereNotIn('orders.channel', StoreCustomerRollup::CHANNELS)->orWhereNull('orders.channel'))
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(orders.total_price), 0) AS revenue')
            ->first();
    }

    /**
     * Approved partial refunds OF CUSTOMER ORDERS (the till's and the aggregators' refunds are not here, as their
     * revenue is not in `summary`) decided in the period (A.1 `partially_refunded`): its own basis (`decided_at`),
     * informational, never taken off the revenue.
     */
    private function partiallyRefunded(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): string
    {
        $amount = DB::table('order_refund_requests AS r')
            ->join('orders', 'orders.id', '=', 'r.order_id')
            ->where('r.store_id', $storeId)
            ->where('orders.store_id', $storeId)
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.channel', StoreCustomerRollup::CHANNELS)
            ->when($branchId !== null, fn (Builder $query) => $query->where('orders.branch_id', $branchId))
            ->where('r.status', 'approved')
            ->where('r.decided_at', '>=', $first->startOfDay()->utc()->format('Y-m-d H:i:s'))
            ->where('r.decided_at', '<', $last->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'))
            ->sum('r.amount');

        return Money::of($amount)->toString();
    }

    /**
     * One row per calendar month the period touches (the store's time zone), oldest first, a month without orders as
     * zeros.
     *
     * @param  bool  $known  false: `new`, `returning` and `returned_30d` are null (see build())
     * @return list<array{month: string, new: int|null, returning: int|null, active: int, returned_30d: string|null, complete: bool}>
     */
    private function months(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, bool $collecting, bool $known): array
    {
        $timezone = $first->getTimezone()->getName();
        $rows = [];
        if ($collecting) {
            $local = fn (string $column): string => "date_trunc('month', ({$column} AT TIME ZONE 'UTC') AT TIME ZONE ?)";
            // A customer's month: their orders of the period in it. `first_at` is the same for all their months (the
            // rollup's first order, or the earliest order of the whole period)
            $customerMonths = $this->customerOrders($storeId, $branchId, $first, $last)
                ->groupByRaw('1, 2')
                ->selectRaw("orders.user_id, {$local('orders.created_at')} AS month, "
                    . 'MIN(MIN(orders.created_at)) OVER (PARTITION BY orders.user_id) AS first_seen, '
                    . 'LEAST(MIN(MIN(orders.created_at)) OVER (PARTITION BY orders.user_id), MIN(s.first_order_at)) AS first_at, MIN(s.second_order_at) AS second_at', [$timezone]);

            // New in the month: the first order at the store is in the period, and this is the customer's first month
            // of the period (of the branch, when one is asked for). So every new customer of `summary` is new in
            // exactly one month, also when their first order was at another branch
            $isNew = "(m.first_at >= ? AND {$local('m.first_seen')} = m.month)";
            $start = $first->startOfDay()->utc()->format('Y-m-d H:i:s');
            $rows = DB::query()->fromSub($customerMonths, 'm')
                ->groupBy('m.month')
                ->selectRaw("to_char(m.month, 'YYYY-MM') AS month, COUNT(*) AS active, COUNT(*) FILTER (WHERE {$isNew}) AS new_customers, "
                    . "COUNT(*) FILTER (WHERE {$isNew} AND m.second_at IS NOT NULL AND m.second_at < m.first_at + make_interval(days => ?)) AS returned",
                    [$start, $timezone, $start, $timezone, self::RETURN_DAYS])
                ->get()->keyBy('month')->map(fn (object $row) => (array) $row)->all();
        }

        $now = CarbonImmutable::now($timezone);
        $months = [];
        for ($month = $first->startOfMonth(); $month->lessThanOrEqualTo($last); $month = $month->addMonthNoOverflow()) {
            $row = $rows[$month->format('Y-m')] ?? null;
            $new = (int) ($row['new_customers'] ?? 0);
            $active = (int) ($row['active'] ?? 0);
            // Everybody new in the month has had their 30 days once the month's last day + 30 days has passed
            $complete = $now->greaterThanOrEqualTo($month->addMonthNoOverflow()->addDays(self::RETURN_DAYS));
            $months[] = [
                'month' => $month->format('Y-m'),
                'new' => $known ? $new : null,
                'returning' => $known ? $active - $new : null,
                'active' => $active,
                'returned_30d' => $complete && $collecting && $known ? SalesInsightsService::rate((int) ($row['returned'] ?? 0), $new) : null,
                'complete' => $complete,
            ];
        }

        return $months;
    }

    /**
     * The store's regulars of all time, from the rollup: most delivered orders first (then revenue, then the latest
     * order). The customer's name and phone are read here and leave shortened and masked.
     *
     * @return list<array{key: string, name: string, phone: string|null, orders: int, revenue: string, last_order_on: string}>
     */
    private function top(Store $store): array
    {
        $storeId = (int) $store->id;
        $timezone = $this->reports->timezone($store);

        $rows = StoreCustomerStat::query()
            ->where('store_customer_stats.store_id', $storeId)
            ->where('store_customer_stats.delivered_orders', '>=', self::TOP_MIN_ORDERS)
            ->join('users', 'users.id', '=', 'store_customer_stats.user_id')
            ->whereNull('users.deleted_at')
            // The store's own staff order too (a test order, lunch): not customers to show
            ->where(fn ($users) => $users->whereNull('users.store_id')->orWhere('users.store_id', '!=', $storeId))
            // Nor is a RIZQIM team member (a test order from the office)
            ->whereNotIn('users.role', [UserRole::SUPER_ADMIN->value, UserRole::PLATFORM->value])
            ->whereNull('users.platform_role')
            ->orderByDesc('store_customer_stats.delivered_orders')
            ->orderByDesc('store_customer_stats.revenue')
            ->orderByDesc('store_customer_stats.last_order_at')
            ->orderBy('store_customer_stats.user_id')
            ->limit(self::TOP_LIMIT)
            ->toBase()
            ->get(['store_customer_stats.user_id', 'users.name', 'users.phone', 'store_customer_stats.delivered_orders', 'store_customer_stats.revenue', 'store_customer_stats.last_order_at']);

        $top = [];
        foreach ($rows as $row) {
            // Only a phone PiiMask knows how to mask (an Uzbek number, with or without 998): any other form is not shown
            $digits = strlen((string) preg_replace('/\D/', '', (string) $row->phone));
            $phone = $digits === 12 || $digits === 9 ? PiiMask::phone((string) $row->phone) : null;
            $top[] = [
                'key' => self::key($storeId, (int) $row->user_id),
                'name' => PiiMask::shortName($row->name),
                'phone' => $phone,
                'orders' => (int) $row->delivered_orders,
                'revenue' => Money::of($row->revenue)->toString(),
                'last_order_on' => CarbonImmutable::parse((string) $row->last_order_at, 'UTC')->setTimezone($timezone)->toDateString(),
            ];
        }

        return $top;
    }
}
