<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Domain\Fiscal\Ofd\OfdSaleRebuild;
use App\Http\Requests\Admin\AdminRules;
use App\Models\FiscalReceipt;
use App\Models\OfdDailyReport;
use App\Models\OfdMarketplaceReceipt;
use App\Models\Payment;
use App\Models\Store;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Pos\PosOfd;
use App\Services\Admin\Pos\PosPage;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Wave F (step D) OFD marketpleys: RIZQIM's own receipts of online marketplace orders, sent straight to the OFD
 * (docs/OPERATIONS.md section 43). Reads: admin.devices.view. Writes (a store's switch, the komitent confirmation, a
 * live check, a retry, a rebuild): admin.stores.manage and a step-up; all but the check also a `reason`. Nothing here
 * ever stops a payment or a refund, and no answer holds the signed document, the OFD's raw answer or a customer's
 * phone.
 */
#[Group('Admin')]
class AdminPosOfdController extends AdminController
{
    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    public function __construct(
        private readonly PosOfd $ofd,
        private readonly OfdReadiness $readiness,
    ) {}

    /**
     * OFD marketplace: overview
     *
     * `enabled` is the master switch (OFD_MARKETPLACE_ENABLED), `environment` emulator | test | production, `ready`
     * whether a receipt could be sent right now. `problems` is what stops it (terminal_missing, certificate_expired,
     * certificate_not_yet_valid, key_mismatch, base_url_missing, numbers_exhausted), each with an Uzbek text.
     * `terminals`: every VFM, the active ones first — `current` is the one new receipts are signed with, `days_left`
     * of its certificate (negative: expired), `open_receipts` numbers not answered yet (a retired VFM's key file
     * stays until this is 0). `receipts`: pending and failed OFD receipts, journal rows that may be registered at the
     * OFD without an answer (`uncertain`), paid sales whose receipt could not be built in the last 30 days
     * (`blocked`). `commissioner_tin` is what a restaurant registers on my.soliq.uz.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PosOfd::OVERVIEW . '}')]
    public function overview(): JsonResponse
    {
        return $this->success($this->ofd->overview());
    }

    /**
     * OFD marketplace: stores
     *
     * The stores and their readiness as stored (nobody is asked). `scope`: rollout (stores the team switched or
     * checked, the default), enabled, all (to find a store to switch on); `q` a part of the name; `store_id`. Pages
     * (`page`, `per_page` 1-100, default 30). `ready`: new orders of the store take RIZQIM's receipt (switched on, a
     * TIN or PINFL, the komitent check did not say `missing`); `fiscal_enabled`: the store's own fiscal mode, without
     * which no order takes this route. A PINFL is shown masked.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . PosOfd::STORE_ROW . '>, ' . PosPage::SHAPE . '}}')]
    public function stores(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'scope' => ['nullable', Rule::in(['rollout', 'enabled', 'all'])],
            'q' => 'nullable|string|min:2|max:64',
            'store_id' => 'nullable|integer|min:1|max:999999999999999999',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ], UzValidation::messages());

        $page = $this->ofd->storesQuery($filters)->orderBy('name')->orderBy('id')->paginate(PosPage::perPage($filters['per_page'] ?? null));

        return $this->success(PosPage::of($page, collect($page->items())->map(fn (Store $store) => $this->ofd->storeRow($store))->all()));
    }

    /**
     * OFD marketplace: a store's readiness
     *
     * The stored state (`enabled`, `komitent`), what the store row and its menu say without asking anyone (`local`:
     * products and marketplace charges without an MXIK or a package code) and the last live check (`last_check`: the
     * VAT payer status and the catalogue's verdict on the codes; null when none was run in 30 days). `can_enable` is
     * false while the store has no TIN / PINFL.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PosOfd::STORE . '}')]
    #[ApiDocResponse(404, 'No such store (not_found)', type: self::ERROR)]
    public function store(int $id): JsonResponse
    {
        $store = Store::find($id);

        return $store === null ? $this->storeNotFound() : $this->success($this->ofd->store($store));
    }

    /**
     * OFD marketplace: check a store now
     *
     * Asks the tax committee (the komitent list, the VAT payer status) and the MXIK catalogue now. The komitent
     * answer is stored (a service that does not answer changes nothing: `komitent.detail` then starts with
     * "Tekshirilmadi"); the VAT and MXIK warnings are kept for 30 days for this card and the owner's.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PosOfd::STORE . '}')]
    #[ApiDocResponse(404, 'No such store (not_found)', type: self::ERROR)]
    public function check(Request $request, int $id): JsonResponse
    {
        $store = Store::find($id);
        if ($store === null) {
            return $this->storeNotFound();
        }

        $before = OfdReadiness::state($store);
        $card = $this->ofd->check($store);
        AdminAudit::for($request)->subject($store)->store((int) $store->id)
            ->changes(['komitent_status' => $before['komitent_status']], ['komitent_status' => $card['komitent']['status']]);

        return $this->success($card, 'Tekshirildi.');
    }

    /**
     * OFD marketplace: switch a store on or off
     *
     * `enabled`, `reason`. On: new online orders of the store paid into the platform's account take RIZQIM's receipt
     * (once the master switch is on and the komitent check does not say `missing`). Off: new orders go back to the
     * payment provider's receipt; orders already placed finish on their own route. A store without a TIN / PINFL
     * cannot be switched on: 422 `komitent_id_missing`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PosOfd::STORE . '}')]
    #[ApiDocResponse(404, 'No such store (not_found)', type: self::ERROR)]
    #[ApiDocResponse(422, 'The store has no TIN or PINFL (komitent_id_missing)', type: self::ERROR)]
    public function switch(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['enabled' => 'required|boolean', 'reason' => AdminRules::reason()], UzValidation::messages());
        $store = Store::find($id);
        if ($store === null) {
            return $this->storeNotFound();
        }

        $enabled = (bool) $data['enabled'];
        if ($enabled && OfdReadiness::komitentId($store) === null) {
            return $this->refuse("Ovqatxonaning STIRi (yoki JShShIR) ko'rsatilmagan: avval fiskal sozlamalarda to'ldirilsin, keyin yoqiladi.", 'komitent_id_missing', 422);
        }

        $before = OfdReadiness::state($store);
        $this->readiness->setEnabled($store, $enabled);
        AdminAudit::for($request)->subject($store)->store((int) $store->id)
            ->changes(['enabled' => $before['enabled']], ['enabled' => $enabled])
            ->meta(['komitent_status' => $before['komitent_status']]);

        $card = $this->ofd->store($store);

        return $this->success($card, match (true) {
            !$enabled => "O'chirildi: yangi buyurtmalar cheki to'lov provayderi orqali chiqadi.",
            !$card['ready'] => "Yoqildi, lekin komitent tekshiruvi «yo'q» degan: ro'yxatdan o'tmaguncha cheklar provayder orqali chiqadi.",
            !$card['local']['fiscal_enabled'] => "Yoqildi, lekin ovqatxonada fiskal chek o'chiq: u yoqilmaguncha cheklar provayder orqali chiqadi.",
            !OfdMarketplace::enabled() => "Yoqildi. Bosh kalit (OFD_MARKETPLACE_ENABLED) hali o'chiq.",
            default => 'Yoqildi: yangi onlayn buyurtmalar chekini RIZQIM chiqaradi.',
        });
    }

    /**
     * OFD marketplace: confirm the komitent by hand
     *
     * `registered`, `reason`, `detail` (optional, shown on the screens). For the time the tax committee's helper API
     * has no credentials: true stores `manual` (the store counts as registered), false stores `missing` (its new
     * orders go back to the provider's receipt). The next successful check replaces it with the committee's answer.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PosOfd::STORE . '}')]
    #[ApiDocResponse(404, 'No such store (not_found)', type: self::ERROR)]
    public function komitent(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'registered' => 'required|boolean',
            'detail' => 'nullable|string|max:300',
            'reason' => AdminRules::reason(),
        ], UzValidation::messages());
        $store = Store::find($id);
        if ($store === null) {
            return $this->storeNotFound();
        }

        $before = OfdReadiness::state($store);
        $this->readiness->confirmKomitent($store, (bool) $data['registered'], $data['detail'] ?? null);
        $after = OfdReadiness::state($store);
        AdminAudit::for($request)->subject($store)->store((int) $store->id)
            ->changes(['komitent_status' => $before['komitent_status']], ['komitent_status' => $after['komitent_status']]);

        return $this->success($this->ofd->store($store), $data['registered'] ? "Komitent qo'lda tasdiqlandi." : "Komitent yo'q deb belgilandi.");
    }

    /**
     * OFD marketplace: the send journal
     *
     * One row per receipt and OFD number (VFM + ReceiptSeq), newest first, pages. Filters: `store_id`, `status`
     * (allocated: has a number, not accepted yet; accepted; rejected: the OFD refused it for good; replaced),
     * `uncertain` (1: a send got no answer, the OFD may hold the number), `q` (a VFM number, a receipt number or the
     * receipt's uuid). `kind` 0 sale / refund, 1 advance, 2 credit. `receipt_status` is the fiscal receipt's (pending,
     * failed, issued), `error` its reason, `ofd_code` / `ofd_message` the OFD's last answer. `last_sent_at` is the
     * last send or the answer to it. `fiscal_sign` and `qr_url` once accepted (`non_fiscal`: an emulator or test
     * receipt, never shown to a customer). `retryable`: "Qayta yuborish" may be asked; `rebuildable`: "Qayta tuzib
     * yuborish" may be asked (`rebuild_refusal` says why not); `superseded`: a later receipt was built instead. The
     * signed document and the buyer's phone are never part of the answer.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . PosOfd::RECEIPT . '>, ' . PosPage::SHAPE . '}}')]
    public function receipts(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'store_id' => 'nullable|integer|min:1|max:999999999999999999',
            'status' => ['nullable', Rule::in([OfdMarketplaceReceipt::ALLOCATED, OfdMarketplaceReceipt::ACCEPTED, OfdMarketplaceReceipt::REJECTED, OfdMarketplaceReceipt::REPLACED])],
            'uncertain' => 'nullable|boolean',
            'q' => 'nullable|string|min:1|max:64',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ], UzValidation::messages());

        $page = $this->ofd->receiptsQuery($filters)->orderByDesc('id')->paginate(PosPage::perPage($filters['per_page'] ?? null));

        return $this->success(PosPage::of($page, $this->ofd->receiptRows($page->items())));
    }

    /**
     * OFD marketplace: retry a receipt
     *
     * `reason`. The receipt (its uuid) is sent to the OFD at once with the number it already has; a failed one
     * becomes pending first. A row that is `uncertain` is sent byte for byte as before (only the same document can
     * bring back the answer of a number the OFD may already hold). The answer is the receipt's journal rows
     * afterwards. 422 `already_issued` for a registered receipt, 422 `superseded` when a later receipt was built
     * instead of this one, 404 for a receipt of another driver.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{receipt_uuid: string, status: \'pending\'|\'failed\'|\'issued\', error: string|null, rows: list<' . PosOfd::RECEIPT . '>}}')]
    #[ApiDocResponse(404, 'No such OFD receipt (not_found)', type: self::ERROR)]
    #[ApiDocResponse(422, 'Issued already (already_issued) or built again (superseded)', type: self::ERROR)]
    public function retry(Request $request, string $uuid, FiscalService $service): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());
        $receipt = FiscalReceipt::where('uuid', strtolower($uuid))->where('driver', OfdMarketplace::DRIVER)->first();
        if ($receipt === null) {
            return $this->refuse('OFD cheki topilmadi.', 'not_found', 404);
        }
        if ($receipt->status === FiscalReceiptStatus::ISSUED) {
            return $this->refuse("Chek allaqachon ro'yxatdan o'tgan.", 'already_issued', 422);
        }
        if (OfdSaleRebuild::supersededBy($receipt) !== null) {
            return $this->refuse("Bu chek o'rniga qayta tuzilgan chek bor: eski chek qayta yuborilmaydi.", 'superseded', 422);
        }

        $uncertain = OfdMarketplaceReceipt::where('store_id', $receipt->store_id)->where('fiscal_receipt_uuid', $receipt->uuid)
            ->where('status', OfdMarketplaceReceipt::ALLOCATED)->where('uncertain', true)->exists();
        $before = ['status' => $receipt->status->value, 'attempts' => (int) $receipt->attempts];
        $receipt = $service->retryNow($receipt);
        $after = ['status' => $receipt->status->value, 'attempts' => (int) $receipt->attempts];

        AdminAudit::for($request)->subject($receipt)->store((int) $receipt->store_id)->changes($before, $after)
            ->meta(array_filter(['driver' => $receipt->driver, 'uncertain' => $uncertain ?: null, 'error' => $receipt->error !== null ? mb_substr((string) $receipt->error, 0, 200) : null]));

        return $this->success([
            'receipt_uuid' => $receipt->uuid,
            'status' => $receipt->status->value,
            'error' => $receipt->status === FiscalReceiptStatus::ISSUED ? null : ($receipt->error !== null ? mb_substr((string) $receipt->error, 0, 500) : null),
            'rows' => $this->ofd->rowsOfReceipt($receipt),
        ], $receipt->status === FiscalReceiptStatus::ISSUED
            ? "Chek ro'yxatdan o'tdi."
            : ($uncertain ? "Avvalgi hujjat o'zgarishsiz qayta yuborildi. " : '') . "Chek hali ro'yxatdan o'tmadi: " . ($receipt->error ?? 'OFD javob bermadi.'));
    }

    /**
     * OFD marketplace: sales whose receipt is stuck
     *
     * Paid payments of OFD-route orders whose sale receipt could not be written (`blocked`: the store's data is
     * incomplete — `problems`) or was refused (`failed`), newest first, pages. `status`: open (both, the default),
     * blocked, failed; `store_id`; `days` back (1-180, default 30). `rebuildable`: "Qayta tuzib yuborish" may be
     * asked, `rebuild_refusal` says why not. No customer data.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . PosOfd::SALE . '>, ' . PosPage::SHAPE . '}}')]
    public function sales(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'blocked', 'failed'])],
            'store_id' => 'nullable|integer|min:1|max:999999999999999999',
            'days' => 'nullable|integer|min:1|max:180',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ], UzValidation::messages());

        $page = $this->ofd->salesQuery($filters)->orderByDesc('paid_at')->orderByDesc('id')->paginate(PosPage::perPage($filters['per_page'] ?? null));

        return $this->success(PosPage::of($page, $this->ofd->saleRows($page->items())));
    }

    /**
     * OFD marketplace: build a sale receipt again
     *
     * `reason`. "Qayta tuzib yuborish": after the store fixed its data (an MXIK code, a package code, the TIN) the
     * sale receipt of the payment is built again from the order and sent. Allowed ONLY when the OFD cannot hold a
     * number of an earlier receipt: nothing was written yet, or every earlier receipt failed and each of its journal
     * rows was refused for good and is not `uncertain`. Refused with 422 otherwise: `already_issued` (a receipt or a
     * journal row was accepted), `may_be_registered` (an uncertain row: check at the OFD first), `number_open` (a
     * number not refused for good: use the retry), `in_progress` (a receipt is pending), `not_paid`, `not_ofd_order`,
     * `still_blocked` (`data.problems` lists what is still missing), `not_written`. On success the answer is the new
     * receipt (`rebuilt`: the number of this rebuild, 0 when it is the payment's first receipt) with its journal rows.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{receipt_uuid: string, status: \'pending\'|\'failed\'|\'issued\', error: string|null, rebuilt: int, rows: list<' . PosOfd::RECEIPT . '>}}')]
    #[ApiDocResponse(404, 'No such payment (not_found)', type: self::ERROR)]
    #[ApiDocResponse(422, 'The rebuild is refused (see the description)', type: 'array{success: false, message: string, code: string, data: array{reason: string, problems?: list<array{code: string, text: string}>}}')]
    public function rebuild(Request $request, int $paymentId, OfdSaleRebuild $rebuild): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());
        $payment = Payment::with('order')->find($paymentId);
        if ($payment === null || $payment->order_id === null) {
            return $this->refuse("To'lov topilmadi.", 'not_found', 404);
        }

        $result = $rebuild->rebuild($payment);
        if ($result['refused'] !== null) {
            return $this->refuse($result['refused'][1], $result['refused'][0], 422, $result['problems'] !== [] ? ['problems' => PosOfd::problems($result['problems'])] : []);
        }

        /** @var FiscalReceipt $receipt */
        $receipt = $result['receipt'];
        $receipt = $receipt->fresh() ?? $receipt;
        $rebuilt = OfdSaleRebuild::attemptOf((string) $receipt->idempotency_key);
        AdminAudit::for($request)->subject($receipt)->store((int) $receipt->store_id)
            ->changes([], ['status' => $receipt->status->value])
            ->meta(['payment_id' => (int) $payment->id, 'order_id' => (int) $payment->order_id, 'rebuilt' => $rebuilt]);

        return $this->success([
            'receipt_uuid' => $receipt->uuid,
            'status' => $receipt->status->value,
            'error' => $receipt->status === FiscalReceiptStatus::ISSUED ? null : ($receipt->error !== null ? mb_substr((string) $receipt->error, 0, 500) : null),
            'rebuilt' => $rebuilt,
            'rows' => $this->ofd->rowsOfReceipt($receipt),
        ], $receipt->status === FiscalReceiptStatus::ISSUED
            ? "Chek qayta tuzildi va ro'yxatdan o'tdi."
            : 'Chek qayta tuzildi, lekin hali ro\'yxatdan o\'tmadi: ' . ($receipt->error ?? 'OFD javobi kutilmoqda.'));
    }

    /**
     * OFD marketplace: daily reports
     *
     * The daily report (DReportInfo) of each VFM and Tashkent day as sent to the OFD, newest first, pages. `status`
     * pending | accepted | failed (optional filter). `receipts` is the number of accepted receipts of the day,
     * `sales` / `refunds` / `vat` their totals in so'm, `ofd_code` / `ofd_message` the OFD's last answer. Totals over
     * every store.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . PosOfd::DAILY_REPORT . '>, ' . PosPage::SHAPE . '}}')]
    public function dailyReports(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([OfdDailyReport::PENDING, OfdDailyReport::ACCEPTED, OfdDailyReport::FAILED])],
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ], UzValidation::messages());

        $page = OfdDailyReport::query()
            ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('report_date')->orderByDesc('id')
            ->paginate(PosPage::perPage($filters['per_page'] ?? null));

        return $this->success(PosPage::of($page, collect($page->items())->map(fn (OfdDailyReport $report) => $this->ofd->dailyReportRow($report))->all()));
    }

    private function storeNotFound(): JsonResponse
    {
        return $this->refuse('Ovqatxona topilmadi.', 'not_found', 404);
    }
}
