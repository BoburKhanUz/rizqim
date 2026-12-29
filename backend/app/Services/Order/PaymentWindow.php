<?php

namespace App\Services\Order;

use App\Domain\Delivery\ZoneResolver;
use App\Domain\Marketplace\BranchHours;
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

    public function __construct(
        private readonly ZoneResolver $zones,
    ) {}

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

    /** Whether the store takes orders at this moment, so that a payment may accept the order by itself. */
    public function mayPromise(Order $order, ?CarbonInterface $now = null): bool
    {
        $now ??= now();
        if ($order->channel->isPos()) {
            return true;
        }
        if ($order->pickup_at !== null) {
            return $order->pickup_at->greaterThan($now);
        }
        $store = $order->store;
        $branch = $order->branch;

        return $store === null || $branch === null
            || ((bool) $store->getRawOriginal('is_open') && $this->zones->isBranchOpen($branch, $now, $store));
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
