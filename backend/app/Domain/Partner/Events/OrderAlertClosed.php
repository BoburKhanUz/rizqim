<?php

namespace App\Domain\Partner\Events;

/**
 * alert.closed (6.3): it was answered, is void or ran out (`state`); an open screen goes quiet at once.
 */
class OrderAlertClosed extends OrderAlertBroadcast
{
    public function broadcastAs(): string
    {
        return 'alert.closed';
    }
}
