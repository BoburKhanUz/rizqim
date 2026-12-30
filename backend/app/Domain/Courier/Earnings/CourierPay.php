<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Models\Delivery;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Support\Money;

/**
 * Phase 7, K2-S4 (docs/PHASE7_PLAN.md 5.4, 5.5): the one rule of what a delivery pays its courier. The earnings
 * (EarningsBook) and the cash account (`fee_kept`, App\Domain\Courier\Cash) both ask here, so that the fee a courier keeps
 * out of the cash is the very sum they are shown to have earned.
 */
final class CourierPay
{
    /**
     * What one delivery pays by a rule: the store's sum per delivery, or the order's delivery fee. Zero: nothing.
     */
    public static function amount(?CourierPayMode $mode, Money|string|null $payAmount, Money|string|null $deliveryPrice): Money
    {
        return match ($mode) {
            CourierPayMode::PER_DELIVERY => Money::max($payAmount, 0),
            CourierPayMode::DELIVERY_FEE => Money::max($deliveryPrice, 0),
            CourierPayMode::NONE, null => Money::zero(),
        };
    }

    /**
     * The delivery fee that is the courier's own by the rule frozen on the row at the pickup (`pay_mode`), cash or online: the sum of
     * `fee_kept`, before its sign. Zero where the store pays per delivery or nothing, and for another courier_kind (7B). It does not
     * ask who the courier is: ask paid() too.
     */
    public static function fee(Order $order, Delivery $delivery): Money
    {
        return $delivery->pay_mode === CourierPayMode::DELIVERY_FEE && self::isOwn($delivery)
            ? self::amount($delivery->pay_mode, null, $order->delivery_price) : Money::zero();
    }

    /**
     * Whether the store pays the courier of this delivery at all: its own courier, and not somebody who answers for the
     * couriers' cash (courier_cash.manage: an owner or a manager who delivers earns nothing and keeps no fee, 5.4), nor of the
     * staff who carried it themself (`self`).
     */
    public static function paid(Delivery $delivery): bool
    {
        $courier = self::isOwn($delivery) && !$delivery->self && $delivery->courier_id !== null ? User::query()->find($delivery->courier_id) : null;

        return $courier !== null && !app(PermissionService::class)->has($courier, Permission::COURIER_CASH_MANAGE);
    }

    /** The column as it is: the enum does not know `fleet` yet, and a row just made does not carry the default */
    private static function isOwn(Delivery $delivery): bool
    {
        return ($delivery->getAttributes()['courier_kind'] ?? CourierKind::OWN->value) === CourierKind::OWN->value;
    }
}
