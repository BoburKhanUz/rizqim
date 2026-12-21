<?php

namespace App\Services\Order;

use App\Domain\Pos\Reports\DayReport;
use App\Enums\OrderStatus;
use App\Enums\ReportBasis;
use App\Models\Store;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Plan step 9 (docs/ANALYTICS_PLAN.md 4.4): what the sales report adds to SalesReportService: the weekday split, the
 * weekday x hour heat map, the comparison with an earlier period and the branch table.
 *
 * ONE BASIS: orders by `orders.created_at` in the store's time zone (the basis of /owner/reports/sales and
 * /owner/analytics: an order counts at the moment it was placed); revenue is the total of the delivered orders. This is NOT
 * the till basis of /owner/reports/hourly and /owner/reports/day (payments of the shifts, HourlySales/DayReport): the
 * two are never mixed in one figure; every response here says `basis: created_at`. The by-hour money of the till is
 * HourlySales and is not computed again here; the heat map is the orders' own count by the hour they were placed.
 *
 * Every figure comes from OwnerAnalyticsService::ordersBetween() (one definition of "the orders of a period") and its
 * status rules, so the weekdays, the heat map and the branches add up to the summary of the same period.
 */
final class SalesInsightsService
{
    public const CACHE_SECONDS = 60;

    /** ISO weekday (1 = Monday) => name */
    public const WEEKDAYS = [1 => 'Dushanba', 2 => 'Seshanba', 3 => 'Chorshanba', 4 => 'Payshanba', 5 => 'Juma', 6 => 'Shanba', 7 => 'Yakshanba'];

    public const COMPARE_MODES = ['previous_period', 'previous_year'];

    public const INCLUDES = ['weekdays', 'heatmap', 'hours'];

    private const COUNT_KEYS = ['orders_count', 'delivered_count', 'canceled_count', 'refunded_count', 'active_count'];

    public const DELTA_COUNT = 'array{absolute: int, percent: int|null}';

    public const DELTA_MONEY = 'array{absolute: string, percent: int|null}';

    public const DELTA_SUMMARY = 'array{orders_count: ' . self::DELTA_COUNT . ', delivered_count: ' . self::DELTA_COUNT . ', canceled_count: ' . self::DELTA_COUNT . ', refunded_count: ' . self::DELTA_COUNT . ', active_count: ' . self::DELTA_COUNT . ', revenue: ' . self::DELTA_MONEY . ', average_check: ' . self::DELTA_MONEY . '}';

    public const WEEKDAY_ROW = 'array{weekday: int, label: string, days: int, orders: int, delivered: int, revenue: string}';

    public const HEATMAP = 'array{timezone: string, basis: string, max: int, total: int, rows: list<array{weekday: int, hours: list<int>}>}';

    public const HOURS = 'array{timezone: string, basis: string, rows: list<array{hour: int, orders: int, delivered: int, revenue: string}>}';

    private const PERIOD = 'array{from: string, to: string, days: int, timezone: string, basis: string}';

    private const BRANCH_FIELDS = 'branch_id: int|null, name: string|null, orders_count: int, delivered_count: int, canceled_count: int, cancel_rate: string|null, revenue: string, average_check: string, average_prep_seconds: int|null, average_delivery_seconds: int|null';

    private const BRANCH_DELTA = 'array{orders_count: ' . self::DELTA_COUNT . ', delivered_count: ' . self::DELTA_COUNT . ', revenue: ' . self::DELTA_MONEY . ', average_check: ' . self::DELTA_MONEY . ', cancel_rate_points: string|null}';

    public const BRANCHES = 'array{period: ' . self::PERIOD . ', branch_id: int|null, compare: string|null, previous_period: ' . self::PERIOD . '|null, branches: list<array{' . self::BRANCH_FIELDS . ', delta: ' . self::BRANCH_DELTA . '|null}>, totals: array{' . self::BRANCH_FIELDS . ', delta: ' . self::BRANCH_DELTA . '|null}}';

    public function __construct(
        private readonly OwnerAnalyticsService $analytics,
        private readonly SalesReportService $reports,
    ) {}

    /**
     * The sales report with the optional blocks: `include` (weekdays, heatmap) and `compare` (a `previous` report of the
     * same shape and a `delta` per summary figure).
     *
     * @param  list<string>  $include
     * @return array<string, mixed>
     */
    public function sales(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, string $groupBy, array $include, ?string $compare): array
    {
        $report = $this->withBlocks($this->reports->sales($store, $branchId, $first, $last, $groupBy), $store, $branchId, $first, $last, $include);

        if ($compare !== null) {
            [$previousFirst, $previousLast] = $this->previousRange($first, $last, $compare);
            $previous = $this->withBlocks($this->reports->sales($store, $branchId, $previousFirst, $previousLast, $groupBy), $store, $branchId, $previousFirst, $previousLast, $include);

            $report['compare'] = $compare;
            $report['previous'] = $previous;
            $report['delta'] = $this->delta($report['summary'], $previous['summary']);
        }

        return $report;
    }

    /**
     * The earlier period to compare with: `previous_period` is the same number of days straight before the first day (a
     * 7-day week against the week before); `previous_year` the same calendar dates a year earlier, except that a
     * period of a whole number of weeks (7, 14, 28 ... days) goes back 52 weeks (364 days) so that its weekdays line up.
     * Any other length keeps the calendar dates; 29 February goes to 28 February of the year before (no overflow into March).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function previousRange(CarbonImmutable $first, CarbonImmutable $last, string $mode): array
    {
        $days = (int) $first->diffInDays($last) + 1;

        if ($mode === 'previous_year') {
            return $days % 7 === 0 ? [$first->subDays(364), $last->subDays(364)] : [$first->subYearNoOverflow(), $last->subYearNoOverflow()];
        }

        $previousLast = $first->subDay();

        return [$previousLast->subDays($days - 1), $previousLast];
    }

    /**
     * The change of every summary figure against $previous: the difference (a whole number, money as a string) and the
     * whole-percent change, null when the earlier period had none of it ("—" on screen). Percentages are worked out on
     * integers (DayReport::percentChange).
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $previous
     * @return array<string, array{absolute: int|string, percent: int|null}>
     */
    public function delta(array $current, array $previous): array
    {
        $delta = [];
        foreach (self::COUNT_KEYS as $key) {
            $delta[$key] = [
                'absolute' => (int) $current[$key] - (int) $previous[$key],
                'percent' => DayReport::percentChange((string) (int) $previous[$key], (string) (int) $current[$key]),
            ];
        }
        foreach (['revenue', 'average_check'] as $key) {
            $delta[$key] = [
                'absolute' => Money::of($current[$key])->minus($previous[$key])->toString(),
                'percent' => DayReport::percentChange((string) $previous[$key], (string) $current[$key]),
            ];
        }

        return $delta;
    }

    /**
     * Orders by the weekday (Monday = 1) and the hour (0-23) they were placed in the store's time zone: the heat map.
     * Weekdays have the delivered figures and revenue too.
     *
     * @param  list<string>  $include
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function withBlocks(array $report, Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, array $include): array
    {
        if ($include === []) {
            return $report;
        }

        $timezone = $this->reports->timezone($store);
        $grid = $this->grid($this->analytics->ordersBetween((int) $store->id, $branchId, $first, $last), $timezone);

        if (in_array('weekdays', $include, true)) {
            $report['weekdays'] = $this->weekdays($grid, $first, $last);
        }
        if (in_array('heatmap', $include, true)) {
            $report['heatmap'] = $this->heatmap($grid, $timezone);
        }
        if (in_array('hours', $include, true)) {
            $report['hours'] = $this->hours($grid, $timezone);
        }

        return $report;
    }

    /**
     * @return array<int, array<int, array{orders: int, delivered: int, revenue: Money}>> weekday => hour => figures
     */
    private function grid(Builder $orders, string $timezone): array
    {
        $local = "((orders.created_at AT TIME ZONE 'UTC') AT TIME ZONE ?)";
        $delivered = OrderStatus::DELIVERED->value;

        $rows = $orders
            ->selectRaw(
                "EXTRACT(ISODOW FROM {$local})::int AS dow, EXTRACT(HOUR FROM {$local})::int AS hour, COUNT(*) AS orders, "
                . 'COUNT(*) FILTER (WHERE orders.status = ?) AS delivered, SUM(orders.total_price) FILTER (WHERE orders.status = ?) AS revenue',
                [$timezone, $timezone, $delivered, $delivered],
            )
            ->groupByRaw('1, 2')
            ->get();

        $grid = [];
        foreach ($rows as $row) {
            $grid[(int) $row->dow][(int) $row->hour] = ['orders' => (int) $row->orders, 'delivered' => (int) $row->delivered, 'revenue' => Money::of($row->revenue ?? null)];
        }

        return $grid;
    }

    /**
     * Seven rows, Monday first, zeros included; `days` is how many days of that weekday the period has.
     *
     * @param  array<int, array<int, array{orders: int, delivered: int, revenue: Money}>>  $grid
     * @return list<array{weekday: int, label: string, days: int, orders: int, delivered: int, revenue: string}>
     */
    private function weekdays(array $grid, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $days = array_fill(1, 7, 0);
        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $days[$day->dayOfWeekIso]++;
        }

        $rows = [];
        foreach (self::WEEKDAYS as $weekday => $label) {
            $orders = 0;
            $delivered = 0;
            $revenue = Money::zero();
            foreach ($grid[$weekday] ?? [] as $cell) {
                $orders += $cell['orders'];
                $delivered += $cell['delivered'];
                $revenue = $revenue->plus($cell['revenue']);
            }
            $rows[] = ['weekday' => $weekday, 'label' => $label, 'days' => $days[$weekday], 'orders' => $orders, 'delivered' => $delivered, 'revenue' => $revenue->toString()];
        }

        return $rows;
    }

    /**
     * 7 x 24 order counts (every status, as `orders_count`), Monday first; `max` is the busiest cell (for the colour scale).
     *
     * @param  array<int, array<int, array{orders: int, delivered: int, revenue: Money}>>  $grid
     * @return array{timezone: string, basis: string, max: int, total: int, rows: list<array{weekday: int, hours: list<int>}>}
     */
    private function heatmap(array $grid, string $timezone): array
    {
        $rows = [];
        $max = 0;
        $total = 0;
        foreach (array_keys(self::WEEKDAYS) as $weekday) {
            $hours = [];
            for ($hour = 0; $hour < 24; $hour++) {
                $count = $grid[$weekday][$hour]['orders'] ?? 0;
                $hours[] = $count;
                $max = max($max, $count);
                $total += $count;
            }
            $rows[] = ['weekday' => $weekday, 'hours' => $hours];
        }

        return ['timezone' => $timezone, 'basis' => ReportBasis::CreatedAt->value, 'max' => $max, 'total' => $total, 'rows' => $rows];
    }

    /**
     * 24 rows (hour 0-23 of the store's time zone), the grid summed over the weekdays: orders placed in that hour (every
     * status), the delivered ones and their revenue. Same `created_at` basis as the heat map; NOT the till's hours
     * (HourlySales, /owner/reports/hourly).
     *
     * @param  array<int, array<int, array{orders: int, delivered: int, revenue: Money}>>  $grid
     * @return array{timezone: string, basis: string, rows: list<array{hour: int, orders: int, delivered: int, revenue: string}>}
     */
    private function hours(array $grid, string $timezone): array
    {
        $rows = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $orders = 0;
            $delivered = 0;
            $revenue = Money::zero();
            foreach ($grid as $cells) {
                if (isset($cells[$hour])) {
                    $orders += $cells[$hour]['orders'];
                    $delivered += $cells[$hour]['delivered'];
                    $revenue = $revenue->plus($cells[$hour]['revenue']);
                }
            }
            $rows[] = ['hour' => $hour, 'orders' => $orders, 'delivered' => $delivered, 'revenue' => $revenue->toString()];
        }

        return ['timezone' => $timezone, 'basis' => ReportBasis::CreatedAt->value, 'rows' => $rows];
    }

    // --- branches -----------------------------------------------------------------------------------------------

    /**
     * One row per branch (all of the store's branches, an empty one as zeros; a branch-bound caller: their own only),
     * with the orders placed without a branch as a row of their own (whole-store callers), and a total row. Cancel
     * rate = canceled + rejected over the orders; the times are OwnerAnalyticsService::times() (accepted -> preparing
     * and out with the courier -> delivered). `compare` adds `delta` to every row.
     *
     * @return array<string, mixed>
     */
    public function branches(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, ?string $compare): array
    {
        $key = sprintf('branches-report:%d:%s:%s:%s:%s', $store->id, $branchId ?? 'all', $first->toDateString(), $last->toDateString(), $compare ?? '-');

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->buildBranches($store, $branchId, $first, $last, $compare));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBranches(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, ?string $compare): array
    {
        $current = $this->branchFigures($store, $branchId, $first, $last);
        $previous = null;
        $previousPeriod = null;
        if ($compare !== null) {
            [$previousFirst, $previousLast] = $this->previousRange($first, $last, $compare);
            $previous = $this->branchFigures($store, $branchId, $previousFirst, $previousLast);
            $previousPeriod = $this->reports->period($store, $previousFirst, $previousLast);
        }

        $rows = [];
        foreach ($current['rows'] as $row) {
            $rows[] = $this->branchRow($row, $previous !== null ? ($previous['rows'][$row['key']] ?? null) : null, $previous !== null);
        }
        usort($rows, fn (array $a, array $b) => Money::of($b['revenue'])->compareTo($a['revenue']) ?: ($a['branch_id'] ?? PHP_INT_MAX) <=> ($b['branch_id'] ?? PHP_INT_MAX));

        return [
            'period' => $this->reports->period($store, $first, $last),
            'branch_id' => $branchId,
            'compare' => $compare,
            'previous_period' => $previousPeriod,
            'branches' => $rows,
            'totals' => $this->branchRow($current['totals'], $previous['totals'] ?? null, $previous !== null),
        ];
    }

    /**
     * @return array{rows: array<string, array<string, mixed>>, totals: array<string, mixed>}
     */
    private function branchFigures(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $storeId = (int) $store->id;
        $delivered = OrderStatus::DELIVERED->value;

        $times = $this->analytics->timesByBranch($this->analytics->ordersBetween($storeId, $branchId, $first, $last));
        $groups = $this->analytics->ordersBetween($storeId, $branchId, $first, $last)
            ->groupBy('orders.branch_id')
            ->selectRaw(
                'orders.branch_id AS branch_id, COUNT(*) AS orders, COUNT(*) FILTER (WHERE orders.status = ?) AS delivered, '
                . 'COUNT(*) FILTER (WHERE orders.status IN (?, ?)) AS canceled, SUM(orders.total_price) FILTER (WHERE orders.status = ?) AS revenue',
                [$delivered, OrderStatus::CANCELED->value, OrderStatus::REJECTED->value, $delivered],
            )
            ->get()
            ->keyBy(fn (object $row) => $row->branch_id === null ? 'none' : (string) $row->branch_id);

        $names = DB::table('branches')->where('store_id', $storeId)
            ->when($branchId !== null, fn (Builder $query) => $query->where('id', $branchId))
            ->pluck('name', 'id');

        $keys = $names->keys()->map(fn ($id) => (string) $id)->all();
        if ($groups->has('none') && $branchId === null) {
            $keys[] = 'none';
        }

        $rows = [];
        $totals = ['orders' => 0, 'delivered' => 0, 'canceled' => 0, 'revenue' => Money::zero()];
        foreach ($keys as $key) {
            $group = $groups->get($key);
            $row = [
                'key' => $key,
                'branch_id' => $key === 'none' ? null : (int) $key,
                'name' => $key === 'none' ? null : (string) $names->get((int) $key),
                'orders' => (int) ($group->orders ?? 0),
                'delivered' => (int) ($group->delivered ?? 0),
                'canceled' => (int) ($group->canceled ?? 0),
                'revenue' => Money::of($group->revenue ?? null),
                'times' => $times['branches'][$key] ?? ['average_prep_seconds' => null, 'average_delivery_seconds' => null],
            ];
            $rows[$key] = $row;
            $totals['orders'] += $row['orders'];
            $totals['delivered'] += $row['delivered'];
            $totals['canceled'] += $row['canceled'];
            $totals['revenue'] = $totals['revenue']->plus($row['revenue']);
        }

        $totals += ['key' => 'totals', 'branch_id' => null, 'name' => null, 'times' => $times['totals']];

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * @param  array<string, mixed>  $figures
     * @param  array<string, mixed>|null  $before
     * @return array<string, mixed>
     */
    private function branchRow(array $figures, ?array $before, bool $withDelta): array
    {
        $row = $this->branchValues($figures);
        $row['delta'] = null;

        if ($withDelta) {
            $earlier = $this->branchValues($before ?? ['orders' => 0, 'delivered' => 0, 'canceled' => 0, 'revenue' => Money::zero(), 'times' => ['average_prep_seconds' => null, 'average_delivery_seconds' => null]]);
            $delta = $this->delta(
                ['orders_count' => $row['orders_count'], 'delivered_count' => $row['delivered_count'], 'canceled_count' => $row['canceled_count'], 'refunded_count' => 0, 'active_count' => 0, 'revenue' => $row['revenue'], 'average_check' => $row['average_check']],
                ['orders_count' => $earlier['orders_count'], 'delivered_count' => $earlier['delivered_count'], 'canceled_count' => $earlier['canceled_count'], 'refunded_count' => 0, 'active_count' => 0, 'revenue' => $earlier['revenue'], 'average_check' => $earlier['average_check']],
            );
            $row['delta'] = [
                'orders_count' => $delta['orders_count'],
                'delivered_count' => $delta['delivered_count'],
                'revenue' => $delta['revenue'],
                'average_check' => $delta['average_check'],
                'cancel_rate_points' => $row['cancel_rate'] !== null && $earlier['cancel_rate'] !== null
                    ? BigDecimal::of($row['cancel_rate'])->minus($earlier['cancel_rate'])->toScale(1)->toString()
                    : null,
            ];
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    private function branchValues(array $figures): array
    {
        return [
            'branch_id' => $figures['branch_id'] ?? null,
            'name' => $figures['name'] ?? null,
            'orders_count' => $figures['orders'],
            'delivered_count' => $figures['delivered'],
            'canceled_count' => $figures['canceled'],
            'cancel_rate' => self::rate($figures['canceled'], $figures['orders']),
            'revenue' => $figures['revenue']->toString(),
            'average_check' => $this->analytics->average($figures['revenue'], $figures['delivered'])->toString(),
            'average_prep_seconds' => $figures['times']['average_prep_seconds'],
            'average_delivery_seconds' => $figures['times']['average_delivery_seconds'],
        ];
    }

    /**
     * $part of $whole in percent with one decimal ("12.5"), worked out exactly; null when there is no whole.
     */
    public static function rate(int $part, int $whole): ?string
    {
        if ($whole <= 0) {
            return null;
        }

        return BigDecimal::of($part)->multipliedBy(100)->dividedBy($whole, 1, RoundingMode::HalfUp)->toString();
    }
}
