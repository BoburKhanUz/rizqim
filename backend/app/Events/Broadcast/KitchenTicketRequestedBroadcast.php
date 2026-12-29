<?php

namespace App\Events\Broadcast;

use App\Domain\Pos\Kitchen\Tickets\KitchenTicketKind;
use App\Models\Order;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * kitchen.ticket_requested (L review 2 #1): a kitchen ticket no till printed itself waits for one
 * (KitchenTicketRequests). Goes to `pos-branch.{id}` only; the tills named in `targets` read GET /pos/kitchen-tickets and
 * print what is theirs (empty: no till is named, every till looks). `kind`: sent | void | moved.
 * Like every OrderBroadcast: queued, after commit, tried once, rescued; ids only.
 */
class KitchenTicketRequestedBroadcast extends OrderBroadcast
{
    /**
     * @param  list<string>  $targets  device uuids
     */
    public function __construct(
        Order $order,
        public KitchenTicketKind $kind,
        public array $targets,
    ) {
        parent::__construct($order);
    }

    public function broadcastAs(): string
    {
        return 'kitchen.ticket_requested';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return $this->branchId === null ? [] : [new PrivateChannel("pos-branch.{$this->branchId}")];
    }

    /**
     * @return array{order: array{uuid: string, status: string, store_id: int, branch_id: int|null, courier_id: int|null, updated_at: string|null}, kind: string, targets: list<string>}
     */
    public function broadcastWith(): array
    {
        return parent::broadcastWith() + [
            'kind' => $this->kind->value,
            'targets' => $this->targets,
        ];
    }
}
