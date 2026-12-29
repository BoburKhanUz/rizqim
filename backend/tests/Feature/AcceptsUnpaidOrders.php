<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;

/**
 * An online order somebody accepted before it was paid. The server refuses that now (OrderStatusService); orders accepted
 * by it before the rule are still there, and their payment, delivery and cancellation go on as ever.
 */
trait AcceptsUnpaidOrders
{
    protected function acceptUnpaid(Order $order, ?User $by = null): Order
    {
        $order->update(['status' => OrderStatus::ACCEPTED->value]);
        OrderStatusHistory::create(['order_id' => $order->id, 'user_id' => $by?->id, 'from_status' => 'new', 'status' => 'accepted']);

        return $order->refresh();
    }
}
