<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Enums\OrderAlertAckReason;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3): what the order's own status history says about its alert: nothing yet, answered (by
 * whom, when, how), or void. Read from the database after the move committed, never from the event: whoever closes the
 * alert (the listener, or the next ring when the listener failed) comes to the same answer.
 *
 *  - the store's own person moved it: answered. Accepted or rejected (kind accept); seen, or rejected (kind seen);
 *  - the customer cancelled, the payment ran out, RIZQIM's centre stepped in: void;
 *  - the system accepted an order that waited for a decision: answered by nobody (`system`). Its accepting a paid order
 *    is what OPENED an alert of kind seen, and never closes it.
 */
final readonly class OrderOutcome
{
    private function __construct(
        public OrderAlertState $state,
        public ?OrderAlertAckReason $reason = null,
        public ?int $userId = null,
        public ?CarbonInterface $at = null,
        public ?OrderAlertAckVia $via = null,
    ) {}

    public static function void(): self
    {
        return new self(OrderAlertState::VOID);
    }

    public static function seenBy(User $user, OrderAlertAckVia $via): self
    {
        return new self(OrderAlertState::ACKED, OrderAlertAckReason::SEEN, (int) $user->id, now(), $via);
    }

    /**
     * Null while the order still waits for what the alert asks. $via: from where the request that moved it came.
     */
    public static function of(OrderAlert $alert, ?Order $order, OrderAlertAckVia $via = OrderAlertAckVia::UNKNOWN): ?self
    {
        if ($order === null) {
            return self::void();
        }
        $waits = $alert->kind === OrderAlertKind::SEEN ? OrderStatus::ACCEPTED : OrderStatus::NEW;
        if ($order->status === $waits) {
            return null;
        }

        $move = self::firstMoveOutOf($waits, $order);
        $to = $move !== null ? $move->status : $order->status;
        $person = $move?->user_id !== null ? User::find($move->user_id) : null;

        if ($to === OrderStatus::REFUNDED || ($person !== null && !self::isOfTheStore($person, $order))) {
            return self::void();
        }
        if ($to->isCancellation()) {
            return $person === null ? self::void() : new self(OrderAlertState::ACKED, OrderAlertAckReason::REJECTED, (int) $person->id, $move->created_at, $via);
        }

        return new self(
            OrderAlertState::ACKED,
            $alert->kind === OrderAlertKind::SEEN ? OrderAlertAckReason::SEEN : OrderAlertAckReason::ACCEPTED,
            $person !== null ? (int) $person->id : null,
            $move?->created_at,
            $person !== null ? $via : OrderAlertAckVia::SYSTEM,
        );
    }

    /** The move that ended the waiting: the first one after the order entered $waits. */
    private static function firstMoveOutOf(OrderStatus $waits, Order $order): ?OrderStatusHistory
    {
        $rows = OrderStatusHistory::query()->where('order_id', $order->id)->orderBy('id')->get();
        $entered = $rows->first(fn (OrderStatusHistory $row) => $row->status === $waits);

        return $rows->first(fn (OrderStatusHistory $row) => $row->status !== $waits && ($entered === null || $row->id > $entered->id));
    }

    /** A member of the store's staff acting as such (not a customer who happens to work there cancelling their own order). */
    private static function isOfTheStore(User $person, Order $order): bool
    {
        return $person->role->isStoreStaff()
            && (int) $person->store_id === (int) $order->store_id
            && !((int) $person->id === (int) $order->user_id && $order->cancel_reason === CancelReason::CUSTOMER_REQUEST);
    }
}
