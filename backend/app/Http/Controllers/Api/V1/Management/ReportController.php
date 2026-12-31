<?php

namespace App\Http\Controllers\Api\V1\Management;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\Reports\ProfitBasis;
use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\HourlySales;
use App\Enums\Permission;
use App\Models\Store;
use App\Services\Audit\AuditLogger;
use App\Services\Order\CancellationReportService;
use App\Services\Order\OwnerQualityService;
use App\Services\Order\SalesInsightsExport;
use App\Services\Order\SalesInsightsService;
use App\Services\Order\SalesReportService;
use App\Support\UzValidation;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * P2-12: sales reports for the partner web panel (reports.view, with the store's overrides): sales by period, best
 * sellers, by channel and by branch, and their CSV download. The same figures as GET /owner/analytics
 * (SalesReportService on OwnerAnalyticsService), with dates in the store's timezone and money as strings.
 * A branch-bound manager sees their own branch only.
 */
#[Group('Owner: reports', "Savdo hisobotlari: davr, eng ko'p sotilganlar, kanal va filial bo'yicha, CSV eksport (P2-12).")]
class ReportController extends ManagementController
{
    private const PERIOD = 'array{from: string, to: string, days: int, timezone: string, basis: string}';

    /** T4 step 16: the `report` values of the export that FunnelReportService builds */
    private const FUNNEL_REPORTS = ['funnel', 'menu_conversion'];

    /**
     * Sales for a period
     *
     * `from` and `to` (YYYY-MM-DD, both included, at most 366 days) are calendar days of the store's timezone; an
     * order counts on the day it was placed (`period.basis` is `created_at`). `revenue` is the total of the delivered
     * orders. `series` has one row per `group_by` bucket (day; week from Monday; month), zeros included. `branch_id`
     * narrows to a branch (a branch-bound manager always gets theirs). Money is a string with two decimals.
     *
     * `include` (comma list) adds `weekdays` (seven rows, Monday first: orders, delivered, revenue, and how many such
     * days the period has) and `heatmap` (7 weekdays x 24 hours of order counts, the hour the order was placed in the
     * store's timezone) and `hours` (24 rows, hour 0-23 of the store's timezone: orders placed, delivered, revenue; `basis` is
     * `created_at`, unlike the till's hours of /owner/reports/hourly); all add up to `summary`. `compare` (`previous_period` | `previous_year`) adds `previous` (the
     * same report for the earlier period; a period of whole weeks (7, 14, 28 ... days) goes back 52 weeks for the year so weekdays line up) and
     * `delta` (per summary figure: the difference and the whole-percent change, null when the earlier period had
     * none). The till's hours (money taken by the hour) are a different basis: GET /owner/reports/hourly.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD), ko\'pi bilan 366 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[QueryParameter('group_by', description: 'day | week | month (standart day).', type: 'string', required: false)]
    #[QueryParameter('include', description: 'Vergul bilan: weekdays, heatmap, hours.', type: 'string', required: false)]
    #[QueryParameter('compare', description: 'previous_period | previous_year.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{period: array{from: string, to: string, days: int, timezone: string, basis: string, group_by: string}, branch_id: int|null, summary: array{orders_count: int, delivered_count: int, canceled_count: int, refunded_count: int, active_count: int, revenue: string, average_check: string}, by_status: array<string, int>, series: list<array{date: string, orders: int, delivered: int, revenue: string}>, by_channel: list<array{channel: string, label: string, orders: int, revenue: string}>, by_branch: list<array{branch_id: int|null, name: string|null, orders: int, delivered: int, revenue: string}>, by_payment_method: list<array{method: string, orders: int, revenue: string}>, by_order_type: list<array{type: string, orders: int, revenue: string}>, weekdays?: list<' . SalesInsightsService::WEEKDAY_ROW . '>, heatmap?: ' . SalesInsightsService::HEATMAP . ', hours?: ' . SalesInsightsService::HOURS . ', compare?: string, previous?: array<string, mixed>, delta?: ' . SalesInsightsService::DELTA_SUMMARY . '}}')]
    public function sales(Request $request, SalesReportService $reports): JsonResponse
    {
        [$store, $branchId, $first, $last] = $this->scope($request, $reports, SalesReportService::MAX_RANGE_DAYS, [
            'group_by' => 'nullable|string|in:day,week,month',
            'include' => ['nullable', 'string', 'regex:/^(weekdays|heatmap|hours)(,(weekdays|heatmap|hours))*$/'],
            'compare' => 'nullable|string|in:previous_period,previous_year',
        ]);

        $include = $request->filled('include') ? array_values(array_unique(explode(',', (string) $request->input('include')))) : [];
        $compare = $request->filled('compare') ? (string) $request->input('compare') : null;
        $groupBy = (string) $request->input('group_by', 'day');

        if ($include === [] && $compare === null) {
            return $this->success($reports->sales($store, $branchId, $first, $last, $groupBy));
        }

        return $this->success(app(SalesInsightsService::class)->sales($store, $branchId, $first, $last, $groupBy, $include, $compare));
    }

    /**
     * Branches side by side
     *
     * One row per branch of the store (a branch with no orders is zeros; a branch-bound manager gets their own branch
     * only), plus a row for orders placed without a branch and `totals`. Orders by the day they were placed
     * (`period.basis` is `created_at`): orders, delivered, canceled (canceled + rejected) and its share in percent
     * with one decimal, `revenue` of the delivered, `average_check`, and the average kitchen start (accepted ->
     * preparing) and delivery time in seconds (the Mini App analytics' `times`). With `compare` every row has `delta`
     * against the earlier period (`previous_period` | `previous_year`); `cancel_rate_points` is the change in percentage
     * points. The result is kept for a minute.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD), ko\'pi bilan 366 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial (filialga bog\'langan menejer uchun doim o\'ziniki).', type: 'int', required: false)]
    #[QueryParameter('compare', description: 'previous_period | previous_year.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . SalesInsightsService::BRANCHES . '}')]
    public function branches(Request $request, SalesReportService $reports): JsonResponse
    {
        [$store, $branchId, $first, $last] = $this->scope($request, $reports, SalesReportService::MAX_RANGE_DAYS, [
            'compare' => 'nullable|string|in:previous_period,previous_year',
        ]);

        return $this->success(app(SalesInsightsService::class)->branches($store, $branchId, $first, $last, $request->filled('compare') ? (string) $request->input('compare') : null));
    }

    /**
     * Cancellations
     *
     * Canceled and rejected orders of the period (by the day they were placed; the same `canceled_count` as the sales
     * summary): `by_reason` (the cancel reason; `unspecified` for old cancellations without one), `by_actor` (customer,
     * the restaurant, the RIZQIM team, the system, unknown; always all five), the revenue lost (the orders' total), the
     * unpaid online orders that expired on their own (`unpaid_expired`, a part of the same count) and, on their own basis
     * (`decided_at`), the approved partial refunds. No customer data. `branch_id` narrows to a branch. Kept for a minute.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD), ko\'pi bilan 366 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CancellationReportService::SHAPE . '}')]
    public function cancellations(Request $request, SalesReportService $reports): JsonResponse
    {
        [$store, $branchId, $first, $last] = $this->scope($request, $reports, SalesReportService::MAX_RANGE_DAYS, []);

        return $this->success(app(CancellationReportService::class)->report($store, $branchId, $first, $last));
    }

    /**
     * Service quality
     *
     * How the restaurant handles its marketplace orders (Telegram and the mobile app) in the period, by the day they
     * were placed: `acceptance_rate` and `cancel_rate` (percent, one decimal), the average time to accept (not paid
     * online) and to get ready after acceptance in seconds, and the ratings of the period (count, average, 1-5 spread,
     * a weekly series; no comments or authors). Same rules as the platform's store quality check, for the restaurant's
     * own period. `branch_id` narrows to a branch.
     *
     * `closed_minutes`: the minutes the restaurant could not take orders during its working hours (the owner's switch,
     * a suspension or debt lock, with `branch_id` also that branch's pause), up to now; today's working hours are used
     * for the whole period. `closed_minutes_by` splits them into the restaurant's own (`owner`) and the platform's
     * (`platform`). `closed_minutes_from` is the first day counted when the period starts before the availability
     * journal does (else null); all three are null when the period ends before it.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD), ko\'pi bilan 366 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . OwnerQualityService::SHAPE . '}')]
    public function quality(Request $request, SalesReportService $reports): JsonResponse
    {
        [$store, $branchId, $first, $last] = $this->scope($request, $reports, SalesReportService::MAX_RANGE_DAYS, []);

        return $this->success(app(OwnerQualityService::class)->report($store, $branchId, $first, $last));
    }

    /**
     * Best sellers for a period
     *
     * Among the delivered orders, by the name the item had when sold: `sort` quantity (default) or revenue, `limit`
     * 1–50 (default 10). `quantity` is a whole number for pieces and a decimal for kg / l.
     *
     * P6-31: a combo is counted as the combo; `combo_parts` counts the dishes sold inside combos (`in_combos`), on their
     * own lines (`alone`) and both (`total`): "lavash 120 = 80 + 40". Empty without combos.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD), ko\'pi bilan 366 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[QueryParameter('limit', description: '1–50, standart 10.', type: 'int', required: false)]
    #[QueryParameter('sort', description: 'quantity | revenue.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{period: ' . self::PERIOD . ', branch_id: int|null, sort: string, products: list<array{name: string, quantity: int|float, revenue: string, orders: int}>, combo_parts: list<array{name: string, in_combos: int|float, alone: int|float, total: int|float}>}}')]
    public function topProducts(Request $request, SalesReportService $reports): JsonResponse
    {
        [$store, $branchId, $first, $last] = $this->scope($request, $reports, SalesReportService::MAX_RANGE_DAYS, [
            'limit' => 'nullable|integer|between:1,' . SalesReportService::TOP_MAX,
            'sort' => 'nullable|string|in:quantity,revenue',
        ]);

        return $this->success($reports->topProducts($store, $branchId, $first, $last, $request->integer('limit', 10), (string) $request->input('sort', 'quantity')));
    }

    /**
     * Download a report as CSV
     *
     * `report`: `orders` (one row per order, at most 93 days and 50 000 orders), `sales` (the `group_by` series and a
     * total row, at most 366 days) or `products` (the top 50, `sort` as in top-products), and the analytics tables
     * `weekdays`, `heatmap`, `hours` (orders by the hour placed, `created_at` basis), `branches` (`compare` as in the branches report), `cancellations` and `quality` (at most
     * 366 days). `funnel` and `menu_conversion` (the Mini App funnel and menu conversion: whole finished weeks, only weeks with enough
     * visitors, store-wide; 403 `store_wide_report` for a caller bound to one branch; csv or xlsx). `customers` (the
     * customer report: summary, months, orders per customer and the regulars as a code, a short name, orders, revenue
     * and the last order, never a phone; a branch-bound caller gets their branch, no regulars and no new/returning
     * figures) and `cohorts` (the cohort table: `months` 6–24 instead of `from`/`to`; store-wide, 403
     * `store_wide_report`); csv or xlsx, not for a staff PIN session on a terminal (403 `staff_session_not_allowed`),
     * each download recorded in the audit log once the file is built (`reports.customers_exported`, with the branch).
     * The `customers` file is the only one with customer data: the regulars' short names ("Aziz R."), no phone. `format` is `csv` (default) or `xlsx`: the analytics tables are also available as an Excel workbook
     * (a sheet per table, a title row with the period, time zone and basis first); `orders`, `sales` and `products` are CSV only. Streamed as `text/csv; charset=UTF-8` with a
     * BOM; money in UZS with two decimals; times in the store's timezone. No customer data in any other file.
     * Too many orders for one file: 422, pick a shorter period. Rate limited (`report-csv`).
     */
    #[QueryParameter('report', description: 'orders | sales | products | weekdays | heatmap | hours | branches | cancellations | quality | funnel | menu_conversion | customers | cohorts.', type: 'string')]
    #[QueryParameter('months', description: 'cohorts uchun: 6–24 (standart 12); from/to o\'rniga.', type: 'int', required: false)]
    #[QueryParameter('format', description: 'csv | xlsx (standart csv); xlsx faqat tahlil jadvallari uchun.', type: 'string', required: false)]
    #[QueryParameter('compare', description: 'branches uchun: previous_period | previous_year.', type: 'string', required: false)]
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[QueryParameter('group_by', description: 'sales uchun: day | week | month.', type: 'string', required: false)]
    #[QueryParameter('sort', description: 'products uchun: quantity | revenue.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'string', mediaType: 'text/csv', description: 'CSV fayl (UTF-8, BOM bilan) yoki xlsx')]
    #[ApiDocResponse(422, type: 'array{success: false, message: string, data: array{reason: string, limit: int}}', description: 'Davrda juda ko\'p buyurtma (`too_many_rows`)')]
    public function export(Request $request, SalesReportService $reports): StreamedResponse|JsonResponse|BinaryFileResponse
    {
        // A list (report[]=) is not a report: left to the validation below (422), never cast to a string
        $report = is_string($request->input('report')) ? $request->input('report') : '';
        $maxDays = $report === 'orders' ? (int) config('orders.reports.max_custom_days', 93) : SalesReportService::MAX_RANGE_DAYS;
        // T4 step 16 (B4): the funnel tables are store-wide and whole weeks (their own checks, before the branch is read)
        if (in_array($report, self::FUNNEL_REPORTS, true)) {
            return $this->funnelExport($request, $report);
        }
        // T4 step 14 (B2): the customer report and the cohort table (CustomerReportController: its own checks, no staff
        // PIN session). The audit line is written once the file is built, never for a download that failed
        if (in_array($report, CustomerReportController::EXPORT_REPORTS, true)) {
            [$data, $from, $to, $audit] = app(CustomerReportController::class)->exportData($request, $report);
            $download = $this->tableDownload($report, (string) ($request->input('format') ?? 'csv'), $data, $from, $to);
            $audit();

            return $download;
        }

        [$store, $branchId, $first, $last] = $this->scope($request, $reports, $maxDays, [
            'report' => 'required|string|in:orders,sales,products,weekdays,heatmap,hours,branches,cancellations,quality,funnel,menu_conversion,customers,cohorts',
            'group_by' => 'nullable|string|in:day,week,month',
            'sort' => 'nullable|string|in:quantity,revenue',
            'format' => 'nullable|string|in:csv,xlsx',
            'compare' => 'nullable|string|in:previous_period,previous_year',
        ]);

        $format = (string) $request->input('format', 'csv');
        if (in_array($report, SalesInsightsExport::REPORTS, true)) {
            return $this->insightsExport($request, $report, $format, $store, $branchId, $first, $last);
        }
        if ($format === 'xlsx') {
            throw ValidationException::withMessages(['format' => "Bu hisobot faqat CSV ko'rinishida yuklanadi."]);
        }

        if ($report === 'orders' && $reports->countOrders($store, $branchId, $first, $last) > SalesReportService::EXPORT_MAX_ROWS) {
            return $this->error(
                "Bu davrda buyurtmalar juda ko'p (" . SalesReportService::EXPORT_MAX_ROWS . " tadan ortiq). Qisqaroq davr tanlang.",
                ['reason' => 'too_many_rows', 'limit' => SalesReportService::EXPORT_MAX_ROWS],
                422,
            );
        }

        $groupBy = (string) $request->input('group_by', 'day');
        $sort = (string) $request->input('sort', 'quantity');

        // M4: the body is written when the response is sent, after the `tenant` middleware's binding is gone: bind again
        $tenant = app(TenantContext::class)->storeId();
        $write = function () use ($reports, $report, $store, $branchId, $first, $last, $groupBy, $sort) {
            $out = fopen('php://output', 'wb');
            match ($report) {
                'orders' => $reports->writeOrdersCsv($out, $store, $branchId, $first, $last),
                'sales' => $reports->writeSalesCsv($out, $store, $branchId, $first, $last, $groupBy),
                default => $reports->writeProductsCsv($out, $store, $branchId, $first, $last, $sort),
            };
            fclose($out);
        };

        return response()->streamDownload(fn () => $tenant === null ? $write() : app(TenantContext::class)->runAs($tenant, $write), $reports->filename($report, $first, $last), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Sales by the hour of the day
     *
     * `from` and `to` (YYYY-MM-DD, both included, at most 93 days) are business days. `hours` has the 24 hours of the
     * store's time zone in business-day order (05, 06 ... 04): the till's payments (money taken, by the hour it was
     * taken, an offline payment at its real time), their bills, `revenue`, the online orders that did not pass the
     * till and the revenue's `average_per_day`. The hours add up to the shifts' `received`; refunds are in `totals`.
     * `peak` is the busiest hour by revenue (null when the till took nothing). The result is kept for a minute.
     * `branch_id` narrows to a branch (a branch-bound manager always gets theirs).
     */
    #[QueryParameter('from', description: 'Birinchi biznes kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi biznes kun (YYYY-MM-DD), ko\'pi bilan 93 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . HourlySales::SHAPE . '}')]
    public function hourly(Request $request): JsonResponse
    {
        [$store] = $this->scope($request, app(SalesReportService::class), HourlySales::MAX_DAYS, []);
        $branch = $this->branchFilter($request, Permission::REPORTS_VIEW);

        return $this->success(app(HourlySales::class)->cached($store, $branch, (string) $request->input('from'), (string) $request->input('to')));
    }

    /**
     * Sales by the hour of the day, as a file
     *
     * The table of GET /owner/reports/hourly (the till's payments by the hour, business days `from`..`to`, at most 93;
     * the same `reports.view` rule and never from a staff PIN session) as CSV (default) or an Excel workbook (`format`).
     * Rate limited (`report-csv`).
     */
    #[QueryParameter('from', description: 'Birinchi biznes kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi biznes kun (YYYY-MM-DD), ko\'pi bilan 93 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[QueryParameter('format', description: 'csv | xlsx (standart csv).', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'string', mediaType: 'text/csv', description: 'CSV fayl (UTF-8, BOM bilan) yoki xlsx')]
    public function hourlyExport(Request $request): StreamedResponse|BinaryFileResponse
    {
        [$store] = $this->scope($request, app(SalesReportService::class), HourlySales::MAX_DAYS, ['format' => 'nullable|string|in:csv,xlsx']);
        $branch = $this->branchFilter($request, Permission::REPORTS_VIEW);
        $from = (string) $request->input('from');
        $to = (string) $request->input('to');

        $data = app(HourlySales::class)->cached($store, $branch, $from, $to);

        return $this->tableDownload('hours', (string) $request->input('format', 'csv'), $data, $from, $to);
    }

    /**
     * Accountant's workbook (Excel)
     *
     * One .xlsx for the period (`from`, `to`: business days, at most 93): "Kunlar" (the day report per branch and
     * day), "Sotuv" (dishes with MXIK, with the totals block that ends in the bills' total), "Chiqimlar" (cash taken
     * out of the drawers), "Qozondan qancha chiqdi" and "Hisobdan chiqarish" (branches with batches) and "Ma'lumot" (store,
     * period, limits). Recorded in the audit log. Rate limited (`report-csv`). The owner, and a manager with
     * `costs.view` (or `costs.manage`), also gets "Tannarx", "Foyda" and "Food cost %" on "Sotuv" (the recorded cost of the sold
     * lines, see GET /owner/reports/profit); for everyone else the workbook has no cost figure.
     */
    #[QueryParameter('from', description: 'Birinchi biznes kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi biznes kun (YYYY-MM-DD), ko\'pi bilan 93 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'string', mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', description: 'Excel fayl (xlsx)')]
    public function accountingExport(Request $request): BinaryFileResponse
    {
        [$store] = $this->scope($request, app(SalesReportService::class), AccountingExport::MAX_DAYS, []);
        $branch = $this->branchFilter($request, Permission::REPORTS_VIEW);
        $from = (string) $request->input('from');
        $to = (string) $request->input('to');

        $export = app(AccountingExport::class);
        // Wave A1: the cost columns of "Sotuv" only for a requester who may see costs (the export itself is
        // reports.view): the owner or a manager who holds a cost permission, never a floor role whatever it was
        // granted; and only in a store that keeps recipes. Everyone else gets the workbook as it always was
        $user = $request->user();
        $withCosts = Permission::roleMaySeeCosts($user->role)
            && ($this->permissions->has($user, Permission::COSTS_VIEW) || $this->permissions->has($user, Permission::COSTS_MANAGE))
            && app(CostBooks::class)->storeHasRecipes((int) $store->id);
        $data = $export->build($store, $branch, $from, $to, $withCosts);

        $path = tempnam(sys_get_temp_dir(), 'rizqim-accounting-');
        if ($path === false) {
            abort(500, "Faylni tayyorlab bo'lmadi.");
        }
        $export->write($data, $path);
        app(AuditLogger::class)->record('reports.accounting_exported', null, [], [], array_filter([
            'from' => $from,
            'to' => $to,
            'branch_id' => $branch?->id,
        ], fn ($value) => $value !== null), ['actor' => $request->user(), 'store_id' => (int) $store->id]);

        return response()->download($path, 'rizqim_buxgalteriya_' . str_replace('-', '', $from) . '_' . str_replace('-', '', $to) . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    /**
     * One business day (the nightly Telegram report's figures)
     *
     * The till's day as the sum of its shifts' reports (a closed shift's Z, an open shift's X as of now: `final` is
     * false then), so `sales` equals the day's Z reports to the tiyin; `basis` is `shifts`. `online`: delivered
     * online orders of the day that were not paid at the till; `grand_total` = `sales.received` + `online.revenue` + `late_payments.amount`.
     * `late_payments`: money a till took offline that reached the server after its shift was closed, adopted by a
     * shift of this day (not in `sales` or `by_tender`; revenue of this day).
     * `unassigned_payments`: payments taken on a terminal that belong to no shift (not in the takings).
     * `compare.*.percent`: the change of `sales.received` against the day before and a week before, null when that
     * day took nothing. `date` is a business day (YYYY-MM-DD, default: today's); `branch_id` narrows to a branch (a
     * branch-bound manager always gets theirs). The result is kept for a minute.
     */
    #[QueryParameter('date', description: 'Biznes kun (YYYY-MM-DD); standart: bugungi.', type: 'string', required: false)]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . \App\Domain\Pos\Reports\DayReport::REPORT . '}')]
    public function day(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'nullable|date_format:Y-m-d|after_or_equal:2020-01-01',
            'branch_id' => UzValidation::rowId(),
        ], UzValidation::messages([
            'date.date_format' => "Sana noto'g'ri (YYYY-MM-DD).",
            'date.after_or_equal' => "Sana noto'g'ri (YYYY-MM-DD).",
        ]), ['branch_id' => 'Filial', 'date' => 'Sana']);

        $store = $this->currentStore($request);
        $branch = $this->branchFilter($request, Permission::REPORTS_VIEW);

        return $this->success(app(\App\Domain\Pos\Reports\OwnerDailyReports::class)->cachedDay($store, $branch, $request->filled('date') ? (string) $request->input('date') : null));
    }

    /**
     * Why the day earned more or less ("Kechagi kun")
     *
     * A finished business day (default: yesterday) against the same weekday a week before; when that week was a holiday, sold
     * nothing or next to nothing (under 30 % of what these weekdays usually take) or its shift is still open: two, three or
     * four weeks before. `mode` is what the figures are: `profit`, the profit report's `profit_after_discount` to the tiyin
     * (for a caller who may see costs, when both days have enough costed sales), or `revenue`, the dishes' takings less the
     * discounts; then nothing in the answer tells of costs.
     *
     * `state`: `compared`; `no_base` (no day to compare with) and `base_open` (its shift, of `base_date`, is not closed): only
     * `value`; `no_sales`: nothing was sold; `open` (a shift is open) and `future`: no figures. `holiday`: the day is a
     * holiday of every branch that sold something.
     *
     * `coverage_percent`: the share of the sales that has a cost, when `value` is the profit of a part of them; null: of all.
     * `compared_value`: a cost worked out by another recipe on one of the days would make a difference nobody earned, so the
     * dishes and additions whose recipe was written, corrected or missing are left out: `compared_value` (the day), `base_value`
     * and `difference` are without them; null: of all. When what is left out sold for much more or less, `mode` is `revenue`.
     * `refunded`: the money given back on the day, taken off no figure here; null: none.
     *
     * `reasons`: at most four, the largest first; `amount` is signed (above zero it added to the day), and never more than the
     * facts beside it explain. They and `other` add up to `difference` exactly, no so'm is in two. `kind` says which facts a
     * reason has, the others are null: `branch_closed`, `branch_opened` (`name`: a branch that sold on one of the days only,
     * always first), `sold_at_loss` (`name`, `quantity`, `base_quantity`, `unit`, `price`: what each one sold below its cost
     * loses; `channel` and `branch` when it does so there alone; before the reasons below), `sold_out`, `taken_off` (`name`,
     * `branch` when there are more, `at`, `unit`, `base_quantity`: sold after that hour on the other day), `not_on_sale` (the same without `at`: the whole day), `dish_quantity` (`name`, `quantity`,
     * `base_quantity`, `unit`), `channel_orders` (`channel`, `count`, `base_count`: orders), `average_bill` (`channel`, `count`,
     * `price`, `base_price`: an order's average), `additions` (`price`, `base_price`: what they brought, less their cost in
     * mode `profit`), `discount` (`price`, `base_price`: given away), `menu_price` (`name`, `price`, `base_price`, `quantity`:
     * sold since the change, `unit`), `ingredient_price` (`name`, `price` and `base_price` per `unit`, `quantity`: how much was
     * used), `dish_cost` (none: the dishes cost more or less to make).
     *
     * `direction`: `up`, `down`, `same` (almost nothing changed: no reasons), `none` (not compared).
     * A branch-bound manager always gets their branch. The result is kept for a minute.
     */
    #[QueryParameter('date', description: 'Biznes kun (YYYY-MM-DD); standart: kechagi.', type: 'string', required: false)]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . \App\Domain\Pos\Reports\DayStory\DayStory::SHAPE . '}')]
    public function dayStory(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'nullable|date_format:Y-m-d|after_or_equal:2020-01-01',
            'branch_id' => UzValidation::rowId(),
        ], UzValidation::messages([
            'date.date_format' => "Sana noto'g'ri (YYYY-MM-DD).",
            'date.after_or_equal' => "Sana noto'g'ri (YYYY-MM-DD).",
        ]), ['branch_id' => 'Filial', 'date' => 'Sana']);

        $store = $this->currentStore($request);
        $branch = $this->branchFilter($request, Permission::REPORTS_VIEW);
        $money = app(\App\Domain\Pos\Stock\StockView::class)->seesMoney($request->user());

        return $this->success(app(\App\Domain\Pos\Reports\OwnerDailyReports::class)->cachedStory($store, $branch, $request->filled('date') ? (string) $request->input('date') : null, $money));
    }

    /**
     * Profit of a period (tannarx kartasi)
     *
     * What was sold in the business days `from`..`to` (at most 93), what it cost and what is left. The sales are the
     * accountant workbook's (the lines on the paid bills of the period's shifts) plus the delivered online orders
     * that did not pass the till. The owner's, or a manager's with `costs.view` (or `costs.manage`; `reports.view` is not
     * asked): never a floor role, never from a staff PIN session.
     *
     * `basis=recorded` (default): what each line cost when it was sold. Only lines with a recorded cost count:
     * `profit` = `costed_revenue` - `cost`, `food_cost_percent` = `cost` / `costed_revenue`, and `coverage_percent`
     * = `costed_revenue` / `revenue`. The revenue of the other lines is `uncosted_revenue` (in `totals.uncosted`:
     * `no_recipe` sold before the dish had a recipe, `price_missing` an ingredient without a price, `pending` not
     * costed yet) and is never part of the profit. Always show the coverage beside the profit.
     * `basis=current`: an estimate (`estimate` true) — the quantities sold x today's recipe and prices; modifiers
     * are not counted, combos and daily sets are not covered.
     *
     * `group_by`: `dish` (default; a row per dish and variant as sold, with `quantity`), `category`, `day` (business
     * day, `date`). A row's profit is before the bills' discount; `totals.discount` is subtracted once in
     * `totals.profit_after_discount`. Channel commission is not subtracted (`limits`). Money is a string with two
     * decimals, percents have one decimal and are null when their base is zero. `branch_id` narrows to a branch (a
     * branch-bound manager always gets theirs).
     */
    #[QueryParameter('from', description: 'Birinchi biznes kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi biznes kun (YYYY-MM-DD), ko\'pi bilan 93 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial.', type: 'int', required: false)]
    #[QueryParameter('group_by', description: 'dish | category | day (standart dish).', type: 'string', required: false)]
    #[QueryParameter('basis', description: 'recorded | current (standart recorded; current — bugungi narxda, taxminiy).', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . ProfitReport::SHAPE . '}')]
    public function profit(Request $request): JsonResponse
    {
        $user = $request->user();
        // costs.manage implies reading; the branch is checked with the cost permission the caller holds, never with
        // reports.view: the profit needs a cost permission alone, for a caller bound to a branch as for a store-wide one
        $permission = $this->permissions->has($user, Permission::COSTS_VIEW) ? Permission::COSTS_VIEW : Permission::COSTS_MANAGE;
        [$store] = $this->scope($request, app(SalesReportService::class), ProfitReport::MAX_DAYS, [
            'group_by' => ['nullable', 'string', Rule::enum(ProfitGroupBy::class)],
            'basis' => ['nullable', 'string', Rule::enum(ProfitBasis::class)],
        ], $permission);
        $branch = $this->branchFilter($request, $permission);

        return $this->success(app(ProfitReport::class)->build(
            $store,
            $branch,
            (string) $request->input('from'),
            (string) $request->input('to'),
            ProfitGroupBy::tryFrom((string) $request->input('group_by')) ?? ProfitGroupBy::DISH,
            ProfitBasis::tryFrom((string) $request->input('basis')) ?? ProfitBasis::RECORDED,
        ));
    }

    /**
     * The analytics report as a file: the data is built here, in the request (tenant bound), so nothing is read while the
     * body is written.
     */
    private function insightsExport(Request $request, string $report, string $format, Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): StreamedResponse|BinaryFileResponse
    {
        $data = match ($report) {
            'weekdays', 'heatmap', 'hours' => app(SalesInsightsService::class)->sales($store, $branchId, $first, $last, 'day', [$report], null),
            'branches' => app(SalesInsightsService::class)->branches($store, $branchId, $first, $last, $request->filled('compare') ? (string) $request->input('compare') : null),
            'cancellations' => app(CancellationReportService::class)->report($store, $branchId, $first, $last),
            default => app(OwnerQualityService::class)->report($store, $branchId, $first, $last),
        };

        // `hours` here is the orders' hours (created_at); the table of the same name from /hourly/export is the till's
        return $this->tableDownload($report, $format, $data, $first->toDateString(), $last->toDateString(), $report === 'hours' ? 'sales_hours' : $report);
    }

    /**
     * T4 step 16 (B4): the Mini App funnel (`funnel`) or the menu conversion (`menu_conversion`) as a file, built from
     * the very array the JSON endpoint returns (FunnelReportService: whole finished weeks; a running week and weeks
     * below the minimum group left out). Store-wide: a caller bound to one branch is refused (403 `store_wide_report`), as on the endpoints.
     */
    private function funnelExport(Request $request, string $report): StreamedResponse|BinaryFileResponse
    {
        $user = $request->user();
        if (!$user instanceof \App\Models\User || $this->permissions->actingBranchId($user) !== null) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException($this->error(FunnelReportController::STORE_WIDE, ['reason' => 'store_wide_report'], 403));
        }
        [$store] = $this->scope($request, app(SalesReportService::class), SalesReportService::MAX_RANGE_DAYS, ['format' => 'nullable|string|in:csv,xlsx']);
        $from = (string) $request->input('from');
        $to = (string) $request->input('to');
        FunnelReportController::assertWeeks($from, $to);

        $service = app(\App\Services\Order\FunnelReportService::class);
        $data = $report === 'funnel' ? $service->funnel($store, $from, $to) : $service->menuConversion($store, $from, $to, \App\Services\Order\FunnelReportService::MENU_LIMIT_MAX);

        return $this->tableDownload($report, (string) $request->input('format', 'csv'), $data, $data['period']['from'], $data['period']['to']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  string|null  $tableSet  the table set when it differs from the report's name
     */
    private function tableDownload(string $report, string $format, array $data, string $from, string $to, ?string $tableSet = null): StreamedResponse|BinaryFileResponse
    {
        $export = app(SalesInsightsExport::class);
        $tables = $export->tables($tableSet ?? $report, $data);
        $filename = $export->filename($report, $from, $to, $format);

        if ($format === 'xlsx') {
            $path = tempnam(sys_get_temp_dir(), 'rizqim-report-');
            if ($path === false) {
                abort(500, "Faylni tayyorlab bo'lmadi.");
            }
            try {
                $export->writeXlsx($tables, $path);
            } catch (\Throwable $e) {
                @unlink($path);

                throw $e;
            }

            return response()->download($path, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ])->deleteFileAfterSend();
        }

        // M4: the body is written when the response is sent, after the `tenant` middleware's binding is gone: bind again
        // (nothing is read from the database here, the tables are built already; the binding keeps the rule uniform)
        $tenant = app(TenantContext::class)->storeId();
        $write = function () use ($export, $tables) {
            $out = fopen('php://output', 'wb');
            $export->writeCsv($out, $tables);
            fclose($out);
        };

        return response()->streamDownload(
            fn () => $tenant === null ? $write() : app(TenantContext::class)->runAs($tenant, $write),
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store'],
        );
    }

    /**
     * Validates the period (and the endpoint's own fields) and resolves the store, the branch and the two days.
     * `$permission`: what the caller must hold on the branch (reports.view; a cost permission for the profit report).
     *
     * @param  array<string, string|list<string>>  $extra
     * @return array{0: Store, 1: int|null, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    private function scope(Request $request, SalesReportService $reports, int $maxDays, array $extra, Permission $permission = Permission::REPORTS_VIEW): array
    {
        $request->validate([
            'from' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'to' => [
                'bail', 'required', 'string', 'date_format:Y-m-d',
                // The order of the two days is checked here, not by `after_or_equal:from`: that rule throws on a
                // `from` that is a list (from[]=)
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $maxDays) {
                    $from = $request->input('from');
                    if (!is_string($from) || !is_string($value) || !CarbonImmutable::hasFormat($from, 'Y-m-d') || !CarbonImmutable::hasFormat($value, 'Y-m-d')) {
                        return;
                    }
                    if (CarbonImmutable::parse($value)->lessThan(CarbonImmutable::parse($from))) {
                        $fail("Tugash sanasi boshlanish sanasidan oldin bo'lishi mumkin emas.");

                        return;
                    }
                    if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($value)) + 1 > $maxDays) {
                        $fail("Davr ko'pi bilan {$maxDays} kun bo'lishi mumkin.");
                    }
                },
            ],
            'branch_id' => UzValidation::rowId(),
        ] + $extra, UzValidation::messages([
            'from.required' => 'Davrning boshlanish sanasini kiriting.',
            'to.required' => 'Davrning tugash sanasini kiriting.',
            'from.date_format' => "Boshlanish sanasi noto'g'ri (YYYY-MM-DD).",
            'to.date_format' => "Tugash sanasi noto'g'ri (YYYY-MM-DD).",
            'report.required' => 'Hisobot turini tanlang (orders, sales yoki products).',
        ]), [
            'branch_id' => 'Filial',
            'group_by' => 'Guruhlash',
            'limit' => 'Soni',
            'sort' => 'Saralash',
            'report' => 'Hisobot turi',
            'include' => "Qo'shimcha bo'limlar",
            'compare' => 'Solishtirish',
            'format' => 'Format',
        ]);

        $store = $this->currentStore($request);
        $branch = $this->branchFilter($request, $permission);
        $range = $reports->range($store, (string) $request->input('from'), (string) $request->input('to'));

        return [$store, $branch?->id !== null ? (int) $branch->id : null, $range['from'], $range['to']];
    }
}
