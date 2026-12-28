<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\StockMovementKind;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\CourierAppFixtures;
use Tests\Feature\Courier\DispatchRequests;

/**
 * K2-S6: the costed menu and the ledger (StockSweepFixtures) in a store with the courier app, and an order that
 * really goes through it: assigned by the manager, carried by a phone's ops, failed at the door and cancelled.
 */
trait WastedDeliveryFixtures
{
    use CourierAppFixtures;
    use DispatchRequests;
    use StockSweepFixtures;

    /** @var array{device: \App\Models\Device, token: string, user: \App\Models\User} */
    protected array $phone;

    /**
     * Go'sht 100 000 so'm/kg, bulochka 2 000 so'm/dona; a Cheeseburger takes 150 g + 1 bun. The cooked-void pass (and
     * with it the ledger's control) is live for the store from the 14th 07:30 UTC; the clock is left at 12:00.
     */
    protected function setUpWastedDeliveries(): void
    {
        $this->setUpCostedMenu();
        $this->courierApp(true);
        $this->customer->forceFill(['phone_verified_at' => now()])->save();
        $this->at('2026-12-14 07:30:00');
        $this->sweep();
        $this->at('2026-12-14 12:00:00');
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    /** An online delivery order of 2 x Cheeseburger placed now, carried to the door by the courier, who could not hand it over. */
    protected function failedDelivery(string $state = 'failed'): Delivery
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->assign($order, $this->courier);

        return $this->bring($this->phone, $this->deliveryOf($order) ?? $this->fail('The assignment made no delivery'), $state);
    }

    /** The panel's decision about a failed delivery. */
    protected function resolveFailure(Delivery $delivery, array $body = ['decision' => 'cancel', 'cancel_reason' => 'delivery_failed_absent']): TestResponse
    {
        return $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/resolve-failure", $body);
    }

    protected function orderOf(Delivery $delivery): Order
    {
        return Order::findOrFail($delivery->order_id);
    }

    protected function lineOf(Delivery|Order $of): OrderItem
    {
        return OrderItem::where('order_id', $of instanceof Delivery ? $of->order_id : $of->id)->orderBy('id')->firstOrFail();
    }

    /** @return array<int, array{0: string, 1: string|null}> */
    protected function waste(OrderItem $line): array
    {
        return $this->moves($line, StockMovementKind::WASTE);
    }

    /** What the two burgers of failedDelivery() take: 300 g and 2 buns, at the prices of the order's moment. */
    protected function twoBurgers(): array
    {
        return [$this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000']];
    }

    protected function minutesLater(int $minutes = 5): void
    {
        $this->travelTo(Carbon::now()->addMinutes($minutes));
    }
}
