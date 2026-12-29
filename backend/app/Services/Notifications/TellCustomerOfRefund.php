<?php

namespace App\Services\Notifications;

use App\Models\OrderRefundRequest;

/**
 * L road 1, finding 7: the customer hears that a part of their money was approved to go back, once, after the
 * approval is committed. Whatever goes wrong with the message never touches the approval.
 */
class TellCustomerOfRefund
{
    public function updated(OrderRefundRequest $refund): void
    {
        if (!$refund->wasChanged('status') || !CustomerRefundWords::isTold($refund)) {
            return;
        }

        $id = (int) $refund->id;
        $refund->getConnection()->afterCommit(fn () => rescue(function () use ($id) {
            $approved = OrderRefundRequest::with('order.user')->find($id);
            if ($approved !== null) {
                app(TelegramNotificationService::class)->sendRefundApproved($approved);
            }
        }));
    }
}
