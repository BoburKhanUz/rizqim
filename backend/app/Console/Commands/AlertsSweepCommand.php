<?php

namespace App\Console\Commands;

use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Admin\Orders\AdminOrderQuery;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Throwable;

/**
 * Phase 8, H0 (docs/PHASE8_PLAN.md 4.3): the safety net of the alarm, every minute. Alerts whose next ring is overdue
 * (their queued job was lost with the queue) ring on. And an order of the last ten minutes that should have an alert and
 * has none (the listener failed, or the process died right after the checkout committed) gets it now; so does one whose
 * alert ended only because the store's flag was switched off, once it is on again.
 */
class AlertsSweepCommand extends Command
{
    /** An alert this late has lost its job; younger, the job is only waiting for a worker */
    private const OVERDUE_S = 10;

    /** The listener has had its chance */
    private const SETTLED_S = 5;

    private const LIMIT = 500;

    protected $signature = 'alerts:sweep';

    protected $description = 'Ring again the order alerts whose next ring is overdue, and open the ones that were missed';

    public function handle(OrderAlerts $alerts, AdminOrderQuery $orders): int
    {
        $overdue = OrderAlert::query()->ringing()->where('next_ring_at', '<=', now()->subSeconds(self::OVERDUE_S))
            ->orderBy('next_ring_at')->limit(self::LIMIT)->pluck('id');
        foreach ($overdue as $id) {
            if (!$alerts->dispatch(new RingOrderAlert((int) $id))) {
                break; // the queue is gone: the next minute asks again
            }
        }

        $opened = 0;
        $on = [];
        foreach ($this->missed($orders) as $order) {
            try {
                if (!($on[$order->store_id] ??= $alerts->isOn((int) $order->store_id))) {
                    continue;
                }
                $kind = $alerts->kindFor($order);
                $opened += $kind !== null && ($alerts->open($order, $kind) ?? $alerts->reopen($order)) !== null ? 1 : 0;
            } catch (Throwable $e) {
                Log::error('alerts:sweep could not open an alert', ['order_id' => $order->id, 'exception' => $e::class]);
            }
        }

        $this->info("Overdue: {$overdue->count()}, opened: {$opened}.");

        return self::SUCCESS;
    }

    /**
     * Orders without an alert, or with a void one, that came to wait for the store within the alarm's ten minutes:
     * placed, or paid and for some reason still new (accept), or accepted by their payment, however long before that
     * they were placed (seen).
     *
     * @return LazyCollection<int, Order>
     */
    private function missed(AdminOrderQuery $orders): LazyCollection
    {
        $within = [now()->subSeconds((int) config('partner.alerts.expire_after_s')), now()->subSeconds(self::SETTLED_S)];

        return $orders->base()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('orders.status', OrderStatus::NEW->value)->whereBetween('orders.created_at', $within))
                ->orWhere(fn (Builder $query) => $query->whereIn('orders.status', [OrderStatus::NEW->value, OrderStatus::ACCEPTED->value])
                    ->where('orders.payment_status', PaymentStatus::PAID->value)->whereBetween('orders.updated_at', $within)))
            ->whereNotExists(OrderAlert::query()->selectRaw('1')->whereColumn('order_alerts.order_id', 'orders.id')->where('order_alerts.state', '<>', OrderAlertState::VOID->value))
            ->lazyById(200, 'orders.id', 'id');
    }
}
