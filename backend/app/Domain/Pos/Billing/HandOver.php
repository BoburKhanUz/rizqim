<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Pos\Takeaway\ScheduledPickup;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/**
 * Review LR, E4: the moment an online order is a sale at. A pickup paid in cash (OnlineTillPayment::concerns) is one when
 * it is handed over (orders.pickup_handed_at, PickupQueue): ordered yesterday for today, its cash is taken today, and
 * yesterday's report, sent already, never held it. Every other online order, and one with no hand-over written down or
 * one later than any pickup can be ordered for, counts from the moment it was placed, as always.
 *
 * at() and the SQL are one rule: the till's money (OnlineTillPayment) and the reports' online part (DayReport::
 * onlineScopes, HourlySales, ProfitReport) must put an order on the same day.
 */
final class HandOver
{
    /** A hand-over at most this many days after the order: the furthest pickup, to the end of its business day. */
    public const DAYS = ScheduledPickup::MAX_DAYS_AHEAD + 1;

    private const COUNTS = "(orders.order_type = 'pickup' and orders.payment_method = 'cash' and orders.pickup_handed_at > orders.created_at and orders.pickup_handed_at <= orders.created_at + interval '" . self::DAYS . " days')";

    /** The moment, in a statement on `orders`. */
    public const AT = '(case when ' . self::COUNTS . ' then orders.pickup_handed_at else orders.created_at end)';

    /** The moment of an order that OnlineTillPayment concerns. */
    public static function at(Order $order): ?CarbonInterface
    {
        [$placed, $handed] = [$order->created_at, $order->pickup_handed_at];

        return $placed !== null && $handed !== null && $handed->greaterThan($placed) && $handed->lessThanOrEqualTo($placed->copy()->addDays(self::DAYS)) ? $handed : $placed;
    }

    /**
     * Orders whose moment is in [$from, $to). Written on created_at, which the indexes and the planner's statistics know,
     * and not on AT: the same orders, a few days more of them read.
     */
    public static function within(Builder $orders, CarbonInterface $from, CarbonInterface $to): Builder
    {
        [$start, $end] = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')];

        return $orders
            ->where('orders.created_at', '>=', $from->copy()->subDays(self::DAYS)->format('Y-m-d H:i:s'))
            ->where('orders.created_at', '<', $end)
            ->whereRaw('(orders.created_at >= ? or (' . self::COUNTS . ' and orders.pickup_handed_at >= ?))', [$start, $start])
            ->whereRaw('(' . self::COUNTS . ' and orders.pickup_handed_at >= ?) is not true', [$end]);
    }
}
