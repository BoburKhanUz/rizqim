<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\Pay\AgentPayExport;
use App\Domain\Fleet\Payouts\FleetPayoutsExport;
use App\Enums\CohortSegmentKind;
use App\Services\Admin\Export\Datasets\ApplicationsExport;
use App\Services\Admin\Export\Datasets\AuditLogsExport;
use App\Services\Admin\Export\Datasets\BalancesExport;
use App\Services\Admin\Export\Datasets\CohortsExport;
use App\Services\Admin\Export\Datasets\DevicesExport;
use App\Services\Admin\Export\Datasets\InvoicesExport;
use App\Services\Admin\Export\Datasets\OrdersExport;
use App\Services\Admin\Export\Datasets\PayoutsExport;
use App\Services\Admin\Export\Datasets\StoresExport;
use App\Services\Admin\Export\Datasets\TopupsExport;
use App\Services\Admin\Export\ExportDataset;
use App\Services\Admin\Export\XlsxExporter;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * P4-31: Excel export of the lists. Every endpoint needs admin.export AND the list's own view permission, takes the same
 * filters as the list (no paging), answers an .xlsx download (XlsxExporter: streamed, at most 50 000 rows, texts as text,
 * phones masked unless admin.pii.view) and records the export in the audit log (admin.exports.<list>). At most
 * `admin.export.per_minute` exports a minute per member (429).
 *
 * The headers `X-Export-Rows` and `X-Export-Truncated` (`1` when the list was longer than the cap) say what the file holds.
 */
#[Group('Admin')]
class AdminExportController extends AdminController
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(
        private readonly XlsxExporter $exporter,
    ) {}

    /**
     * Export orders
     *
     * The filters of GET /admin/orders: `status` (group), `channel`, `region_id`, `store_id`, `sla`, `from`, `to`, `q`.
     * Needs admin.export and admin.orders.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Buyurtmalar" and the info sheet "Ma\'lumot"', type: 'string')]
    public function orders(Request $request, OrdersExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export stores
     *
     * The filters of GET /admin/stores: `q`, `status`, `region_id`, `health`, `plan`, `debt`, `next_contact`. Needs
     * admin.export and admin.stores.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Restoranlar" and the info sheet', type: 'string')]
    public function stores(Request $request, StoresExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export store applications
     *
     * The filters of GET /admin/store-applications: `stage` (also `open`, `overdue`), `assignee_id` (or `me`), `source`,
     * `q`. Needs admin.export and admin.stores.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Arizalar" and the info sheet', type: 'string')]
    public function applications(Request $request, ApplicationsExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export payout requests
     *
     * The filters of GET /admin/finance/payouts: `status` (default `open`), `store_id`. Cards are always masked. Needs
     * admin.export and admin.finance.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Payoutlar" and the info sheet', type: 'string')]
    public function payouts(Request $request, PayoutsExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export balance top-ups
     *
     * The filters of GET /admin/finance/topups: `status`, `provider`, `store_id`, `stuck`. Needs admin.export and
     * admin.finance.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Balans to\'ldirishlar" and the info sheet', type: 'string')]
    public function topups(Request $request, TopupsExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export store balances and debts
     *
     * The filters of GET /admin/finance/balances: `filter`, `q`. Needs admin.export and admin.finance.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Balanslar" and the info sheet', type: 'string')]
    public function balances(Request $request, BalancesExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export a week's courier payouts
     *
     * `list_id` of GET /admin/delivery/payouts: a row a courier. Needs admin.export and admin.finance.view or admin.payouts.approve.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "To\'lovlar" and the info sheet', type: 'string')]
    public function deliveryPayouts(Request $request, FleetPayoutsExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export the field agents' payouts
     *
     * `list_id` of GET /admin/agent-pay, or `month` YYYY-MM: every list whose period is in it. A row an agent and contract, with the taxes.
     * Needs admin.export and admin.finance.view or admin.payouts.approve.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "To\'lovlar" and the info sheet', type: 'string')]
    public function agentPay(Request $request, AgentPayExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export subscription invoices
     *
     * The filters of GET /admin/pos/invoices: `status`, `store_id`, `period`, `dunning`, `q`. Needs admin.export and
     * admin.subscriptions.manage or admin.finance.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Hisob-fakturalar" and the info sheet', type: 'string')]
    public function invoices(Request $request, InvoicesExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export devices
     *
     * The filters of GET /admin/pos/devices: `state`, `type`, `terminal`, `store_id`, `outdated`, `q`. Needs
     * admin.export and admin.devices.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Qurilmalar" and the info sheet', type: 'string')]
    public function devices(Request $request, DevicesExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    /**
     * Export the audit log
     *
     * The filters of GET /admin/audit-logs: `actor_id`, `action`, `store_id`, `subject_type`, `subject_id`, `from`, `to`,
     * `q`. Needs admin.export and admin.audit.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Jurnal" and the info sheet', type: 'string')]
    public function auditLogs(Request $request, AuditLogsExport $dataset): BinaryFileResponse
    {
        return $this->download($request, $dataset);
    }

    // --- T4 step 15 (B3) ---

    /**
     * Export cohorts
     *
     * The filters of GET /admin/metrics/cohorts: `months`, `segment`, `campaign_id`. One row per cohort and month:
     * counts and sums only, no personal data. Needs admin.export and admin.finance.view or admin.stores.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Mijozlar qaytishi" and the info sheet', type: 'string')]
    #[QueryParameter('months', description: 'Necha oy (3-24, standart 12).', type: 'int', required: false)]
    #[QueryParameter('segment', description: 'Segment: all, organic, referral, store_link, campaign.', type: CohortSegmentKind::class, required: false)]
    #[QueryParameter('campaign_id', description: 'Kampaniya (segment=campaign bo\'lsa majburiy).', type: 'int', required: false)]
    public function cohorts(Request $request): BinaryFileResponse
    {
        return $this->download($request, app(CohortsExport::class));
    }

    // --- end T4 step 15 ---

    // --- T4 step 17 (B5) ---

    /**
     * Export the campaigns report
     *
     * The filters of GET /admin/marketing/campaigns/report: `from`, `to` (YYYY-MM-DD, Asia/Tashkent days, at most 366),
     * `store_id`, `channel`. One row per campaign, newest first, with the report's figures for the period: counts and
     * sums only, no personal data. Needs admin.export and admin.marketing.view.
     */
    #[ApiDocResponse(200, 'An .xlsx file: sheet "Kampaniyalar" and the info sheet', type: 'string')]
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD, Toshkent vaqti).', type: 'string')]
    #[QueryParameter('to', description: "Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.", type: 'string')]
    #[QueryParameter('store_id', description: 'Restoran (uning kampaniyalari).', type: 'int', required: false)]
    #[QueryParameter('channel', description: 'Kanal.', type: \App\Enums\CampaignChannel::class, required: false)]
    public function campaigns(Request $request, \App\Services\Admin\Export\Datasets\CampaignsExport $dataset): BinaryFileResponse
    {
        $request->validate(
            AdminMarketingReportController::periodRules($request, \App\Services\Admin\Marketing\CampaignReports::MAX_DAYS),
            UzValidation::messages(),
            ['from' => 'Boshlanish sanasi', 'to' => 'Tugash sanasi'],
        );

        return $this->download($request, $dataset);
    }

    // --- end T4 step 17 ---

    private function download(Request $request, ExportDataset $dataset): BinaryFileResponse
    {
        $filters = $request->validate($dataset->rules(), UzValidation::messages());
        $file = $this->exporter->export($dataset, $filters, $this->member($request), $request);

        return response()->download($file->path, $file->name, [
            'Content-Type' => self::XLSX,
            'Cache-Control' => 'private, no-store',
            'X-Export-Rows' => (string) $file->rows,
            'X-Export-Truncated' => $file->truncated ? '1' : '0',
        ])->deleteFileAfterSend();
    }
}
