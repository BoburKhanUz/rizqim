<?php

namespace App\Services\Admin\Today\Attention;

use App\Enums\AdminPermission;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;

/**
 * L wave: paid orders that were cancelled or rejected and whose money has to go back by hand (Click, Payme, Uzum and
 * Paynet have no automatic refund; Paylov once its cancel failed; the cash of the store's till), until somebody recorded
 * that it went back (StoreOwnRefund::markReturned) or the provider's cancel arrived. The oldest first, with who gives it.
 * What goes back by itself (keshbek, Paylov while it tries) is not here, nor is a refund waiting for a manager's decision
 * (StoreRefundReviewsSource).
 *
 * Reads the payments of the partial index payments_refund_by_hand_index: the open ones only.
 */
class RefundsOwedSource extends TodayAttentionSource
{
    /** Most open payments read; past it the count is what was read. */
    private const SCAN = 500;

    public function permission(): AdminPermission
    {
        return AdminPermission::ORDERS_VIEW;
    }

    public function kind(): string
    {
        return 'refund_owed';
    }

    public function label(): string
    {
        return 'Mijozga qaytarilmagan pul';
    }

    public function severity(): string
    {
        return 'critical';
    }

    public function collect(int $limit): array
    {
        $payments = StoreOwnRefund::openByHand(Payment::query())
            ->whereIn('payments.order_id', Order::query()->whereIn('status', [OrderStatus::CANCELED->value, OrderStatus::REJECTED->value])
                ->where('payment_status', PaymentStatus::PAID->value)
                // A till's own bills are refunded at the till, an aggregator's by the aggregator
                ->whereIn('channel', [OrderChannel::TELEGRAM->value, OrderChannel::MOBILE->value])->select('id'))
            ->orderBy('payments.id')->limit(self::SCAN)
            ->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload'])
            // A mark made before the settled flag was kept is still in the index
            ->filter(fn (Payment $payment) => StoreOwnRefund::leftByHand($payment)->isPositive())
            ->groupBy('order_id');
        $orders = Order::query()->whereKey($payments->keys()->take($limit)->all())
            ->with(['store' => fn ($store) => $store->withTrashed()->select(['id', 'name'])])
            ->orderBy('id')
            ->get(['id', 'uuid', 'short_code', 'store_id', 'status', 'channel', 'payment_method', 'payment_owner', 'created_at']);

        $items = [];
        foreach ($orders as $order) {
            $own = $payments->get($order->id, collect());
            $by = $own->map(fn (Payment $payment) => StoreOwnRefund::refundBy($order, $payment))->first();
            $since = $own->map(fn (Payment $payment) => $payment->payload['manual_refund_flagged_at'] ?? null)->filter()->min();
            $items[] = new AttentionItem(
                kind: $this->kind(),
                severity: $this->severity(),
                title: $this->join(['#' . ($order->short_code ?? substr((string) $order->uuid, 0, 8)), $order->store?->name]) ?? '',
                subtitle: $this->join([
                    $this->money(Money::sum(...$own->map(fn (Payment $payment) => StoreOwnRefund::leftByHand($payment))->all())),
                    ucfirst((string) $order->payment_method),
                    StoreOwnRefund::label($by) ?? 'Pulni RIZQIM qaytaradi',
                ]),
                href: '/orders/' . $order->uuid,
                since: is_string($since) ? $since : $this->iso($order->created_at),
                storeId: (int) $order->store_id,
            );
        }

        return ['count' => $payments->count(), 'items' => $items];
    }
}
