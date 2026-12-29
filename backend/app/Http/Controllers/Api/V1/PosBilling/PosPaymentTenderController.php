<?php

namespace App\Http\Controllers\Api\V1\PosBilling;

use App\Domain\Pos\Billing\BillPresenter;
use App\Domain\Pos\Billing\PaymentTenderService;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\Payment;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Review L (LH 3): a payment moved to the type it was really made with (POS_SPEC 2.10).
 */
#[Group('POS: billing', "Kassa: schyot, bo'lish, to'lov, qaytarish, smena, X/Z va menejer tasdig'i (P3-18).")]
#[HeaderParameter('Idempotency-Key', description: "Required on every change: a new UUID per action, the same one when retrying it (428 without).", type: 'string')]
class PosPaymentTenderController extends PosBillingController
{
    /**
     * Change a payment's type
     *
     * A payment of a paid bill entered as the wrong type is moved to the one it was made with, while the shift that took
     * it is open on this terminal (or `shift_uuid`). `from` is the type the till shows (409 `tender_already_changed` with
     * the present `tender` when somebody changed it meanwhile); `to` is cash, card (with `card_type` and `transaction_id`,
     * optional `card_last4`) or qr (a QR or a transfer confirmed by hand, optional `reference`). Only the type changes: not
     * the order, the bill, the sum or the stock. The X, the Z, the drawer, the card totals and the payment's tip follow.
     *
     * Refused: 409 `tender_change_shift_closed`, 409 `tender_change_other_till` (another till's open shift), 422
     * `tender_change_unsupported` (a deposit, nasiya, keshbek, a certificate), 422 `tender_change_provider` (confirmed by a
     * payment provider), 422 `tender_same`, 409 `bill_not_fiscalized` (the bill is not paid yet), 409 `payment_refunded`,
     * 409 `payment_partly_refunded` (a part went back by its own way), 409 `tips_paid_out` / `tips_period_closed`.
     * `reason` is required; needs pos.refund, or a manager's `approval_token` for it (403 `approval_required`). The
     * registered sale receipt is not corrected: the payment's `registered_tender` says what it holds, and the owner's
     * list of receipts marks it for the accountant.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{bill: ' . BillPresenter::BILL . '}}')]
    public function store(Request $request, string $uuid, PaymentTenderService $tenders, BillPresenter $presenter): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $data = $request->validate([
            'from' => 'required|string|max:32',
            'to' => ['required', 'string', Rule::in(['cash', 'card', 'qr'])],
            'card_type' => 'nullable|string|max:32',
            'transaction_id' => 'nullable|string|max:100',
            'card_last4' => 'nullable|string|max:4',
            'reference' => 'nullable|string|max:100',
            'reason' => 'required|string|min:3|max:500',
            'approval_token' => 'nullable|string|max:100',
            'shift_uuid' => 'nullable|uuid',
        ]);

        $payment = Payment::where('uuid', $uuid)->first();
        $order = $payment?->order_id !== null ? Order::find($payment->order_id) : null;
        if ($payment === null || $order === null || !$this->scope->allows($user, Permission::ORDERS_VIEW, $order)) {
            throw new HttpResponseException($this->error("To'lov topilmadi yoki sizning filialingizga tegishli emas.", [], 404));
        }

        $bill = $tenders->change(
            $user,
            $payment,
            (string) $data['from'],
            (string) $data['to'],
            array_intersect_key($data, ['card_type' => 1, 'transaction_id' => 1, 'card_last4' => 1, 'reference' => 1]),
            trim((string) $data['reason']),
            $data['approval_token'] ?? null,
            $data['shift_uuid'] ?? null,
            $this->terminal($user),
            $this->applied($request),
        );

        return $this->success(['bill' => $presenter->bill($bill, $order)], "To'lov turi o'zgartirildi.");
    }
}
