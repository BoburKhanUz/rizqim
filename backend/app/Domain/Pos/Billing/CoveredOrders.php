<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Shifts\OrderStamp;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use App\Models\OrderBill;
use App\Models\PosRefund;
use Illuminate\Contracts\Database\Query\Builder as AnyBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * A sale whose money is all taken and whose receipt is missing (refused, or the provider has not answered): the one rule
 * for what it still holds up. Such a POS order holds neither the shift, nor its table on the floor map, nor its room, just
 * as if the receipt had come (RefusedWaysOut; off: nothing is covered and every answer is what it was).
 *
 * Covered is what OrderCloser closes, with a bill that waits only for its receipt counted as paid: every live bill is
 * paid or waiting, at least one is waiting, and nothing of the order is left unbilled. Money given back since from a
 * waiting bill leaves it waiting: its sale receipt still goes, for the full sum. One unpaid part of a split bill,
 * or a dish added since, holds the order as before. Its status does not change: the kitchen, the queue and the lists go
 * on with it, and it closes by itself when the receipt comes.
 */
final class CoveredOrders
{
    /**
     * The query without the covered orders.
     *
     * @param  Builder<Order>  $orders  of `orders`, not limited yet
     * @return Builder<Order>
     */
    public static function without(Builder $orders): Builder
    {
        $covered = self::among($orders);

        return $covered === [] ? $orders : $orders->whereNotIn('orders.id', $covered);
    }

    /**
     * The covered ones of the query's orders.
     *
     * @param  Builder<Order>  $orders
     * @return list<int>
     */
    public static function among(Builder $orders): array
    {
        if (!RefusedWaysOut::on()) {
            return [];
        }

        return BillableOrder::fullyBilled((clone $orders)
            ->whereIn('orders.channel', array_map(fn ($channel) => $channel->value, OrderStamp::CHANNELS))
            ->whereIn('orders.status', [OrderStatus::ACCEPTED->value, OrderStatus::PREPARING->value, OrderStatus::READY->value])
            ->whereNull('orders.closed_at')
            ->whereExists(fn ($bills) => $bills->selectRaw('1')->from('order_bills')->whereColumn('order_bills.order_id', 'orders.id')
                ->where(fn ($query) => self::waiting($query)))
            ->whereNotExists(fn ($bills) => $bills->selectRaw('1')->from('order_bills')->whereColumn('order_bills.order_id', 'orders.id')
                ->whereNotIn('order_bills.status', [BillStatus::PAID->value, BillStatus::VOID->value])
                ->whereNot(fn ($query) => self::waiting($query)))
            ->get());
    }

    /** Whether this very order is covered. */
    public static function covers(Order $order): bool
    {
        return RefusedWaysOut::on() && self::among(Order::whereKey($order->id)) !== [];
    }

    /**
     * The end of a refusal over an order that the floor map no longer shows: which covered one of these it is.
     *
     * @param  Builder<Order>  $orders
     */
    public static function named(Builder $orders): string
    {
        $covered = self::among($orders);

        return $covered === [] ? '' : ' Cheki kutilayotgan buyurtma: #' . Order::whereKey($covered[0])->value('short_code') . '.';
    }

    /**
     * Narrows a query on `order_bills` to the bills that were sold: the paid ones and, with the ways out on, those that
     * wait only for their receipt. A bill keeps the shift that took its money (order_bills.shift_id) when the receipt
     * comes, so it is one sale of that shift before and after.
     *
     * @param  literal-string  $as  the alias of `order_bills` in the query
     */
    public static function sold(AnyBuilder $bills, string $as = 'order_bills'): void
    {
        if (!RefusedWaysOut::on()) {
            $bills->where("{$as}.status", BillStatus::PAID->value);

            return;
        }
        $bills->where(fn ($query) => $query->where("{$as}.status", BillStatus::PAID->value)
            ->orWhere(fn ($query) => self::waiting($query, $as)));
    }

    /**
     * Of the money on these bills, what the shift itself took: a bill paid over two shifts is one sale of the shift that
     * covered it, which took only a part of the money.
     *
     * @param  array<int>  $billIds
     */
    public static function takenBy(int $shiftId, array $billIds): Money
    {
        return Money::of((string) Payment::whereIn('bill_id', $billIds)->where('shift_id', $shiftId)->tap(self::standing(...))->sum('amount'));
    }

    /**
     * Whether the bill waits only for its receipt. Its money given back is then a refund of a sale (RefundService), whole
     * or in part, and it takes no more money.
     */
    public static function isWaiting(OrderBill $bill): bool
    {
        return RefusedWaysOut::on() && $bill->status->isPayable() && OrderBill::whereKey($bill->id)->tap(self::waiting(...))->exists();
    }

    /**
     * Whether all the money of a sale without a registered receipt is back, so that no receipt of it is to be sent at all
     * (RefusedWaysOut::fullRefundWithoutReceipts). Only the refunds given before the receipt came say so: they wait for it
     * (`waiting_sale`), or do without (`withdrawn`).
     */
    public static function givenBackWhole(OrderBill $bill): bool
    {
        return RefusedWaysOut::on() && RefusedWaysOut::fullRefundWithoutReceipts()
            && PosRefund::where('bill_id', $bill->id)->whereIn('fiscal_status', [FiscalReceiptStatus::WAITING_SALE, FiscalReceiptStatus::WITHDRAWN->value])->exists()
            && !Payment::where('bill_id', $bill->id)->where('status', PaymentStatus::PAID->value)->exists();
    }

    /**
     * Whether the bill of a sale given back whole is over (void, or paid on its closed shift) while its receipt is still
     * open: the provider may hold it, so it was not withdrawn, and the refunds wait for a word that may never come. The mark
     * by hand is then the way out (ManualFiscalMark); the bill and its money stay as they are.
     */
    public static function waitsForWord(OrderBill $bill): bool
    {
        return RefusedWaysOut::on() && in_array($bill->status, [BillStatus::VOID, BillStatus::PAID], true)
            && PosRefund::where('bill_id', $bill->id)->where('fiscal_status', FiscalReceiptStatus::WAITING_SALE)->exists()
            && FiscalReceipt::forSubject(OrderBill::FISCAL_SUBJECT, (int) $bill->id)->whereIn('status', [FiscalReceiptStatus::PENDING->value, FiscalReceiptStatus::FAILED->value])->exists();
    }

    /**
     * The payments the bill was sold for, oldest first: also one given back since. Not one reversed while the bill was
     * still being paid: that money was never the sale's.
     *
     * @return list<Payment>
     */
    public static function payments(OrderBill $bill): array
    {
        return array_values(Payment::where('bill_id', $bill->id)->tap(self::standing(...))->orderBy('id')->get()->all());
    }

    /**
     * Narrows a query on `payments` to those: payments().
     *
     * @param  literal-string  $as
     */
    private static function standing(AnyBuilder $payments, string $as = 'payments'): void
    {
        $payments->whereRaw(self::standingSql($as), [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value, BillFiscalizer::NO_RECEIPT]);
    }

    /**
     * @param  literal-string  $as
     * @return literal-string
     */
    private static function standingSql(string $as): string
    {
        return "({$as}.status = ? or ({$as}.status = ? and not exists (select 1 from pos_refunds as reversal where reversal.payment_id = {$as}.id and reversal.fiscal_status = ?)))";
    }

    /**
     * Narrows a query on `order_bills` to the bills whose money is all in and whose receipt is missing. Never null for a
     * bill, so it can be negated.
     *
     * @param  literal-string  $as
     */
    public static function waiting(AnyBuilder $bills, string $as = 'order_bills'): void
    {
        $bills->whereIn("{$as}.status", [BillStatus::OPEN->value, BillStatus::PRINTED->value])
            ->whereRaw("coalesce({$as}.fiscal_status, '') in ('pending', 'failed')")
            ->where("{$as}.total", '>', 0)
            ->whereRaw("(select coalesce(sum(covering.amount), 0) from payments as covering where covering.bill_id = {$as}.id and " . self::standingSql('covering') . ") >= {$as}.total", [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value, BillFiscalizer::NO_RECEIPT]);
    }
}
