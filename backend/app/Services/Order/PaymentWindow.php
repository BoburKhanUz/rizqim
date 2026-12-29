<?php

namespace App\Services\Order;

use App\Domain\Marketplace\BranchHours;
use App\Enums\StoreStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Store;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * How long an online order waits for its money, and whether money that has come may be answered with "accepted".
 *
 * The time to pay is config('orders.unpaid_online_ttl_minutes') after the checkout, and never past the closing of the
 * branch (a pickup for later: past its own time): `payment_due_at`, null when nothing cuts it. The order itself is kept
 * GRACE_MINUTES longer (never past the usual time), for the provider's page may be open: a payment that comes then is
 * taken. It promises nothing: the order goes to the store as `new` and paid, and the store decides (`store_decides_from`).
 */
final class PaymentWindow
{
    /** How long after `payment_due_at` CancelUnpaidOnlineOrdersJob still waits for a payment already being made. */
    public const GRACE_MINUTES = 10;

    /** The end of the time to pay at the checkout, when it comes before the usual one; else null. */
    public static function cutAt(Branch $branch, Store $store, string $method, ?CarbonInterface $pickupAt, CarbonInterface $now): ?CarbonInterface
    {
        $ttl = (int) config('orders.unpaid_online_ttl_minutes', 30);
        if ($ttl < 1 || !in_array($method, (array) config('orders.online_payment_methods', []), true)) {
            return null;
        }
        $end = $pickupAt ?? BranchHours::closesAt($branch, $store, $now);

        return $end !== null && $end->lessThan($now->copy()->addMinutes($ttl)) ? $end : null;
    }

    /**
     * Whether the checkout would still take this order, so that its payment may accept it by itself: the store and the
     * branch take orders at all, and the hour is right (a pickup for later: its own time is still to come).
     */
    public static function mayPromise(Order $order, ?CarbonInterface $now = null): bool
    {
        $now ??= now();
        if ($order->channel->isPos()) {
            return true;
        }

        return $order->pickup_at !== null ? !self::switchedOff($order) && $order->pickup_at->greaterThan($now) : !self::isClosed($order, $now);
    }

    /** The store or the branch takes no orders at this moment: switched off, or by its hours. */
    public static function isClosed(Order $order, ?CarbonInterface $now = null): bool
    {
        return self::switchedOff($order) || ($order->branch !== null && BranchHours::opensAt($order->branch, $order->store, $now ?? now()) !== null);
    }

    /**
     * A later pickup the store could be asked about only when its time had gone by: the reason it was not accepted by
     * itself, whether the store was open or not.
     */
    public static function pickupMissed(Order $order): bool
    {
        return $order->pickup_at !== null && $order->store_decides_from !== null && $order->pickup_at->lessThanOrEqualTo($order->store_decides_from);
    }

    /**
     * SQL, for the reports: an order of $table the system ended because the provider gave its money back before the store
     * decided (CancelUnpaidOnlineOrdersJob). Neither the store's cancellation nor an order it failed to accept.
     */
    public static function sqlMoneyWentBack(string $table): string
    {
        return "({$table}.status = 'canceled' and {$table}.store_decides_from is not null and {$table}.cancelled_by is null and coalesce({$table}.cancel_reason, '') = 'other')";
    }

    /** Closed by hand, switched off, suspended or rejected, whatever the hour (CreateOrderAction refuses the same). */
    private static function switchedOff(Order $order): bool
    {
        $store = $order->store;

        return ($order->branch !== null && !BranchHours::works($order->branch))
            || ($store !== null && (!$store->getRawOriginal('is_open') || !$store->is_active || in_array($store->status, [StoreStatus::SUSPENDED, StoreStatus::REJECTED], true)));
    }

    /** From when the store can be expected to answer: its opening, or now when it is not the hour that closes it. */
    public static function decidesFrom(Order $order, ?CarbonInterface $now = null): CarbonInterface
    {
        $now ??= now();

        return ($order->branch !== null ? BranchHours::opensAt($order->branch, $order->store, $now) : null) ?? $now;
    }

    /** "09:00" on the store's clock while the store that has to decide is still closed by its hours; else null. */
    public static function opensAt(Order $order): ?string
    {
        $from = $order->store_decides_from;

        return $from !== null && $from->isFuture() ? CarbonImmutable::instance($from)->setTimezone(StoreTimezone::of($order->store))->format('H:i') : null;
    }
}
