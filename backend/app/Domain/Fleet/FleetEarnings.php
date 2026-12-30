<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Models\FleetEntry;
use App\Domain\Fleet\Models\FleetTariff;
use App\Models\Order;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Support\Money;
use App\Support\Tenancy\TenantRls;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What a RIZQIM courier earns by an order: their share of the fee, by the share the order was priced with. Frozen on the
 * delivery (`courier_pay`, and `platform_part` = the rest, never rounded a second time) and written once to `fleet_entries`.
 * Nothing takes it back: a refund later is the store's or RIZQIM's loss, never the courier's.
 *
 * Callers hold the order's lock.
 */
final class FleetEarnings
{
    /** The order is delivered: with its booking (SettlementRecoveryService), or with the refund of one never booked. */
    public function delivered(Order $order): void
    {
        $delivery = FleetCarriage::of($order);
        if ($delivery !== null) {
            $fee = CommissionPolicy::feeOf($order);
            $this->book($order, $delivery, FleetEntry::DELIVERY, fn (Money $pay) => $fee->minus($pay));
        }
    }

    /**
     * Nobody took it at the door and the order was cancelled: the customer gets everything back, the store pays nothing for
     * the way, and RIZQIM pays the courier as for a delivery.
     */
    public function canceled(Order $order): void
    {
        $delivery = !FleetDelivery::isOf($order) ? null : Delivery::query()->where('order_id', $order->id)->where('courier_kind', CourierKind::FLEET->value)->first();
        if ($delivery !== null && $delivery->picked_up_at !== null && ($delivery->failed_at !== null || $order->cancel_reason?->isDeliveryFailure() === true)) {
            $this->book($order, $delivery, FleetEntry::FAILED_TRIP, fn (Money $pay) => $pay->negated());
        }
    }

    /** @param  \Closure(Money): Money  $platform  what is left to RIZQIM (or lost) by the courier's pay */
    private function book(Order $order, Delivery $delivery, string $type, \Closure $platform): void
    {
        if ($delivery->courier_pay !== null || $delivery->courier_id === null) {
            return;
        }
        $pay = Money::of(BigDecimal::of(CommissionPolicy::feeOf($order)->toString())
            ->multipliedBy((string) ($order->delivery_fee_breakdown['courier_share'] ?? FleetTariff::COURIER_SHARE))
            ->dividedBy(100, Money::SCALE, RoundingMode::HalfUp));

        // RIZQIM's own table: the tenant role has no right on it. One new row of this very delivery, nothing is read
        TenantRls::asApp(fn () => FleetEntry::query()->create([
            'op_id' => "{$type}:{$delivery->uuid}",
            'courier_id' => $delivery->courier_id,
            'order_id' => $order->id,
            'delivery_id' => $delivery->id,
            'type' => $type,
            'amount' => $pay->toString(),
        ]));
        $delivery->update(['courier_pay' => $pay->toString(), 'platform_part' => $platform($pay)->toString()]);
    }
}
