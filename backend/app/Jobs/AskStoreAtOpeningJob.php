<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Notifications\StoreOrderNews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * An order paid while the store was closed by its hours waits for the store's decision, and its customer was told from
 * when (`store_decides_from`, PaymentWindow): then the store is asked, once (`store_asked_at`), and the alarm of a new
 * order starts. One it decided at night, or whose money went back, needs nothing. Not queued: it runs inside the scheduler,
 * needing no queue worker; after an outage it asks as soon as it runs again.
 */
class AskStoreAtOpeningJob
{
    use Dispatchable;

    public function handle(StoreOrderNews $store): void
    {
        $this->due()->chunkById(100, function ($orders) use ($store) {
            foreach ($orders as $order) {
                // Marked under the order's lock first: whoever else runs, or whatever fails below, it is never asked twice
                $asked = rescue(fn () => DB::transaction(function () use ($order) {
                    $locked = $this->due()->whereKey($order->id)->lockForUpdate()->first();
                    $locked?->update(['store_asked_at' => now()]);

                    return $locked;
                }));
                if ($asked !== null) {
                    $store->stillWaits($asked);
                }
            }
        });
    }

    /** @return Builder<Order> */
    private function due(): Builder
    {
        return Order::query()
            ->where('status', OrderStatus::NEW->value)
            ->where('payment_status', PaymentStatus::PAID->value)
            ->where('store_decides_from', '<=', now())
            ->whereNull('store_asked_at');
    }
}
