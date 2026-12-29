<?php

namespace App\Services\Admin\Orders;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Notifications\RefundNotices;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Review finding 5: "Ovqatxona pulni qaytardi" — one platform member (admin.orders.refund_approve) records that the
 * store gave the customer back money RIZQIM never held (StoreOwnRefund): from its own provider account, for providers
 * that send no refund confirmation (Click, Uzum, Paynet; Paylov once its cancel failed for good), or, L wave, in cash
 * (which the store's till or its own mark records too: StoreCashRefunds). It marks each such payment done by hand
 * (StoreOwnRefund::markReturned, the sum once; the payment's own status stays what the provider reported), which turns the customer's "the restaurant refunds it" into "refunded" and clears the instruction on the
 * admin card and the partner order detail. It never touches the ledger or the commission: those were decided by the
 * two-person flow that approved the refund. Money RIZQIM collected (`refund_by` null) is marked the same way: RIZQIM gave it back from its
 * provider cabinet, which sends no confirmation either. Idempotent; refused for a POS order and for an order whose
 * refund was not decided. Money of the store's own account has no store-side action: only the member who checked it says it.
 * The customer hears that the money was given back, and what to do when it was not (RefundNotices).
 */
final class StoreOwnRefundReturned
{
    public function __construct(private readonly RefundNotices $notices) {}

    /**
     * @return array{payment_ids: list<int>, refund_by: string|null, amount: string, replayed: bool} `amount`: what this mark recorded
     *
     * @throws AdminOrderException
     */
    public function mark(Order $order, User $member): array
    {
        $result = DB::transaction(function () use ($order, $member): array {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $payments = Payment::where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
            $markable = StoreOwnRefund::markable($order, $payments);

            if ($markable['reason'] === 'already') {
                return ['payment_ids' => [], 'refund_by' => StoreOwnRefund::of($order, $payments), 'amount' => '0.00', 'replayed' => true];
            }
            if ($markable['reason'] === 'not_store_own_refund') {
                throw new AdminOrderException(
                    "Bu kassa buyurtmasi: uning puli ovqatxona kassasidagi qaytarish bilan qaytariladi.",
                    'not_store_own_refund',
                    422,
                );
            }
            if ($markable['reason'] !== null) {
                throw new AdminOrderException(
                    "Bu buyurtma uchun tasdiqlangan qaytarish yo'q: avval qaytarish so'rovi tasdiqlanishi kerak.",
                    'no_approved_refund',
                    422,
                );
            }

            $amount = Money::sum(...array_map(fn (Payment $payment) => StoreOwnRefund::markReturned($payment, (int) $member->id, 'platform'), $markable['payments']));

            return [
                'payment_ids' => array_map(fn (Payment $payment) => (int) $payment->id, $markable['payments']),
                'refund_by' => StoreOwnRefund::refundBy($order, $markable['payments'][0]),
                'amount' => $amount->toString(),
                'replayed' => false,
            ];
        });
        if (!$result['replayed']) {
            $this->notices->returned($order, Money::of($result['amount']), $result['refund_by']);
        }

        return $result;
    }
}
