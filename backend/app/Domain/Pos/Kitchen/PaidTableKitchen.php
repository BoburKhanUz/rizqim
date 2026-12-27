<?php

namespace App\Domain\Pos\Kitchen;

use App\Domain\Pos\Orders\PickupQueue;
use App\Domain\Pos\Shifts\BusinessDay;
use App\Enums\KitchenItemStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Wave X (audit, "KDS tickets vanish when a hall order is paid early"): the kitchen lines of a hall order at a table
 * that was paid while the kitchen was still cooking it.
 *
 * The payment closes the order (`delivered`) and the table is free, but a line that was sent and not bumped is still
 * to cook: it keeps its state (OrderStatusService does not close it: PickupTracker::keepsKitchen), the ticket stays on
 * the kitchen display (GET /staff/kitchen/tickets, with and without `include_ready`) and the cooks bump and recall its
 * lines as before, with no status move. Nothing here is asked before a payment, a close or a shift close.
 *
 * The end of a line's life (so forgotten lines never pile up): the business day the order was paid in (POS_SPEC 2.3,
 * BusinessDay: the branch's day start, 05:00 by default), and never earlier than
 * orders.kitchen_board.closed_counter_minutes (240) after the payment, so a table paid ten minutes before the day
 * start is not cut off at once. After that the ticket is off the board and its lines take no bump or recall (422); the
 * rows keep their last state (`sent`: never cooked by the books).
 *
 * A counter order paid first (takeaway, a hall order without a table) is not concerned: the pickup queue keeps it
 * (PickupQueue, orders.pickup_status).
 */
final class PaidTableKitchen
{
    /**
     * The index bound of the board's query: a table order paid inside the window was opened at most this many days
     * before the window starts (a sitting does not last longer).
     */
    public const OPENED_WITHIN_DAYS = 2;

    public static function concerns(Order $order): bool
    {
        return $order->channel === OrderChannel::POS_HALL && !PickupQueue::isCounterOrder($order);
    }

    /**
     * Whether the kitchen still works on this paid table order: inside its life, with a line that reached the kitchen
     * and is still to cook, or was bumped after the payment (a mistaken bump can be recalled).
     */
    public static function keeps(Order $order): bool
    {
        if (!self::concerns($order) || $order->branch_id === null || $order->closed_at === null) {
            return false;
        }
        if (!in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::DELIVERED], true)) {
            return false;
        }
        $branch = Branch::find($order->branch_id);
        if ($branch === null || Carbon::parse($order->closed_at)->lessThan(self::since($branch))) {
            return false;
        }

        return OrderItem::withComboParts()->where('order_id', $order->id)->whereNotNull('sent_at')
            ->where(fn ($line) => $line->whereIn('kitchen_status', KitchenItemStatus::cookingValues())
                ->orWhere(fn ($line) => $line->where('kitchen_status', KitchenItemStatus::READY->value)->where('ready_at', '>=', $order->closed_at)))
            ->exists();
    }

    /**
     * A table order paid at or after this moment is still inside its life: the start of the branch's current business
     * day, or the window before now when that is earlier.
     */
    public static function since(Branch $branch, ?\DateTimeInterface $now = null): CarbonImmutable
    {
        $now = CarbonImmutable::instance($now ?? now());
        $dayStart = BusinessDay::nextStart($branch, $now)->subDay();
        $window = $now->subMinutes(self::windowMinutes());

        return $dayStart->lessThan($window) ? $dayStart : $window;
    }

    /**
     * The first moment an order paid at $closedAt is outside its life (strictly after it: listed up to and including
     * the moment before).
     */
    public static function leavesAt(Branch $branch, \DateTimeInterface $closedAt): CarbonImmutable
    {
        $closed = CarbonImmutable::instance($closedAt);
        $dayEnd = BusinessDay::nextStart($branch, $closed);
        $window = $closed->addMinutes(self::windowMinutes());

        return $dayEnd->greaterThan($window) ? $dayEnd : $window;
    }

    /**
     * The board's condition (GET /staff/kitchen/tickets): the paid table orders of these branches that still have a
     * line to cook. Bounded for the (branch_id, status, created_at) index.
     *
     * @param  Builder<Order>  $query
     * @param  iterable<Branch>  $branches
     */
    public static function scope(Builder $query, iterable $branches, ?\DateTimeInterface $now = null): void
    {
        $query->where('orders.status', OrderStatus::DELIVERED->value)
            ->where('orders.channel', OrderChannel::POS_HALL->value)
            ->whereNotNull('orders.table_id')
            ->where(function ($query) use ($branches, $now) {
                // No branch: nothing
                $query->whereRaw('1 = 0');
                foreach ($branches as $branch) {
                    $since = self::since($branch, $now);
                    $query->orWhere(fn ($query) => $query->where('orders.branch_id', $branch->id)
                        ->where('orders.closed_at', '>=', $since)
                        ->where('orders.created_at', '>=', $since->subDays(self::OPENED_WITHIN_DAYS)));
                }
            })
            ->whereExists(fn ($lines) => $lines->selectRaw('1')->from('order_items')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereNull('order_items.deleted_at')
                ->whereNotNull('order_items.sent_at')
                ->whereIn('order_items.kitchen_status', KitchenItemStatus::cookingValues()));
    }

    private static function windowMinutes(): int
    {
        return max(1, (int) config('orders.kitchen_board.closed_counter_minutes', 240));
    }
}
