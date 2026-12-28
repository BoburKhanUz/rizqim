<?php

namespace App\Domain\Courier\Contracts;

use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 5.2 moves 1, 2, 4; K1-S2 implements and binds it in CourierServiceProvider):
 * who an order is offered to, and where a delivery goes when its courier lets go of it before the pickup.
 *
 * Callers: the DeliveryTracker and the decline handler and the courier's own shift end (K1-S1), the offer expiry job,
 * the forced shift end and POST /dispatch/deliveries/{uuid}/reassign (K1-S2). Only for a store with the
 * `courier_app` flag.
 *
 * It never writes a `deliveries` row itself: it moves the ORDER (OrderStatusService::transition with a `courier_id`,
 * or ::releaseCourier), and the DeliveryTracker writes the delivery inside that move. So the rule of 5.2 holds: one
 * writer of `deliveries`, under the order's row lock.
 */
interface DeliveryDispatcher
{
    /**
     * Who may get this order now, best first: on shift before off shift, then those of the order's branch or of none
     * before another branch's, then the fewest orders in hand. From
     * OrderStatusService::assignableStaff($order->store_id, $assigner): couriers, and the managers and owners who
     * stand in. Never: a blocked member of staff, one who already carries the store's `max_active`, one with a
     * delivery_declines row for this order whatever its reason (they declined it, or let its offer run out:
     * `no_answer`), or one of $except.
     *
     * Reads only.
     *
     * @param  list<int>  $except  user ids to leave out (the courier who is letting go)
     * @return Collection<int, User>
     */
    public function candidates(Order $order, ?User $assigner = null, array $except = []): Collection;

    /**
     * The first of candidates() for the delivery's order who is on shift and may deliver for its branch by themselves
     * (never a manager of another branch), leaving out its current courier; null when nobody is left
     * or the order was already offered config('courier.offers.max_per_order') times (deliveries.offers_count).
     */
    public function next(Delivery $delivery): ?User;

    /**
     * The delivery's courier lets go of it before the pickup (states offered and accepted only; anything else is
     * returned untouched). What happens next depends on who chose that courier:
     *
     * - `assigned_by` null, chosen automatically: the order goes to next() as a new offer (at most
     *   config('courier.offers.max_per_order') in all) or, with nobody left, is released.
     * - `assigned_by` set, chosen by hand: released at once, never passed on: the staff decide again (5.2).
     *
     * Released: OrderStatusService::releaseCourier, the delivery becomes `released` and the staff are told
     * (CourierNotifier::offersExhausted). `assigned_by` is the tracker's to write at every assignment: null when the
     * dispatcher offered the order itself or DeliveryMove::$courierAutoPicked, else the actor of the move.
     *
     * $cause is what the journal says of the courier who let go: DECLINED or OFFER_EXPIRED (the caller has already
     * written the delivery_declines row through DeliveryDecline::record: the courier's reason, or `no_answer` by
     * ExpireDeliveryOffers), or RELEASED (staff, shift end, sign-out). The implementation hands it
     * to the move as the option `delivery_cause` (DeliveryMove::$options), where the tracker reads it.
     *
     * Takes the order's row lock itself (through the order service); it may be called inside
     * OrderStatusService::locked() of the same order or outside any transaction. Returns the delivery as it is after
     * the move.
     *
     * @param  User|null  $actor  who caused it: the courier, a member of staff, or null for the system
     */
    public function passOn(Delivery $delivery, DeliveryEventType $cause, ?User $actor = null): Delivery;
}
