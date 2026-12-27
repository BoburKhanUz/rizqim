<?php

namespace App\Domain\Courier\Events;

use App\Domain\Courier\Models\Delivery;

/**
 * delivery.released (7.4): the delivery was taken from a courier (declined, expired, released, reassigned, the
 * shift ended): to THAT courier's channel, so their app drops it, and to the staff. `state` and `version` are the
 * delivery's after the move (released, or offered to the next courier).
 */
class DeliveryReleased extends CourierBroadcast
{
    public string $deliveryUuid;

    public string $state;

    public int $version;

    /**
     * @param  int  $fromCourierId  the courier the delivery was taken from
     */
    public function __construct(Delivery $delivery, int $fromCourierId)
    {
        parent::__construct((int) $delivery->store_id, $delivery->branch_id, $fromCourierId);
        $this->deliveryUuid = (string) $delivery->uuid;
        $this->state = $delivery->state->value;
        $this->version = (int) $delivery->version;
    }

    public function broadcastAs(): string
    {
        return 'delivery.released';
    }

    /**
     * @return array{delivery_uuid: string, state: string, version: int}
     */
    public function broadcastWith(): array
    {
        return ['delivery_uuid' => $this->deliveryUuid, 'state' => $this->state, 'version' => $this->version];
    }
}
