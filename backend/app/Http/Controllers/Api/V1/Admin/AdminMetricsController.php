<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Analytics\AnalyticsPlatform;
use App\Enums\CohortSegmentKind;
use App\Services\Admin\Marketing\Campaigns;
use App\Services\Admin\Metrics\ApplicationFunnel;
use App\Services\Admin\Metrics\CohortMetrics;
use App\Services\Admin\Metrics\CustomerMetrics;
use App\Services\Admin\Metrics\MetricsMonths;
use App\Services\Admin\Metrics\MetricsReport;
use App\Services\Admin\Metrics\MiniAppFunnel;
use App\Support\UzValidation;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * P4-31: Ko'rsatkichlar (admin.finance.view or admin.stores.view): MRR and how it moves, churn, active stores, GMV and
 * commission per month, and the application → active conversion funnel. Months are Asia/Tashkent months. Read-only;
 * the definitions are in docs/API.md "Ko'rsatkichlar".
 */
#[Group('Admin')]
class AdminMetricsController extends AdminController
{
    public function __construct(
        private readonly MetricsReport $report,
        private readonly ApplicationFunnel $funnel,
    ) {}

    /**
     * Metrics
     *
     * `months` — how many months back (3–24, default 12; the last one is the month in progress, `partial: true`).
     * `cards`: `mrr` (monthly recurring revenue now: active subscriptions' monthly price, a yearly one divided by 12,
     * extra terminals included, trials left out) with `mrr_change` against the start of the month, `arr` (= MRR × 12),
     * `paying_stores`, `trialing_stores`, `arpa` (MRR per paying store), `active_stores`, `churn_rate` of the latest
     * finished month (`churn_month`), `gmv_month` and `commission_month` of the month so far. `series`: per month the
     * MRR at its end, paying, trialing and active stores. `movement`: per month `opening` → `new` / `expansion` /
     * `contraction` / `churned` (`mrr` and the number of `stores`) → `closing`. `churn`: per month the stores active at
     * the start, how many churned (went inactive, or their subscription ended), `rate` and `revenue_rate` in percent.
     * `revenue`: per month marketplace `orders`, `gmv`, `commission` and paid subscription invoices from the Bugun
     * aggregate, with `missing_days` / `complete` when the aggregate lacks days. Money is a decimal string. Cached a few
     * minutes (`generated_at`); `refresh=1` rebuilds it, at most once a minute per member (sooner: the cached report).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{timezone: string, generated_at: string, months: int, cards: array{mrr: string, mrr_change: array{direction: string, amount: string, percent: string|null}, arr: string, paying_stores: int, trialing_stores: int, arpa: string|null, active_stores: int, churn_rate: string|null, churn_month: string|null, gmv_month: string, commission_month: string, revenue_complete: bool}, series: list<array{month: string, partial: bool, mrr: string, paying_stores: int, trialing_stores: int, active_stores: int}>, movement: list<array{month: string, partial: bool, opening: string, closing: string, new: array{mrr: string, stores: int}, expansion: array{mrr: string, stores: int}, contraction: array{mrr: string, stores: int}, churned: array{mrr: string, stores: int}, net_new: string, paying_stores: int, trialing_stores: int}>, churn: list<array{month: string, partial: bool, active_at_start: int, active_at_end: int, churned: int, went_inactive: int, subscription_ended: int, rate: string|null, revenue_rate: string|null}>, revenue: list<array{month: string, partial: bool, orders: int, gmv: string, commission: string, subscription_revenue: string, missing_days: int, complete: bool}>}}')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'months' => ['nullable', 'integer', 'min:' . MetricsMonths::MIN, 'max:' . MetricsMonths::MAX],
            'refresh' => ['nullable', 'boolean'],
        ], UzValidation::messages());
        $months = (int) ($data['months'] ?? MetricsMonths::DEFAULT);

        // "Yangilash": the member asks for the numbers as they are now. The report is heavy, so a member rebuilds it at
        // most once a minute (review W3); a refresh sooner than that is served from the cache like a plain read
        if (filter_var($data['refresh'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $key = 'admin-metrics-refresh:' . ($request->user()?->getAuthIdentifier() ?? $request->ip());
            if (!RateLimiter::tooManyAttempts($key, 1)) {
                RateLimiter::hit($key, 60);
                Cache::forget(MetricsReport::cacheKey($months));
            }
        }

        return $this->success($this->report->overview($months));
    }

    /**
     * Conversion funnel
     *
     * Store applications created in the last `months` months (3–24, default 12) by pipeline stage: `reached` — how many
     * got to the stage or further, `share` of all applications in percent, `median_days` spent in the stage before
     * moving on (null while nobody has). Totals: `applications`, `active`, `rejected`, `open`, `conversion` (active ÷
     * all, percent) and `median_days_to_active`. Stage moves are read from the audit log.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{months: int, from: string, applications: int, active: int, rejected: int, open: int, conversion: string|null, median_days_to_active: float|null, stages: list<array{stage: string, label: string, reached: int, share: string|null, median_days: float|null, samples: int}>}}')]
    public function funnel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'months' => ['nullable', 'integer', 'min:' . MetricsMonths::MIN, 'max:' . MetricsMonths::MAX],
        ], UzValidation::messages());

        return $this->success($this->funnel->build((int) ($data['months'] ?? MetricsMonths::DEFAULT)));
    }

    // --- T4 step 16 (B4) ---

    /**
     * Mini App funnel
     *
     * Mini App sessions of the days `from`..`to` (Asia/Tashkent days, at most 93; a session is counted on the day its
     * events were received, `period.basis` is `received_at`) and how many reached each step: opened the app, opened a
     * store, added to the cart, pressed "order", placed an order, the order was confirmed and delivered (as the orders
     * are now). `confirmed` depends on the payment method: an online payment when it is paid, whatever the restaurant
     * did; any other order when the restaurant accepted it. A later step implies the earlier ones (an order from a
     * cart kept from yesterday still counts in "added to the cart"), so no step is larger than the one before.
     * `of_previous` / `of_first`: percent with one decimal, null when the base is 0. `platform` (1 iOS, 2 Android, 3 Telegram Desktop, 4 macOS, 5 Web, 6 Web A) and
     * `campaign_id` (0: no campaign) narrow the steps and the `series`; `by_platform` follows `campaign_id` only.
     * `users_daily_sum`: the days' distinct customers added up. `orders_without_session`: customer orders of the
     * period from the Mini App or the mobile app whose event never came (never narrowed by the filters; orders of
     * staff accounts left out). Staff accounts are never counted. Read from the
     * rollup the reports queue keeps (today's row is refreshed four times an hour, `computed_at`); `data_since` is
     * its first day; a day older than two days is final and is not counted again. `collecting` false: the statistics are switched off and everything is zero.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD), ko\'pi bilan 93 kun.', type: 'string')]
    #[QueryParameter('platform', description: 'Platforma: 1 iOS, 2 Android, 3 Telegram Desktop, 4 macOS, 5 Web, 6 Web A.', type: 'int', required: false)]
    #[QueryParameter('campaign_id', description: 'Kampaniya; 0 = kampaniyasiz.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . MiniAppFunnel::SHAPE . '}')]
    public function miniAppFunnel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01'],
            'to' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:2100-01-01',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $from = $request->input('from');
                    if (is_string($from) && is_string($value) && CarbonImmutable::hasFormat($from, 'Y-m-d') && CarbonImmutable::hasFormat($value, 'Y-m-d')
                        && CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($value)) + 1 > MiniAppFunnel::MAX_DAYS) {
                        $fail('Davr ko\'pi bilan ' . MiniAppFunnel::MAX_DAYS . ' kun bo\'lishi mumkin.');
                    }
                },
            ],
            'platform' => ['nullable', Rule::enum(AnalyticsPlatform::class)->except([AnalyticsPlatform::UNKNOWN])],
            // campaigns.id is a 4-byte integer; 0 = the sessions that came by no campaign
            'campaign_id' => ['nullable', 'integer', 'min:0', 'max:' . Campaigns::MAX_ID],
        ], UzValidation::messages(), ['from' => 'Boshlanish sanasi', 'to' => 'Tugash sanasi', 'platform' => 'Platforma', 'campaign_id' => 'Kampaniya']);

        return $this->success(app(MiniAppFunnel::class)->report(
            (string) $data['from'],
            (string) $data['to'],
            isset($data['platform']) ? AnalyticsPlatform::from((int) $data['platform']) : null,
            isset($data['campaign_id']) ? (int) $data['campaign_id'] : null,
        ));
    }

    // --- end T4 step 16 ---

    // --- T4 step 15 (B3) ---

    /**
     * Customers
     *
     * RIZQIM's customers by month for the last `months` months (3-24, default 12; the last one is the month in
     * progress), from the nightly customer rollup (`computed_at`): counts and sums only, never a person. `months`:
     * `new` (first delivered order that month), `returning` (ordered that month, first order earlier), `active`,
     * `repeat_rate` (returning ÷ active, percent), `returned_30d` (share of the month's new customers who ordered again
     * within 30 days; null until the month's end + 30 days has passed), `orders`, `frequency` (orders ÷ active) and
     * `gmv`. `totals`: every customer on record, `repeat_customers` (two orders or more), GMV and RIZQIM's commission,
     * and `ltv_*` (the average customer's GMV / commission). `histogram` (delivered orders per customer),
     * `stores_per_customer`, `first_channel` and `acquisition` (organic, referral, campaign, store link) count
     * customers. `collecting` false: the customer statistics are switched off and everything is zero.
     */
    #[QueryParameter('months', description: 'Necha oy (3-24, standart 12).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CustomerMetrics::SHAPE . '}')]
    public function customers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'months' => ['nullable', 'integer', 'min:' . MetricsMonths::MIN, 'max:' . MetricsMonths::MAX],
        ], UzValidation::messages());

        return $this->success(app(CustomerMetrics::class)->report((int) ($data['months'] ?? MetricsMonths::DEFAULT)));
    }

    /**
     * Cohorts
     *
     * RIZQIM's cohort table: customers grouped by the month of their first delivered order, for the last `months`
     * months (3-24, default 12). `customers` is the cohort's size; list index k is k months later: `retention[k]`
     * (percent of the cohort who ordered in that month; offset 0 is 100.0), `ltv_gmv[k]` and `ltv_commission[k]`
     * (the cohort's GMV / commission so far ÷ its size). A month that has not started is null. `segment`: `all`
     * (default), `organic`, `referral`, `store_link` or `campaign` (then `campaign_id` is required and `campaign`
     * names it). Counts and sums only. `collecting` false: switched off, no cohorts.
     */
    #[QueryParameter('months', description: 'Necha oy (3-24, standart 12).', type: 'int', required: false)]
    #[QueryParameter('segment', description: 'Segment: all, organic, referral, store_link, campaign.', type: CohortSegmentKind::class, required: false)]
    #[QueryParameter('campaign_id', description: 'Kampaniya (segment=campaign bo\'lsa majburiy).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CohortMetrics::SHAPE . '}')]
    public function cohorts(Request $request): JsonResponse
    {
        $data = $request->validate(CohortMetrics::rules(), UzValidation::messages());

        return $this->success(app(CohortMetrics::class)->report(
            (int) ($data['months'] ?? MetricsMonths::DEFAULT),
            isset($data['segment']) ? CohortSegmentKind::from((string) $data['segment']) : CohortSegmentKind::All,
            isset($data['campaign_id']) ? (int) $data['campaign_id'] : null,
        ));
    }

    // --- end T4 step 15 ---
}
