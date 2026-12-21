<?php

namespace App\Services\Admin\Metrics;

use App\Enums\CohortSegmentKind;
use App\Models\Campaign;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Order\SalesInsightsService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * T4 step 15 (docs/ANALYTICS_PLAN.md rows 14-15; T4 design 5): Ko'rsatkichlar → "Kogorta", RIZQIM's cohort table read
 * from platform_cohort_stats (counts and sums, no personal data, no order scan). A cohort is the Tashkent month of the
 * customers' first delivered order; list index k = k months later.
 *
 * - `customers` = the cohort's size (customers who ordered in its first month); `retention[k]` = customers who ordered
 *   in month k ÷ the size, in percent (offset 0 is 100.0); `ltv_gmv[k]` / `ltv_commission[k]` = the cohort's GMV /
 *   commission up to and including month k ÷ its size. A month that has not started is null; one that has, without
 *   an order, is 0.0 and the sum so far.
 * - The window is the last `months` cohorts (the current month included). Cohorts with no customer in the segment are
 *   left out. Segments: `all`, `organic`, `referral`, `store_link`, and `campaign` + `campaign_id`.
 * - Switched off (analytics.customers.enabled): `collecting` false and no cohorts, no query on the rollup.
 */
final class CohortMetrics
{
    public const SHAPE = 'array{timezone: string, segment: \App\Enums\CohortSegmentKind, campaign: array{id: int, name: string}|null, collecting: bool, computed_at: string|null, '
        . 'cohorts: list<array{cohort: string, customers: int, retention: list<string|null>, ltv_gmv: list<string|null>, ltv_commission: list<string|null>}>}';

    /**
     * The request rules of the screen and of its export (one definition).
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'months' => ['nullable', 'integer', 'min:' . MetricsMonths::MIN, 'max:' . MetricsMonths::MAX],
            'segment' => ['nullable', Rule::enum(CohortSegmentKind::class)],
            'campaign_id' => ['nullable', 'required_if:segment,' . CohortSegmentKind::Campaign->value, 'integer', 'min:1', 'max:' . \App\Services\Admin\Marketing\Campaigns::MAX_ID, Rule::exists('campaigns', 'id')],
        ];
    }

    public static function enabled(): bool
    {
        return (bool) config('analytics.customers.enabled');
    }

    /** The first cohort month (Y-m-d) of a window of $months months ending with the month in progress */
    public static function firstMonth(int $months, ?CarbonImmutable $now = null): string
    {
        return MetricsMonths::boundaries($months, $now)[0]->format('Y-m-d');
    }

    /**
     * @return array<string, mixed> self::SHAPE
     */
    public function report(int $months, CohortSegmentKind $segment, ?int $campaignId = null, ?CarbonImmutable $now = null): array
    {
        $timezone = PlatformCustomerRollup::timezone();
        $now = ($now ?? PlatformStats::now())->setTimezone($timezone);
        $campaign = $segment === CohortSegmentKind::Campaign && $campaignId !== null ? Campaign::query()->find($campaignId, ['id', 'name']) : null;
        $collecting = self::enabled();

        $cohorts = [];
        $computedAt = null;
        if ($collecting) {
            $cells = DB::table('platform_cohort_stats')
                ->where('segment', $segment->stored($campaignId))
                ->where('cohort_month', '>=', self::firstMonth($months, $now))
                ->where('month_offset', '<', $months)
                ->orderBy('cohort_month')->orderBy('month_offset')
                ->get(['cohort_month', 'month_offset', 'customers', 'orders', 'gmv', 'commission', 'computed_at']);
            $computedAt = $cells->max('computed_at');
            $computedAt = $computedAt === null ? null : CarbonImmutable::parse((string) $computedAt, 'UTC')->toIso8601String();

            foreach ($cells->groupBy(fn (object $cell) => substr((string) $cell->cohort_month, 0, 10)) as $month => $group) {
                $row = $this->cohort(CarbonImmutable::createFromFormat('!Y-m-d', (string) $month, $timezone), $group->keyBy('month_offset'), $months, $now);
                if ($row !== null) {
                    $cohorts[] = $row;
                }
            }
        }

        return [
            'timezone' => $timezone,
            'segment' => $segment->value,
            'campaign' => $campaign === null ? null : ['id' => (int) $campaign->id, 'name' => (string) $campaign->name],
            'collecting' => $collecting,
            'computed_at' => $computedAt,
            'cohorts' => $cohorts,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int|string, \stdClass>  $cells  month offset => cell
     * @return array<string, mixed>|null null when the cohort has no customer
     */
    private function cohort(CarbonImmutable $month, \Illuminate\Support\Collection $cells, int $months, CarbonImmutable $now): ?array
    {
        $size = (int) ($cells->get(0)->customers ?? 0);
        if ($size <= 0) {
            return null;
        }

        $started = (int) $month->diffInMonths($now->startOfMonth());
        $retention = $ltvGmv = $ltvCommission = [];
        $gmv = BigDecimal::zero();
        $commission = BigDecimal::zero();
        for ($offset = 0; $offset < $months; $offset++) {
            if ($offset > $started) {
                $retention[] = $ltvGmv[] = $ltvCommission[] = null;

                continue;
            }
            $cell = $cells->get($offset);
            $gmv = $gmv->plus((string) ($cell->gmv ?? '0'));
            $commission = $commission->plus((string) ($cell->commission ?? '0'));
            $retention[] = SalesInsightsService::rate((int) ($cell->customers ?? 0), $size);
            $ltvGmv[] = $gmv->dividedBy($size, 2, RoundingMode::HalfUp)->toString();
            $ltvCommission[] = $commission->dividedBy($size, 2, RoundingMode::HalfUp)->toString();
        }

        return ['cohort' => $month->format('Y-m'), 'customers' => $size, 'retention' => $retention, 'ltv_gmv' => $ltvGmv, 'ltv_commission' => $ltvCommission];
    }
}
