<?php

namespace App\Domain\Courier\Events;

use App\Domain\Courier\Models\Delivery;

/**
 * delivery.updated (7.4): any move of a delivery (5.2), to its courier and to the staff of its store and branch.
 */
class DeliveryUpdated extends CourierBroadcast
{
    public string $deliveryUuid;

    public string $state;

    public int $version;

    public function __construct(Delivery $delivery)
    {
        parent::__construct((int) $delivery->store_id, $delivery->branch_id, $delivery->courier_id);
        $this->deliveryUuid = (string) $delivery->uuid;
        $this->state = $delivery->state->value;
        $this->version = (int) $delivery->version;
    }

    public function broadcastAs(): string
    {
        return 'delivery.updated';
    }

    /**
     * @return array{delivery_uuid: string, state: string, version: int}
     */
    public function broadcastWith(): array
    {
        return ['delivery_uuid' => $this->deliveryUuid, 'state' => $this->state, 'version' => $this->version];
    }
}
