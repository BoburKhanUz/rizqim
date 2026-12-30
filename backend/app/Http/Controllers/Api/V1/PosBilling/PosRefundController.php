<?php

namespace App\Http\Controllers\Api\V1\PosBilling;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Pos\Billing\BillPresenter;
use App\Domain\Pos\Billing\RefundService;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * P3-18: refunds (POS_SPEC 2.10): of the open shift's payments and, since review L, of a closed shift's too.
 */
#[Group('POS: billing', "Kassa: schyot, bo'lish, to'lov, qaytarish, smena, X/Z va menejer tasdig'i (P3-18).")]
#[HeaderParameter('Idempotency-Key', description: "Required on every change: a new UUID per action, the same one when retrying it (428 without).", type: 'string')]
class PosRefundController extends PosBillingController
{
    /**
     * Refund a payment
     *
     * Gives back `amount` of a payment (`payment_uuid`) of a paid bill out of the open shift of this terminal (or
     * `shift_uuid`). The payment may be of an earlier, closed shift: that shift and its Z stay as they are, and the refund
     * stands in this one's X/Z under `refunds.late` with the bill's number and date. 409 `refund_outside_shift` when the
     * payment's own shift is still open on another till (refund it there), 422 `refund_tender_invalid` for one that
     * is not a bill's, 422 `refund_exceeds_payment` beyond what is left of it, 409 `bill_not_fiscalized` before the sale
     * receipt is issued, 409 `shift_closed` when the shift closed meanwhile. 409 `not_enough_cash` (`expected_cash`) when
     * the drawer should hold less: ask the cashier, and send the same body with `cash_short_ok: true` to give it anyway.
     * `method: "cash"` gives a card payment (or a QR confirmed by hand) back in cash; 422 `refund_method_invalid` for any
     * other tender. `reason` is required. Needs pos.refund, or a manager's `approval_token` for it (403 `approval_required`).
     * Cash leaves the drawer; P3-35: a deposit part (`prepayment`) goes back to the booking's deposit (409
     * `reverse_exceeds_applied`), a nasiya part (`account`) comes off the customer's debt (409 `reverse_exceeds_charge`,
     * `more_than_debt` when it was repaid); neither moves cash. A REFUND receipt naming the sale receipt is asked for
     * (`fiscal`; its payment marked `prepayment` / `credit` for those parts); the owner is told in Telegram.
     *
     * A payment on a bill that is NOT paid yet (a part payment) is reversed by the same request: `amount` must be the
     * whole payment (422 `reversal_must_be_full`, `left`), the money goes back by its tender, no REFUND receipt is asked
     * for (`fiscal.status` = `not_required`: there is no sale receipt), the bill left without a payment becomes `void`
     * and the order may be billed again, changed or cancelled.
     *
     * A bill all paid whose sale receipt never came (`fiscal.refused_ways_out` on; else 409 `bill_not_fiscalized`): the
     * money goes back at once. `fiscal.status` = `waiting_sale`: the REFUND receipt follows the sale's by itself. `withdrawn`:
     * all of the money is back and the sale was never registered, so neither receipt is sent; the bill is `void` and the
     * order may be billed again or cancelled, or, when the shift that sold it is closed, the order is closed as refunded.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . BillPresenter::REFUND . '}')]
    public function store(Request $request, RefundService $refunds, BillPresenter $presenter): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $data = $request->validate([
            'payment_uuid' => 'required|uuid',
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'reason' => 'required|string|min:3|max:500',
            'approval_token' => 'nullable|string|max:100',
            'shift_uuid' => 'nullable|uuid',
            // Review L (LH 4): back in cash whatever it was paid with; the drawer holds less and the cashier knows
            'method' => ['nullable', 'string', Rule::in(['cash'])],
            'cash_short_ok' => 'nullable|boolean',
        ]);

        $payment = Payment::where('uuid', $data['payment_uuid'])->first();
        $order = $payment?->order_id !== null ? Order::find($payment->order_id) : null;
        if ($payment === null || $order === null || !$this->scope->allows($user, Permission::ORDERS_VIEW, $order)) {
            throw new HttpResponseException($this->error("To'lov topilmadi yoki sizning filialingizga tegishli emas.", [], 404));
        }

        $refund = $refunds->refund(
            $user,
            $payment,
            Money::of((string) $data['amount']),
            trim((string) $data['reason']),
            $data['approval_token'] ?? null,
            $data['shift_uuid'] ?? null,
            $this->terminal($user),
            $this->applied($request),
            inCash: ($data['method'] ?? null) === 'cash',
            cashShortOk: (bool) ($data['cash_short_ok'] ?? false),
        );

        return $this->success($presenter->refund($refund), match ($refund->getAttribute('fiscal_status')) {
            FiscalReceiptStatus::WITHDRAWN->value => "Pul qaytarildi. Sotuv cheki chiqmagan edi, soliqqa hech narsa yuborilmaydi.",
            FiscalReceiptStatus::WAITING_SALE => "Pul qaytarildi. Qaytarish cheki sotuv chekidan keyin o'zi yuboriladi.",
            default => 'Pul qaytarildi.',
        }, 201);
    }
}
