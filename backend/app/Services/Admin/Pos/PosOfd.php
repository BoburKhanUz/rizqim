<?php

namespace App\Services\Admin\Pos;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\Ofd\OfdAnswer;
use App\Domain\Fiscal\Ofd\OfdCatalogClient;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdMarketplaceOrders;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Domain\Fiscal\Ofd\OfdReconciliation;
use App\Domain\Fiscal\Ofd\OfdSaleRebuild;
use App\Enums\PaymentStatus;
use App\Models\FiscalReceipt;
use App\Models\OfdDailyReport;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Services\Fiscal\OfdStoreCard;
use App\Services\Payment\Fiscal\OnlineFiscalRecorder;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Wave F step D: the RIZQIM team's view of the direct OFD marketplace receipts (the control center, POS va obunalar →
 * OFD): the platform's state, the VFMs, each store's readiness, the send journal, the sales whose receipt is stuck and
 * the daily reports. Platform reads over every store (the admin API runs as the login role, without a tenant); a
 * store filter is always explicit.
 *
 * Never leaves this class: the signed document (ofd_marketplace_receipts.request_json, which may hold the buyer's
 * phone), the OFD's raw answer, a certificate, a customer's name or phone. Of the OFD's answer only its code and its
 * message are shown.
 */
class PosOfd
{
    public const TERMINAL = 'array{terminal_id: string, environment: string, status: \'standby\'|\'active\'|\'retired\', current: bool, not_before: string, not_after: string, days_left: int, valid: bool, last_receipt_seq: int, key_name: string, fingerprint: string, activated_at: string|null, retired_at: string|null, signature_rejected_at: string|null, open_receipts: int}';

    public const OVERVIEW = 'array{enabled: bool, environment: string, ready: bool, problems: list<array{code: string, text: string}>, commissioner_tin: string|null, terminals: list<' . self::TERMINAL . '>, receipts: array{pending: int, failed: int, uncertain: int, blocked: int, manual_refunds: int, last_accepted_at: string|null}, stores: array{enabled: int, komitent_missing: int}, daily_report: array{terminal_id: string, report_date: string, status: string, sent_at: string|null}|null}';

    public const STORE_ROW = 'array{id: int, name: string, enabled: bool, ready: bool, fiscal_enabled: bool, komitent_id_kind: string|null, komitent_id: string|null, komitent: ' . OfdStoreCard::KOMITENT . '}';

    public const STORE = 'array{store: array{id: int, name: string}, enabled: bool, ready: bool, can_enable: bool, commissioner_tin: string|null, komitent: ' . OfdStoreCard::KOMITENT . ', local: ' . OfdStoreCard::LOCAL . ', last_check: ' . OfdStoreCard::CHECK . '|null}';

    public const RECEIPT = 'array{id: int, receipt_uuid: string, store: array{id: int, name: string}|null, order: array{id: int, short_code: string|null}|null, terminal_id: string, receipt_seq: int, kind: int, is_refund: bool, amount: string, vat: string, status: \'allocated\'|\'accepted\'|\'rejected\'|\'replaced\', uncertain: bool, may_be_registered: bool, sends: int, receipt_status: \'pending\'|\'failed\'|\'issued\'|null, error: string|null, ofd_code: int|null, ofd_message: string|null, receipt_time: string, created_at: string|null, last_sent_at: string|null, accepted_at: string|null, fiscal_sign: string|null, qr_url: string|null, non_fiscal: bool, retryable: bool, superseded: bool, payment_id: int|null, rebuildable: bool, rebuild_refusal: string|null}';

    public const SALE = 'array{payment_id: int, store: array{id: int, name: string}|null, order: array{id: int, short_code: string|null}|null, provider: string, amount: string, paid_at: string|null, status: \'blocked\'|\'failed\'|\'manual_refund\', problems: list<array{code: string, text: string}>, receipt_uuid: string|null, rebuildable: bool, rebuild_refusal: string|null}';

    public const DAILY_REPORT = 'array{id: int, terminal_id: string, report_date: string, status: \'pending\'|\'accepted\'|\'failed\', attempts: int, sent_at: string|null, receipts: int, sales: string, refunds: string, vat: string, ofd_code: int|null, ofd_message: string|null}';

    /** What stops a sale's receipt, in the owner's words (OnlineFiscalReceiptBuilder's and OfdMarketplaceOrders' codes) */
    public const PROBLEM_TEXTS = [
        'store_tin_missing' => "Ovqatxonaning STIRi (yoki JShShIR) ko'rsatilmagan.",
        'fiscal_unavailable' => 'Fiskal modul ishlamayapti.',
        'mxik_missing' => "Buyurtmadagi taomda MXIK kodi yo'q.",
        'package_code_missing' => "Buyurtmadagi qatorda qadoq kodi yo'q.",
        'items_missing' => "Buyurtmada sotilgan qator yo'q.",
        'charge_mxik_missing' => "Xizmat haqi, joy haqi yoki qadoq qatorining MXIK kodi yo'q (fiskal sozlamalar).",
        'delivery_mxik_missing' => "Yetkazib berish qatorining MXIK kodi yo'q (fiskal sozlamalar).",
        'sum_mismatch' => "Buyurtma summasi qatorlar yig'indisiga teng emas.",
        OfdMarketplaceOrders::PROBLEM_REJECTED => 'OFD chekni rad etdi yoki urinishlar tugadi.',
        OfdMarketplaceOrders::PROBLEM_INVALID => "Chek hujjati fiskal tekshiruvdan o'tmadi.",
        OfdMarketplaceOrders::PROBLEM_PROVIDER_RECEIPT => "To'lov provayderi o'z chekini xabar qildi: ikkita chek chiqmasligi uchun RIZQIM cheki ushlab turibdi (RIZQIM jamoasi hal qiladi).",
    ];

    /**
     * rebuildable / rebuild_refusal of a payment, asked once per page however many journal rows name it (review N1)
     *
     * @var array<string, mixed>
     */
    private array $rebuildMemo = [];

    public function __construct(
        private readonly OfdReadiness $readiness,
        private readonly OfdCatalogClient $catalog,
        private readonly OfdStoreCard $card,
        private readonly OfdSaleRebuild $rebuild,
        private readonly OfdReconciliation $reconciliation,
    ) {}

    // --- the platform -------------------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $environment = OfdMarketplace::environment();
        $problems = $this->readiness->platformProblems();
        $current = OfdTerminal::where('environment', $environment)->where('status', OfdTerminal::ACTIVE)->value('terminal_id');

        // The numbers still open per VFM (a retired one must keep its key file until they are through)
        $open = OfdMarketplaceReceipt::query()->toBase()
            ->where(fn ($query) => $query->where('status', OfdMarketplaceReceipt::ALLOCATED)
                // A number refused after an unanswered send is finished on its own VFM too
                ->orWhere(fn ($refused) => $refused->where('status', OfdMarketplaceReceipt::REJECTED)->where('may_be_registered', true)))
            ->selectRaw('terminal_id, COUNT(*) AS n')->groupBy('terminal_id')->pluck('n', 'terminal_id');

        $terminals = OfdTerminal::query()
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'standby' THEN 1 ELSE 2 END")->orderByDesc('id')->limit(50)->get()
            ->map(fn (OfdTerminal $terminal) => [
                'terminal_id' => $terminal->terminal_id,
                'environment' => $terminal->environment,
                'status' => $terminal->status,
                // The VFM new receipts are signed with right now
                'current' => $terminal->terminal_id === $current && $terminal->environment === $environment,
                'not_before' => $terminal->not_before->toIso8601String(),
                'not_after' => $terminal->not_after->toIso8601String(),
                // Whole days, towards zero: 0 on the last day and on the first day after it (`valid` tells them apart)
                'days_left' => (int) now()->diffInDays($terminal->not_after, false),
                'valid' => $terminal->isValidAt(),
                'last_receipt_seq' => (int) $terminal->last_receipt_seq,
                'key_name' => $terminal->key_name,
                'fingerprint' => $terminal->fingerprint,
                'activated_at' => $terminal->activated_at?->toIso8601String(),
                'retired_at' => $terminal->retired_at?->toIso8601String(),
                'signature_rejected_at' => $terminal->signature_rejected_at?->toIso8601String(),
                'open_receipts' => (int) ($open[$terminal->terminal_id] ?? 0),
            ])->values()->all();

        $counts = FiscalReceipt::query()->toBase()->where('driver', OfdMarketplace::DRIVER)
            ->whereIn('status', [FiscalReceiptStatus::FAILED->value, FiscalReceiptStatus::PENDING->value])
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $lastAccepted = OfdMarketplaceReceipt::where('status', OfdMarketplaceReceipt::ACCEPTED)->orderByDesc('id')->first(['id', 'updated_at']);
        $report = OfdDailyReport::orderByDesc('report_date')->orderByDesc('id')->first();

        $rollout = Store::query()->whereNotNull('fiscal_settings->' . OfdReadiness::SETTINGS_KEY)->limit(5000)->get(['id', 'tin', 'tax_number', 'fiscal_settings']);

        return [
            'enabled' => OfdMarketplace::enabled(),
            'environment' => $environment,
            'ready' => OfdMarketplace::enabled() && $problems === [],
            'problems' => collect($problems)->map(fn (string $text, string $code) => ['code' => $code, 'text' => $text])->values()->all(),
            'commissioner_tin' => $this->catalog->commissionerTin(),
            'terminals' => $terminals,
            'receipts' => [
                'pending' => (int) ($counts[FiscalReceiptStatus::PENDING->value] ?? 0),
                'failed' => (int) ($counts[FiscalReceiptStatus::FAILED->value] ?? 0),
                'uncertain' => OfdMarketplaceReceipt::where(fn (Builder $doubt) => $doubt->where('uncertain', true)->orWhere('may_be_registered', true))->count(),
                'blocked' => $this->salesQuery(['status' => 'blocked'])->count(),
                // Review S2: cancelled orders whose money goes back by hand and whose refund receipt is still owed
                'manual_refunds' => $this->salesQuery(['status' => 'manual_refund', 'days' => 60])->count(),
                'last_accepted_at' => $lastAccepted?->updated_at?->toIso8601String(),
            ],
            'stores' => [
                'enabled' => $rollout->filter(fn (Store $store) => OfdReadiness::state($store)['enabled'])->count(),
                'komitent_missing' => $rollout->filter(fn (Store $store) => OfdReadiness::state($store)['enabled'] && OfdReadiness::state($store)['komitent_status'] === OfdReadiness::KOMITENT_MISSING)->count(),
            ],
            'daily_report' => $report !== null ? [
                'terminal_id' => $report->terminal_id,
                'report_date' => $report->report_date->toDateString(),
                'status' => $report->status,
                'sent_at' => $report->sent_at?->toIso8601String(),
            ] : null,
        ];
    }

    // --- stores -------------------------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters  scope (rollout: stores the team touched, the default; enabled; all), q (name), store_id
     * @return Builder<Store>
     */
    public function storesQuery(array $filters): Builder
    {
        $scope = (string) ($filters['scope'] ?? 'rollout');
        $key = 'fiscal_settings->' . OfdReadiness::SETTINGS_KEY;

        return Store::query()
            ->when($scope !== 'all', fn (Builder $query) => $query->whereNotNull($key))
            ->when($scope === 'enabled', fn (Builder $query) => $query->where($key . '->enabled', true))
            ->when(filled($filters['store_id'] ?? null), fn (Builder $query) => $query->whereKey((int) $filters['store_id']))
            ->when(filled($filters['q'] ?? null), fn (Builder $query) => $query->where('name', 'ilike', '%' . addcslashes(trim((string) $filters['q']), '%_\\') . '%'))
            ->select(['id', 'name', 'tin', 'tax_number', 'tax_regime', 'fiscal_settings']);
    }

    /**
     * @return array<string, mixed>
     */
    public function storeRow(Store $store): array
    {
        $state = OfdReadiness::state($store);
        $id = OfdReadiness::komitentId($store);
        $settings = is_array($store->fiscal_settings) ? $store->fiscal_settings : [];

        return [
            'id' => (int) $store->id,
            'name' => (string) $store->name,
            'enabled' => $state['enabled'],
            'ready' => OfdReadiness::storeReady($store),
            'fiscal_enabled' => filter_var($settings['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'komitent_id_kind' => OfdStoreCard::idKind($id),
            'komitent_id' => OfdStoreCard::maskedId($id),
            'komitent' => ['status' => $state['komitent_status'], 'checked_at' => $state['komitent_checked_at'], 'detail' => $state['komitent_detail']],
        ];
    }

    /**
     * The store's card: the stored state, what the store row and menu say, and the last live check.
     *
     * @param  array<string, mixed>|null  $report  a live report just made (OfdReadiness::report($store, true))
     * @return array<string, mixed>
     */
    public function store(Store $store, ?array $report = null): array
    {
        $report ??= $this->readiness->report($store);

        return [
            'store' => ['id' => (int) $store->id, 'name' => (string) $store->name],
            'enabled' => (bool) $report['enabled'],
            'ready' => (bool) $report['ready'],
            'can_enable' => $report['komitent_id'] !== null,
            'commissioner_tin' => $report['commissioner_tin'],
            'komitent' => $report['komitent'],
            'local' => $this->card->local($store),
            'last_check' => $this->card->lastCheck($store),
        ];
    }

    /**
     * Asks the tax committee now (the komitent list, the VAT payer status, the MXIK catalogue), stores the komitent
     * answer and keeps the warnings for the screens.
     *
     * @return array<string, mixed>
     */
    public function check(Store $store): array
    {
        $report = $this->readiness->report($store, true);
        $this->card->remember($store, $report);

        return $this->store($store, $report);
    }

    // --- the send journal ---------------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters  store_id, status (allocated, accepted, rejected, replaced), uncertain (bool), q (VFM or number)
     * @return Builder<OfdMarketplaceReceipt>
     */
    public function receiptsQuery(array $filters): Builder
    {
        return OfdMarketplaceReceipt::query()
            ->when(filled($filters['store_id'] ?? null), fn (Builder $query) => $query->where('store_id', (int) $filters['store_id']))
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(($filters['uncertain'] ?? null) !== null && $filters['uncertain'] !== '', fn (Builder $query) => $query->where('uncertain', filter_var($filters['uncertain'], FILTER_VALIDATE_BOOLEAN)))
            ->when(($filters['may_be_registered'] ?? null) !== null && $filters['may_be_registered'] !== '', function (Builder $query) use ($filters) {
                // Every row the OFD may hold the number of: unanswered right now, or refused after an unanswered send
                filter_var($filters['may_be_registered'], FILTER_VALIDATE_BOOLEAN)
                    ? $query->where(fn (Builder $doubt) => $doubt->where('uncertain', true)->orWhere('may_be_registered', true))
                    : $query->where('uncertain', false)->where('may_be_registered', false);
            })
            ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters) {
                $term = trim((string) $filters['q']);
                $query->where(fn (Builder $inner) => $inner
                    ->where('terminal_id', $term)
                    ->when(ctype_digit($term) && strlen($term) <= 12, fn (Builder $number) => $number->orWhere('receipt_seq', (int) $term))
                    ->when(preg_match('/^[0-9a-f-]{36}$/i', $term) === 1, fn (Builder $uuid) => $uuid->orWhere('fiscal_receipt_uuid', strtolower($term))));
            })
            // Never the signed document: it is not even read
            ->select(['id', 'store_id', 'fiscal_receipt_uuid', 'terminal_id', 'receipt_seq', 'receipt_time', 'kind', 'is_refund', 'cash', 'card', 'vat', 'response', 'status', 'sends', 'uncertain', 'may_be_registered', 'created_at', 'updated_at']);
    }

    /**
     * The rows of one page with their stores, receipts and orders.
     *
     * @param  iterable<OfdMarketplaceReceipt>  $rows
     * @return list<array<string, mixed>>
     */
    public function receiptRows(iterable $rows): array
    {
        $rows = collect($rows);
        if ($rows->isEmpty()) {
            return [];
        }
        $this->rebuildMemo = [];

        $stores = Store::withTrashed()->whereIn('id', $rows->pluck('store_id')->unique()->all())->get(['id', 'name'])->keyBy('id');
        $oldest = $rows->min('created_at');
        $receipts = FiscalReceipt::query()
            ->whereIn('store_id', $rows->pluck('store_id')->unique()->all())
            ->whereIn('uuid', $rows->pluck('fiscal_receipt_uuid')->unique()->all())
            // The receipt is written just before its first journal row (fiscal_receipts is partitioned by month)
            ->when($oldest !== null, fn (Builder $query) => $query->where('created_at', '>=', $oldest->copy()->subDays(2)))
            ->get()->keyBy('uuid');
        $orders = $this->ordersOf($receipts->where('subject_type', 'order')->pluck('subject_id')->filter()->unique()->all());

        return $rows->map(fn (OfdMarketplaceReceipt $row) => $this->receiptRow($row, $stores->get($row->store_id), $receipts->get($row->fiscal_receipt_uuid), $orders))->values()->all();
    }

    /**
     * The journal rows of one receipt, newest first (the receipt's answer after a retry or a rebuild).
     *
     * @return list<array<string, mixed>>
     */
    public function rowsOfReceipt(FiscalReceipt $receipt): array
    {
        return $this->receiptRows($this->receiptsQuery(['store_id' => (int) $receipt->store_id])->where('fiscal_receipt_uuid', $receipt->uuid)->orderByDesc('id')->limit(20)->get());
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return array<string, mixed>
     */
    private function receiptRow(OfdMarketplaceReceipt $row, ?Store $store, ?FiscalReceipt $receipt, Collection $orders): array
    {
        $response = is_array($row->response) ? $row->response : [];
        $code = $response['Code'] ?? null;
        $message = $response['Message'] ?? null;
        $accepted = $row->status === OfdMarketplaceReceipt::ACCEPTED;
        $order = $receipt !== null && $receipt->subject_type === 'order' ? $orders->get((int) $receipt->subject_id) : null;

        $paymentId = $receipt !== null && $receipt->type === FiscalReceiptType::SALE ? OfdMarketplaceOrders::paymentIdOf((string) $receipt->idempotency_key) : null;
        // Only a failed sale may be built again; why not is told on the row. Asked once per receipt and once per
        // payment of the page (review N1): a receipt has a row per number, a payment a receipt per rebuild
        $superseded = false;
        $refusal = null;
        $rebuildable = false;
        if ($receipt !== null && $receipt->status === FiscalReceiptStatus::FAILED && $paymentId !== null) {
            $superseded = $this->rebuildMemo['superseded:' . $receipt->uuid] ??= OfdSaleRebuild::supersededBy($receipt) !== null;
            if (!$superseded) {
                $refused = $this->rebuildMemo["refusal:{$row->store_id}:{$paymentId}"] ??= (function () use ($row, $paymentId) {
                    $payment = Payment::with('order')->where('store_id', $row->store_id)->whereKey($paymentId)->first();

                    return $payment !== null ? ($this->rebuild->refusal($payment) ?? true) : [OfdSaleRebuild::REFUSED_NOT_PAID, "To'lov topilmadi."];
                })();
                $rebuildable = $refused === true;
                $refusal = is_array($refused) ? $refused[1] : null;
            }
        }

        return [
            'id' => (int) $row->id,
            'receipt_uuid' => $row->fiscal_receipt_uuid,
            'store' => $store !== null ? ['id' => (int) $store->id, 'name' => (string) $store->name] : null,
            'order' => $order !== null ? ['id' => (int) $order->id, 'short_code' => $order->short_code] : null,
            'terminal_id' => $row->terminal_id,
            'receipt_seq' => (int) $row->receipt_seq,
            'kind' => (int) $row->kind,
            'is_refund' => (bool) $row->is_refund,
            'amount' => Money::fromTiyin((int) $row->cash + (int) $row->card)->toString(),
            'vat' => Money::fromTiyin((int) $row->vat)->toString(),
            'status' => $row->status,
            'uncertain' => (bool) $row->uncertain,
            // The OFD may hold this number: unanswered now, or refused after an unanswered send (never built again)
            'may_be_registered' => $row->mayHoldNumber(),
            'sends' => (int) $row->sends,
            'receipt_status' => $receipt?->status->value,
            'error' => $receipt?->error !== null && !$accepted ? mb_substr((string) $receipt->error, 0, 500) : null,
            'ofd_code' => is_numeric($code) ? (int) $code : null,
            // The OFD's free text may repeat a phone number of the document: long digit runs are masked (review N3)
            'ofd_message' => is_string($message) && $message !== '' ? mb_substr(OfdAnswer::maskDigits($message), 0, 300) : null,
            'receipt_time' => $row->receipt_time->toIso8601String(),
            'created_at' => $row->created_at?->toIso8601String(),
            // The last send or the answer to it
            'last_sent_at' => $row->sends > 0 ? $row->updated_at?->toIso8601String() : null,
            'accepted_at' => $accepted ? ($receipt !== null && $receipt->issued_at !== null ? $receipt->issued_at : $row->updated_at)?->toIso8601String() : null,
            'fiscal_sign' => $accepted ? $receipt?->fiscal_sign : null,
            'qr_url' => $accepted ? $receipt?->qr_url : null,
            'non_fiscal' => $receipt === null || $receipt->non_fiscal,
            'retryable' => $receipt !== null && $receipt->status !== FiscalReceiptStatus::ISSUED && !$superseded && $row->status !== OfdMarketplaceReceipt::REPLACED,
            'superseded' => $superseded,
            'payment_id' => $paymentId,
            'rebuildable' => $rebuildable,
            'rebuild_refusal' => $refusal,
        ];
    }

    // --- sales whose receipt is stuck -----------------------------------------------------------------------------

    /**
     * Paid payments of `ofd_marketplace` orders whose sale receipt could not be written (blocked: the store's data
     * is incomplete) or was refused (failed), of the last $filters['days'] days (30 by default).
     *
     * @param  array<string, mixed>  $filters  status (open: blocked or failed, the default; blocked; failed), store_id, days (1-180)
     * @return Builder<Payment>
     */
    public function salesQuery(array $filters): Builder
    {
        $status = (string) ($filters['status'] ?? 'open');
        $days = max(1, min(180, (int) ($filters['days'] ?? 30)));
        if ($status === 'manual_refund') {
            // Review S2: the sale is registered, the order was cancelled, the money goes back by hand and no refund
            // receipt exists yet ("Qaytarish chekini chiqarish")
            return $this->reconciliation->manualRefunds($days)
                ->when(filled($filters['store_id'] ?? null), fn (Builder $query) => $query->where('payments.store_id', (int) $filters['store_id']));
        }
        $statuses = $status === 'open' ? [OnlineFiscalRecorder::STATUS_BLOCKED, OnlineFiscalRecorder::STATUS_FAILED] : [$status];

        return Payment::query()
            // The partial index payments_paid_at_index (status = 'paid')
            ->where('status', PaymentStatus::PAID->value)
            ->where('paid_at', '>=', now()->subDays($days))
            ->where('payload->fiscal->provider', OfdMarketplaceOrders::PROVIDER)
            ->whereIn('payload->fiscal->status', $statuses)
            ->when(filled($filters['store_id'] ?? null), fn (Builder $query) => $query->where('store_id', (int) $filters['store_id']));
    }

    /**
     * @param  iterable<Payment>  $payments
     * @return list<array<string, mixed>>
     */
    public function saleRows(iterable $payments): array
    {
        $payments = collect($payments);
        if ($payments->isEmpty()) {
            return [];
        }
        $stores = Store::withTrashed()->whereIn('id', $payments->pluck('store_id')->unique()->all())->get(['id', 'name'])->keyBy('id');
        $orders = $this->ordersOf($payments->pluck('order_id')->filter()->unique()->all(), full: true);

        return $payments->map(function (Payment $payment) use ($stores, $orders) {
            $fiscal = (array) (($payment->payload ?? [])['fiscal'] ?? []);
            $order = $orders->get((int) $payment->order_id);
            $store = $stores->get($payment->store_id);
            $payment->setRelation('order', $order);
            $refused = $this->rebuild->refusal($payment);
            $manual = $order !== null && OfdMarketplaceOrders::manualRefundOwed($order, $payment)
                && ($fiscal['status'] ?? null) === OnlineFiscalRecorder::STATUS_RECORDED && empty($fiscal['refund_receipt_uuid']);

            return [
                'payment_id' => (int) $payment->id,
                'store' => $store !== null ? ['id' => (int) $store->id, 'name' => (string) $store->name] : null,
                'order' => $order !== null ? ['id' => (int) $order->id, 'short_code' => $order->short_code] : null,
                'provider' => (string) $payment->provider,
                'amount' => Money::of($payment->amount)->toString(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'status' => $manual ? 'manual_refund' : (string) ($fiscal['status'] ?? ''),
                'problems' => self::problems((array) ($fiscal['problems'] ?? [])),
                'receipt_uuid' => is_string($fiscal['receipt_uuid'] ?? null) ? $fiscal['receipt_uuid'] : null,
                'rebuildable' => $refused === null,
                'rebuild_refusal' => $refused[1] ?? null,
            ];
        })->values()->all();
    }

    /**
     * @param  array<int|string, mixed>  $codes
     * @return list<array{code: string, text: string}>
     */
    public static function problems(array $codes): array
    {
        return array_map(
            fn (string $code) => ['code' => $code, 'text' => self::PROBLEM_TEXTS[$code] ?? $code],
            array_values(array_unique(array_filter($codes, 'is_string'))),
        );
    }

    // --- daily reports ------------------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function dailyReportRow(OfdDailyReport $report): array
    {
        $totals = $report->totals;
        $sum = function (string $side, array $fields) use ($totals): int {
            $tiyin = 0;
            foreach ($totals as $group) {
                if (is_array($group) && is_array($group[$side] ?? null)) {
                    foreach ($fields as $field) {
                        $tiyin += (int) ($group[$side][$field] ?? 0);
                    }
                }
            }

            return $tiyin;
        };
        $response = is_array($report->response) ? $report->response : [];

        return [
            'id' => (int) $report->id,
            'terminal_id' => $report->terminal_id,
            'report_date' => $report->report_date->toDateString(),
            'status' => $report->status,
            'attempts' => (int) $report->attempts,
            'sent_at' => $report->sent_at?->toIso8601String(),
            'receipts' => (int) ($totals['TotalCount'] ?? 0),
            'sales' => Money::fromTiyin($sum('Sale', ['Cash', 'Card']))->toString(),
            'refunds' => Money::fromTiyin($sum('Refund', ['Cash', 'Card']))->toString(),
            'vat' => Money::fromTiyin($sum('Sale', ['VAT']) - $sum('Refund', ['VAT']))->toString(),
            'ofd_code' => is_numeric($response['Code'] ?? null) ? (int) $response['Code'] : null,
            'ofd_message' => is_string($response['Message'] ?? null) && $response['Message'] !== '' ? mb_substr(OfdAnswer::maskDigits((string) $response['Message']), 0, 300) : null,
        ];
    }

    /**
     * @param  list<int|string>  $ids
     * @return Collection<int, Order>
     */
    private function ordersOf(array $ids, bool $full = false): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return Order::withTrashed()->whereIn('id', $ids)
            ->when(!$full, fn ($query) => $query->select(['id', 'store_id', 'short_code']))
            ->get()->keyBy('id');
    }
}
