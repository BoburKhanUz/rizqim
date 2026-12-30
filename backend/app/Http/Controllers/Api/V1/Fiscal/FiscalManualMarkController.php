<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\ManualFiscalMark;
use App\Domain\Pos\Billing\ManualMarkedBy;
use App\Enums\Permission;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use App\Http\Requests\Fiscal\ManualMarkRules;
use App\Models\User;
use App\Services\Idempotency\IdempotencyService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Chek boshqa kassada chiqarilgan", from the panel (config('fiscal.refused_ways_out')).
 */
#[Group('Owner: fiscal')]
class FiscalManualMarkController extends ManagementController
{
    use FindsFiscalReceipt;

    /**
     * Mark a receipt as made on another device
     *
     * pos.refund: the owner, and a manager for their own branch (while the owner lets managers: else 403 `owner_only`);
     * never from a terminal PIN session. The provider is asked first. The receipt becomes issued (driver `external`,
     * provider `manual`) and is never sent; its bill is paid and the order closes. With `photo`: multipart. 409
     * `already_issued` (the provider holds ours: it is recorded), `may_be_registered` (send again with
     * `confirm_may_be_registered`), `receipt_already_used` (this terminal and number are another sale's),
     * `receipt_withdrawn`, `receipt_busy`, `bill_void`; 422 `amount_mismatch`, `issued_at_invalid`,
     * `original_receipt_invalid` (a refund's receipt before its sale's).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FiscalReceiptController::RECEIPT . '}')]
    public function store(Request $request, string $uuid, ManualFiscalMark $marks, IdempotencyService $idempotency): JsonResponse
    {
        $receipt = $this->receipt($request, $uuid, Permission::POS_REFUND);
        $user = $request->user();
        if (!$user instanceof User || !RefusedWaysOut::mayMark($user)) {
            return $this->error("Chekni qo'lda faqat restoran egasi belgilay oladi.", ['reason' => RefusedWaysOut::OWNER_ONLY], 403);
        }
        $data = $request->validate(ManualMarkRules::rules(), ManualMarkRules::messages(), ManualMarkRules::attributes());

        $receipt = $marks->receipt($receipt, $data, new ManualMarkedBy($user), fn () => $idempotency->markApplied($request));

        return $this->success(FiscalReceiptController::present($receipt->fresh('originalReceipt:id,uuid') ?? $receipt), "Chek qo'lda belgilandi.");
    }

    /**
     * The photo of a receipt made on another device
     *
     * As it was uploaded with the mark (private storage), for who may mark: pos.refund, a manager for their own branch.
     * 404 when the receipt has none (`manual_mark.has_photo` on its card).
     */
    #[ApiDocResponse(200, 'The image (JPEG, PNG or WEBP)', mediaType: 'image/*', type: 'string', format: 'binary')]
    #[ApiDocResponse(404, 'No such receipt, or it has no photo', type: 'array{success: false, message: string, data: list<mixed>}')]
    public function photo(Request $request, string $uuid): Response|JsonResponse
    {
        $path = app(ManualFiscalMark::class)->photoOf($this->receipt($request, $uuid, Permission::POS_REFUND));
        if ($path === null) {
            return $this->error('Chek rasmi topilmadi.', [], 404);
        }

        return app(ManualFiscalMark::class)->photo($path);
    }
}
