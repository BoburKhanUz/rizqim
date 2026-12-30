<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Enums\ReturnResult;
use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Notify\CustomerCourier;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.2): the moves of a delivery that change neither the order's status nor its
 * courier (3, 6, 8, 10, 12 and the confirmation of a hand-over), and the decline (4). accept() and decline() take the
 * order's lock themselves; the others are the steps of a sync op, already inside it.
 */
class DeliveryMoves
{
    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryWriter $writer,
        private readonly DeliveryHandBack $handBack,
        private readonly DeliveryAdoption $adoption,
        private readonly DeliveryFoods $foods,
    ) {}

    /**
     * Move 3. Accepted already (or further on): the delivery as it is.
     *
     * @throws CourierRefusal
     */
    public function accept(Delivery $delivery, User $courier): Delivery
    {
        return $this->locked($delivery, function (Order $order, Delivery $delivery) use ($courier) {
            if ($delivery->courier_id !== (int) $courier->id || $delivery->state === DeliveryState::CANCELED) {
                throw CourierRefusal::notAssigned();
            }
            if ($delivery->state !== DeliveryState::OFFERED) {
                return $delivery;
            }
            if ($delivery->offer_expires_at === null || $delivery->offer_expires_at->isPast()) {
                throw CourierRefusal::offerExpired();
            }

            $this->writer->save($delivery, [
                'state' => DeliveryState::ACCEPTED,
                'offer_expires_at' => null,
                'accepted_at' => now(),
                'sequence' => $this->writer->nextSequence((int) $courier->id),
            ]);
            app(CustomerCourier::class)->certain($delivery);
            $this->writer->journal($delivery, DeliveryEventType::ACCEPTED, DeliveryEventSource::APP, (int) $courier->id);
            event(new DeliveryUpdated($delivery));

            return $delivery;
        });
    }

    /**
     * Move 4 by the courier: an offer, or an order accepted and not picked up. Declined already: nothing happens.
     *
     * @throws CourierRefusal
     */
    public function decline(Delivery $delivery, User $courier, DeclineReason $reason, ?string $note): void
    {
        $this->locked($delivery, function (Order $order, Delivery $delivery) use ($courier, $reason, $note) {
            if ($delivery->courier_id !== (int) $courier->id) {
                if (DeliveryDecline::query()->where('delivery_id', $delivery->id)->where('courier_id', $courier->id)->exists()) {
                    return;
                }
                throw CourierRefusal::notAssigned();
            }
            if ($delivery->state->hasLeftStore()) {
                throw CourierRefusal::alreadyPickedUp();
            }
            if (!$delivery->state->isBeforePickup()) {
                throw CourierRefusal::notAssigned();
            }
            if (!CourierSettings::forStore((int) $delivery->store_id)->decline_enabled) {
                throw CourierRefusal::declineDisabled();
            }

            DeliveryDecline::record($delivery, (int) $courier->id, $reason, $note);
            $this->handBack->letGo($delivery, DeliveryEventType::DECLINED, $courier);
        });
    }

    /** Move 6: "I am there". */
    public function arrive(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): void
    {
        $point = $op->point();
        $this->writer->save($delivery, [
            'state' => DeliveryState::AT_CUSTOMER,
            'arrived_at' => $op->occurredAt,
            'arrived_far' => filter_var($op->payload['far'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ] + ($point !== null ? [
            'arrived_lat' => $point['lat'],
            'arrived_lng' => $point['lng'],
            'arrived_distance_m' => DeliveryWriter::metresFromDropoff($order, $point),
        ] : []));
        $this->writer->journal($delivery, DeliveryEventType::ARRIVED, DeliveryEventSource::APP, (int) $courier->id, $op);
        event(new DeliveryUpdated($delivery));
    }

    /** Move 6 after the end: the journal only. */
    public function arriveLate(Delivery $delivery, User $courier, DeliveryOp $op): void
    {
        $this->writer->journal($delivery, DeliveryEventType::ARRIVED, DeliveryEventSource::APP, (int) $courier->id, $op, ['late' => true]);
    }

    /** Move 8: the food stays with the courier, the staff decide (try again, cancel). */
    public function fail(Order $order, Delivery $delivery, User $courier, FailReason $reason, DeliveryOp $op): void
    {
        $note = $op->payload['note'] ?? null;
        $this->writer->save($delivery, [
            'state' => DeliveryState::FAILED,
            'failed_at' => $op->occurredAt,
            'returned_at' => null,
            'fail_reason' => $reason,
            'fail_note' => is_string($note) && trim($note) !== '' ? $note : null,
        ] + DeliveryWriter::donePoint($order, $op));
        $calls = $op->payload['call_attempts'] ?? null;
        $this->writer->journal($delivery, DeliveryEventType::FAILED, DeliveryEventSource::APP, (int) $courier->id, $op, ['reason' => $reason->value] + ($calls !== null ? ['call_attempts' => (int) $calls] : []));
        event(new DeliveryUpdated($delivery));
        $this->notifier()?->deliveryFailed($delivery);
    }

    /**
     * Moves 10 and 12: the courier says the food is back. A failed delivery stays failed (the staff decide); of a
     * cancelled one nothing is left to do. `cash_held_*` stays until the staff say they have the food (5.4).
     */
    public function giveBack(Delivery $delivery, User $courier, DeliveryOp $op): void
    {
        $this->writer->save($delivery, ['returned_at' => $op->occurredAt, 'return_pending' => false]);
        $this->writer->journal($delivery, DeliveryEventType::RETURNED, DeliveryEventSource::APP, (int) $courier->id, $op, [], (int) $courier->id);
        event(new DeliveryUpdated($delivery));
        app(CourierShifts::class)->settle((int) $courier->id, (int) $delivery->store_id);
    }

    /**
     * Move 13, confirmed: the new courier has the food in hand. $op may be the filled step of a later action. K2: an online
     * one may be refused (409 `cash_limit`), as a pickup.
     *
     * @throws OrderTransitionException
     */
    public function takeOver(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): void
    {
        $former = $delivery->handoverFromId();
        $word = $this->foods->toldBy($delivery, (int) $courier->id, $op->saidAt(), !$op->filled);
        if ($op->filled && $word->writtenOff) {
            // They go on without having said that they took any food, and the last they had is written off as theirs: found, or another
            // one? It is not put into their hands a second time; asked when it is delivered (CourierDeliveryTracker::deliver)
            $this->writer->save($delivery, ['handover_pending' => false]);

            return;
        }
        app(CourierCashBook::class)->beforePickup($order, $delivery, (int) $courier->id, $op, false);
        $goods = $this->writer->goodsWith($order, $delivery, (int) $courier->id);
        $theirs = $former !== null && $word->othersStays ? (string) $delivery->cash_held_amount : null;
        if ($theirs !== null) {
            // Taken before the holder had theirs: two foods are out, and the row has room for one
            $goods['food_no'] = DeliveryFoods::last($delivery) + 1;
        } elseif ($delivery->cash_held_by === null && !$word->writtenOff) {
            $goods['food_no'] = $this->foods->taken($delivery, (int) $courier->id, $word);
        }
        $this->writer->save($delivery, ['handover_pending' => false, 'picked_up_at' => $op->occurredAt] + $goods);
        $this->writer->journal($delivery, DeliveryEventType::PICKED_UP, DeliveryEventSource::APP, (int) $courier->id, $op, ['handover' => true]);
        event(new DeliveryUpdated($delivery));
        if ($former !== null) {
            event(new DeliveryReleased($delivery, $former));
        }
        if ($former !== null && $theirs !== null) {
            app(CourierCashBook::class)->closedUnseen($delivery, $former, $theirs);
        }
    }

    /**
     * A `picked_up` that came after the cancellation: the order stays cancelled, but the food is with this courier. Not where the staff
     * have had it back, or written it off, since: then it is not in their hands again, and nobody is asked for it twice. On a cancelled
     * order nothing is cooked, so what a courier takes after a loss is the lost food, unless they were given the order after it.
     */
    public function tookCancelledFood(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): void
    {
        $former = $delivery->cash_held_by;
        if ($former === (int) $courier->id) {
            return;
        }
        $word = $this->foods->toldBy($delivery, (int) $courier->id, $op->saidAt(), $former === null);
        if ($former !== null ? $word->othersStays : $this->foods->isBackSince($delivery, (int) $courier->id, $word->food, $op->saidAt())) {
            return;
        }
        // The food is out whatever the limit says
        app(CourierCashBook::class)->beforePickup($order, $delivery, (int) $courier->id, $op->filled(), false);
        $this->writer->save($delivery, ['return_pending' => true, 'picked_up_at' => $op->occurredAt]
            + ($former === null ? ['food_no' => $this->foods->taken($delivery, (int) $courier->id, $word)] : []) + $this->writer->goodsWith($order, $delivery, (int) $courier->id));
        $this->writer->journal($delivery, DeliveryEventType::PICKED_UP, DeliveryEventSource::APP, (int) $courier->id, $op, ['late' => true], (int) $courier->id);
        event(new DeliveryUpdated($delivery));
        if ($former !== null) {
            event(new DeliveryReleased($delivery, $former));
        }
    }

    /**
     * Move 9 (K1-S2): the staff send the courier again: the same food, the same courier, the door still to come.
     */
    public function retry(Delivery $delivery, User $staff): void
    {
        $this->writer->save($delivery, [
            'state' => DeliveryState::PICKED_UP,
            'arrived_at' => null,
            'arrived_far' => false,
            'failed_at' => null,
            'fail_reason' => null,
            'fail_note' => null,
            // Where the failure was: the next try has a point of its own
            'done_lat' => null,
            'done_lng' => null,
            'done_accuracy_m' => null,
            'dropoff_distance_m' => null,
        ]);
        $this->writer->journal($delivery, DeliveryEventType::RETRIED, DeliveryEventSource::DISPATCH, (int) $staff->id);
        event(new DeliveryUpdated($delivery));
        $this->notifier()?->assigned($delivery);
    }

    /**
     * K2: given again to the courier it is with, who has no food of it any more (written off as lost, or back in the store): an assignment as
     * to any other courier on the way. They say when they have food, and are asked about their cash limit then.
     */
    public function giveAgain(Delivery $delivery, User $staff): void
    {
        $this->writer->save($delivery, ['handover_pending' => true, 'self' => $delivery->self] + $this->writer->given((int) $delivery->courier_id, (int) $staff->id));
        app(CustomerCourier::class)->certain($delivery);
        $this->writer->journal($delivery, DeliveryEventType::ASSIGNED, DeliveryEventSource::DISPATCH, (int) $staff->id);
        event(new DeliveryUpdated($delivery));
        $this->notifier()?->assigned($delivery);
        app(CourierShifts::class)->lockOpen((int) $delivery->courier_id, (int) $delivery->store_id);
    }

    /**
     * Move 12 and 5.4 (K1-S2): the staff have the food of a failed or cancelled delivery. Only this lets go of the courier
     * who held it (`cash_held_*`), whether or not the courier said they brought it back. $note: the staff's words. K2: `lost`
     * closes the delivery the same way, once CourierCashBook::lost() has booked it.
     */
    public function confirmReturn(Delivery $delivery, User $staff, ?string $note = null, ReturnResult $result = ReturnResult::RECEIVED): void
    {
        $holder = $delivery->cash_held_by ?? $delivery->courier_id;
        $this->writer->save($delivery, [
            'returned_at' => $delivery->returned_at ?? now(),
            'return_pending' => false,
            'handover_pending' => false,
            'cash_held_by' => null,
            'cash_held_amount' => null,
        ] + ($result === ReturnResult::LOST ? ['food_no' => DeliveryFoods::last($delivery), 'food_gone_at' => now()] : []));
        $this->writer->journal($delivery, DeliveryEventType::RETURN_CONFIRMED, DeliveryEventSource::DISPATCH, (int) $staff->id, null,
            ['result' => $result->value] + (filled($note) ? ['note' => $note] : []), $holder);
        event(new DeliveryUpdated($delivery));
        if ($holder !== null && $holder !== $delivery->courier_id) {
            event(new DeliveryReleased($delivery, $holder));
        }

        // The lower courier id first, as every move that touches two shifts
        $couriers = array_unique(array_filter([$holder, $delivery->courier_id]));
        sort($couriers);
        foreach ($couriers as $courierId) {
            app(CourierShifts::class)->settle($courierId, (int) $delivery->store_id);
        }
    }

    /**
     * $work with the order's row locked, then the delivery's, both fresh; a delivery its order left behind while the app
     * was off is brought in line first (whoever it named then has no say in it).
     *
     * @template T
     *
     * @param  \Closure(Order, Delivery): T  $work
     * @return T
     */
    private function locked(Delivery $delivery, \Closure $work): mixed
    {
        $order = Order::query()->whereKey($delivery->order_id)->firstOrFail();

        return $this->orders->locked($order, fn (Order $locked) => $work($locked, $this->adoption->adopt($locked) ?? throw CourierRefusal::notFound()));
    }

    private function notifier(): ?CourierNotifier
    {
        return app()->bound(CourierNotifier::class) ? app(CourierNotifier::class) : null;
    }
}
