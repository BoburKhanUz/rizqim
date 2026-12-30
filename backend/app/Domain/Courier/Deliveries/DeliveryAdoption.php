<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Delivery\SelfDelivery;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\OrderAssignment;

/**
 * Risk X15 (docs/PHASE7_PLAN.md section 10): the delivery catches up with an order that moved while the store had the
 * courier app switched off (the tracker is not called then): it had its courier before the app was on, was given to
 * another one, taken from its courier, delivered or cancelled. The order's own status and courier say what is true: the
 * former courier keeps nothing of it (the customer, the cash, a shift that waits for it). The journal lines are `legacy`.
 * A delivery that agrees with its order is left alone, and so is a finished one.
 */
class DeliveryAdoption
{
    public function __construct(private readonly DeliveryWriter $writer) {}

    /**
     * The delivery of a locked order, brought in line with it. Null: there is none and nothing to deliver yet (the order
     * is with nobody), or it is no delivery order.
     */
    public function adopt(Order $order): ?Delivery
    {
        $delivery = $this->writer->of($order);
        if ($order->order_type !== OrderType::DELIVERY || $delivery?->state->isFinal()) {
            return $delivery;
        }
        $courierId = $order->courier_id !== null ? (int) $order->courier_id : null;
        $inHand = $courierId !== null && $order->status->isWithCourier();
        if ($delivery === null) {
            return $inHand ? $this->take($order, $this->make($order), $courierId) : null;
        }

        $former = $delivery->courier_id;
        if ($inHand) {
            if ($former !== $courierId) {
                $this->take($order, $delivery, $courierId);
            } elseif ($delivery->state->isBeforePickup() && $order->status !== OrderStatus::COURIER_ASSIGNED) {
                $this->away($order, $delivery, $courierId);
            }
        } elseif ($order->status->isCancellation() || ($courierId !== null && in_array($order->status, [OrderStatus::DELIVERED, OrderStatus::REFUNDED], true))) {
            $this->close($order, $delivery, $courierId);
        } elseif ($delivery->state !== DeliveryState::RELEASED && !$this->waitsForTheOrder($order, $delivery)) {
            $this->release($delivery);
        }
        if ($former !== null && ($former !== $delivery->courier_id || $delivery->state->isFinal())) {
            $this->leave($delivery, $former);
        }

        return $delivery;
    }

    /**
     * A RIZQIM courier has it, or was offered it, and the order does not say so yet: they are looked for while the kitchen works,
     * the order gets its courier with the acceptance (FleetAssignments). Nothing to bring in line.
     */
    private function waitsForTheOrder(Order $order, Delivery $delivery): bool
    {
        return $delivery->courier_kind === CourierKind::FLEET && $delivery->state->isBeforePickup() && $order->courier_id === null
            && in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY], true);
    }

    /** The order is with this courier: so is its delivery, as far on as the order is. */
    private function take(Order $order, Delivery $delivery, int $courierId): Delivery
    {
        $former = $delivery->courier_id;
        $away = $order->status !== OrderStatus::COURIER_ASSIGNED;
        [$holder, $held] = [$delivery->cash_held_by, (string) $delivery->cash_held_amount];
        // Sent off while the app was away by the very person who carries it: goodsWith() below asks the row
        $was = (bool) $delivery->self;
        $delivery->self = $away && (int) $order->self_by === $courierId;
        $this->writer->save($delivery, ($delivery->self ? ['confirm_mode' => ConfirmationMode::NONE] : ($was ? ['confirm_mode' => $this->confirmation($order)] : [])) + [
            'branch_id' => $order->branch_id,
            'courier_id' => $courierId,
            'courier_kind' => CourierKind::OWN,
            'state' => $away ? DeliveryState::PICKED_UP : DeliveryState::ACCEPTED,
            'offer_expires_at' => null,
            'handover_pending' => false,
            'code_attempts' => 0,
            'assigned_by' => $this->assigner($order, $courierId),
            'assigned_at' => now(),
            'accepted_at' => now(),
            'picked_up_at' => $away ? now() : null,
            'arrived_at' => null,
            'failed_at' => null,
            'returned_at' => null,
            'fail_reason' => null,
            'fail_note' => null,
            'sequence' => $this->writer->nextSequence($courierId),
        ] + ($away ? $this->writer->goodsWith($order, $delivery, $courierId) : ['cash_held_by' => null, 'cash_held_amount' => null]));
        $this->letGo($delivery, $holder, $held);
        if ($former !== null) {
            $this->writer->journal($delivery, DeliveryEventType::REASSIGNED, DeliveryEventSource::LEGACY, null, null, ['from' => $former, 'to' => $courierId, 'on_the_way' => $away], $former);
        }
        $this->writer->journal($delivery, DeliveryEventType::ASSIGNED, DeliveryEventSource::LEGACY, null);
        if ($away) {
            $this->writer->journal($delivery, DeliveryEventType::PICKED_UP, DeliveryEventSource::LEGACY, null, null, ['filled' => true]);
        }

        return $delivery;
    }

    /** The same courier left with the food. */
    private function away(Order $order, Delivery $delivery, int $courierId): void
    {
        $this->writer->save($delivery, [
            'state' => DeliveryState::PICKED_UP,
            'offer_expires_at' => null,
            'accepted_at' => $delivery->accepted_at ?? now(),
            'picked_up_at' => now(),
        ] + $this->writer->goodsWith($order, $delivery, $courierId));
        $this->writer->journal($delivery, DeliveryEventType::PICKED_UP, DeliveryEventSource::LEGACY, null, null, ['filled' => true]);
    }

    /** The order is over: so is its delivery, and it was the order's courier who ended it. */
    private function close(Order $order, Delivery $delivery, ?int $courierId): void
    {
        $delivered = !$order->status->isCancellation();
        $former = $delivery->courier_id;
        $moved = $former !== $courierId;
        $onTheWay = $delivery->isOnTheWay();
        $left = !$delivered && $this->isWithSender($order, $delivery);
        [$holder, $held] = [$delivery->cash_held_by, (string) $delivery->cash_held_amount];
        $this->writer->save($delivery, [
            'courier_id' => $courierId,
        ] + ($moved ? ['courier_kind' => CourierKind::OWN] : []) + [
            'state' => $delivered ? DeliveryState::DELIVERED : DeliveryState::CANCELED,
            // What another courier did with the food while the app was off nobody knows
            'return_pending' => !$delivered && !$moved && $onTheWay && !$left,
            'handover_pending' => false,
            'offer_expires_at' => null,
            'ended_at' => now(),
        ] + ($delivered ? ['completed_at' => now()] : []) + ($delivered || $moved || $left ? ['cash_held_by' => null, 'cash_held_amount' => null] : []));
        if (!$left) {
            $this->letGo($delivery, $holder, $held);
        }
        if ($moved && $former !== null && $courierId !== null) {
            $this->writer->journal($delivery, DeliveryEventType::REASSIGNED, DeliveryEventSource::LEGACY, null, null, ['from' => $former, 'to' => $courierId, 'on_the_way' => $onTheWay], $former);
        }
        $this->writer->journal($delivery, $delivered ? DeliveryEventType::DELIVERED : DeliveryEventType::CANCELED, DeliveryEventSource::LEGACY, null, null, ['filled' => true]);
    }

    /**
     * Whether the food is with whoever sent the order off themself (SelfDelivery), given to a courier since or not: nobody asks
     * them to bring it back in an app they do not have, and nothing of it is on their account.
     */
    public function isWithSender(Order $order, Delivery $delivery): bool
    {
        return $delivery->self || ($delivery->cash_held_by !== null && (int) $order->self_by === $delivery->cash_held_by);
    }

    /** The order is nobody's: the row waits for its next assignment, as after CourierDeliveryTracker::release(). */
    private function release(Delivery $delivery): void
    {
        $former = $delivery->courier_id;
        [$holder, $held] = [$delivery->cash_held_by, (string) $delivery->cash_held_amount];
        $this->writer->save($delivery, [
            'state' => DeliveryState::RELEASED,
            'courier_id' => null,
            'courier_kind' => CourierKind::OWN,
            'offer_expires_at' => null,
            'handover_pending' => false,
            'assigned_by' => null,
            'assigned_at' => null,
            'accepted_at' => null,
            'picked_up_at' => null,
            'arrived_at' => null,
            'failed_at' => null,
            'returned_at' => null,
            'fail_reason' => null,
            'fail_note' => null,
            'sequence' => 0,
            'cash_held_by' => null,
            'cash_held_amount' => null,
        ]);
        $this->letGo($delivery, $holder, $held);
        $this->writer->journal($delivery, DeliveryEventType::RELEASED, DeliveryEventSource::LEGACY, null, null, [], $former);
    }

    /** K2: $holder had the food on paper, and nobody has now: what became of it, or of its cash, a person must say (I-12). */
    private function letGo(Delivery $delivery, ?int $holder, string $held): void
    {
        if ($holder !== null && $delivery->cash_held_by === null) {
            app(CourierCashBook::class)->closedUnseen($delivery, $holder, $held);
        }
    }

    /**
     * What the former courier still had of it: their app drops the delivery, and a shift that waited for it
     * (`needs_reassign`) ends. After the commit: the shift is the last lock of a move (5.4), and this is its first step.
     */
    private function leave(Delivery $delivery, int $former): void
    {
        if ($former !== $delivery->courier_id) {
            event(new DeliveryReleased($delivery, $former));
        }
        app(CourierShifts::class)->settleLater($former, (int) $delivery->store_id);
    }

    /**
     * Who chose this courier by hand (their assignment says so, also when a newer one has just replaced it); null: the
     * system did, and wrote the courier's own id.
     */
    private function assigner(Order $order, int $courierId): ?int
    {
        $by = OrderAssignment::query()->where('order_id', $order->id)->where('courier_id', $courierId)->orderByDesc('id')->value('assigned_by');

        return $by !== null && (int) $by !== $courierId ? (int) $by : null;
    }

    /** The confirmation the store asks for now. */
    public function confirmation(Order $order): ConfirmationMode
    {
        return app()->bound(DeliveryConfirmation::class) ? app(DeliveryConfirmation::class)->modeFor($order) : ConfirmationMode::NONE;
    }

    /** An unsaved delivery of the order, with the confirmation the store asks for now. Every delivery is made here. */
    public function make(Order $order): Delivery
    {
        return new Delivery([
            'store_id' => $order->store_id,
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'courier_kind' => CourierKind::OWN,
            'self' => false,
            'confirm_mode' => $this->confirmation($order),
            'offers_count' => 0,
            'code_attempts' => 0,
            'cash_to_collect' => DeliveryWriter::cashToCollect($order)->toString(),
        ]);
    }
}
