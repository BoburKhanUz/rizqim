<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Shifts\OrderStamp;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use App\Models\OrderBill;
use Illuminate\Contracts\Database\Query\Builder as AnyBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * A sale whose money is all taken and whose receipt is missing (refused, or the provider has not answered): the one rule
 * for what it still holds up. Such a POS order holds neither the shift, nor its table on the floor map, nor its room, just
 * as if the receipt had come (RefusedWaysOut; off: nothing is covered and every answer is what it was).
 *
 * Covered is what OrderCloser closes, with a bill that waits only for its receipt counted as paid: every live bill is
 * paid or waiting, at least one is waiting, and nothing of the order is left unbilled. One unpaid part of a split bill,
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
        return Money::of((string) Payment::whereIn('bill_id', $billIds)->where('shift_id', $shiftId)->where('status', PaymentStatus::PAID->value)->sum('amount'));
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
            ->whereRaw("(select coalesce(sum(covering.amount), 0) from payments as covering where covering.bill_id = {$as}.id and covering.status = ?) >= {$as}.total", [PaymentStatus::PAID->value]);
    }
}
