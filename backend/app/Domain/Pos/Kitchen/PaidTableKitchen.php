<?php

namespace App\Domain\Pos\Kitchen;

use App\Domain\Pos\Orders\PickupQueue;
use App\Enums\KitchenItemStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Wave X (audit, "KDS tickets vanish when a hall order is paid early"): the kitchen lines of a hall order at a table
 * that was paid while the kitchen was still cooking it.
 *
 * The payment closes the order (`delivered`) and the table is free, but a line that was sent and not bumped is still
 * to cook: it keeps its state (OrderStatusService does not close it: PickupTracker::keepsKitchen), the ticket stays on
 * the kitchen display (GET /staff/kitchen/tickets, with and without `include_ready`) and the cooks bump and recall its
 * lines as before, with no status move. Nothing here is asked before a payment, a close or a shift close.
 *
 * The end of a line's life (so forgotten lines never pile up; review M1): orders.kitchen_board.closed_counter_minutes
 * (240) after the payment, the window of a closed counter number. After that the ticket is off the board and its
 * lines take no bump or recall (422); the rows keep their last state (`sent`: never cooked by the books).
 *
 * The payment's time is its own (review M2): for a payment taken offline, the till's time of it
 * (payments.offline_paid_at, as the sync kept it), not the moment the queue reached the server. One that reaches the
 * server more than OFFLINE_LAG_MINUTES after it was taken is not kept at all (the guests left long ago: its lines
 * become ready with the close, as before this rule).
 *
 * Not kept either: an order opened more than OPENED_WITHIN_DAYS before it was closed (the board's query does not read
 * that far back, so the two never disagree).
 *
 * A counter order paid first (takeaway, a hall order without a table) is not concerned: the pickup queue keeps it
 * (PickupQueue, orders.pickup_status).
 */
final class PaidTableKitchen
{
    /** A sitting does not last longer: an order opened this many days before it was closed is not kept. */
    public const OPENED_WITHIN_DAYS = 2;

    /** A payment taken offline that reaches the server later than this is not kept. */
    public const OFFLINE_LAG_MINUTES = 60;

    /** The payment's own time, in SQL (see paidAt()). */
    private const PAID_AT_SQL = 'coalesce((select max(p.offline_paid_at) from payments p where p.order_id = orders.id), orders.closed_at)';

    public static function concerns(Order $order): bool
    {
        return $order->channel === OrderChannel::POS_HALL && !PickupQueue::isCounterOrder($order);
    }

    /**
     * Whether the kitchen still works on this paid table order: inside its life, with a line that reached the kitchen
     * and is still to cook, or was bumped after the payment (a mistaken bump can be recalled).
     */
    public static function keeps(Order $order, ?\DateTimeInterface $now = null): bool
    {
        if (!self::concerns($order) || $order->branch_id === null || $order->closed_at === null) {
            return false;
        }
        if (!in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::DELIVERED], true)) {
            return false;
        }
        $closed = CarbonImmutable::parse($order->closed_at);
        if ($order->created_at !== null && $closed->subDays(self::OPENED_WITHIN_DAYS)->greaterThan($order->created_at)) {
            return false;
        }
        $paid = self::paidAt($order) ?? $closed;
        if ($paid->lessThan($closed->subMinutes(self::OFFLINE_LAG_MINUTES)) || $paid->lessThan(self::since($now))) {
            return false;
        }

        return OrderItem::withComboParts()->where('order_id', $order->id)->whereNotNull('sent_at')
            ->where(fn ($line) => $line->whereIn('kitchen_status', KitchenItemStatus::cookingValues())
                ->orWhere(fn ($line) => $line->where('kitchen_status', KitchenItemStatus::READY->value)->where('ready_at', '>=', $paid)))
            ->exists();
    }

    /**
     * When the order was paid: the latest device time of its payments taken offline, else the moment it was closed
     * (never after it). Null for an order that is not closed.
     */
    public static function paidAt(Order $order): ?CarbonImmutable
    {
        if ($order->closed_at === null) {
            return null;
        }
        $closed = CarbonImmutable::parse($order->closed_at);
        $offline = Payment::where('order_id', $order->id)->max('offline_paid_at');
        $paid = $offline !== null ? CarbonImmutable::parse($offline) : $closed;

        return $paid->greaterThan($closed) ? $closed : $paid;
    }

    /** A table order paid at or after this moment is still inside its life. */
    public static function since(?\DateTimeInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->subMinutes(self::windowMinutes());
    }

    /**
     * The first moment each of these paid table orders is outside its life (strictly after it: listed up to and
     * including the moment before), by order id; one query for all of them.
     *
     * @param  iterable<Order>  $orders
     * @return array<int, CarbonImmutable>
     */
    public static function leaveTimes(iterable $orders): array
    {
        $closed = [];
        foreach ($orders as $order) {
            if ($order->status === OrderStatus::DELIVERED && $order->closed_at !== null && self::concerns($order)) {
                $closed[(int) $order->id] = CarbonImmutable::parse($order->closed_at);
            }
        }
        if ($closed === []) {
            return [];
        }
        $offline = Payment::whereIn('order_id', array_keys($closed))->whereNotNull('offline_paid_at')
            ->groupBy('order_id')->selectRaw('order_id, max(offline_paid_at) as paid_at')->pluck('paid_at', 'order_id');
        $leaves = [];
        foreach ($closed as $id => $at) {
            $paid = isset($offline[$id]) ? CarbonImmutable::parse($offline[$id]) : $at;
            $leaves[$id] = ($paid->greaterThan($at) ? $at : $paid)->addMinutes(self::windowMinutes());
        }

        return $leaves;
    }

    /**
     * The board's condition (GET /staff/kitchen/tickets): the paid table orders of these branches that still have a
     * line to cook, inside their life. Bounded for the (branch_id, created_at) indexes: an order paid inside the
     * window was closed inside it too, and opened at most OPENED_WITHIN_DAYS before that.
     *
     * @param  Builder<Order>  $query
     * @param  list<int>  $branchIds
     */
    public static function scope(Builder $query, array $branchIds, ?\DateTimeInterface $now = null): void
    {
        $since = self::since($now);
        $query->where('orders.status', OrderStatus::DELIVERED->value)
            ->where('orders.channel', OrderChannel::POS_HALL->value)
            ->whereNotNull('orders.table_id')
            ->whereIn('orders.branch_id', $branchIds)
            ->where('orders.closed_at', '>=', $since)
            ->where('orders.created_at', '>=', $since->subDays(self::OPENED_WITHIN_DAYS))
            ->whereRaw('orders.created_at >= orders.closed_at - make_interval(days => ?)', [self::OPENED_WITHIN_DAYS])
            ->whereRaw(self::PAID_AT_SQL . ' >= ?', [$since])
            ->whereExists(fn ($lines) => $lines->selectRaw('1')->from('order_items')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereNull('order_items.deleted_at')
                ->whereNotNull('order_items.sent_at')
                ->whereIn('order_items.kitchen_status', KitchenItemStatus::cookingValues()));
    }

    /**
     * The board's cap (review M1): 1 for a paid table order (closed, kept only for its lines), 0 for an order still
     * open or a counter number still in its queue; those are taken first.
     */
    public static function rankSql(): string
    {
        return "case when orders.status = '" . OrderStatus::DELIVERED->value . "' and orders.pickup_status is null then 1 else 0 end";
    }

    private static function windowMinutes(): int
    {
        return max(1, (int) config('orders.kitchen_board.closed_counter_minutes', 240));
    }
}
