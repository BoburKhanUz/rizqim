<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Pos\Billing\ManualFiscalMark;
use App\Domain\Pos\Billing\ManualMarkedBy;
use App\Domain\Pos\Billing\PosActionException;
use App\Http\Requests\Admin\AdminRules;
use App\Http\Requests\Fiscal\ManualMarkRules;
use App\Models\FiscalReceipt;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Pos\PosFiscal;
use App\Services\Idempotency\IdempotencyService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Chek boshqa kassada chiqarilgan", by the RIZQIM team for any store (config('fiscal.refused_ways_out')):
 * admin.stores.manage, a step-up and a `reason`.
 */
#[Group('Admin')]
class AdminPosFiscalManualController extends AdminController
{
    /**
     * Mark a receipt as made on another device
     *
     * As the store's own POST /owner/fiscal/receipts/{uuid}/manual, with the same fields and refusals (`code` beside
     * `data.reason`). The answer is the receipt's card.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array<string, mixed>}')]
    #[ApiDocResponse(404, 'No such receipt (not_found)', type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function store(Request $request, string $uuid, ManualFiscalMark $marks, PosFiscal $fiscal, IdempotencyService $idempotency): JsonResponse
    {
        $data = $request->validate(['reason' => AdminRules::reason()] + ManualMarkRules::rules(), ManualMarkRules::messages(), ManualMarkRules::attributes());
        $receipt = $this->find($uuid);
        if ($receipt === null) {
            return $this->refuse('Chek topilmadi.', 'not_found', 404);
        }

        $before = ['status' => $receipt->status->value, 'driver' => $receipt->driver];
        try {
            $receipt = $marks->receipt($receipt, $data, new ManualMarkedBy(admin: $this->member($request)), fn () => $idempotency->markApplied($request));
        } catch (FiscalException|PosActionException $e) {
            return $this->refuse($e->getMessage(), $e->reason, $e->status, $e->context);
        }

        AdminAudit::for($request)->subject($receipt)->store((int) $receipt->store_id)
            ->changes($before, ['status' => $receipt->status->value, 'driver' => $receipt->driver])->meta(ManualFiscalMark::auditMeta($receipt));

        return $this->success($fiscal->detail($receipt->fresh() ?? $receipt), "Chek qo'lda belgilandi.");
    }

    /**
     * The photo of a receipt made on another device
     *
     * As it was uploaded with the mark (private storage); admin.stores.manage, as the mark itself. 404 when the receipt
     * has none (`manual_mark.has_photo` on its card).
     */
    #[ApiDocResponse(200, 'The image (JPEG, PNG or WEBP)', mediaType: 'image/*', type: 'string', format: 'binary')]
    #[ApiDocResponse(404, 'No such receipt, or it has no photo (not_found)', type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function photo(string $uuid): Response|JsonResponse
    {
        $receipt = $this->find($uuid);
        $path = $receipt !== null ? app(ManualFiscalMark::class)->photoOf($receipt) : null;
        if ($path === null) {
            return $this->refuse('Chek rasmi topilmadi.', 'not_found', 404);
        }

        return app(ManualFiscalMark::class)->photo($path);
    }

    private function find(string $uuid): ?FiscalReceipt
    {
        return FiscalReceipt::where('uuid', strtolower($uuid))->first();
    }
}
