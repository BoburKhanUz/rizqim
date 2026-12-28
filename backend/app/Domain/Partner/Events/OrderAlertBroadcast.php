<?php

namespace App\Domain\Partner\Events;

use App\Domain\Partner\Models\OrderAlert;
use App\Events\Broadcast\OrderBroadcast;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 6.3): a live hint that an alert opened or closed. Like every hint of this API
 * (OrderBroadcast): queued on `broadcasts`, sent after the surrounding transaction commits, tried once, a failed send
 * is reported and never fails the request. Ids and state only: the app reads GET /staff/alerts again on either.
 *
 * Channels: the staff's `store.{id}` and `branch.{id}` (routes/channels.php). Dispatched only for a store with the
 * `partner_app` flag, by whoever made the move. Payload fixtures: packages/api-spec/fixtures/partner/event.*.json.
 */
abstract class OrderAlertBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    public int $tries = 1;

    public int $storeId;

    public ?int $branchId;

    public int $alertId;

    public string $state;

    public int $version;

    public function __construct(OrderAlert $alert, public string $orderUuid)
    {
        $this->storeId = (int) $alert->store_id;
        $this->branchId = $alert->branch_id;
        $this->alertId = (int) $alert->id;
        $this->state = $alert->state->value;
        $this->version = (int) $alert->version;
    }

    public function broadcastQueue(): string
    {
        return OrderBroadcast::QUEUE;
    }

    abstract public function broadcastAs(): string;

    /**
     * @return array{alert_id: int, order_uuid: string, state: string, version: int}
     */
    public function broadcastWith(): array
    {
        return ['alert_id' => $this->alertId, 'order_uuid' => $this->orderUuid, 'state' => $this->state, 'version' => $this->version];
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("store.{$this->storeId}")];
        if ($this->branchId !== null) {
            $channels[] = new PrivateChannel("branch.{$this->branchId}");
        }

        return $channels;
    }
}
