<?php

namespace Tests\Feature\Partner;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 8, H1-S2: every state of money an order can be cancelled in, and what a real cancellation did to it
 * (CancelPreviewEqualityTest). An order here is a row, not a checkout: also the states only old orders are in.
 */
trait CancelMatrix
{
    /**
     * name => [orders.payment_method, orders.payment_status, the payments: [provider, status, amount, payload, has a
     * provider transaction]]. The order's total is 85 000.
     *
     * @return array<string, array{0: string, 1: PaymentStatus, 2: list<array{0: string, 1: PaymentStatus, 2: int, 3: array<string, mixed>, 4: bool}>}>
     */
    protected function moneyStates(): array
    {
        $paid = PaymentStatus::PAID;
        $pending = PaymentStatus::PENDING;
        $states = [
            'cash, not paid' => ['cash', $pending, []],
            'cash, paid, with a row' => ['cash', $paid, [['cash', $paid, 85000, [], false]]],
            'cash, paid, without a row' => ['cash', $paid, []],
            'keshbek' => ['keshbek', $paid, [['keshbek', $paid, 85000, [], false]]],
            'keshbek, not paid' => ['keshbek', $pending, []],
            'keshbek, a row of an old order missing' => ['keshbek', $paid, []],
            'keshbek, a part given back by a request' => ['keshbek', $paid, [['keshbek', $paid, 85000, ['test_returned' => 20000], false]]],
            'keshbek, all given back by requests' => ['keshbek', $paid, [['keshbek', $paid, 85000, ['test_returned' => 85000], false]]],
            'keshbek, given back already' => ['keshbek', $paid, [['keshbek', PaymentStatus::REFUNDED, 85000, [], false]]],
            'keshbek, with a card payment' => ['keshbek', $paid, [['keshbek', $paid, 60000, [], false], ['click', $paid, 25000, [], true]]],
            'paylov, refund asked already' => ['paylov', $paid, [['paylov', $paid, 85000, ['paylov' => ['refund' => ['status' => 'requested']]], true]]],
            'paylov, refused for good' => ['paylov', $paid, [['paylov', $paid, 85000, ['manual_refund_required' => true, 'manual_refund_reason' => 'paylov_cancel_failed'], true]]],
            'paylov, without a transaction' => ['paylov', $paid, [['paylov', $paid, 85000, [], false]]],
            'paylov, twice' => ['paylov', $paid, [['paylov', $paid, 85000, [], true], ['paylov', $paid, 85000, [], true]]],
            'paylov and click' => ['paylov', $paid, [['paylov', $paid, 50000, [], true], ['click', $paid, 35000, [], true]]],
            'paylov and keshbek' => ['paylov', $paid, [['paylov', $paid, 50000, [], true], ['keshbek', $paid, 35000, [], false]]],
            'click and keshbek' => ['click', $paid, [['click', $paid, 50000, [], true], ['keshbek', $paid, 35000, [], false]]],
            'click and cash' => ['click', $paid, [['click', $paid, 50000, [], true], ['cash', $paid, 35000, [], false]]],
            'click, a second try pending' => ['click', $paid, [['click', $paid, 85000, [], true], ['click', $pending, 85000, [], false]]],
            'click, refunded in the store\'s cabinet' => ['click', $paid, [['click', $paid, 85000, ['store_refund_review' => ['status' => 'pending']], true]]],
            'click, a part approved by a request' => ['click', $paid, [['click', $paid, 85000, ['test_returned' => 20000], true]]],
        ];
        foreach (['click', 'payme', 'uzum', 'paynet', 'paylov'] as $method) {
            $states["{$method}, not paid"] = [$method, $pending, [[$method, $pending, 85000, [], false]]];
            $states["{$method}, paid"] = [$method, $paid, [[$method, $paid, 85000, [], true]]];
            $states["{$method}, paid, without a row"] = [$method, $paid, []];
            $states["{$method}, refunded"] = [$method, PaymentStatus::REFUNDED, [[$method, PaymentStatus::REFUNDED, 85000, [], true]]];
        }

        return $states;
    }

    /** How the order reaches the customer: name => attributes. */
    protected function fulfilments(): array
    {
        return [
            'delivery' => ['order_type' => 'delivery'],
            'pickup' => ['order_type' => 'pickup', 'shipping_address' => null],
            'dine_in' => ['order_type' => 'dine_in', 'shipping_address' => null],
            'till, hall' => ['order_type' => 'dine_in', 'channel' => 'pos_hall', 'shipping_address' => null],
            'till, takeaway' => ['order_type' => 'pickup', 'channel' => 'pos_takeaway', 'shipping_address' => null],
        ];
    }

    /**
     * @param  array{0: string, 1: PaymentStatus, 2: list<array{0: string, 1: PaymentStatus, 2: int, 3: array<string, mixed>, 4: bool}>}  $money
     * @param  array<string, mixed>  $fulfilment
     */
    protected function orderWithMoney(OrderStatus $status, array $money, array $fulfilment, string $owner): Order
    {
        [$method, $state, $payments] = $money;
        $order = $this->makeOrder($status, $fulfilment + ['total_price' => 85000, 'commission_amount' => 0, 'payment_method' => $method, 'payment_owner' => $owner, 'payment_status' => $state]);
        if (in_array($status, OrderStatus::withCourier(), true)) {
            $order->update(['courier_id' => $this->courier->id]);
        }
        foreach ($payments as [$provider, $paymentState, $amount, $payload, $transaction]) {
            $returned = $payload['test_returned'] ?? null;
            unset($payload['test_returned']);
            $payment = Payment::create([
                'order_id' => $order->id, 'store_id' => $order->store_id, 'merchant_scope' => Payment::merchantScopeOf($order), 'provider' => $provider,
                'provider_transaction_id' => $transaction ? (string) Str::uuid() : null, 'amount' => $amount, 'status' => $paymentState, 'payload' => $payload,
            ]);
            if ($returned !== null) {
                OrderRefundRequest::create([
                    'order_id' => $order->id, 'store_id' => $order->store_id, 'amount' => $returned, 'reason' => 'test', 'status' => OrderRefundRequest::APPROVED, 'requested_by' => $this->owner->id,
                    'execution' => ['allocations' => [['payment_id' => $payment->id, 'provider' => $provider, 'amount' => number_format($returned, 2, '.', ''), 'kind' => $provider === 'keshbek' ? 'balance' : 'manual']]],
                ]);
            }
        }

        return $order->refresh();
    }

    /**
     * Cancels the order as the staff endpoints do and tells what became of its money. Nothing of it stays.
     *
     * @return array{refused: string|null, changed: bool, manual: bool, note: string|null, order: string, balance: string, payments: list<array<string, mixed>>}
     */
    protected function cancelled(Order $order, OrderStatus $to, User $actor): array
    {
        $before = DB::table('users')->where('id', $order->user_id)->value('balance');
        $refused = null;
        $changed = $manual = false;
        try {
            $result = app(OrderStatusService::class)->transition($order, $to, $actor, ['cancel_reason' => CancelReason::OTHER, 'staff_request' => true]);
            [$changed, $manual] = [$result->changed, $result->manualRefundRequired];
        } catch (OrderTransitionException $e) {
            $refused = "{$e->status} {$e->reason}: {$e->getMessage()}";
        }

        return [
            'refused' => $refused,
            'changed' => $changed,
            'manual' => $manual,
            'note' => $changed ? OrderStatusHistory::where('order_id', $order->id)->latest('id')->value('notes') : null,
            'order' => $order->fresh()->status->value . '/' . $order->fresh()->payment_status->value,
            'balance' => bcsub((string) DB::table('users')->where('id', $order->user_id)->value('balance'), (string) $before, 2),
            'payments' => Payment::where('order_id', $order->id)->orderBy('id')->get()->map(fn (Payment $payment) => [
                'provider' => $payment->provider, 'status' => $payment->status->value, 'amount' => $payment->amount, 'payload' => $payment->payload,
            ])->all(),
        ];
    }
}
