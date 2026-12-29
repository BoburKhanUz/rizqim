<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Pos\Shifts\BusinessDay;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Enums\KitchenItemStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;

/**
 * Review L, finding 2: the one kind of online order whose money the till takes — a pickup of the Mini App or the
 * customer app paid in cash ("naqd"): the guest stands at the counter and pays there. It is billed and paid by the same
 * code as the till's own orders (BillService, PaymentService, RefundService), so the drawer, X and Z, the receipt, two
 * tills at once and a retried request work alike. What differs:
 *
 *  - paying does not hand it over: the order keeps its status (OrderCloser::settleOnline) and is delivered as before, by
 *    the queue, the panel or Telegram. `closed_at` on an online order says one thing only: its money is taken;
 *  - `payment_method` stays `cash` whatever the guest paid with at the till: it is what the customer chose at checkout,
 *    and the marketplace commission is worked out from the order as before;
 *  - the reports count it with its shift: an order with a payment on a shift is left out of their online part
 *    (DayReport::onlineScopes), so the sale is in them once.
 *
 * Every other online order has nothing for the till: paid online or with keshbek, a delivery (the courier's cash), an
 * aggregator's. An order handed over before the money was taken may still be paid on the same business day.
 */
final class OnlineTillPayment
{
    private const ACTIVE = [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY];

    /** A pickup of the Mini App or the customer app paid in cash. */
    public static function concerns(Order $order): bool
    {
        return in_array($order->channel->value, OrderChannel::customerValues(), true)
            && $order->order_type === OrderType::PICKUP
            && $order->payment_method === 'cash';
    }

    /** Whether its money is still to be taken at the till. */
    public static function due(Order $order): bool
    {
        return self::unpaid($order) && (in_array($order->status, self::ACTIVE, true) || ($order->status === OrderStatus::DELIVERED && self::placedToday($order)));
    }

    /** Whether the till has something to do with the order: money to take, or money it took (its receipt, its refund). */
    public static function atTill(Order $order): bool
    {
        return self::concerns($order) && ($order->closed_at !== null || self::due($order) || OrderBill::where('order_id', $order->id)->exists());
    }

    /**
     * The hand-over's notice: the money of the order was not taken at a till, and its branch has one open. Never a
     * reason to refuse the hand-over. A store without the POS (no open shift) hears nothing.
     */
    public static function unpaidAtOpenTill(Order $order): bool
    {
        return $order->branch_id !== null && self::due($order) && self::tillOpen((int) $order->branch_id);
    }

    public static function tillOpen(int $branchId): bool
    {
        return PosShift::where('branch_id', $branchId)->where('status', ShiftStatus::OPEN->value)->exists();
    }

    /**
     * @throws PosActionException why the till takes no money for this online order
     */
    public static function assertPayable(Order $order): void
    {
        if (!in_array($order->channel->value, OrderChannel::customerValues(), true)) {
            throw PosActionException::conflict('not_pos_order', "Bu buyurtma kassada hisob-kitob qilinmaydi (POS buyurtmasi emas).");
        }
        if ($order->payment_method !== 'cash') {
            throw PosActionException::conflict('not_pos_order', $order->payment_status === PaymentStatus::PAID
                ? "Bu buyurtma onlayn to'langan: kassada pul olinmaydi."
                : "Mijoz onlayn to'lashni tanlagan: kassada pul olinmaydi.");
        }
        if ($order->order_type !== OrderType::PICKUP) {
            throw PosActionException::conflict('not_pos_order', 'Yetkazib berish buyurtmasining pulini kuryer oladi.');
        }
        if ($order->status === OrderStatus::NEW) {
            throw PosActionException::conflict('order_not_accepted', 'Avval buyurtmani qabul qiling.');
        }
        if ($order->status !== OrderStatus::DELIVERED && !in_array($order->status, self::ACTIVE, true)) {
            throw PosActionException::conflict('order_closed', 'Buyurtma bekor qilingan.');
        }
        if (!self::unpaid($order)) {
            throw PosActionException::conflict('order_closed', 'Bu buyurtmaning puli kassada olingan.');
        }
        if (!self::due($order)) {
            throw PosActionException::conflict('order_closed', 'Buyurtma oldingi kunda topshirilgan: puli kassada olinmaydi.');
        }
    }

    /**
     * Whether every bill of the order is paid and they make its total. An online order's lines never change, so its
     * bills are not compared with them again: the order may have been cancelled while the receipt was awaited.
     */
    public static function isSettled(Order $order): bool
    {
        if (!self::concerns($order) || $order->closed_at !== null) {
            return false;
        }
        $bills = OrderBill::where('order_id', $order->id)->where('status', '!=', BillStatus::VOID->value)->get(['status', 'total']);

        return $bills->isNotEmpty()
            && $bills->every(fn (OrderBill $bill) => $bill->status === BillStatus::PAID)
            && Money::sum(...$bills->pluck('total')->all())->equals(Money::of($order->total_price));
    }

    /**
     * The branch's online orders among the closed ones of a business day: with a payment on a shift of that day, and
     * those placed and handed over that day whose cash nobody took yet.
     *
     * @return list<int>
     */
    public static function ofDay(Branch $branch, string $businessDate): array
    {
        $taken = Payment::query()
            ->join('pos_shifts', 'pos_shifts.id', '=', 'payments.shift_id')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('pos_shifts.branch_id', $branch->id)
            ->where('pos_shifts.business_date', $businessDate)
            ->whereIn('orders.channel', OrderChannel::customerValues())
            ->distinct()->pluck('orders.id');
        $unpaid = $businessDate !== BusinessDay::of($branch) ? collect() : Order::query()
            ->where('branch_id', $branch->id)
            ->where('status', OrderStatus::DELIVERED->value)
            ->where('created_at', '>=', BusinessDay::nextStart($branch)->subDay()->utc())
            ->whereIn('channel', OrderChannel::customerValues())
            ->where('order_type', OrderType::PICKUP->value)
            ->where('payment_method', 'cash')
            ->whereNull('closed_at')
            ->whereNotIn('payment_status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
            ->pluck('id');

        return $taken->merge($unpaid)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** The till's money still on an online order: its payments less what the till gave back. */
    public static function held(Order $order): Money
    {
        if (!self::concerns($order)) {
            return Money::zero();
        }
        $payments = Payment::where('order_id', $order->id)->whereNotNull('shift_id')->where('status', PaymentStatus::PAID->value)->get(['id', 'amount']);
        if ($payments->isEmpty()) {
            return Money::zero();
        }

        return Money::sum(...$payments->pluck('amount')->all())
            ->minus(Money::of(PosRefund::whereIn('payment_id', $payments->pluck('id'))->sum('amount')));
    }

    /**
     * The order was cancelled (OrderStatusService, its row locked): a bill nobody paid is voided, so no till takes money
     * for it; and once a bill of it was paid, the lines the kitchen had not finished are voided, as a till's own order
     * refunded and cancelled has them (PosOrderService::cancelRefunded): not a sale of the profit report.
     */
    public static function cancelled(Order $order, ?User $actor): void
    {
        if (!self::concerns($order) || !OrderBill::where('order_id', $order->id)->exists()) {
            return;
        }
        OrderBill::where('order_id', $order->id)
            ->whereIn('status', [BillStatus::OPEN->value, BillStatus::PRINTED->value])
            ->whereNotExists(fn ($payments) => $payments->selectRaw('1')->from('payments')->whereColumn('payments.bill_id', 'order_bills.id'))
            ->update(['status' => BillStatus::VOID->value, 'voided_at' => now(), 'updated_at' => now()]);
        if (OrderBill::where('order_id', $order->id)->where('status', '!=', BillStatus::VOID->value)->exists()) {
            OrderItem::withComboParts()->where('order_id', $order->id)->whereNull('voided_at')
                ->whereIn('kitchen_status', KitchenItemStatus::cookingValues())
                ->update(['voided_at' => now(), 'voided_by' => $actor?->id, 'void_reason' => 'Buyurtma bekor qilindi']);
        }
    }

    private static function unpaid(Order $order): bool
    {
        return self::concerns($order) && $order->closed_at === null
            && !in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true);
    }

    /** Placed on the branch's business day now: an earlier day's report already counted the sale as handed over. */
    private static function placedToday(Order $order): bool
    {
        $branch = $order->relationLoaded('branch') && $order->branch?->getAttribute('store_id') !== null ? $order->branch : Branch::find($order->branch_id);

        return $branch !== null && $order->created_at !== null && BusinessDay::of($branch, $order->created_at) === BusinessDay::of($branch);
    }
}
