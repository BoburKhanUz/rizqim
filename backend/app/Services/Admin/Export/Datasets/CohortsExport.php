<?php

namespace App\Services\Admin\Export\Datasets;

use App\Enums\CohortSegmentKind;
use App\Models\Campaign;
use App\Models\PlatformCohortStat;
use App\Models\User;
use App\Services\Admin\Export\ExportCells;
use App\Services\Admin\Export\ExportDataset;
use App\Services\Admin\Metrics\CohortMetrics;
use App\Services\Admin\Metrics\MetricsMonths;
use App\Services\Order\SalesInsightsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 15 (T4 design 5): Ko'rsatkichlar → Kogorta → Excel. The screen's filters (`months`, `segment`,
 * `campaign_id`); one row per cohort and month offset: month, offset, customers, orders, GMV, retention, commission.
 * Counts and sums only (platform_cohort_stats holds no person). A switched-off report (analytics.customers.enabled)
 * is an empty file. The rows are the cells the screen shows, paged by a synthetic row number (the table has no key
 * column), so the file lists the cohorts oldest first.
 */
final class CohortsExport extends ExportDataset
{
    public function key(): string
    {
        return 'cohorts';
    }

    public function sheet(): string
    {
        return 'Mijozlar qaytishi';
    }

    public function label(): string
    {
        return 'Ko\'rsatkichlar: qaytgan mijozlar';
    }

    public function rules(): array
    {
        return CohortMetrics::rules();
    }

    public function headers(): array
    {
        return ['Birinchi buyurtma oyi', 'Oy raqami', 'Mijozlar', 'Buyurtmalar', "GMV (so'm)", 'Qaytish (%)', "Komissiya (so'm)"];
    }

    /** The alias the paged rows go under (the real table's name while the report is on) */
    private const EMPTY = 'cohorts_off';

    public function query(array $filters, User $viewer): Builder
    {
        if (!CohortMetrics::enabled()) {
            // Switched off: an empty file, and the rollup table is not queried at all
            $none = DB::query()->selectRaw('NULL::text AS segment, NULL::date AS cohort_month, NULL::smallint AS month_offset, NULL::bigint AS customers, '
                . 'NULL::bigint AS orders, NULL::numeric AS gmv, NULL::numeric AS commission, NULL::bigint AS base, NULL::bigint AS id')->whereRaw('1 = 0');

            return PlatformCohortStat::query()->fromSub($none, self::EMPTY)->select(self::EMPTY . '.*');
        }

        $months = (int) ($filters['months'] ?? MetricsMonths::DEFAULT);
        $segment = isset($filters['segment']) ? CohortSegmentKind::from((string) $filters['segment']) : CohortSegmentKind::All;
        // The retention base is the cohort's size, its offset-0 cell; a cohort without one is left out (as on the screen)
        $cells = DB::table('platform_cohort_stats')
            ->where('segment', $segment->stored(isset($filters['campaign_id']) ? (int) $filters['campaign_id'] : null))
            ->where('cohort_month', '>=', CohortMetrics::firstMonth($months))
            ->where('month_offset', '<', $months)
            ->selectRaw('segment, cohort_month, month_offset, customers, orders, gmv, commission, '
                . 'MAX(customers) FILTER (WHERE month_offset = 0) OVER (PARTITION BY cohort_month) AS base');
        $sized = DB::query()->fromSub($cells, 'c')->where('base', '>', 0)
            ->selectRaw('c.*, '
                // Ascending id, descending page order: the file reads cohort by cohort, offset by offset
                . 'ROW_NUMBER() OVER (ORDER BY cohort_month DESC, month_offset DESC) AS id');

        return PlatformCohortStat::query()->fromSub($sized, 'platform_cohort_stats')->select('platform_cohort_stats.*');
    }

    public function keyColumn(): string
    {
        return (CohortMetrics::enabled() ? 'platform_cohort_stats' : self::EMPTY) . '.id';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    public function describe(array $filters): array
    {
        $described = parent::describe($filters);
        if (($filters['segment'] ?? null) === CohortSegmentKind::Campaign->value && isset($filters['campaign_id'])) {
            $name = Campaign::query()->whereKey((int) $filters['campaign_id'])->value('name');
            if ($name !== null) {
                $described['campaign_id'] = $filters['campaign_id'] . ' (' . $name . ')';
            }
        }

        return $described;
    }

    public function row(Model $record, ExportCells $cells): array
    {
        /** @var PlatformCohortStat $record */
        return [
            $cells->text(substr((string) $record->getRawOriginal('cohort_month'), 0, 7)),
            (int) $record->month_offset,
            (int) $record->customers,
            (int) $record->orders,
            $cells->money($record->gmv),
            $cells->text(SalesInsightsService::rate((int) $record->customers, (int) $record->getAttribute('base'))),
            $cells->money($record->commission),
        ];
    }
}
