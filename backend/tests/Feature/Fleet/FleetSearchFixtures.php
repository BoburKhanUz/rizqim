<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Chain\DeliveryChain;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetZones;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Domain\Fleet\Models\FleetCourier;
use App\Domain\Fleet\Models\FleetZone;
use App\Enums\OrderStatus;
use App\Features\Features;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Services\Order\OrderStatusService;
use Laravel\Pennant\Feature;

/** FleetFixtures with a zone, two stores that chose RIZQIM, and couriers who work in it. 100 000 of food, a fee of 12 000. */
trait FleetSearchFixtures
{
    use FleetFixtures;
    use FleetLedgerFixtures;

    protected FleetZone $zone;

    protected function setUpSearch(): void
    {
        $this->setUpFleet();
        $zone = app(FleetZones::class)->save(['name' => 'Markaz', 'center_lat' => 41.311081, 'center_lng' => 69.240562, 'radius_m' => 2000]);
        app(FleetZones::class)->saveTariff($zone, ['base_fee' => 12000, 'included_km' => 2, 'per_km_fee' => 2000, 'max_fee' => 30000]);
        $this->zone = app(FleetZones::class)->setOpen($zone, true);
        foreach ([$this->store, $this->other] as $store) {
            Feature::for($store)->activate(Features::SELF_DELIVERY);
            $store->forceFill(['delivery_by' => 'rizqim'])->save();
        }
        $this->inZone($this->rizqimPhone);
    }

    /** @param array{device: \App\Models\Device, token: string, user: \App\Models\User} $phone */
    protected function inZone(array $phone, ?FleetZone $zone = null): array
    {
        FleetCourier::query()->where('courier_id', $phone['user']->id)->update(['zone_id' => ($zone ?? $this->zone)->id]);

        return $phone;
    }

    /** A courier of the zone, on shift from now on. */
    protected function onShift(?FleetZone $zone = null): array
    {
        $phone = $this->inZone($this->phone($this->fleetCourier()), $zone);
        $this->work($phone)->assertOk();

        return $phone;
    }

    protected function newOrder(bool $elsewhere = false, array $attributes = [], OrderStatus $status = OrderStatus::NEW): Order
    {
        $order = $this->rizqimOrder($status, $elsewhere, $attributes + [
            'total_price' => '112000.00', 'delivery_price' => '12000.00', 'commission_rate' => '10.00', 'commission_amount' => '10000.00',
            'commission_channel' => 'rizqim_courier', 'payment_owner' => 'PLATFORM',
            'delivery_fee_breakdown' => ['delivery_by' => 'rizqim', 'courier_share' => '85.00', 'fleet_zone_id' => $this->zone->id],
        ]);
        if ($order->payment_method !== 'cash' && $order->payment_status->value === 'paid') {
            Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'click', 'amount' => '112000.00', 'status' => 'paid', 'paid_at' => now()]);
        }

        return $order;
    }

    protected function moved(Order $order, OrderStatus ...$to): Order
    {
        foreach ($to as $status) {
            $order = app(OrderStatusService::class)->transition($order, $status, (int) $order->store_id === (int) $this->store->id ? $this->owner : $this->otherOwner,
                $status === OrderStatus::CANCELED ? ['cancel_reason' => 'other'] : [])->order;
        }

        return $order->refresh();
    }

    protected function accepted(bool $elsewhere = false, array $attributes = []): Order
    {
        return $this->moved($this->newOrder($elsewhere, $attributes), OrderStatus::ACCEPTED);
    }

    /** Whom the order is offered to, or who has it. */
    protected function with(Order $order): ?int
    {
        return $this->deliveryOf($order)?->courier_id;
    }

    /** @return array{0: string|null, 1: string|null, 2: string|null} */
    protected function turn(Order $order): array
    {
        $delivery = $this->deliveryOf($order);

        return [$delivery?->current_provider, $delivery?->provider_reason?->value, $delivery?->state->value];
    }

    protected function yes(array $phone, Order $order): Delivery
    {
        $delivery = $this->deliveryOf($order) ?? $this->fail('no delivery');
        $this->fleet($phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();

        return $delivery->refresh();
    }

    protected function no(array $phone, Order $order): void
    {
        $this->fleet($phone, 'POST', "deliveries/{$this->deliveryOf($order)?->uuid}/decline", ['reason' => 'too_far'])->assertOk();
    }

    /** The clock, $seconds later: the jobs of the queue ran at once and did nothing, `fleet:tick` does it all. */
    protected function later(int $seconds): void
    {
        $this->travel($seconds)->seconds();
        // Not its shifts: the sessions of the fixtures' phones are not real ones
        app(FleetAssignments::class)->tick();
        app(DeliveryChain::class)->tick();
    }

    protected function live(): int
    {
        return FleetAssignment::query()->live()->count();
    }

    protected function choose(string $by, ?Store $store = null): void
    {
        $store ??= $this->store;
        $store->forceFill(['delivery_by' => $by === 'rizqim' ? 'rizqim' : null,
            'payment_settings' => ['delivery_enabled' => $by !== 'none'] + ($store->payment_settings ?? [])])->save();
    }
}
