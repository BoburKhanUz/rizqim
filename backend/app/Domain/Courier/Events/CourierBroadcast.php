<?php

namespace App\Domain\Courier\Events;

use App\Events\Broadcast\OrderBroadcast;
use App\Services\Auth\StaffReview;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 7.4): a live hint that something of a courier's work changed. Like every hint of this
 * API (OrderBroadcast): queued on `broadcasts`, sent after the surrounding transaction commits, tried once, a failed
 * send is reported and never fails the request. Ids and state only, nothing of the customer: the app reads the list
 * again on every event (GET /courier/deliveries), staff screens read GET /dispatch/*.
 *
 * Channels: the courier's own `courier.{userId}`; the staff's `store.{id}` and `branch.{id}` (routes/channels.php).
 * Not `pos-branch.{id}`: tills hear of a courier only through `courier.cash_changed` (K2).
 *
 * Dispatched only for a store with the `courier_app` flag, by whoever made the move (never by a model observer).
 * Payload fixtures: packages/api-spec/fixtures/courier/event.*.json.
 */
abstract class CourierBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    public int $tries = 1;

    /**
     * @param  int|null  $courierId  whose `courier.{id}` channel hears it; null: the staff only
     */
    public function __construct(
        public int $storeId,
        public ?int $branchId,
        public ?int $courierId,
    ) {}

    public function broadcastQueue(): string
    {
        return OrderBroadcast::QUEUE;
    }

    abstract public function broadcastAs(): string;

    /**
     * @return array<string, mixed>
     */
    abstract public function broadcastWith(): array;

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_merge($this->courierChannels(), $this->staffChannels());
    }

    /**
     * The courier's own, or none for the store reviewers' account that is closed
     *
     * @return array<int, PrivateChannel>
     */
    protected function courierChannels(): array
    {
        return $this->courierId !== null && app(StaffReview::class)->hearsOwnChannel($this->courierId, $this->storeId)
            ? [new PrivateChannel("courier.{$this->courierId}")] : [];
    }

    /**
     * @return array<int, PrivateChannel>
     */
    protected function staffChannels(): array
    {
        $channels = [new PrivateChannel("store.{$this->storeId}")];
        if ($this->branchId !== null) {
            $channels[] = new PrivateChannel("branch.{$this->branchId}");
        }

        return $channels;
    }
}
