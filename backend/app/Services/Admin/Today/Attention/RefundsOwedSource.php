<?php

namespace App\Services\Admin\Today\Attention;

use App\Domain\Pos\Billing\OnlineTillPayment;
use App\Domain\Pos\Billing\TillMoney;
use App\Enums\AdminPermission;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Admin\Orders\OwedRefunds;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;

/**
 * L wave: orders whose money has to go back by hand (Click, Payme, Uzum and Paynet have no automatic refund; Paylov once
 * its cancel failed; the cash of the store's till), until somebody recorded that it went back
 * (StoreOwnRefund::markReturned) or the provider's cancel arrived: paid ones that were cancelled or rejected, and (L
 * review) delivered ones a part or the whole of which was approved. The oldest first, with the sum left and who gives it.
 * What goes back by itself (keshbek, Paylov while it tries) is not here, nor is a refund waiting for a manager's decision
 * (StoreRefundReviewsSource).
 *
 * Reads the payments of the partial index payments_refund_by_hand_index: the open ones only.
 */
class RefundsOwedSource extends TodayAttentionSource
{
    /** Most open payments read; past it the count is the database's own (with the few marks made before the settled flag). */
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
        $read = OwedRefunds::payments()->orderBy('payments.id')->limit(self::SCAN)
            ->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload']);
        $payments = OwedRefunds::left($read);
        $orders = Order::query()->whereKey($payments->keys()->take($limit)->all())
            ->with(['store' => fn ($store) => $store->withTrashed()->select(['id', 'name'])])
            ->orderBy('id')
            ->get(['id', 'uuid', 'short_code', 'store_id', 'status', 'channel', 'payment_method', 'payment_owner', 'created_at']);

        $items = [];
        foreach ($orders as $order) {
            $own = $payments->get($order->id, collect());
            $by = $own->map(fn (Payment $payment) => StoreOwnRefund::refundBy($order, $payment))->first();
            $since = OwedRefunds::since($own);
            $items[] = new AttentionItem(
                kind: $this->kind(),
                severity: $this->severity(),
                title: $this->join(['#' . ($order->short_code ?? substr((string) $order->uuid, 0, 8)), $order->store?->name]) ?? '',
                subtitle: $this->join([
                    $this->money(Money::sum(...$own->map(fn (Payment $payment) => StoreOwnRefund::leftByHand($payment))->all())),
                    ucfirst((string) ($own->first()->provider ?? $order->payment_method)), // not the order's method: a keshbek order may hold card money
                    StoreOwnRefund::label($by) ?? 'Pulni RIZQIM qaytaradi',
                ]),
                href: '/orders/' . $order->uuid,
                since: $since ?? $this->iso($order->created_at),
                storeId: (int) $order->store_id,
            );
        }

        // Review LR, E1: money a till took for an order cancelled since, until the till gave it back
        $till = TillMoney::owedOrders(Order::query()->whereKeyNot($payments->keys()->all())->with(['store' => fn ($store) => $store->withTrashed()->select(['id', 'name'])]), self::SCAN);
        foreach ($till->take(max(0, $limit - count($items))) as $order) {
            $items[] = new AttentionItem(
                kind: $this->kind(),
                severity: $this->severity(),
                title: $this->join(['#' . ($order->short_code ?? substr((string) $order->uuid, 0, 8)), $order->store?->name]) ?? '',
                subtitle: $this->join([$this->money(OnlineTillPayment::held($order)), ucfirst((string) $order->payment_method), TillMoney::GIVEN_BACK_BY]),
                href: '/orders/' . $order->uuid,
                since: TillMoney::since($order),
                storeId: (int) $order->store_id,
            );
        }

        return ['count' => $till->count() + ($read->count() < self::SCAN ? $payments->count() : (int) OwedRefunds::payments()->distinct()->count('payments.order_id')), 'items' => $items];
    }
}
