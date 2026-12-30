<?php

namespace App\Listeners;

use App\Domain\Courier\Notify\CourierCards;
use App\Enums\OrderType;
use App\Events\OrderCancelled;
use App\Events\OrderStatusUpdated;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Phase 7, K1-S2: every move of a delivery order in a store with the courier app: the Telegram cards of couriers who no
 * longer carry it lose the customer's details (CourierCards); in any store, an order its staff sent off themselves (SelfDelivery). After the commit; the edit itself is a queued job.
 */
class RewriteCourierCards implements ShouldHandleEventsAfterCommit
{
    public function handle(OrderStatusUpdated|OrderCancelled $event): void
    {
        $order = $event->order;
        if ($order->order_type === OrderType::DELIVERY && ($order->self_by !== null || CourierCards::applies((int) $order->store_id))) {
            rescue(fn () => app(CourierCards::class)->orderMoved((int) $order->id));
        }
    }
}
