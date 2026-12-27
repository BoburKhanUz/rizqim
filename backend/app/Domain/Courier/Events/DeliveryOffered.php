<?php

namespace App\Domain\Courier\Events;

use App\Domain\Courier\Models\Delivery;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * delivery.offered (7.4): a delivery was offered to a courier (5.2 move 1). To the courier's channel only; the staff
 * hear the same move as delivery.updated.
 */
class DeliveryOffered extends CourierBroadcast
{
    public string $deliveryUuid;

    public string $orderUuid;

    public ?string $expiresAt;

    /**
     * @param  string  $orderUuid  the uuid of the delivery's order (the caller holds the locked order)
     */
    public function __construct(Delivery $delivery, string $orderUuid)
    {
        parent::__construct((int) $delivery->store_id, $delivery->branch_id, $delivery->courier_id);
        $this->deliveryUuid = (string) $delivery->uuid;
        $this->orderUuid = $orderUuid;
        $this->expiresAt = $delivery->offer_expires_at?->toJSON();
    }

    public function broadcastAs(): string
    {
        return 'delivery.offered';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return $this->courierId !== null ? [new PrivateChannel("courier.{$this->courierId}")] : [];
    }

    /**
     * @return array{delivery_uuid: string, order_uuid: string, expires_at: string|null}
     */
    public function broadcastWith(): array
    {
        return ['delivery_uuid' => $this->deliveryUuid, 'order_uuid' => $this->orderUuid, 'expires_at' => $this->expiresAt];
    }
}
