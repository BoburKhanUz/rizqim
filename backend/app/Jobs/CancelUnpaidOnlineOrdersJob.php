<?php

namespace App\Jobs;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Services\Order\PaymentWindow;
use App\Support\StoreTimezone;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Cancels online orders nobody paid for within config('orders.unpaid_online_ttl_minutes'), or a little after their
 * branch closed when that is sooner (PaymentWindow), so they stop holding stock and promo code use. Not queued: it runs
 * inside the scheduler, needing no queue worker.
 */
class CancelUnpaidOnlineOrdersJob
{
    use Dispatchable;

    public function handle(OrderStatusService $orderStatus): void
    {
        $ttl = (int) config('orders.unpaid_online_ttl_minutes', 30);
        if ($ttl < 1) {
            return;
        }

        Order::query()
            ->where('status', OrderStatus::NEW->value)
            ->where('payment_status', '!=', PaymentStatus::PAID->value)
            ->whereIn('payment_method', (array) config('orders.online_payment_methods', []))
            ->where(fn ($query) => $query->where('created_at', '<=', now()->subMinutes($ttl))
                ->orWhere('payment_due_at', '<=', now()->subMinutes(PaymentWindow::GRACE_MINUTES)))
            ->chunkById(100, function ($orders) use ($orderStatus, $ttl) {
                foreach ($orders as $order) {
                    $this->expire($order, $orderStatus, $ttl);
                }
            });
    }

    protected function expire(Order $order, OrderStatusService $orderStatus, int $ttl): void
    {
        try {
            DB::transaction(function () use ($order, $orderStatus, $ttl) {
                // Re-checked under the order lock the payment webhooks also take: a payment either landed first
                // (the order is skipped) or finds the order cancelled and is refused
                $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                if (!$locked || $locked->status !== OrderStatus::NEW || $locked->payment_status === PaymentStatus::PAID) {
                    return;
                }

                // Wave P: a Paylov perform still waiting for its status read may be money taken: never expired as unpaid
                // (PaylovPayments; the re-check settles or closes it)
                if (\App\Models\Payment::where('order_id', $locked->id)->where('provider', 'paylov')->where('status', PaymentStatus::PENDING->value)
                    ->whereNotNull('provider_transaction_id')->get()->contains(fn ($payment) => \App\Services\Payment\Paylov\PaylovPayments::isUnconfirmed($payment)
                        || (\App\Services\Payment\Paylov\PaylovPayments::state($payment)['state'] ?? null) === \App\Services\Payment\Paylov\PaylovPayments::STATE_MISMATCH)) {
                    return;
                }

                // The customer's alert (Telegram and in-app feed) goes out with the OrderCancelled event
                $orderStatus->transition($locked, OrderStatus::CANCELED, null, [
                    'from' => [OrderStatus::NEW],
                    'cancel_reason' => CancelReason::PAYMENT_TIMEOUT,
                    'notes' => $locked->payment_due_at === null
                        ? "To'lov {$ttl} daqiqa ichida amalga oshirilmadi, buyurtma avtomatik bekor qilindi."
                        : "To'lov soat " . $locked->payment_due_at->copy()->setTimezone(StoreTimezone::of($locked->store))->format('H:i') . " gacha qilinmadi, buyurtma avtomatik bekor qilindi.",
                ]);
            });
        } catch (OrderTransitionException) {
            // Moved on meanwhile (e.g. accepted): nothing to expire
        }
    }
}
