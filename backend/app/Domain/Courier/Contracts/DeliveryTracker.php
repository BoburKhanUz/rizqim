<?php

namespace App\Domain\Courier\Contracts;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 5.2 "Qoidalar", risk X6): the delivery side of an order's move. Every client (Mini App,
 * Telegram, the panel, the courier app's sync, the system) changes an order's status through
 * OrderStatusService::transition; the tracker is how the `deliveries` row follows it (K1) and how the courier's money
 * follows it (K2), in the same transaction and under the order's row lock.
 *
 * Wave K0 defines the contract and the call; nothing is bound to it yet (K1 binds its implementation). transition()
 * calls the tracker only when one is bound AND the order's store has the `courier_app` flag: with the flag off, and
 * for every store until K1, a move does exactly what it did before and reads nothing more.
 *
 * Both hooks get every real move of every order of such a store (a repeated request, the no-op, calls neither): any
 * status change, a cancellation or rejection by any path, a courier assigned or changed, a release
 * (OrderStatusService::releaseCourier) and a hand-over on the way (`reassign_on_the_way`). The tracker decides what
 * concerns it (a pickup order has no delivery).
 *
 * A move of the delivery that changes neither the order's status nor its courier (accepted, arrived, failed, returned,
 * tried again: 5.2 moves 3, 6, 8, 9, 10, 12) is that no-op and never reaches the hooks: its owner runs it inside
 * OrderStatusService::locked(), which takes the same order row lock first.
 *
 * What the tracker cannot do is choose the courier: a move without a named courier gets the least loaded one of the
 * branch (`$move->courierAutoPicked`), and guard() refuses it when that is not good enough.
 *
 * Lock order (5.4): the order row is locked when the hooks run; a tracker locks the courier's cash account next, the
 * shift last, never the other way round.
 */
interface DeliveryTracker
{
    /**
     * Before anything of the move is written: `$move->order` is still as it was (status `$move->from`, the courier
     * `$move->previousCourierId`). The tracker may refuse the move by throwing an
     * App\Services\Order\OrderTransitionException (e.g. 409 `not_ready`): nothing was written, the
     * caller gets that answer (the exception's `data` goes to the client with its reason). It should write nothing
     * itself: OrderStatusService::deliveryRefuses asks it, outside a transaction and without the lock, what a client
     * should not offer. On a cancellation it may call `$move->withholdRestock()`: the food is gone, nothing goes back to stock.
     *
     * @throws \App\Services\Order\OrderTransitionException
     */
    public function guard(DeliveryMove $move): void;

    /**
     * After the order row, its assignment and its status history are written (the same `$move`; its order now has the
     * new status and courier), before the order's events are dispatched (they go out after the commit). What the
     * tracker writes commits or rolls back with the move; an exception it lets out rolls the whole move back.
     * Here, not in guard(), a pickup above the courier's cash limit is refused (409 `cash_limit`,
     * CourierCashBook::beforePickup): it needs the account's lock, and "on its way" must stay on the staff's screen.
     */
    public function record(DeliveryMove $move): void;
}
