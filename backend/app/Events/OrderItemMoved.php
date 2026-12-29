<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Review L (LH 7): a dish, or a part of its quantity, went from one POS order to another (PosOrderService::moveItem).
 * Dispatched after commit, once per move (a repeated request dispatches nothing). Ids and words only, for whoever
 * must know of it later; the screens hear order.items_changed of both orders, and the kitchen's paper ("KO'CHIRILDI") is
 * asked for in the same transaction (KitchenTicketRequests::dishMoved).
 */
final class OrderItemMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  int  $itemId  the line at the source order (a whole line: the same id as $movedItemId)
     * @param  int  $movedItemId  the line at the target order
     * @param  string  $quantity  what moved, in the line's unit
     * @param  bool  $sent  the kitchen already has the dish (a paper ticket makes sense only then)
     * @param  string|null  $fromPlace  "Stol 5"; null: an order without a table
     */
    public function __construct(
        public readonly int $storeId,
        public readonly int $branchId,
        public readonly int $sourceOrderId,
        public readonly int $targetOrderId,
        public readonly int $itemId,
        public readonly int $movedItemId,
        public readonly string $quantity,
        public readonly bool $sent,
        public readonly ?string $fromPlace,
        public readonly ?string $toPlace,
        public readonly int $actorId,
    ) {}
}
