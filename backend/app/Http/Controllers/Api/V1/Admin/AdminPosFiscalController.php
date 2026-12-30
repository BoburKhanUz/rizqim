<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\ReceiptRebuild;
use App\Http\Requests\Admin\AdminRules;
use App\Models\FiscalReceipt;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Pos\PosFiscal;
use App\Services\Admin\Pos\PosPage;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * P4-24 Fiskal cheklar: the failed and pending fiscal receipts of every store (admin.devices.view). Retrying one:
 * admin.stores.manage, a step-up and a `reason`; it goes through FiscalService::retryNow (ReceiptRebuild with
 * fiscal.refused_ways_out on), the same code as the owner's "Qayta yuborish".
 */
#[Group('Admin')]
class AdminPosFiscalController extends AdminController
{
    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    public function __construct(
        private readonly PosFiscal $fiscal,
        private readonly FiscalService $service,
    ) {}

    /**
     * Fiscal receipts (all stores)
     *
     * Newest first, pages (`page`, `per_page` 1-100, default 30). Filters: `status` (open: failed or pending, the
     * default; failed; pending; issued; withdrawn, with fiscal.refused_ways_out; all), `driver` (the fiscal provider asked: sandbox, null, ..., external — a
     * receipt Payme/Click registered), `store_id`, `from` / `to` (dates in Asia/Tashkent), `q` (uuid start or receipt
     * number). `summary`: open failed and pending receipts in all and per provider (`by_driver`, with the latest error).
     * `error` is the provider's reason, cut to 300 characters.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . PosFiscal::ROW . '>, ' . PosPage::SHAPE . ', summary: array{failed: int, pending: int, by_driver: list<array{driver: string, failed: int, pending: int, last_error: string|null}>}}}')]
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['open', ...RefusedWaysOut::receiptStatuses(), 'all'])],
            'driver' => 'nullable|string|max:32',
            'store_id' => 'nullable|integer|min:1|max:999999999999999999',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'q' => 'nullable|string|min:2|max:64',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ], UzValidation::messages());

        $page = $this->fiscal->withRelations($this->fiscal->query($filters))->orderByDesc('id')->paginate(PosPage::perPage($filters['per_page'] ?? null));

        return $this->success(PosPage::of($page, collect($page->items())->map(fn (FiscalReceipt $receipt) => $this->fiscal->row($receipt))->all(), [
            'summary' => $this->fiscal->summary(),
        ]));
    }

    /**
     * A fiscal receipt
     *
     * The row, the whole error, the lines and payments as they were sent and the fiscal sign once registered. The
     * provider's raw answer is not shown.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array<string, mixed>}')]
    #[ApiDocResponse(404, 'No such receipt (not_found)', type: self::ERROR)]
    public function show(string $uuid): JsonResponse
    {
        $receipt = FiscalReceipt::where('uuid', strtolower($uuid))->first();

        return $receipt === null ? $this->notFound() : $this->success($this->fiscal->detail($receipt));
    }

    /**
     * Retry a receipt now
     *
     * `reason`. A pending or failed receipt is sent to the provider at once (a failed one becomes pending first). The
     * answer is the receipt afterwards; it stays failed or pending when the provider still refuses (the message says
     * why). An issued receipt, or one recorded from Payme/Click: 422 `already_issued`. With fiscal.refused_ways_out on:
     * the same rebuild as the owner's retry; 409, nothing sent: `tax_regime_changed` (`stored`, `current`; again with
     * `accept_regime_change: true`), `sale_changed`.
     */
    #[BodyParameter('accept_regime_change', description: 'The tax regime changed since the sale and the lines may go in the new one (fiscal.refused_ways_out).', required: false, type: 'bool|null')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array<string, mixed>}')]
    #[ApiDocResponse(422, 'Issued already (already_issued), or its sale was given back whole (receipt_withdrawn)', type: self::ERROR)]
    #[ApiDocResponse(409, 'tax_regime_changed, sale_changed (fiscal.refused_ways_out)', type: 'array{success: false, message: string, code: string, data: array{reason: string, stored?: string, current?: string}}')]
    public function retry(Request $request, string $uuid): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());
        // Known to the flag only: off, it is ignored as any unknown field
        $data = RefusedWaysOut::on() ? $request->validate(['accept_regime_change' => 'nullable|boolean'], UzValidation::messages()) : [];
        $receipt = FiscalReceipt::where('uuid', strtolower($uuid))->first();
        if ($receipt === null) {
            return $this->notFound();
        }
        if ($receipt->status === FiscalReceiptStatus::WITHDRAWN) {
            return $this->refuse(FiscalException::withdrawn()->getMessage(), FiscalException::RECEIPT_WITHDRAWN, 422);
        }
        if (!$this->fiscal->retryable($receipt)) {
            return $this->refuse("Chek allaqachon ro'yxatdan o'tgan.", 'already_issued', 422);
        }

        $before = ['status' => $receipt->status->value, 'attempts' => (int) $receipt->attempts];
        $sent = null;
        if (RefusedWaysOut::on()) {
            $user = $request->user();
            try {
                $sent = app(ReceiptRebuild::class)->send($receipt, $user instanceof User ? $user : null, (bool) ($data['accept_regime_change'] ?? false));
            } catch (FiscalException $e) {
                return $this->refuse($e->getMessage(), $e->reason, $e->status, $e->context);
            }
            $receipt = $sent->receipt;
        } else {
            $receipt = $this->service->retryNow($receipt);
        }
        $after = ['status' => $receipt->status->value, 'attempts' => (int) $receipt->attempts];

        AdminAudit::for($request)->subject($receipt)->store((int) $receipt->store_id)->changes($before, $after)
            ->meta(array_filter(['driver' => $receipt->driver, 'error' => $receipt->error !== null ? mb_substr((string) $receipt->error, 0, 200) : null]));

        return $this->success($this->fiscal->detail($receipt->fresh() ?? $receipt), $sent?->message() ?? ($receipt->status->value === 'issued'
            ? "Chek ro'yxatdan o'tdi."
            : "Chek hali ro'yxatdan o'tmadi: " . ($receipt->error ?? 'provayder javob bermadi.')));
    }

    private function notFound(): JsonResponse
    {
        return $this->refuse('Chek topilmadi.', 'not_found', 404);
    }
}
