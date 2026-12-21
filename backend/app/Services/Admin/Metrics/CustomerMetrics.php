<?php

namespace App\Services\Admin\Metrics;

use App\Enums\AcquisitionKind;
use App\Enums\CustomerOrdersBucket;
use App\Enums\OrderChannel;
use App\Enums\StoresCountBucket;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Order\SalesInsightsService;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 15 (docs/ANALYTICS_PLAN.md rows 13, 15; T4 design 5): Ko'rsatkichlar → "Mijozlar", the platform's customers
 * by month, read from the rollups (platform_cohort_stats for the months, grouped reads of platform_customer_stats for
 * the rest). Counts and sums only: no row and no user id leaves this class, and a request never scans orders.
 *
 * - A month is a Tashkent month. `new` = customers whose first delivered order is in it; `returning` = customers who
 *   ordered in it and had their first order earlier (the cells of the `all` segment, cohort + offset = the month);
 *   `active` = both. `repeat_rate` = returning ÷ active, `frequency` = orders ÷ active, `gmv` = the month's delivered
 *   orders. `returned_30d` = the share of the month's new customers whose second order came less than 30 days after
 *   the first; null until the month's last day + 30 days has passed (and when nobody was new).
 * - Totals count every customer on record. `ltv_*` = the average customer's GMV / commission so far (null when empty).
 * - Switched off (analytics.customers.enabled): the same shape with zeros, no query, `collecting: false`.
 */
final class CustomerMetrics
{
    public const SHAPE = 'array{timezone: string, collecting: bool, computed_at: string|null, '
        . 'months: list<array{month: string, new: int, returning: int, active: int, repeat_rate: string|null, returned_30d: string|null, orders: int, frequency: string|null, gmv: string}>, '
        . 'totals: array{customers: int, repeat_customers: int, gmv: string, commission: string, ltv_gmv: string|null, ltv_commission: string|null}, '
        . 'histogram: list<array{bucket: \App\Enums\CustomerOrdersBucket, customers: int}>, '
        . 'stores_per_customer: list<array{bucket: \App\Enums\StoresCountBucket, customers: int}>, '
        . 'first_channel: list<array{channel: string, label: string, customers: int}>, '
        . 'acquisition: list<array{kind: \App\Enums\AcquisitionKind, customers: int, gmv: string}>}';

    /** A second order less than this many days after the first counts as "came back" */
    public const RETURN_DAYS = 30;

    public const CACHE_SECONDS = 120;

    /**
     * @param  int  $months  MetricsMonths::MIN..MAX, the last one is the month in progress
     * @return array<string, mixed> self::SHAPE
     */
    public function report(int $months, ?CarbonImmutable $now = null): array
    {
        // The rollups change once a night: a request (no explicit clock) is answered from a 2-minute cache
        if ($now !== null) {
            return $this->build($months, $now);
        }

        return Cache::remember(
            'admin:metrics:customers:' . $months . ':' . (int) config('analytics.customers.enabled'),
            self::CACHE_SECONDS,
            fn () => $this->build($months, null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function build(int $months, ?CarbonImmutable $now): array
    {
        $timezone = PlatformCustomerRollup::timezone();
        $now = ($now ?? PlatformStats::now())->setTimezone($timezone);
        $collecting = (bool) config('analytics.customers.enabled');
        $boundaries = MetricsMonths::boundaries($months, $now);
        $starts = array_slice($boundaries, 0, $months);

        $byMonth = [];
        $returned = [];
        $acquisition = [];
        $totals = null;
        $histogram = $stores = [];
        $channels = [];
        $computedAt = null;
        if ($collecting) {
            $byMonth = $this->activity($starts[0], end($starts));
            $returned = $this->returned($starts[0], $timezone);
            [$totals, $histogram, $stores, $channels, $acquisition] = $this->customerFigures();
            $max = DB::table('platform_cohort_stats')->max('computed_at');
            $computedAt = $max === null ? null : CarbonImmutable::parse((string) $max, 'UTC')->toIso8601String();
        }

        $rows = [];
        foreach ($starts as $start) {
            $key = MetricsMonths::key($start);
            $row = $byMonth[$key] ?? null;
            $new = (int) ($row->new_customers ?? 0);
            $returning = (int) ($row->returning_customers ?? 0);
            $active = $new + $returning;
            $orders = (int) ($row->orders ?? 0);
            $rows[] = [
                'month' => $key,
                'new' => $new,
                'returning' => $returning,
                'active' => $active,
                'repeat_rate' => SalesInsightsService::rate($returning, $active),
                'returned_30d' => $this->returnedRate($start, $returned[$key] ?? null, $now),
                'orders' => $orders,
                'frequency' => $active > 0 ? BigDecimal::of($orders)->dividedBy($active, 1, RoundingMode::HalfUp)->toString() : null,
                'gmv' => Money::of($row->gmv ?? 0)->toString(),
            ];
        }

        $customers = (int) ($totals->customers ?? 0);
        $gmv = Money::of($totals->gmv ?? 0);
        $commission = Money::of($totals->commission ?? 0);

        return [
            'timezone' => $timezone,
            'collecting' => $collecting,
            'computed_at' => $computedAt,
            'months' => $rows,
            'totals' => [
                'customers' => $customers,
                'repeat_customers' => (int) ($totals->repeat_customers ?? 0),
                'gmv' => $gmv->toString(),
                'commission' => $commission->toString(),
                'ltv_gmv' => $this->average($gmv, $customers),
                'ltv_commission' => $this->average($commission, $customers),
            ],
            'histogram' => array_map(
                fn (CustomerOrdersBucket $bucket) => ['bucket' => $bucket->value, 'customers' => (int) ($histogram[$bucket->value] ?? 0)],
                CustomerOrdersBucket::cases(),
            ),
            'stores_per_customer' => array_map(
                fn (StoresCountBucket $bucket) => ['bucket' => $bucket->value, 'customers' => (int) ($stores[$bucket->value] ?? 0)],
                StoresCountBucket::cases(),
            ),
            'first_channel' => array_map(fn (array $row) => [
                'channel' => $row['k'],
                'label' => OrderChannel::tryFrom($row['k'])?->label() ?? $row['k'],
                'customers' => $row['customers'],
            ], $channels),
            'acquisition' => array_map(function (AcquisitionKind $kind) use ($acquisition) {
                $row = $acquisition[$kind->stored()->value] ?? null;

                return ['kind' => $kind->value, 'customers' => $row['customers'] ?? 0, 'gmv' => Money::of($row['gmv'] ?? 0)->toString()];
            }, AcquisitionKind::cases()),
        ];
    }

    /**
     * New / returning customers, orders and GMV by the Tashkent month they happened in (the `all` segment's cells).
     *
     * @return array<string, object> month (Y-m) => row
     */
    private function activity(CarbonImmutable $first, CarbonImmutable $last): array
    {
        $month = "(cohort_month + make_interval(months => month_offset::int))::date";

        return DB::table('platform_cohort_stats')
            ->where('segment', 'all')
            ->whereRaw("{$month} BETWEEN ? AND ?", [$first->format('Y-m-d'), $last->format('Y-m-d')])
            ->groupByRaw($month)
            ->selectRaw("to_char({$month}, 'YYYY-MM') AS month, "
                . 'COALESCE(SUM(customers) FILTER (WHERE month_offset = 0), 0) AS new_customers, '
                . 'COALESCE(SUM(customers) FILTER (WHERE month_offset > 0), 0) AS returning_customers, '
                . 'SUM(orders) AS orders, SUM(gmv) AS gmv')
            ->get()->keyBy('month')->all();
    }

    /**
     * For each month of first orders (Tashkent): new customers and those who ordered again within RETURN_DAYS.
     *
     * @return array<string, object> month (Y-m) => row {new_customers, returned}
     */
    private function returned(CarbonImmutable $first, string $timezone): array
    {
        $month = "date_trunc('month', (first_order_at AT TIME ZONE 'UTC') AT TIME ZONE ?)";

        return DB::table('platform_customer_stats')
            ->where('first_order_at', '>=', $first->utc()->format('Y-m-d H:i:s'))
            ->groupByRaw('1')
            ->selectRaw("to_char({$month}, 'YYYY-MM') AS month, COUNT(*) AS new_customers, "
                . 'COUNT(*) FILTER (WHERE second_order_at IS NOT NULL AND second_order_at < first_order_at + interval \'' . self::RETURN_DAYS . ' days\') AS returned', [$timezone])
            ->get()->keyBy('month')->all();
    }

    private function returnedRate(CarbonImmutable $start, ?object $row, CarbonImmutable $now): ?string
    {
        $closed = $start->addMonthNoOverflow()->addDays(self::RETURN_DAYS);
        if ($row === null || $closed->greaterThan($now)) {
            return null;
        }

        return SalesInsightsService::rate((int) $row->returned, (int) $row->new_customers);
    }

    /**
     * Everything that reads one row per customer, in a single pass over platform_customer_stats: the totals (the empty
     * grouping set), the first channels and the acquisition kinds (one grouping set each) and, as FILTERed counts, the
     * histogram and the stores buckets.
     *
     * @return array{0: object, 1: array<int|string, int>, 2: array<int|string, int>, 3: list<array{k: string, customers: int}>, 4: array<int, array{customers: int, gmv: mixed}>}
     */
    private function customerFigures(): array
    {
        $orders = CustomerOrdersBucket::sql('delivered_orders');
        $storesSql = StoresCountBucket::sql('stores_count');
        $select = [
            'GROUPING(first_channel) AS g_channel', 'GROUPING(acquisition) AS g_acquisition',
            'first_channel', 'acquisition',
            'COUNT(*) AS customers', 'COUNT(second_order_at) AS repeat_customers',
            'COALESCE(SUM(gmv), 0) AS gmv', 'COALESCE(SUM(commission), 0) AS commission',
        ];
        $bindings = [];
        foreach (CustomerOrdersBucket::cases() as $i => $bucket) {
            $select[] = "COUNT(*) FILTER (WHERE ({$orders}) = ?) AS h{$i}";
            $bindings[] = $bucket->value;
        }
        foreach (StoresCountBucket::cases() as $i => $bucket) {
            $select[] = "COUNT(*) FILTER (WHERE ({$storesSql}) = ?) AS s{$i}";
            $bindings[] = $bucket->value;
        }

        $rows = DB::table('platform_customer_stats')
            ->groupByRaw('GROUPING SETS ((), (first_channel), (acquisition))')
            ->selectRaw(implode(', ', $select), $bindings)->get();

        $totals = $rows->first(fn (object $row) => (int) $row->g_channel === 1 && (int) $row->g_acquisition === 1) ?? new \stdClass();
        $histogram = $stores = [];
        foreach (CustomerOrdersBucket::cases() as $i => $bucket) {
            $histogram[$bucket->value] = (int) ($totals->{"h{$i}"} ?? 0);
        }
        foreach (StoresCountBucket::cases() as $i => $bucket) {
            $stores[$bucket->value] = (int) ($totals->{"s{$i}"} ?? 0);
        }
        $channels = $rows->filter(fn (object $row) => (int) $row->g_channel === 0)
            ->map(fn (object $row): array => ['k' => (string) $row->first_channel, 'customers' => (int) $row->customers])
            ->sortBy([['customers', 'desc'], ['k', 'asc']])->values()->all();
        $acquisition = [];
        foreach ($rows->filter(fn (object $row) => (int) $row->g_acquisition === 0) as $row) {
            $acquisition[(int) $row->acquisition] = ['customers' => (int) $row->customers, 'gmv' => $row->gmv];
        }

        return [$totals, $histogram, $stores, $channels, $acquisition];
    }

    private function average(Money $sum, int $customers): ?string
    {
        return $customers > 0 ? BigDecimal::of($sum->toString())->dividedBy($customers, 2, RoundingMode::HalfUp)->toString() : null;
    }
}
