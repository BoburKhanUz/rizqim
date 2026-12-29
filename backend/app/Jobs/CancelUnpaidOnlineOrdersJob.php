<?php

namespace App\Jobs;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Notifications\StoreOrderNews;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Services\Order\PaymentWindow;
use App\Services\Payment\Paylov\PaylovPayments;
use App\Support\StoreTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Cancels online orders nobody paid for within config('orders.unpaid_online_ttl_minutes'), or a little after their
 * branch closed when that is sooner (PaymentWindow), so they stop holding stock and promo code use. And, whatever the
 * time, a new order whose provider gave the money back before the store decided: it was paid, so its customer and the
 * store are told what happened, not that nobody paid. Not queued: it runs inside the scheduler, needing no queue worker.
 */
class CancelUnpaidOnlineOrdersJob
{
    use Dispatchable;

    public function handle(OrderStatusService $orderStatus): void
    {
        $this->unpaid()->whereHas('payments', $this->givenBack(...))->chunkById(100, function ($orders) use ($orderStatus) {
            foreach ($orders as $order) {
                $this->endGivenBack($order, $orderStatus);
            }
        });

        $ttl = (int) config('orders.unpaid_online_ttl_minutes', 30);
        if ($ttl < 1) {
            return;
        }

        $this->unpaid()
            ->where(fn ($query) => $query->where('created_at', '<=', now()->subMinutes($ttl))
                ->orWhere('payment_due_at', '<=', now()->subMinutes(PaymentWindow::GRACE_MINUTES)))
            ->chunkById(100, function ($orders) use ($orderStatus, $ttl) {
                foreach ($orders as $order) {
                    $this->expire($order, $orderStatus, $ttl);
                }
            });
    }

    /** @return Builder<Order> */
    private function unpaid(): Builder
    {
        return Order::query()
            ->where('status', OrderStatus::NEW->value)
            ->where('payment_status', '!=', PaymentStatus::PAID->value)
            ->whereIn('payment_method', (array) config('orders.online_payment_methods', []));
    }

    /** @param  Builder<Payment>  $payments */
    private function givenBack(Builder $payments): void
    {
        $payments->where('status', PaymentStatus::REFUNDED->value);
    }

    /**
     * Paid, and the provider gave the money back (Payme CancelTransaction, Paylov transaction.cancel) while the order
     * waited for the store. The money is with the customer, so nothing is asked back of anybody.
     */
    private function endGivenBack(Order $order, OrderStatusService $orderStatus): void
    {
        $ended = null;
        try {
            $ended = DB::transaction(function () use ($order, $orderStatus) {
                $locked = $this->unpaid()->whereKey($order->id)->whereHas('payments', $this->givenBack(...))->lockForUpdate()->first();
                if ($locked === null || $this->mayBePaid($locked)) {
                    return null;
                }
                $locked->update(['payment_status' => PaymentStatus::REFUNDED->value]);

                return $orderStatus->transition($locked, OrderStatus::CANCELED, null, [
                    'from' => [OrderStatus::NEW],
                    'cancel_reason' => CancelReason::OTHER,
                    'cancel_note' => "To'lovni " . ucfirst((string) $locked->payment_method) . " qaytardi, shuning uchun buyurtma bekor bo'ldi.",
                ])->order;
            });
        } catch (OrderTransitionException) {
            // Moved on meanwhile
        }
        if ($ended !== null) {
            app(StoreOrderNews::class)->moneyWentBack($ended);
        }
    }

    /**
     * Wave P: a Paylov perform still waiting for its status read may be money taken: never ended as unpaid
     * (PaylovPayments; the re-check settles or closes it)
     */
    private function mayBePaid(Order $order): bool
    {
        return Payment::where('order_id', $order->id)->where('provider', 'paylov')->where('status', PaymentStatus::PENDING->value)
            ->whereNotNull('provider_transaction_id')->get()->contains(fn (Payment $payment) => PaylovPayments::isUnconfirmed($payment)
                || (PaylovPayments::state($payment)['state'] ?? null) === PaylovPayments::STATE_MISMATCH);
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

                if ($this->mayBePaid($locked)) {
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
