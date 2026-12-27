<?php

namespace App\Domain\Courier\Events;

use App\Domain\Courier\Models\CourierShift;

/**
 * courier.shift_changed (7.4): a courier's shift was opened, moved to another device or ended (by anyone), to the
 * courier and to the staff of the store and the shift's branch.
 */
class CourierShiftChanged extends CourierBroadcast
{
    public string $state;

    public function __construct(CourierShift $shift)
    {
        parent::__construct((int) $shift->store_id, $shift->branch_id, (int) $shift->courier_id);
        $this->state = $shift->state()->value;
    }

    public function broadcastAs(): string
    {
        return 'courier.shift_changed';
    }

    /**
     * @return array{courier_id: int, state: string}
     */
    public function broadcastWith(): array
    {
        return ['courier_id' => (int) $this->courierId, 'state' => $this->state];
    }
}
