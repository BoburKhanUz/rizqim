<?php

namespace App\Jobs;

use App\Domain\Fleet\FleetLine;
use App\Features\Features;
use App\Models\Order;
use App\Services\Admin\Orders\AdminOrderQuery;
use App\Services\Notifications\OrderAlertService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4.3): a delivery order that has been ready for AFTER_MINUTES with nobody
 * to carry it is told to the managers and the owner of a store with `self_delivery`, once per order (`ready_alert_at`).
 * What the RIZQIM team sees after ten minutes is NoCourierOrdersSource, of the same orders. Not queued: it runs inside the
 * scheduler, needing no queue worker.
 */
class ReadyWaitingJob
{
    use Dispatchable;

    public const AFTER_MINUTES = 5;

    /** An older one is a forgotten row, not food that gets cold: after a stopped scheduler nobody is told of the whole day */
    private const NOT_AFTER_MINUTES = 60;

    public function handle(OrderAlertService $alerts, AdminOrderQuery $orders): void
    {
        $this->waiting($orders)->chunkById(200, function ($page) use ($alerts, $orders) {
            $stores = array_flip(Features::enabledAmong(Features::SELF_DELIVERY, $page->map(fn (Order $order) => (int) $order->store_id)->all()));
            $since = Features::switchedAt(Features::SELF_DELIVERY, array_keys($stores));
            foreach ($page as $order) {
                // What was ready before the store switched it on is not told: all of it would come at once
                if (FleetLine::isWithRizqim($order) || !isset($stores[(int) $order->store_id]) || !$this->isDue($order) || $this->readyAt($order)->lt($since[(int) $order->store_id] ?? $this->readyAt($order))) {
                    continue;
                }
                // Marked under the order's lock first: whoever else runs, or whatever fails below, it is never told twice
                $told = rescue(fn () => DB::transaction(function () use ($order, $orders) {
                    $locked = $this->waiting($orders)->whereKey($order->id)->lockForUpdate()->first();
                    if ($locked === null || !$this->isDue($locked)) {
                        return null;
                    }
                    // Nothing about the order changed: a list that reads by `updated_at` is not asked to read it again
                    Order::withoutTimestamps(fn () => $locked->update(['ready_alert_at' => now()]));

                    return $locked;
                }));
                if ($told !== null) {
                    rescue(fn () => $alerts->readyWaits($told, max(self::AFTER_MINUTES, (int) $this->readyAt($order)->diffInMinutes(now()))));
                }
            }
        }, 'orders.id', 'id');
    }

    /** @return Builder<Order> */
    private function waiting(AdminOrderQuery $orders): Builder
    {
        return $orders->whereReadyWithoutCourier($orders->base())->whereNull('orders.ready_alert_at');
    }

    private function isDue(Order $order): bool
    {
        $since = $this->readyAt($order);

        return $since->lte(now()->subMinutes(self::AFTER_MINUTES)) && $since->gt(now()->subMinutes(self::NOT_AFTER_MINUTES));
    }

    private function readyAt(Order $order): Carbon
    {
        return Carbon::parse($order->getAttribute('sla_ready_at'));
    }
}
