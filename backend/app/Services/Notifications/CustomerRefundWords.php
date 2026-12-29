<?php

namespace App\Services\Notifications;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderRefundRequest;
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

    public const IS_BACK = "To'lovingiz qaytarildi.";

    public const TO_BALANCE = "Mablag' keshbek balansingizga qaytarildi.";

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
            !self::isBack($order) => self::WILL_BE,
            $order->payment_method === 'keshbek' => self::TO_BALANCE,
            default => self::IS_BACK,
        };
    }

    /** Whether the money of a closed order is with the customer again. */
    public static function isBack(Order $order): bool
    {
        return ($order->payment_method !== 'cash' && $order->payment_status === PaymentStatus::REFUNDED) || (self::ofStore($order)['returned'] ?? false);
    }

    /** Owner decision 4: money paid into the restaurant's own account goes back from there, its till's cash in cash; not seen back yet. */
    public static function storeGivesBack(Order $order): bool
    {
        return self::storeRefundBy($order) !== null;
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
     * Sets `refund_approved` (the sum of the approved parts) on each of a customer's own orders as a serialized
     * relation, nothing written back: CustomerOrderResource's `refund_amount`.
     *
     * @param  Collection<int, Order>  $orders
     */
    public static function attach(Collection $orders): void
    {
        foreach ($orders->values()->chunk(1000) as $chunk) {
            // Only money that was paid is asked back (cash too): an order nobody paid costs no query
            $ids = $chunk->filter(fn (Order $order) => in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true))
                ->map(fn (Order $order) => (int) $order->id)->values()->all();
            $parts = $ids === [] ? collect() : OrderRefundRequest::query()->whereIn('order_id', $ids)->where('status', OrderRefundRequest::APPROVED)
                ->get(['id', 'order_id', 'amount', 'status', 'execution'])->filter(fn (OrderRefundRequest $refund) => self::isTold($refund))->groupBy('order_id');
            foreach ($chunk as $order) {
                $own = $parts->get($order->id);
                $order->setRelation('refund_approved', $own === null ? null
                    : collect(['amount' => Money::sum(...$own->map(fn (OrderRefundRequest $refund) => Money::of($refund->amount))->values()->all())->toString()]));
            }
        }
    }

    /** @return array{refund_by: string, returned: bool}|null */
    private static function ofStore(Order $order): ?array
    {
        return StoreOwnRefund::isStoreOwned($order) || $order->payment_method === 'cash'
            ? StoreOwnRefund::forCustomer($order, $order->payments()->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload', 'shift_id']))
            : null;
    }
}
