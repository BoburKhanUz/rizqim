<?php

namespace App\Services\Order;

use App\Enums\ReportBasis;
use App\Models\Store;
use App\Models\StoreCohortStat;
use App\Support\Money;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * T4 step 14 (docs/ANALYTICS_PLAN.md 4.3, A.1; T4 design 5): the store's cohort table for the partner web "Mijozlar" —
 * customers by the month of their first delivered order at the store (the store's time zone) and what they did in
 * the months after. Read from the nightly rollup (store_cohort_stats, StoreCustomerRollup); a request never scans
 * orders. Counts and sums only: no customer is named. Store-wide (the rollup has no branch).
 *
 * One row per cohort month, the last `months` months ending with the current one, oldest first, a month without a new
 * customer as zeros. Each list is `months` long and its index is the month offset: 0 is the cohort's own month.
 * - `retention[k]`: the cohort's customers who ordered in month k, in percent of the cohort (offset 0 is 100.0);
 * - `orders[k]`, `revenue[k]`: their delivered orders and revenue in month k;
 * - `ltv[k]`: the revenue of months 0..k per customer of the cohort.
 * A month that has not started yet is null in every list; a cohort without customers has no share and no LTV (null).
 * The figures are the orders as they were at `computed_at` (a later refund is seen by the next full run).
 *
 * Switched off (analytics.customers.enabled): the same shape with zeros, `collecting` false, and nothing is read.
 */
final class CohortReportService
{
    public const MONTHS_MIN = 6;

    public const MONTHS_MAX = 24;

    public const MONTHS_DEFAULT = 12;

    public const SHAPE = 'array{timezone: string, months: int, collecting: bool, computed_at: string|null, basis: \App\Enums\ReportBasis, '
        . 'cohorts: list<array{cohort: string, customers: int, retention: list<string|null>, orders: list<int|null>, revenue: list<string|null>, ltv: list<string|null>}>}';

    /**
     * @return array<string, mixed> self::SHAPE
     */
    public function report(Store $store, int $months): array
    {
        $months = max(self::MONTHS_MIN, min(self::MONTHS_MAX, $months));
        $storeId = (int) $store->id;
        $timezone = StoreTimezone::of($store);
        $collecting = CustomerReportService::enabled();

        // The store's calendar: the current month and the months - 1 before it
        $current = CarbonImmutable::now($timezone)->startOfMonth();
        $oldest = $current->subMonthsNoOverflow($months - 1);

        $cells = [];
        if ($collecting) {
            $rows = StoreCohortStat::query()
                ->where('store_cohort_stats.store_id', $storeId)
                ->where('cohort_month', '>=', $oldest->toDateString())
                ->where('month_offset', '<', $months)
                ->toBase()
                ->get(['cohort_month', 'month_offset', 'customers', 'orders', 'revenue']);
            foreach ($rows as $row) {
                $cells[substr((string) $row->cohort_month, 0, 7)][(int) $row->month_offset] = (array) $row;
            }
        }

        $cohorts = [];
        for ($index = 0; $index < $months; $index++) {
            $month = $oldest->addMonthsNoOverflow($index)->format('Y-m');
            $row = $cells[$month] ?? [];
            // Offset 0 holds every customer of the cohort
            $customers = (int) ($row[0]['customers'] ?? 0);
            // The cohort's months so far: its own (offset 0) up to the current one
            $started = $months - $index;

            $retention = $orders = $revenue = $ltv = array_fill(0, $months, null);
            $cumulative = Money::zero();
            for ($offset = 0; $offset < $started; $offset++) {
                $cell = $row[$offset] ?? null;
                $cumulative = $cumulative->plus($cell['revenue'] ?? null);
                $retention[$offset] = SalesInsightsService::rate((int) ($cell['customers'] ?? 0), $customers);
                $orders[$offset] = (int) ($cell['orders'] ?? 0);
                $revenue[$offset] = Money::of($cell['revenue'] ?? null)->toString();
                $ltv[$offset] = $customers > 0
                    ? Money::of(BigDecimal::of($cumulative->toString())->dividedBy($customers, Money::SCALE, RoundingMode::HalfUp))->toString()
                    : null;
            }

            $cohorts[] = ['cohort' => $month, 'customers' => $customers, 'retention' => $retention, 'orders' => $orders, 'revenue' => $revenue, 'ltv' => $ltv];
        }

        return [
            'timezone' => $timezone,
            'months' => $months,
            'collecting' => $collecting,
            'computed_at' => $collecting ? CustomerReportService::computedAt($storeId) : null,
            'basis' => ReportBasis::CreatedAt->value,
            'cohorts' => $cohorts,
        ];
    }
}
