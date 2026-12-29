<?php

namespace App\Services\Admin\Orders;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * L review: the money of marketplace orders that has to go back by hand and was not recorded as returned, whoever gives it
 * ("Bugun": RefundsOwedSource; the bulk mark: StoreOwnRefundReturned::settledEarlier). The same payments a member may mark
 * on the order's card (StoreOwnRefund::markable), so every row can be taken off the list.
 */
final class OwedRefunds
{
    /**
     * Only the partial index payments_refund_by_hand_index is read. The caller filters with left().
     *
     * @return Builder<Payment>
     */
    public static function payments(): Builder
    {
        return StoreOwnRefund::openByHand(Payment::query())->where('payments.provider', '<>', 'keshbek')
            // Review LR, E2: money a till took goes back on its bill, never by a mark (TillMoney::owedOrders lists it)
            ->whereNull('payments.shift_id')
            ->whereExists(fn ($order) => $order->selectRaw('1')->from((new Order())->getTable())->whereColumn('orders.id', 'payments.order_id')->whereNull('orders.deleted_at')
                // A till's own bills are refunded at the till, an aggregator's by the aggregator
                ->whereIn('orders.channel', [OrderChannel::TELEGRAM->value, OrderChannel::MOBILE->value])
                ->where(fn ($decided) => $decided->whereIn('orders.status', [OrderStatus::CANCELED->value, OrderStatus::REJECTED->value, OrderStatus::REFUNDED->value])
                    ->orWhereRaw("payments.payload->>'manual_refund_approved' IS NOT NULL")
                    ->orWhereRaw("payments.payload->>'manual_refund_reason' = 'paylov_cancel_failed'")));
    }

    /**
     * The orders of the list, the oldest first (GET /admin/orders/refunds-owed).
     *
     * @return array{data: list<array{uuid: string, short_code: string|null, status: string, status_label: string, payment_method: string|null, store: array{id: int, name: string}|null, amount: string, refund_by: string|null, since: string|null, created_at: string|null}>, count: int, next_cursor: string|null}
     */
    public static function page(int $perPage): array
    {
        $orders = Order::query()->whereIn('id', self::payments()->select('payments.order_id'))
            ->with(['store' => fn ($store) => $store->withTrashed()->select(['id', 'name'])])
            ->orderBy('id')->cursorPaginate($perPage, ['id', 'uuid', 'short_code', 'store_id', 'status', 'channel', 'payment_method', 'payment_owner', 'order_type', 'created_at']);
        $payments = self::left(self::payments()->whereIn('payments.order_id', collect($orders->items())->pluck('id'))->orderBy('payments.id')
            ->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload']));

        $rows = [];
        foreach ($orders->items() as $order) {
            $own = $payments->get($order->id);
            if ($own === null) {
                continue; // a mark made before the settled flag was kept
            }
            $rows[] = [
                'uuid' => (string) $order->uuid,
                'short_code' => $order->short_code,
                'status' => $order->status->value,
                'status_label' => $order->status->label($order->order_type),
                'payment_method' => $order->payment_method,
                'store' => $order->store !== null ? ['id' => (int) $order->store->id, 'name' => (string) $order->store->name] : null,
                'amount' => Money::sum(...$own->map(fn (Payment $payment) => StoreOwnRefund::leftByHand($payment))->values()->all())->toString(),
                'refund_by' => StoreOwnRefund::refundBy($order, $own->first()),
                'since' => self::since($own),
                'created_at' => $order->created_at?->toIso8601String(),
            ];
        }

        return ['data' => $rows, 'count' => (int) self::payments()->distinct()->count('payments.order_id'), 'next_cursor' => $orders->nextCursor()?->encode()];
    }

    /**
     * The payments something is left of, by order: a mark made before the settled flag was kept is still in the index.
     *
     * @param  Collection<int, Payment>  $payments
     * @return Collection<int|string, Collection<int, Payment>>
     */
    public static function left(Collection $payments): Collection
    {
        return $payments->filter(fn (Payment $payment) => StoreOwnRefund::leftByHand($payment)->isPositive())->groupBy('order_id');
    }

    /**
     * Since when an order's money is owed: the first flag or approval; null when neither was dated.
     *
     * @param  Collection<int, Payment>  $payments
     */
    public static function since(Collection $payments): ?string
    {
        $since = $payments->flatMap(fn (Payment $payment) => [
            $payment->payload['manual_refund_flagged_at'] ?? null,
            // The shares a mark covered already are done
            ...array_column(array_slice((array) ($payment->payload['manual_refund_approved'] ?? []), (int) ($payment->payload[StoreOwnRefund::MANUAL_COVERS] ?? 0)), 'approved_at'),
        ])->filter()->min();

        return is_string($since) ? $since : null;
    }
}
