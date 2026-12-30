<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\User;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;

/**
 * Whether a RIZQIM courier carried an order, and what follows for the store's money (docs/BILLING.md "RIZQIM kuryeri").
 * `deliveries.courier_kind` is who; of an order that is not of RIZQIM (FleetDelivery::isOf, in memory) nothing is asked.
 */
final class FleetCarriage
{
    /** Never the cash of a customer in a RIZQIM courier's hands (docs/PHASE8_COURIERS_PLAN.md 8.4) */
    public const PREPAID_ONLY = 'fleet_prepaid_only';

    /** The order was placed at the store's own price: no fee of it is RIZQIM's */
    public const NOT_BY_RIZQIM = 'fleet_not_chosen';

    /** The delivery a RIZQIM courier has the food of, or brought; null: the store carries it. */
    public static function of(Order $order): ?Delivery
    {
        return !FleetDelivery::isOf($order) ? null : Delivery::query()->where('order_id', $order->id)
            ->where('courier_kind', CourierKind::FLEET->value)
            ->whereIn('state', [DeliveryState::PICKED_UP->value, DeliveryState::AT_CUSTOMER->value, DeliveryState::DELIVERED->value])
            ->first();
    }

    /** What of the order's money is RIZQIM's and not the store's: the fee the customer paid, once a RIZQIM courier carried it. */
    public static function feeOf(Order $order): Money
    {
        return FleetDelivery::isOf($order) && self::of($order) !== null ? CommissionPolicy::feeOf($order) : Money::zero();
    }

    /** Why no RIZQIM courier may be given this order, or null: only one placed as RIZQIM's and paid already. */
    public static function refusal(Order $order): ?string
    {
        return match (true) {
            !FleetDelivery::isOf($order) => self::NOT_BY_RIZQIM,
            $order->payment_status !== PaymentStatus::PAID || $order->payment_method === 'cash' => self::PREPAID_ONLY,
            default => null,
        };
    }

    /**
     * Before a delivery is saved with another courier, by whatever way: a RIZQIM courier gets an order they may carry or
     * none, and one the store's own person takes over (or nobody has) is the store's again, the fee with it. The courier who
     * had left with the food before that is paid for the way.
     *
     * @throws OrderTransitionException
     */
    public static function saving(Delivery $delivery): void
    {
        if (!$delivery->isDirty(['courier_id', 'courier_kind'])) {
            return;
        }
        $former = $delivery->exists && $delivery->getOriginal('courier_kind') === CourierKind::FLEET ? $delivery->getOriginal('courier_id') : null;
        if ($delivery->courier_kind === CourierKind::FLEET && ($delivery->courier_id === null
            || (int) User::query()->whereKey($delivery->courier_id)->value('store_id') === (int) $delivery->store_id)) {
            $delivery->courier_kind = CourierKind::OWN;
        }
        if ($former !== null && $delivery->getOriginal('picked_up_at') !== null && $delivery->courier_pay === null
            && ($delivery->courier_kind !== CourierKind::FLEET || (int) $former !== $delivery->courier_id)) {
            $delivery->fill(app(FleetEarnings::class)->takenOver(Order::query()->findOrFail($delivery->order_id), $delivery, (int) $former));
        }
        if ($delivery->courier_kind !== CourierKind::FLEET) {
            return;
        }
        $refusal = $delivery->courier_pay !== null ? self::NOT_BY_RIZQIM : self::refusal(Order::query()->findOrFail($delivery->order_id));
        // Paid online when they took it, and the money has gone back since: nobody can put the food back (FleetAssignments::takeAgain)
        if ($refusal !== null && !($refusal === self::PREPAID_ONLY && $delivery->foodIsOut && $delivery->order?->payment_method !== 'cash')) {
            throw new OrderTransitionException($refusal === self::PREPAID_ONLY
                ? "RIZQIM kuryeri faqat onlayn to'langan buyurtmani oladi. Buni restoran o'zi yetkazadi."
                : "Bu buyurtmani restoran o'zi yetkazadi.", 409, $refusal);
        }
    }

    /**
     * Of what was given back of an order a RIZQIM courier brought, how much the store bears; the rest is RIZQIM's. The
     * store bears the food and nothing else: never the fee, and nothing at all of a refund for the courier's fault. A
     * request for "everything" is the food first and then the fee. Null: the store carried it, all of it is the store's.
     *
     * @param  iterable<OrderRefundRequest>  $approved  in the order they were approved, those of the delivered order counted
     * @param  array{amount: Money, kind: string|null, fault: bool}|null  $next  the one being approved now
     */
    public static function storePart(Order $order, Money $paid, iterable $approved, ?array $next = null): ?Money
    {
        if (self::of($order) === null) {
            return null;
        }
        $parts = [];
        foreach ($approved as $request) {
            if (($request->execution['order_status_before'] ?? null) === OrderStatus::DELIVERED->value) {
                $parts[] = ['amount' => Money::of($request->amount), 'kind' => $request->kind, 'fault' => $request->isCourierFault()];
            }
        }

        $food = Money::max(Money::zero(), $paid->minus(CommissionPolicy::feeOf($order)));
        $store = Money::zero();
        foreach ($next === null ? $parts : [...$parts, $next] as $part) {
            if ($part['kind'] === OrderRefundRequest::KIND_DELIVERY_FEE) {
                continue;
            }
            $take = Money::min($part['amount'], $food);
            $food = $food->minus($take);
            $store = $part['fault'] ? $store : $store->plus($take);
        }

        return $store;
    }
}
