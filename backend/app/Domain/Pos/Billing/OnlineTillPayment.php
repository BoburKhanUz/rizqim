<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Pos\Contracts\PosTender;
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
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Notifications\RefundNotices;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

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
 * aggregator's. An order handed over before the money was taken may still be paid on the business day of the hand-over
 * (HandOver, review LR), whenever it was ordered.
 */
final class OnlineTillPayment
{
    /** Still to be handed over. */
    public const ACTIVE = [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY];

    /** Money of such an order goes back to the customer. */
    public const CLOSED = [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED];

    /** A pickup of the Mini App or the customer app paid in cash. */
    public static function concerns(Order $order): bool
    {
        return in_array($order->channel->value, OrderChannel::customerValues(), true)
            && $order->order_type === OrderType::PICKUP
            && $order->payment_method === 'cash';
    }

    /** Whether its money is still to be taken at the till (not once it is in the drawer and only the receipt is awaited). */
    public static function due(Order $order): bool
    {
        return self::takeable($order) && !self::inTheDrawer($order);
    }

    /**
     * The order's rows with the till's money on them (held()) as `till_held`: a list then asks nothing per row.
     *
     * @param  Builder<Order>  $orders
     * @return Builder<Order>
     */
    public static function withHeld(Builder $orders): Builder
    {
        return $orders->addSelect(['till_held' => Payment::query()
            ->selectRaw('coalesce(sum(' . TillMoney::LEFT_SQL . '), 0)')
            ->whereColumn('payments.order_id', 'orders.id')
            ->whereNotNull('payments.shift_id')
            ->where('payments.status', PaymentStatus::PAID->value)]);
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
        // Not due(): a bill whose money is in the drawer and whose receipt is awaited has its own answer (PaymentService)
        if (!self::takeable($order)) {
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
        $bills = OrderBill::where('order_id', $order->id)->current()->get(['status', 'total']);

        return $bills->isNotEmpty()
            && $bills->every(fn (OrderBill $bill) => $bill->status === BillStatus::PAID)
            && Money::sum(...$bills->pluck('total')->all())->equals(Money::of($order->total_price));
    }

    /**
     * The branch's online orders among the closed ones of a business day: with a payment on a shift of that day (today's
     * list: on one still open too, whatever day it was opened on), and those handed over whose cash can still be taken.
     *
     * @return list<int>
     */
    public static function ofDay(Branch $branch, string $businessDate): array
    {
        $today = $businessDate === BusinessDay::of($branch);
        $taken = Payment::query()
            ->join('pos_shifts', 'pos_shifts.id', '=', 'payments.shift_id')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('pos_shifts.branch_id', $branch->id)
            ->where(fn ($query) => $query->where('pos_shifts.business_date', $businessDate)
                ->when($today, fn ($query) => $query->orWhere('pos_shifts.status', ShiftStatus::OPEN->value)))
            ->whereIn('payments.status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
            ->whereIn('orders.channel', OrderChannel::customerValues())
            // Given back and to be paid again (givenBack): not taken
            ->whereRaw("(payments.status = 'paid' or not exists (select 1 from order_bills as vb where vb.id = payments.bill_id and (vb.status = 'void' or vb.reopened_at is not null)))")
            ->distinct()->pluck('orders.id');
        if (!$today) {
            return $taken->map(fn ($id) => (int) $id)->values()->all();
        }

        $days = array_filter([$businessDate, self::dayStillOpen($branch)]);
        $since = BusinessDay::nextStart($branch)->subDays(1 + (int) CarbonImmutable::parse(min($days))->diffInDays(CarbonImmutable::parse($businessDate)))->utc();
        $unpaid = Order::query()
            ->where('branch_id', $branch->id)
            ->where('status', OrderStatus::DELIVERED->value)
            ->where('created_at', '>=', $since->subDays(HandOver::DAYS))
            ->where(fn ($query) => $query->where('created_at', '>=', $since)->orWhere('pickup_handed_at', '>=', $since))
            ->whereIn('channel', OrderChannel::customerValues())
            ->where('order_type', OrderType::PICKUP->value)
            ->where('payment_method', 'cash')
            ->whereNull('closed_at')
            ->whereNotIn('payment_status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
            ->get(['id', 'created_at', 'pickup_handed_at'])
            ->filter(fn (Order $order) => ($at = HandOver::at($order)) !== null && in_array(BusinessDay::of($branch, $at), $days, true))
            ->pluck('id');

        return $taken->merge($unpaid)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * The till gave money of the order back (RefundService, in its transaction). An order still to be handed over is paid
     * again, a wrong tender most often: once a bill's payments are all back the bill is voided, whatever receipts it had,
     * so its lines are billed, sold and costed once, and the money is due. A bill of a shift closed since is not voided but
     * reopened (OrderBill::$reopened_at): the closed day's report, profit and staff pay keep that sale, today has the refund,
     * and paid again it is no second sale (SoldOnce). One handed over stays as it is. Of one cancelled
     * or refunded the customer was promised the money: they hear that it is back (queued, once the refund is committed).
     */
    public static function givenBack(Order $order, OrderBill $bill, PosRefund $refund): void
    {
        if (!self::concerns($order)) {
            return;
        }
        $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
        if (in_array($order->status, self::CLOSED, true)) {
            if ($order->payment_status === PaymentStatus::PENDING && !self::held($order)->isPositive()) {
                // A part payment: the order was never `paid`
                $order->forceFill(['payment_status' => PaymentStatus::REFUNDED->value])->save();
            }
            [$id, $amount, $by] = [(int) $order->id, (string) $refund->amount, self::refundBy([(string) $refund->method])];
            dispatch(function () use ($id, $amount, $by) {
                $order = Order::find($id);
                if ($order !== null) {
                    app(RefundNotices::class)->returned($order, Money::of($amount), $by);
                }
            })->afterCommit();

            return;
        }
        if (!in_array($order->status, self::ACTIVE, true) || Payment::where('bill_id', $bill->id)->where('status', PaymentStatus::PAID->value)->exists()) {
            return;
        }
        OrderBill::whereKey($bill->id)->where('status', BillStatus::PAID->value)
            ->update((self::onClosedShift($bill) ? ['reopened_at' => now()] : ['status' => BillStatus::VOID->value, 'voided_at' => now()]) + ['updated_at' => now()]);
        if ($order->closed_at !== null) {
            // The payment the checkout wrote for it waits again, as before OrderCloser::settleOnline
            Payment::where('order_id', $order->id)->whereNull('bill_id')->where('provider', 'cash')->where('status', PaymentStatus::CANCELLED->value)
                ->update(['status' => PaymentStatus::PENDING->value, 'cancelled_at' => null, 'updated_at' => now()]);
        }
        $order->forceFill(['closed_at' => null, 'payment_status' => PaymentStatus::PENDING->value]);
        OrderCloser::bumpVersion($order);
        $order->save();
    }

    /** Whether a shift that is closed counted the bill, or money of it: its reports are finished. */
    public static function onClosedShift(OrderBill $bill): bool
    {
        return PosShift::where('status', '!=', ShiftStatus::OPEN->value)
            ->where(fn ($query) => $query->whereKey($bill->getAttribute('shift_id'))->orWhereIn('id', Payment::where('bill_id', $bill->id)->whereNotNull('shift_id')->select('shift_id')))
            ->exists();
    }

    /** Money the till still has to give back: the order was cancelled, rejected or refunded with it in the till. */
    public static function refundDue(Order $order): Money
    {
        return in_array($order->status, self::CLOSED, true) ? self::held($order) : Money::zero();
    }

    /**
     * What the customer sees of that money (StoreOwnRefund::forCustomer's shape): `returned` once all of it is back. Null
     * for an order that stands, and for one whose payment is not the till's.
     *
     * @param  iterable<Payment>  $payments  the order's payments, with shift_id
     * @return array{refund_by: string, returned: bool}|null
     */
    public static function refundForCustomer(Order $order, iterable $payments): ?array
    {
        if (!self::concerns($order) || !in_array($order->status, self::CLOSED, true)) {
            return null;
        }
        $taken = collect($payments)->filter(fn (Payment $payment) => $payment->getAttribute('shift_id') !== null && in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true));
        $held = $taken->filter(fn (Payment $payment) => TillMoney::left($payment)->isPositive());
        // Given back before it was cancelled, and not paid again (givenBack): nothing was promised
        if ($taken->isEmpty() || ($held->isEmpty() && $order->payment_status === PaymentStatus::PENDING)) {
            return null;
        }

        return ['refund_by' => self::refundBy(($held->isEmpty() ? $taken : $held)->pluck('provider')->all()), 'returned' => $held->isEmpty()];
    }

    /** @param array<int|string, mixed> $tenders */
    private static function refundBy(array $tenders): string
    {
        return array_unique($tenders) === [PosTender::CASH->value] ? StoreOwnRefund::REFUND_BY_CASH : StoreOwnRefund::REFUND_BY;
    }

    /** The till's money still on an online order (TillMoney). */
    public static function held(Order $order): Money
    {
        if (!self::concerns($order)) {
            return Money::zero();
        }
        if (array_key_exists('till_held', $order->getAttributes())) {
            return Money::of($order->getAttribute('till_held') ?? 0);
        }

        return TillMoney::on($order);
    }

    /**
     * The order was cancelled (OrderStatusService, its row locked): a bill nobody paid is voided, so no till takes money
     * for it; and once a bill of it was paid, the lines the kitchen had not finished are voided, as a till's own order
     * refunded and cancelled has them (PosOrderService::cancelRefunded): not a sale of the profit report. Not a line on a
     * paid bill of a shift closed since (soldOnClosedShifts; review G, G1): that day sold it, whatever happens to the order.
     * What the food needs does not read this mark: the portions are back already (OrderStatusService::restoreStock), and
     * the board and the kitchen's paper go by the order's status and the lines' kitchen_status.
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
        if (OrderBill::where('order_id', $order->id)->current()->exists()) {
            $sold = self::soldOnClosedShifts($order);
            OrderItem::withComboParts()->where('order_id', $order->id)->whereNull('voided_at')
                ->whereIn('kitchen_status', KitchenItemStatus::cookingValues())
                ->whereNotIn('id', $sold)
                ->where(fn ($line) => $line->whereNull('combo_parent_id')->orWhereNotIn('combo_parent_id', $sold))
                ->update(['voided_at' => now(), 'voided_by' => $actor?->id, 'void_reason' => 'Buyurtma bekor qilindi']);
        }
    }

    /**
     * The order's lines on its paid bills of shifts closed since, given back or not (a combo by its own line).
     *
     * @return list<int>
     */
    private static function soldOnClosedShifts(Order $order): array
    {
        $closed = OrderBill::where('order_id', $order->id)->where('status', BillStatus::PAID->value)->get(['id', 'shift_id'])
            ->filter(fn (OrderBill $bill) => self::onClosedShift($bill))->pluck('id');

        return OrderBillItem::whereIn('bill_id', $closed)->distinct()->pluck('order_item_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Unpaid, and of a status and a day the till may still take money for. */
    private static function takeable(Order $order): bool
    {
        return self::unpaid($order) && (in_array($order->status, self::ACTIVE, true) || ($order->status === OrderStatus::DELIVERED && self::handedOverToday($order)));
    }

    /** All of it was taken already and only the receipt is awaited ("fiskal kutmoqda"): the order stays unpaid until it comes. */
    private static function inTheDrawer(Order $order): bool
    {
        $held = self::held($order);

        return $held->isPositive() && $held->isGreaterThanOrEqualTo(Money::of($order->total_price));
    }

    private static function unpaid(Order $order): bool
    {
        return self::concerns($order) && $order->closed_at === null
            && !in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true);
    }

    /** Handed over on a day whose money is still being taken: an earlier day's report already counted the sale. */
    private static function handedOverToday(Order $order): bool
    {
        $at = HandOver::at($order);
        $branch = $order->relationLoaded('branch') && $order->branch?->getAttribute('store_id') !== null ? $order->branch : Branch::find($order->branch_id);
        if ($branch === null || $at === null) {
            return false;
        }
        $day = BusinessDay::of($branch, $at);

        return $day === BusinessDay::of($branch) || $day === self::dayStillOpen($branch);
    }

    /**
     * The earlier business day every open shift of the branch belongs to (a night that went on past the day's start): a sale
     * of that day paid now stays in its report. Null when a shift of today is open too: the money could go into that one.
     */
    private static function dayStillOpen(Branch $branch): ?string
    {
        $days = PosShift::where('branch_id', $branch->id)->where('status', ShiftStatus::OPEN->value)->get(['id', 'business_date'])
            ->map(fn (PosShift $shift) => $shift->business_date->toDateString())->unique()->values();

        return $days->count() === 1 && $days[0] !== BusinessDay::of($branch) ? $days[0] : null;
    }
}
