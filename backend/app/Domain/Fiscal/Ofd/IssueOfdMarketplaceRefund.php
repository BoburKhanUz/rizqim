<?php

namespace App\Domain\Fiscal\Ofd;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave F: money of an `ofd_marketplace` order went back (a payment became `refunded`, a refund request was approved)
 * or its sale receipt was just registered: writes the refund receipt for whatever was given back and is not on a
 * refund receipt yet (OfdMarketplaceOrders::issueRefunds — cumulative, so a repeated or late trigger refunds nothing
 * twice). On the queue, after the refund's own commit: a refund never waits for it and never fails with it.
 */
class IssueOfdMarketplaceRefund implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public int $orderId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(OfdMarketplaceOrders $orders): void
    {
        $order = Order::withTrashed()->find($this->orderId);
        if ($order === null) {
            return;
        }

        $orders->issueRefunds($order);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('OFD marketplace refund receipt job gave up: ' . mb_substr((string) $e?->getMessage(), 0, 300), ['order_id' => $this->orderId]);
    }
}
