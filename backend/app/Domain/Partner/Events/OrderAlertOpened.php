<?php

namespace App\Domain\Partner\Events;

/**
 * alert.opened (6.3): a new order rings.
 */
class OrderAlertOpened extends OrderAlertBroadcast
{
    public function broadcastAs(): string
    {
        return 'alert.opened';
    }
}
