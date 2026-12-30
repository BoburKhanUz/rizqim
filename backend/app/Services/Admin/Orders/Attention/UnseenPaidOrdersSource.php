<?php

namespace App\Services\Admin\Orders\Attention;

use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Admin\Attention\AttentionItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 8, H0 (docs/PHASE8_PLAN.md 4.3): orders paid online that were accepted by themselves and that nobody at the store
 * has looked at (order_alerts of kind `seen`, not answered `partner.alerts.center_after_s` after they started).
 *
 * By the clock, whatever the escalation did meanwhile. An order the store moved on is not here even when the alert was
 * not closed, nor one without an alert (a store without the partner app). Index: order_alerts_unseen_index.
 */
class UnseenPaidOrdersSource extends OrderAttentionSource
{
    public const KIND = 'order_paid_unseen';

    protected function query(array $limits): Builder
    {
        return $this->orders->base()
            ->where('orders.status', OrderStatus::ACCEPTED->value)
            ->whereIn('orders.id', OrderAlert::query()->select('order_id')
                ->where('kind', OrderAlertKind::SEEN->value)
                ->whereNull('acked_at')
                ->whereIn('state', [OrderAlertState::RINGING->value, OrderAlertState::EXPIRED->value])
                ->where('started_at', '<=', now()->subSeconds((int) config('partner.alerts.center_after_s'))));
    }

    protected function item(Order $order): AttentionItem
    {
        return new AttentionItem(
            kind: self::KIND,
            severity: 'critical',
            title: self::title($order),
            subtitle: "To'langan buyurtmani restoranda hech kim ko'rmadi",
            href: self::href($order),
            since: $order->created_at?->toIso8601String(),
            storeId: (int) $order->store_id,
        );
    }
}
