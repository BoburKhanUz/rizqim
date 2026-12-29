<?php

namespace App\Services\Notifications;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\TillMoney;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Services\Payment\Paylov\PaylovPayments;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * L road 1, finding 7: what a customer is told of their money when a paid order is closed or a part of it is given
 * back; the same words in Telegram and in the push. "Returned" only once the money is back (Payme refunded it, it went
 * to the keshbek balance, the restaurant's refund was seen), and never by when: no term is promised.
 */
final class CustomerRefundWords
{
    public const WILL_BE = "To'lovingiz qaytariladi.";

    /** L review: Paylov gives it back by itself, from the restaurant's own account */
    public const FROM_STORES_PAYLOV = "To'lovingiz ovqatxonaning Paylov hisobidan qaytariladi.";

    public const IS_BACK = "To'lovingiz qaytarildi.";

    public const TO_BALANCE = "Mablag' keshbek balansingizga qaytarildi.";

    /** What the reads below need of a payment */
    private const PAYMENT = ['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload', 'shift_id'];

    /**
     * The line of a cancelled or rejected order; null when nobody paid it (cash is paid at the door or the counter;
     * cash the till has taken goes back from the till).
     */
    public static function closed(Order $order): ?string
    {
        if (!in_array($order->status, [OrderStatus::CANCELED, OrderStatus::REJECTED], true)) {
            return null;
        }
        // Cash: what the till took of it, a part too (the order is `pending` then)
        if ($order->payment_method === 'cash' ? self::ofStore($order) === null : !in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true)) {
            return null;
        }

        return match (true) {
            self::storeGivesBack($order) => StoreOwnRefund::label(self::storeRefundBy($order)) . '.',
            self::fromStoresPaylov($order) => self::FROM_STORES_PAYLOV,
            !self::isBack($order) => self::WILL_BE,
            $order->payment_method === 'keshbek' => self::TO_BALANCE,
            default => self::IS_BACK,
        };
    }

    /** Whether the money of a closed order is with the customer again. */
    public static function isBack(Order $order): bool
    {
        return ($order->payment_method !== 'cash' && $order->payment_status === PaymentStatus::REFUNDED) || (self::ofStore($order)['returned'] ?? false)
            // Given back by hand from RIZQIM's cabinet: no provider confirms it, only the member's mark
            || ($order->payment_status === PaymentStatus::PAID && StoreOwnRefund::allReturned($order->payments()->get(self::PAYMENT)));
    }

    /** Owner decision 4: money paid into the restaurant's own account goes back from there, its till's cash in cash; not seen back yet. */
    public static function storeGivesBack(Order $order): bool
    {
        return self::storeRefundBy($order) !== null;
    }

    /** What the customer does for cash the restaurant gives back: only they are told this, with the restaurant's own phone. */
    public static function askForCash(Order $order): string
    {
        $phone = trim((string) ($order->store->phone ?? ''));

        return 'buyurtma raqamini ayting.' . ($phone !== '' ? " Telefon: {$phone}." : '');
    }

    /** L review: the money is on the restaurant's own Paylov account and Paylov gives it back by itself; not seen back yet. */
    public static function fromStoresPaylov(Order $order): bool
    {
        return $order->payment_method === 'paylov' && StoreOwnRefund::isStoreOwned($order) && !self::storeGivesBack($order) && !self::isBack($order);
    }

    /** StoreOwnRefund's code of how the restaurant gives it back; null: not the restaurant's to give, or done. */
    public static function storeRefundBy(Order $order): ?string
    {
        $refund = self::ofStore($order);

        return $refund !== null && !$refund['returned'] ? $refund['refund_by'] : null;
    }

    /**
     * An approved part (or the whole of an order that was not delivered); the refund of a whole delivered order is told
     * by its own status (`refunded`).
     */
    public static function isTold(OrderRefundRequest $refund): bool
    {
        return $refund->status === OrderRefundRequest::APPROVED && ($refund->execution['mode'] ?? null) !== 'order_refunded';
    }

    /**
     * Sets `refund_approved` (the sum of the approved parts) and `refund_sums` (sums()) on each of a customer's own orders
     * as serialized relations, nothing written back: CustomerOrderResource's `refund_amount`, `refund_due` and
     * `refund_returned`.
     *
     * @param  Collection<int, Order>  $orders
     */
    public static function attach(Collection $orders): void
    {
        foreach ($orders->values()->chunk(1000) as $chunk) {
            // Only money that was paid is asked back (cash too): an order nobody paid costs no query
            $ids = $chunk->filter(fn (Order $order) => in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true)
                // A till may hold a part of it: the order is `pending` then
                || ($order->payment_method === 'cash' && $order->order_type === OrderType::PICKUP && self::isClosed($order)))
                ->map(fn (Order $order) => (int) $order->id)->values()->all();
            $parts = $ids === [] ? collect() : OrderRefundRequest::query()->whereIn('order_id', $ids)->where('status', OrderRefundRequest::APPROVED)
                ->get(['id', 'order_id', 'amount', 'status', 'execution'])->filter(fn (OrderRefundRequest $refund) => self::isTold($refund))->groupBy('order_id');
            // L review, D7: only an order whose money was decided to go back has sums to read
            $decided = $chunk->filter(fn (Order $order) => in_array($order->id, $ids, true) && ($parts->has($order->id) || self::isClosed($order)))->map(fn (Order $order) => (int) $order->id)->values()->all();
            // Not what the till gave back while the order went on (OnlineTillPayment::givenBack leaves that bill void or
            // reopened): it was taken again, or nothing was promised (OnlineTillPayment::refundForCustomer)
            $payments = $decided === [] ? collect() : Payment::query()->whereIn('order_id', $decided)
                ->whereNotExists(fn ($bill) => $bill->selectRaw('1')->from('order_bills')->whereColumn('order_bills.id', 'payments.bill_id')->where('payments.status', PaymentStatus::REFUNDED->value)
                    ->where(fn ($bill) => $bill->where('order_bills.status', BillStatus::VOID->value)->orWhereNotNull('order_bills.reopened_at')))
                ->get(self::PAYMENT)->groupBy('order_id');
            foreach ($chunk as $order) {
                $sums = self::sums($order, $payments->get($order->id, collect()));
                $order->setRelation('refund_sums', $sums === null ? null : collect($sums));
                $own = $parts->get($order->id);
                $order->setRelation('refund_approved', $own === null ? null
                    : collect(['amount' => Money::sum(...$own->map(fn (OrderRefundRequest $refund) => Money::of($refund->amount))->values()->all())->toString()]));
            }
        }
    }

    /**
     * L review, D7: how much of the order's money is still on its way back (by hand, or by Paylov while it tries) and how much
     * the customer has again (the provider's cancel, the keshbek balance, a mark of the store or of RIZQIM). Null when no
     * refund was decided. A payment of an order that goes on, given back without a refund request, is not a refund of it.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     * @return array{due: string, returned: string}|null
     */
    private static function sums(Order $order, iterable $payments): ?array
    {
        $due = $returned = Money::zero();
        foreach ($payments as $payment) {
            $amount = Money::of($payment->amount);
            if ($payment->status === PaymentStatus::REFUNDED) {
                $returned = $returned->plus(self::isClosed($order) || !empty($payment->payload['refund_request_ids']) ? $amount : Money::zero());
            } elseif ($payment->status === PaymentStatus::PAID && $payment->provider === 'keshbek') {
                $returned = $returned->plus(Money::sum(...array_map(fn ($part) => Money::of((string) ($part['amount'] ?? '0')), array_values((array) ($payment->payload['refunded_to_balance_parts'] ?? [])))));
            } elseif ($payment->status === PaymentStatus::PAID && TillMoney::took($payment)) {
                // Review LR, E1: what the till still holds of a closed order, and what it gave back
                $due = $due->plus(TillMoney::dueOf($payment, $order->status));
                $returned = $returned->plus(self::isClosed($order) ? Money::of($payment->amount)->minus(TillMoney::left($payment)) : Money::zero());
            } elseif ($payment->status === PaymentStatus::PAID) {
                $due = $due->plus(PaylovPayments::isBeingRefunded($payment) ? $amount : StoreOwnRefund::leftByHand($payment));
                $returned = $returned->plus(StoreOwnRefund::returnedByHand($payment));
            }
        }

        return $due->isPositive() || $returned->isPositive() ? ['due' => $due->toString(), 'returned' => $returned->toString()] : null;
    }

    private static function isClosed(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true);
    }

    /** @return array{refund_by: string, returned: bool}|null */
    private static function ofStore(Order $order): ?array
    {
        return StoreOwnRefund::isStoreOwned($order) || $order->payment_method === 'cash'
            ? StoreOwnRefund::forCustomer($order, $order->payments()->get(self::PAYMENT))
            : null;
    }
}
