<?php

namespace App\Http\Controllers\Api\V1\PosBilling;

use App\Domain\Courier\Http\NotImplemented;
use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\BillPresenter;
use App\Domain\Pos\Billing\PosActionException;
use App\Enums\Permission;
use App\Http\Requests\Fiscal\ManualMarkRules;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Chek boshqa kassada chiqarilgan", at the till (config('fiscal.refused_ways_out')).
 */
#[Group('POS: billing')]
class PosBillFiscalManualController extends PosBillingController
{
    /**
     * Mark a bill's receipt as made on another device
     *
     * For a bill whose money is taken and whose receipt is not issued (also one our own check refused, that has no
     * receipt yet). pos.refund, or a manager's `approval_token` for pos.refund (`action`
     * `pos.fiscal_manual_mark`; 403 `approval_required`); while only the owner may mark: 403 `owner_only`. The provider
     * is asked first. The receipt becomes issued, the bill paid, the order closes. With `photo`: multipart. 409
     * `already_issued` (the provider holds ours: it is recorded and the bill paid), `may_be_registered` (send again with
     * `confirm_may_be_registered` and a new key), `receipt_already_used`, `receipt_withdrawn`, `receipt_busy`; 422
     * `amount_mismatch`, `issued_at_invalid`. Not built yet: 501 `not_implemented`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{bill: ' . BillPresenter::BILL . ', order: ' . BillPresenter::ORDER . '}}')]
    public function store(Request $request, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        [, $order] = $this->bill($user, $uuid);
        $data = $request->validate(ManualMarkRules::rules() + ['approval_token' => ['nullable', 'string', 'max:100']], ManualMarkRules::messages(), ManualMarkRules::attributes());

        // Who decides: the caller, or the manager whose PIN gave the token (ManagerApprovalService::authorize with
        // ApprovalAction::FISCAL_MANUAL_MARK, once there is something to do: the token works once)
        if ($this->permissions->allows($user, Permission::POS_REFUND, $order)) {
            if (!RefusedWaysOut::mayMark($user)) {
                throw PosActionException::forbidden(RefusedWaysOut::OWNER_ONLY, "Chekni qo'lda faqat do'kon egasi belgilay oladi.");
            }
        } elseif (!isset($data['approval_token'])) {
            throw PosActionException::forbidden('approval_required', "Bu amal uchun menejer tasdig'i kerak.", ['permission' => Permission::POS_REFUND->value]);
        }

        return NotImplemented::response();
    }
}
