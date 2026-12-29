<?php

namespace App\Domain\Partner\Orders;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\RefundRoute;
use App\Models\Order;
use App\Services\Order\OrderTransitionException;
use App\Services\Payment\RefundPlan;
use App\Support\Money;

/**
 * Phase 8, H1 (docs/PHASE8_PLAN.md 5.6): what cancelling (or rejecting) an order would do, told before it is done. The
 * phone never works out money: it shows `text`. Nothing is written and nothing is locked; the money is the decision
 * the cancellation itself carries out (RefundPlan), and CancelPreviewEqualityTest holds the two together.
 *
 * Who may ask is the route's and the controller's. A snapshot: what changes after it is caught when the person decides,
 * under the order's lock: the status by `expect_status` (the answer's `status`), the money (a payment that landed) by
 * `refund` and `paid_amount` sent back (OrderStatusService::transition, option `expect_money`).
 */
final class CancelPreview
{
    /**
     * @return array<string, mixed> PartnerShapes::CANCEL_PREVIEW
     */
    public function of(Order $order, OrderStatus $to): array
    {
        $refusal = $this->refusal($order, $to);
        $plan = $refusal === null ? RefundPlan::read($order) : null;
        $parts = $plan?->parts() ?? [];

        return [
            'status' => $order->status->value,
            'allowed' => $refusal === null,
            'reasons' => $refusal === null ? $this->reasons($order) : [],
            'paid_amount' => ($plan?->total() ?? Money::zero())->toString(),
            'refund' => ($plan?->heaviest() ?? RefundRoute::NONE)->value,
            'refunds' => array_map(fn (array $part) => ['kind' => $part['route']->value, 'amount' => $part['amount']->toString()], $parts),
            'text' => $refusal ?? $this->text($parts),
            'hold_required' => $parts !== [],
        ];
    }

    /**
     * The words OrderStatusService::transition refuses a staff request with, in its order; null: it does not (the
     * person's own right is asked by the controller).
     */
    private function refusal(Order $order, OrderStatus $to): ?string
    {
        return match (true) {
            $order->status === $to => 'Buyurtma allaqachon shu holatda.',
            $order->channel->isPos() => OrderTransitionException::posOrder()->getMessage(),
            !$order->status->canTransitionTo($to, $order->type) => OrderTransitionException::illegal($order->status, $to, $order->order_type)->getMessage(),
            default => null,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function reasons(Order $order): array
    {
        $options = CancelReason::staffOptionsFor($order->order_type, $order->status);

        return array_map(fn (string $value, string $label) => ['value' => $value, 'label' => $label], array_keys($options), $options);
    }

    /**
     * @param  list<array{route: RefundRoute, amount: Money, till?: true}>  $parts
     */
    private function text(array $parts): string
    {
        if ($parts === []) {
            return "Mijozga qaytariladigan pul yo'q.";
        }

        return implode(' ', array_map(function (array $part) {
            $sum = number_format($part['amount']->toFloat(), 0, '.', ' ') . " so'm";

            if (isset($part['till'])) {
                return "{$sum} kassada olingan: uni ovqatxona kassadan qaytaradi.";
            }

            // Paylov is asked after the cancellation and may refuse for good (RefundPaylovPayment): no promise here
            return match ($part['route']) {
                RefundRoute::BALANCE => "{$sum} mijozning keshbek balansiga qaytadi.",
                RefundRoute::PROVIDER_AUTO => "{$sum} uchun Paylov'ga qaytarish so'rovi yuboriladi. Paylov rad etsa, pulni qo'lda qaytarish kerak bo'ladi.",
                RefundRoute::STORE_OWN => "{$sum} mijozga qaytarilishi kerak: pulni ovqatxona o'z hisobidan qaytaradi.",
                default => "{$sum} mijozga qo'lda qaytarilishi kerak.",
            };
        }, $parts));
    }
}
