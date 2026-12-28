<?php

namespace App\Domain\Courier\Events;

use App\Models\Branch;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * courier.cash_changed (7.4, K2): a courier's account or limit changed, to the courier (`courier.{id}`) and to the tills of
 * every branch of the store (`pos-branch.{id}`: a courier pays in at whichever till is open). Not on `store.{id}` or
 * `branch.{id}`. Says whose, never how much: the reader asks GET /courier/me, /courier/cash or /pos/courier-cash.
 *
 * Dispatched by the CourierCashBook's side (K2-S3) once per commit that wrote an entry or a limit:
 * `event(CourierCashChanged::of($storeId, $courierId))`.
 */
class CourierCashChanged extends CourierBroadcast
{
    /**
     * @param  list<int>  $branchIds  every branch of the store
     */
    public function __construct(int $storeId, int $courierId, public array $branchIds)
    {
        parent::__construct($storeId, null, $courierId);
    }

    public static function of(int $storeId, int $courierId): self
    {
        return new self($storeId, $courierId, array_values(array_map(intval(...), Branch::query()->where('store_id', $storeId)->orderBy('id')->pluck('id')->all())));
    }

    public function broadcastAs(): string
    {
        return 'courier.cash_changed';
    }

    /**
     * @return array{courier_id: int}
     */
    public function broadcastWith(): array
    {
        return ['courier_id' => (int) $this->courierId];
    }

    /**
     * @return array<int, PrivateChannel>
     */
    protected function staffChannels(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("pos-branch.{$id}"), $this->branchIds);
    }
}
