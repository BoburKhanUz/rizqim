<?php

namespace App\Http\Controllers\Api\V1\Management;

use App\Enums\Permission;
use App\Http\Middleware\RejectStaffSession;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Order\CohortReportService;
use App\Services\Order\CustomerReportService;
use App\Services\Order\SalesReportService;
use App\Support\UzValidation;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * T4 step 14 (docs/ANALYTICS_PLAN.md 4.3): the store's customer reports for the partner web "Mijozlar" and the Mini
 * App's block (reports.view): new and returning customers of a period, the list of regulars, and the cohort table.
 * A customer is shown as a short name, a masked phone and an opaque key; never an id, a full name, a Telegram id or
 * an address (CustomerReportService). A branch-bound manager gets their own branch, no list and no figure about the
 * whole store (new, returning: null); the cohort table is store-wide (403 `store_wide_report` for them). Their files
 * come from GET /owner/reports/export (`customers`, `cohorts`), recorded in the store's audit log once the file is
 * built. None of it for a staff PIN session on a shared terminal (`not-staff-session`, as /owner/reports/day; the
 * shared export route is checked in exportData()).
 */
#[Group('Owner: reports', "Savdo hisobotlari: davr, eng ko'p sotilganlar, kanal va filial bo'yicha, CSV eksport (P2-12).")]
class CustomerReportController extends ManagementController
{
    /** The `report` values of GET /owner/reports/export this controller builds */
    public const EXPORT_REPORTS = ['customers', 'cohorts'];

    public const STORE_WIDE = "Mijozlar qaytishi jadvali butun restoran bo'yicha hisoblanadi: uni filialga biriktirilmagan xodim ko'ra oladi.";

    private const ERROR = 'array{success: false, message: string, data: array{reason: string}}';

    /**
     * Customers of a period
     *
     * New and returning customers among the period's delivered orders (`from`..`to`, YYYY-MM-DD, both included, at
     * most 366 days of the store's time zone; an order counts on the day it was placed, `period.basis` is
     * `created_at`). A customer is counted for the orders they placed themselves, in Telegram or the mobile app; the
     * till's and the aggregators' delivered orders have no customer and are the `anonymous` block, so
     * `summary.revenue` + `anonymous.revenue` is the revenue of GET /owner/reports/sales for the same query.
     *
     * `summary`: `new` (the first delivered order at the store is in the period), `returning` (it was before it),
     * `active` = both, `repeat_rate` = returning ÷ active in percent with one decimal, `frequency` = delivered orders
     * per active customer (two decimals); both null without a customer. `new_revenue` + `returning_revenue` =
     * `revenue`. `partially_refunded`: approved partial refunds of customer orders (not of the till's or the
     * aggregators') decided in the period (never taken off the revenue).
     * `months`: the period's days of each calendar month; `returned_30d` is the share of the month's new customers who
     * ordered again less than 30 days after their first order, null (`complete` false) until 30 days after the
     * month's end. `histogram`: customers by the number of orders they placed in the period.
     *
     * `top`: the store's 20 regulars of ALL TIME (at least 2 delivered orders, most orders first): a short name
     * ("Aziz R."), a masked phone, their orders and revenue, the day of the last order and `key`, an opaque code of
     * the customer ("c" and 11 hex digits) that is the same in every answer of this store and means nothing
     * elsewhere. The store's own staff, the RIZQIM team and deleted accounts are left out. Null when one branch is
     * asked for (the list is the whole store's).
     *
     * `branch_id` narrows the period's figures to a branch; new and returning stay about the store (the first order
     * at any branch). A caller bound to one branch always gets their branch, and `new`, `returning`, `repeat_rate`,
     * `new_revenue`, `returning_revenue` and the months' `new`, `returning`, `returned_30d` are null for them: those
     * are figures about the whole store. First orders come from the nightly count (`computed_at`); a customer who
     * ordered since counts by their orders of the period. While `computed_at` is null (the first count has not run)
     * the same fields are null with `collecting` true: not counted yet. `collecting` false: the customer statistics
     * are switched off platform-wide and everything is zero. Kept for two minutes (so a figure may be up to two
     * minutes old). Not for a staff PIN session on a terminal (403 `staff_session_not_allowed`).
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD), ko\'pi bilan 366 kun.', type: 'string')]
    #[QueryParameter('branch_id', description: 'Filial (filialga bog\'langan menejer uchun doim o\'ziniki).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CustomerReportService::SHAPE . '}')]
    #[ApiDocResponse(403, 'A staff PIN session (staff_session_not_allowed), or a branch the caller may not see', type: self::ERROR)]
    #[ApiDocResponse(404, 'The branch is not the store\'s', type: 'array{success: false, message: string}')]
    #[ApiDocResponse(422, 'The period or the branch is not valid', type: 'array{success: false, message: string, errors: array<string, list<string>>}')]
    public function customers(Request $request): JsonResponse
    {
        [$store, $branchId, $first, $last, $storeFigures] = $this->period($request);

        return $this->success(app(CustomerReportService::class)->report($store, $branchId, $first, $last, $storeFigures));
    }

    /**
     * Cohorts
     *
     * Customers by the month of their first delivered order at the store (the store's time zone): one row per month,
     * the last `months` (6–24, default 12) ending with the current one, oldest first. Every list is `months` long
     * and its index is the number of months since the cohort's own (0): `retention` (the cohort's customers who
     * ordered that month, in percent with one decimal), `orders`, `revenue`, and `ltv` (revenue so far per customer
     * of the cohort). A month that has not started is null; a month with no new customer has `customers` 0 and no
     * share. Counts and sums only. From the nightly count (`computed_at`). Store-wide. An empty `months` is the
     * default. Not for a staff PIN session on a terminal (403 `staff_session_not_allowed`).
     */
    #[QueryParameter('months', description: '6–24, standart 12.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CohortReportService::SHAPE . '}')]
    #[ApiDocResponse(403, 'A caller bound to one branch (store_wide_report) or a staff PIN session (staff_session_not_allowed)', type: self::ERROR)]
    #[ApiDocResponse(422, '`months` is not 6–24', type: 'array{success: false, message: string, errors: array<string, list<string>>}')]
    public function cohorts(Request $request): JsonResponse
    {
        [$store, $months] = $this->cohortScope($request);

        return $this->success(app(CohortReportService::class)->report($store, $months));
    }

    /**
     * The `customers` or `cohorts` report for a file of GET /owner/reports/export (ReportController::export writes
     * it): the very array the endpoint returns, under the same rules (no staff PIN session; a branch-bound caller:
     * their branch, no list of regulars and no store-wide figure; no cohorts at all).
     *
     * The last element records the download in the store's audit log (who, which report and period, the branch):
     * the caller runs it once the file is built, so the log never names a file nobody got.
     *
     * @return array{0: array<string, mixed>, 1: string, 2: string, 3: \Closure(): void} the report, the first and the last day of the file's name, the audit line
     */
    public function exportData(Request $request, string $report): array
    {
        // The export route is shared with the sales files a PIN session may take: these two are refused here, with
        // the middleware's own answer
        $refusal = app(RejectStaffSession::class)->handle($request, fn () => new Response());
        if ($refusal->getStatusCode() === 403) {
            throw new HttpResponseException($refusal);
        }

        $format = ['format' => 'nullable|string|in:csv,xlsx'];
        $branchId = null;
        if ($report === 'cohorts') {
            [$store, $months] = $this->cohortScope($request, $format);
            $data = app(CohortReportService::class)->report($store, $months);
            $from = $data['cohorts'][0]['cohort'] . '-01';
            $to = CarbonImmutable::now($data['timezone'])->toDateString();
            // The months of the file, not of the query (an empty or missing `months` is the default)
            $meta = ['months' => (int) $data['months']];
        } else {
            [$store, $branchId, $first, $last, $storeFigures] = $this->period($request, $format);
            $data = app(CustomerReportService::class)->report($store, $branchId, $first, $last, $storeFigures);
            [$from, $to] = [$first->toDateString(), $last->toDateString()];
            $meta = ['from' => $from, 'to' => $to, 'branch_id' => $branchId];
        }

        $meta = array_filter(['report' => $report, 'format' => (string) ($request->input('format') ?? 'csv')] + $meta, fn ($value) => $value !== null);
        $context = ['actor' => $request->user(), 'store_id' => (int) $store->id, 'branch_id' => $branchId];
        $audit = function () use ($meta, $context): void {
            app(AuditLogger::class)->record('reports.customers_exported', null, [], [], $meta, $context);
        };

        return [$data, $from, $to, $audit];
    }

    /**
     * Validates the period and resolves the store, the branch and the two days (as the sales reports). The last
     * element: whether the caller may see figures about the whole store (false for one bound to a branch).
     *
     * @param  array<string, string>  $extra
     * @return array{0: Store, 1: int|null, 2: CarbonImmutable, 3: CarbonImmutable, 4: bool}
     */
    private function period(Request $request, array $extra = []): array
    {
        $maxDays = SalesReportService::MAX_RANGE_DAYS;
        $request->validate([
            'from' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:2020-01-01'],
            'to' => [
                'bail', 'required', 'string', 'date_format:Y-m-d', 'before_or_equal:2100-01-01',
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
            'from.after_or_equal' => "Boshlanish sanasi noto'g'ri (YYYY-MM-DD).",
            'to.date_format' => "Tugash sanasi noto'g'ri (YYYY-MM-DD).",
            'to.before_or_equal' => "Tugash sanasi noto'g'ri (YYYY-MM-DD).",
        ]), ['branch_id' => 'Filial', 'format' => 'Format']);

        $store = $this->currentStore($request);
        $branch = $this->branchFilter($request, Permission::REPORTS_VIEW);
        $range = app(SalesReportService::class)->range($store, (string) $request->input('from'), (string) $request->input('to'));

        $user = $request->user();
        $storeFigures = $user instanceof User && $this->permissions->actingBranchId($user) === null;

        return [$store, $branch?->id !== null ? (int) $branch->id : null, $range['from'], $range['to'], $storeFigures];
    }

    /**
     * The cohort table is the whole store's: a caller bound to one branch (or acting on one branch's terminal) is
     * refused, 403 `store_wide_report`, whatever branch they name.
     *
     * @param  array<string, string>  $extra
     * @return array{0: Store, 1: int}
     */
    private function cohortScope(Request $request, array $extra = []): array
    {
        $user = $request->user();
        if (!$user instanceof User || $this->permissions->actingBranchId($user) !== null) {
            throw new HttpResponseException($this->error(self::STORE_WIDE, ['reason' => 'store_wide_report'], 403));
        }
        $request->validate(
            ['months' => 'nullable|integer|between:' . CohortReportService::MONTHS_MIN . ',' . CohortReportService::MONTHS_MAX] + $extra,
            UzValidation::messages([]),
            ['months' => 'Oylar soni', 'format' => 'Format'],
        );

        // `?months=` arrives as null: the default, not 0
        return [$this->currentStore($request), (int) ($request->input('months') ?? CohortReportService::MONTHS_DEFAULT)];
    }
}
