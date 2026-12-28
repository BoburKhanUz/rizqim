<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\OrderAlertService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionResult;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.2, move 4): a courier lets go of a delivery before the pickup. Where it goes is
 * the DeliveryDispatcher's to say; without one (until K1-S2) it goes back to the store.
 */
class DeliveryHandBack
{
    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryAdoption $adoption,
    ) {}

    /**
     * @param  DeliveryEventType  $cause  DECLINED, OFFER_EXPIRED or RELEASED: what the journal says
     */
    public function letGo(Delivery $delivery, DeliveryEventType $cause, ?User $actor): void
    {
        if (app()->bound(DeliveryDispatcher::class)) {
            app(DeliveryDispatcher::class)->passOn($delivery, $cause, $actor);

            return;
        }
        $this->release($delivery, $cause, $actor);
    }

    /**
     * Back to the store: the order has no courier any more. When the kitchen had finished it while the courier waited,
     * nobody has heard "ready" yet: the staff's alert goes out now (after the commit), as the caller of a release owes.
     * For the dispatcher too, when nobody is left to offer the order to, and for the staff ($source DISPATCH).
     */
    public function release(Delivery $delivery, DeliveryEventType $cause, ?User $actor, ?DeliveryEventSource $source = null): OrderTransitionResult
    {
        $order = Order::query()->whereKey($delivery->order_id)->firstOrFail();
        $result = $this->orders->releaseCourier($order, $actor, array_filter([CourierDeliveryTracker::CAUSE => $cause, CourierDeliveryTracker::SOURCE => $source]));
        if ($result->changed && !$result->quiet) {
            DB::afterCommit(fn () => app(OrderAlertService::class)->statusChanged($result->order, $result->order->status->value));
        }

        return $result;
    }

    /**
     * The courier's shift ends: whatever of this delivery is still theirs and was not picked up goes back. $offersOnly: not
     * what they have accepted, also when that was a moment ago.
     */
    public function shiftEnded(Delivery $delivery, int $courierId, bool $offersOnly = false): void
    {
        $order = Order::query()->whereKey($delivery->order_id)->firstOrFail();
        $this->orders->locked($order, function (Order $locked) use ($courierId, $offersOnly) {
            // As the order says: one given to somebody else while the app was off is not this courier's to give back
            $current = $this->adoption->adopt($locked);
            if ($current !== null && $current->courier_id === $courierId && ($offersOnly ? $current->state === DeliveryState::OFFERED : $current->state->isBeforePickup())) {
                $this->letGo($current, DeliveryEventType::RELEASED, null);
            }
        });
    }
}
