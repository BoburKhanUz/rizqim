<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Domain\Courier\Http\NotImplemented;
use App\Domain\Fiscal\RefusedWaysOut;
use App\Enums\Permission;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use App\Http\Requests\Fiscal\ManualMarkRules;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
     * `receipt_withdrawn`, `receipt_busy`; 422 `amount_mismatch`, `issued_at_invalid`. Not built yet: 501
     * `not_implemented`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FiscalReceiptController::RECEIPT . '}')]
    public function store(Request $request, string $uuid): JsonResponse
    {
        $this->receipt($request, $uuid, Permission::POS_REFUND);
        $user = $request->user();
        if (!$user instanceof User || !RefusedWaysOut::mayMark($user)) {
            return $this->error("Chekni qo'lda faqat do'kon egasi belgilay oladi.", ['reason' => RefusedWaysOut::OWNER_ONLY], 403);
        }
        $request->validate(ManualMarkRules::rules(), ManualMarkRules::messages(), ManualMarkRules::attributes());

        return NotImplemented::response();
    }
}
