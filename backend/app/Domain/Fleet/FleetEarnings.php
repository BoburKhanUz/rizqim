<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Earnings\CourierEarnings;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Models\FleetEntry;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Fleet\Payouts\FleetPayouts;
use App\Models\Order;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Support\Money;
use App\Support\Tenancy\TenantRls;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * What a RIZQIM courier earns by an order: their share of RIZQIM's price for the way (`delivery_price`, whole: a discount of the
 * customer's is not the courier's), by the share the order was priced with. Frozen on the delivery (`courier_pay`, and
 * `platform_part` = what the customer paid for the way less that, never rounded a second time, negative where it does not cover
 * it) and written once to `fleet_entries`. Nothing takes it back: a refund later is the store's or RIZQIM's loss, never the
 * courier's.
 *
 * Callers hold the order's lock.
 */
final class FleetEarnings
{
    /** What the way of this order brings its courier. */
    public static function payOf(Order $order): Money
    {
        return Money::of(BigDecimal::of((string) ($order->delivery_price ?? '0'))
            ->multipliedBy((string) ($order->delivery_fee_breakdown['courier_share'] ?? FleetTariff::COURIER_SHARE))
            ->dividedBy(100, Money::SCALE, RoundingMode::HalfUp));
    }

    /** The order is delivered: with its booking (SettlementRecoveryService), or with the refund of one never booked. */
    public function delivered(Order $order): void
    {
        $delivery = FleetCarriage::of($order);
        if ($delivery !== null && $delivery->courier_pay === null && $delivery->courier_id !== null) {
            $delivery->update($this->book($order, $delivery, (int) $delivery->courier_id, FleetEntry::DELIVERY, CommissionPolicy::feeOf($order)));
        }
    }

    /**
     * The order was cancelled after the courier had left with the food, for whatever reason: they made the way. The customer gets
     * everything back, the store pays nothing for it, RIZQIM pays the courier as for a delivery.
     */
    public function canceled(Order $order): void
    {
        $delivery = !FleetDelivery::isOf($order) ? null : Delivery::query()->where('order_id', $order->id)->where('courier_kind', CourierKind::FLEET->value)->first();
        if ($delivery !== null && $delivery->picked_up_at !== null && $delivery->courier_pay === null && $delivery->courier_id !== null) {
            $delivery->update($this->book($order, $delivery, (int) $delivery->courier_id, FleetEntry::FAILED_TRIP, Money::zero()));
        }
    }

    /**
     * The store carries on what $courierId had left with (brought back to it): a trip RIZQIM pays for, and the fee is the store's.
     * What is to be written with the delivery that is being saved.
     *
     * @return array{courier_pay: string, platform_part: string}
     */
    public function takenOver(Order $order, Delivery $delivery, int $courierId): array
    {
        return $this->book($order, $delivery, $courierId, FleetEntry::FAILED_TRIP, Money::zero());
    }

    /**
     * GET /fleet/courier/earnings: the courier's rows of the Tashkent days $first..$last, both included. `paid`: what of `total`
     * RIZQIM has transferred (FleetPayouts), `unpaid`: the rest.
     *
     * @return array{total: string, paid: string, unpaid: string, deliveries: int, cash_collected: string, days: list<array{date: string, deliveries: int, amount: string}>}
     */
    public function between(int $courierId, Carbon $first, Carbon $last): array
    {
        $midnight = fn (string $day) => Carbon::parse($day, CourierEarnings::TIMEZONE)->startOfDay()->utc();
        // The caller's own rows, by the id of the account
        $days = TenantRls::asApp(fn () => FleetEntry::query()->toBase()->where('courier_id', $courierId)
            ->where('created_at', '>=', $midnight($first->toDateString()))->where('created_at', '<', $midnight($last->copy()->addDay()->toDateString()))
            ->selectRaw("((created_at AT TIME ZONE 'UTC') AT TIME ZONE ?)::date AS day, SUM(amount) AS amount", [CourierEarnings::TIMEZONE])
            ->selectRaw('COUNT(*) FILTER (WHERE type = ?) AS deliveries', [FleetEntry::DELIVERY])
            ->selectRaw('COALESCE(SUM(amount) FILTER (WHERE ' . FleetPayouts::PAID . '), 0) AS paid')
            ->groupByRaw('1')->orderByRaw('1')->get());

        $total = Money::sum(...$days->pluck('amount'));
        $paid = Money::sum(...$days->pluck('paid'));

        return [
            'total' => $total->toString(),
            'paid' => $paid->toString(),
            'unpaid' => $total->minus($paid)->toString(),
            'deliveries' => (int) $days->sum('deliveries'),
            'cash_collected' => Money::zero()->toString(),
            'days' => $days->map(fn ($day) => ['date' => (string) $day->day, 'deliveries' => (int) $day->deliveries, 'amount' => Money::of((string) $day->amount)->toString()])->values()->all(),
        ];
    }

    /**
     * @param  Money  $fee  what of the customer's money is there to pay them from
     * @return array{courier_pay: string, platform_part: string}
     */
    private function book(Order $order, Delivery $delivery, int $courierId, string $type, Money $fee): array
    {
        $pay = self::payOf($order);

        // RIZQIM's own table: the tenant role has no right on it. One new row of this very delivery, nothing is read
        TenantRls::asApp(fn () => FleetEntry::query()->create([
            'op_id' => "{$type}:{$delivery->uuid}",
            'courier_id' => $courierId,
            'order_id' => $order->id,
            'delivery_id' => $delivery->id,
            'type' => $type,
            'amount' => $pay->toString(),
        ]));

        return ['courier_pay' => $pay->toString(), 'platform_part' => $fee->minus($pay)->toString()];
    }
}
