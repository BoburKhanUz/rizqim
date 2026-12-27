<?php

namespace App\Domain\Courier\Contracts;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

/**
 * One move of an order as OrderStatusService::transition hands it to the DeliveryTracker: the same object for guard()
 * (before the move is written) and record() (after), so `order` is the locked row before, and the updated row after.
 */
final class DeliveryMove
{
    /**
     * @param  Order  $order  the order, locked for the transaction of the move
     * @param  OrderStatus  $from  the status it had
     * @param  OrderStatus  $to  the status it gets; equal to $from when only the courier changes (a waiting order
     *                           handed to another courier, a hand-over on the way)
     * @param  User|null  $actor  who asked; null is the system
     * @param  int|null  $previousCourierId  the courier the order had before the move
     * @param  User|null  $courier  the courier this move assigns (a first assignment, or another courier); null when
     *                              the move assigns nobody (the order keeps its courier, or is released)
     * @param  bool  $release  the courier is taken off the order and it goes back to the status before
     *                         `courier_assigned` (OrderStatusService::releaseCourier)
     * @param  array<string, mixed>  $options  the caller's options of transition(), as given (K2: `override_limit`)
     * @param  bool  $courierAutoPicked  `$courier` was not named by the caller: transition() took the least loaded
     *                                   courier of the branch (a status request without `courier_id`, a Telegram
     *                                   "take" by staff standing in, the admin's fixStatus). That choice knows no
     *                                   shift, offer or decline: a tracker that keeps those refuses the move in
     *                                   guard() (K1)
     */
    public function __construct(
        public readonly Order $order,
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
        public readonly ?User $actor,
        public readonly ?int $previousCourierId,
        public readonly ?User $courier,
        public readonly bool $release,
        public readonly array $options,
        public readonly bool $courierAutoPicked = false,
    ) {}

    /** Set by guard(): this cancellation gives nothing back to the stock. */
    private bool $restock = true;

    /**
     * For guard(), on a move that cancels(): the food of this order is gone (its delivery failed at the door and the
     * order is cancelled now, with any reason and by any path: the Mini App, Telegram, the panel). The cancellation
     * then restores no stock and records the waste (history note, audit `no_restock` and `wasted_items`), as a
     * `delivery_failed_*` reason does by itself. It means nothing for a move that cancels nothing.
     */
    public function withholdRestock(): void
    {
        $this->restock = false;
    }

    /**
     * Whether guard() left the stock decision to the cancel reason (CancelReason::restocks).
     */
    public function restocks(): bool
    {
        return $this->restock;
    }

    /**
     * Whether the move ends the order as a cancellation or rejection (5.2, move 11: by any path).
     */
    public function cancels(): bool
    {
        return $this->to->isCancellation();
    }

    /**
     * Whether an order that was already on its way is handed to another courier (5.2, move 13).
     */
    public function handsOverOnTheWay(): bool
    {
        return $this->courier !== null && $this->from === $this->to
            && in_array($this->to, [OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY], true);
    }
}
