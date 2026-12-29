<?php

namespace App\Domain\Pos\Billing;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Review LR, E1/E2: the one computation of what of a till's money is left to give back — the payment, less what the till
 * gave back of it (pos_refunds), less what was recorded as given back by hand (StoreOwnRefund; no such mark is made on a
 * till's payment any more, but an earlier one stands). Money a till took goes back by one road only, the refund on its bill
 * (RefundService): RIZQIM's approval and every mark by hand refuse it, with one sentence for the store and for RIZQIM.
 *
 * A write reads it with the order's row locked: every road takes that lock before the payments.
 */
final class TillMoney
{
    /** Who gives it back: the store and RIZQIM's staff read the same sentence. */
    public const GIVEN_BACK_BY = 'Bu buyurtmaning puli kassada olingan: uni ovqatxona kassadan qaytaradi.';

    /** data.reason of the refusals */
    public const REASON = 'till_money';

    /** left() as SQL, for a row of `payments` */
    public const LEFT_SQL = 'greatest(0, payments.amount'
        . ' - coalesce((select sum(tm.amount) from pos_refunds as tm where tm.payment_id = payments.id), 0)'
        . " - (case when payments.payload->>'" . StoreOwnRefund::MANUAL_BY . "' is null then 0 else coalesce((payments.payload->>'" . StoreOwnRefund::MANUAL_AMOUNT . "')::numeric, payments.amount) end))";

    /** Whether a till took it: only a till's payment belongs to a shift. */
    public static function took(Payment $payment): bool
    {
        return $payment->getAttribute('shift_id') !== null;
    }

    /** What of the payment is left to give back. */
    public static function left(Payment $payment): Money
    {
        if ($payment->status !== PaymentStatus::PAID) {
            return Money::zero();
        }

        return Money::max(Money::zero(), Money::of($payment->amount)
            ->minus(Money::of(PosRefund::where('payment_id', $payment->id)->sum('amount')))
            ->minus(StoreOwnRefund::returnedByHand($payment)));
    }

    /** The till's money still on an order. */
    public static function on(Order $order): Money
    {
        return Money::of(Payment::where('order_id', $order->id)->whereNotNull('shift_id')->where('status', PaymentStatus::PAID->value)
            ->selectRaw('coalesce(sum(' . self::LEFT_SQL . '), 0) as held')->value('held') ?? 0);
    }

    /**
     * What of it goes back to the customer now: all of it once the order was cancelled, rejected or refunded; of an order
     * that stands, a share RIZQIM approved before it left the till's money to the till.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     */
    public static function due(Order $order, iterable $payments): Money
    {
        $due = Money::zero();
        foreach ($payments as $payment) {
            $due = $due->plus(self::dueOf($payment, $order->status));
        }

        return $due;
    }

    /** due() of one payment; nothing of one no till took. */
    public static function dueOf(Payment $payment, OrderStatus $status): Money
    {
        if (!self::took($payment)) {
            return Money::zero();
        }
        $left = self::left($payment);

        return in_array($status, OnlineTillPayment::CLOSED, true) ? $left
            : Money::max(Money::zero(), StoreOwnRefund::owedByHand($payment)->minus(Money::of($payment->amount)->minus($left)));
    }

    /**
     * Narrows a query on orders to the online pickups cancelled, rejected or refunded with the till's money still on them.
     * Read from the orders' indexes on (store_id, status) and (status); of those few a payment on a shift is looked up.
     *
     * @template T of Builder<Order>|QueryBuilder
     *
     * @param  T  $orders
     * @return T
     */
    public static function owed(Builder|QueryBuilder $orders): Builder|QueryBuilder
    {
        return $orders->whereIn('orders.status', array_map(fn (OrderStatus $status) => $status->value, OnlineTillPayment::CLOSED))
            ->whereIn('orders.channel', OrderChannel::customerValues())
            ->where('orders.order_type', OrderType::PICKUP->value)
            ->where('orders.payment_method', 'cash')
            ->whereExists(fn ($paid) => $paid->selectRaw('1')->from('payments')->whereColumn('payments.order_id', 'orders.id')
                ->whereNotNull('payments.shift_id')->where('payments.status', PaymentStatus::PAID->value)
                ->whereRaw(self::LEFT_SQL . ' > 0'));
    }

    /**
     * Those orders, the longest waiting first, with `till_held` (OnlineTillPayment::held) and `closed_since`, when the order
     * was cancelled.
     *
     * @param  Builder<Order>  $orders
     * @return Collection<int, Order>
     */
    public static function owedOrders(Builder $orders, int $limit): Collection
    {
        return OnlineTillPayment::withHeld(self::owed($orders)->select('orders.*'))
            ->addSelect(['closed_since' => OrderStatusHistory::query()->selectRaw('max(order_status_histories.created_at)')->whereColumn('order_status_histories.order_id', 'orders.id')
                ->whereIn('order_status_histories.status', array_map(fn (OrderStatus $status) => $status->value, OnlineTillPayment::CLOSED))])
            ->orderBy('closed_since')->orderBy('orders.id')->limit($limit)->get();
    }

    /** `closed_since` of owedOrders() as the API writes a time. */
    public static function since(Order $order): ?string
    {
        $at = $order->getAttribute('closed_since');

        return $at !== null ? Carbon::parse((string) $at)->toIso8601String() : null;
    }

    /**
     * What the panels say of it, the store's and RIZQIM's alike: `due`, what the till still gives back ("0.00": all of it
     * went back), with StoreOwnRefund's code and whether it is done when it was all paid in cash. Paid in another way it has
     * no code: `store_own_account` sends the reader to the provider's cabinet. Null: a till holds nothing that goes back.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     * @return array{due: Money, refund_by: string|null, returned: bool}|null
     */
    public static function detail(Order $order, iterable $payments): ?array
    {
        $refund = OnlineTillPayment::refundForCustomer($order, $payments);
        if ($refund === null) {
            return null;
        }

        return ['due' => self::due($order, $payments), 'refund_by' => $refund['refund_by'] === StoreOwnRefund::REFUND_BY_CASH ? $refund['refund_by'] : null, 'returned' => $refund['returned']];
    }
}
