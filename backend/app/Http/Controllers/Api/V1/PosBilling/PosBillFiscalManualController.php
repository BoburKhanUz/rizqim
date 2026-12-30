<?php

namespace App\Http\Controllers\Api\V1\PosBilling;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\ApprovalAction;
use App\Domain\Pos\Billing\BillPresenter;
use App\Domain\Pos\Billing\ManagerApprovalService;
use App\Domain\Pos\Billing\ManualFiscalMark;
use App\Domain\Pos\Billing\ManualMarkedBy;
use App\Domain\Pos\Billing\PosActionException;
use App\Enums\Permission;
use App\Http\Requests\Fiscal\ManualMarkRules;
use App\Models\Order;
use App\Models\User;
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
     * receipt yet). pos.refund, or a manager's `approval_token` (403 `approval_required`): POST /pos/approvals with
     * `permission` pos.refund, `action` `pos.fiscal_manual_mark` and this bill's `bill_uuid`; the token is good for this
     * bill's mark alone (any other: 403 `approval_invalid`) and stays unused when the mark is refused. While only the
     * owner may mark: 403 `owner_only`. The provider is asked first. The receipt becomes issued, the bill paid, the order
     * closes. With `photo`: multipart. 409 `already_issued` (the provider holds ours: it is recorded and the bill paid),
     * `may_be_registered` (send again with `confirm_may_be_registered` and a new key), `receipt_already_used`,
     * `receipt_withdrawn`, `receipt_busy`, `bill_not_covered`, `bill_void`; 422 `amount_mismatch`, `issued_at_invalid`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{bill: ' . BillPresenter::BILL . ', order: ' . BillPresenter::ORDER . '}}')]
    public function store(Request $request, string $uuid, ManualFiscalMark $marks, BillPresenter $presenter): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        [$bill, $order] = $this->bill($user, $uuid);
        $data = $request->validate(ManualMarkRules::rules() + ['approval_token' => ['nullable', 'string', 'max:100']], ManualMarkRules::messages(), ManualMarkRules::attributes());

        $marks->bill($bill, $data, $this->decidedBy($user, $order, (string) $bill->uuid, $data['approval_token'] ?? null), $this->applied($request));
        $bill = $bill->refresh();

        return $this->success([
            'bill' => $presenter->bill($bill),
            'order' => $presenter->order($order->refresh()),
        ], "Chek qo'lda belgilandi.");
    }

    /**
     * The caller, or the person whose PIN gave the token for this bill (used up only by a mark that is written: the
     * provider is asked in between, and may hold the receipt).
     *
     * @throws PosActionException 403
     */
    private function decidedBy(User $user, Order $order, string $bill, ?string $token): ManualMarkedBy
    {
        $device = $this->terminal($user);
        $allowed = $this->permissions->allows($user, Permission::POS_REFUND, $order);
        if ($allowed && RefusedWaysOut::mayMark($user)) {
            return new ManualMarkedBy($user, $device);
        }
        if ($token === null || $token === '') {
            throw $allowed ? self::ownerOnly() : PosActionException::forbidden('approval_required', "Bu amal uchun menejer tasdig'i kerak.", [
                'permission' => Permission::POS_REFUND->value,
                'action' => ApprovalAction::FISCAL_MANUAL_MARK->value,
            ]);
        }

        $approvals = app(ManagerApprovalService::class);
        $askedAt = now()->toImmutable();
        $approver = $approvals->approver($token, Permission::POS_REFUND->value, $device?->id, ApprovalAction::FISCAL_MANUAL_MARK, $bill);
        if (!RefusedWaysOut::mayMark($approver)) {
            throw self::ownerOnly();
        }

        return new ManualMarkedBy($user, $device, (int) $approver->id,
            fn () => $approvals->consume($token, Permission::POS_REFUND->value, $device?->id, ApprovalAction::FISCAL_MANUAL_MARK, $bill, $askedAt));
    }

    private static function ownerOnly(): PosActionException
    {
        return PosActionException::forbidden(RefusedWaysOut::OWNER_ONLY, "Chekni qo'lda faqat restoran egasi belgilay oladi.");
    }
}
