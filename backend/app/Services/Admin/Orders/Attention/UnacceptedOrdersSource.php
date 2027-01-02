<?php

namespace App\Services\Admin\Orders\Attention;

use App\Domain\Agents\Opening\TestOrder;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Admin\Orders\OrderSlaSettings;
use Illuminate\Database\Eloquent\Builder;

/**
 * P4-14: new orders the store has not accepted within the accept limit (kind order_unaccepted, critical). Phase 8
 * (docs/PHASE8_PLAN.md 4.4): and, when that limit is set longer than the alarm rings, those whose alarm nobody answered.
 */
class UnacceptedOrdersSource extends OrderAttentionSource
{
    public const KIND = 'order_unaccepted';

    protected function query(array $limits): Builder
    {
        $late = $this->orders->whereSla($this->orders->base(), OrderSla::LATE, $limits, null, [OrderSlaSettings::ACCEPT]);
        if ($limits[OrderSlaSettings::ACCEPT] * 60 <= (int) config('partner.alerts.expire_after_s')) {
            return $late;
        }

        return $this->orders->base()->where(fn (Builder $query) => $query
            ->whereIn('orders.id', $late->select('orders.id'))
            ->orWhere(fn (Builder $query) => $query
                ->where('orders.status', OrderStatus::NEW->value)
                ->tap(TestOrder::leaveOut(...))
                // Paid while the store was closed: not before it opens (PaymentWindow)
                ->where(fn (Builder $query) => $query->whereNull('orders.store_decides_from')->orWhere('orders.store_decides_from', '<=', now()))
                ->whereIn('orders.id', OrderAlert::query()->select('order_id')
                    ->where('kind', OrderAlertKind::ACCEPT->value)
                    ->where('state', OrderAlertState::EXPIRED->value)
                    ->whereNull('acked_at'))));
    }

    protected function item(Order $order): AttentionItem
    {
        $minutes = self::minutesSince($order->store_decides_from ?? $order->created_at);

        return new AttentionItem(
            kind: self::KIND,
            severity: 'critical',
            title: self::title($order),
            subtitle: "{$minutes} daqiqadan beri qabul qilinmadi",
            href: self::href($order),
            since: ($order->store_decides_from ?? $order->created_at)?->toIso8601String(),
            storeId: (int) $order->store_id,
        );
    }
}
