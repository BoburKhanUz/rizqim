<?php

namespace Tests\Feature\SelfDelivery;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;

/** Delivery stage 1: the flag, a cashier and a waiter, and the press of "Yo'lga chiqdi". */
trait SelfDeliveryFixtures
{
    protected User $cashier;

    protected User $waiter;

    protected function selfDelivery(bool $on = true): void
    {
        $feature = Feature::for($this->store);
        $on ? $feature->activate(Features::SELF_DELIVERY) : $feature->deactivate(Features::SELF_DELIVERY);
    }

    protected function hands(): void
    {
        $this->cashier = $this->makeStaff(UserRole::CASHIER, $this->branch, null, ['name' => 'Dilshod']);
        $this->waiter = $this->makeStaff(UserRole::WAITER, $this->branch, null, ['name' => 'Nodir']);
        $this->branch->update(['phone' => '+998712000001', 'address' => 'Chilonzor 9']);
    }

    protected function press(Order $order, User $person, string $status = 'on_the_way', array $more = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($person->fresh(), 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => $status] + $more);
    }

    protected function ready(array $attributes = []): Order
    {
        return $this->makeOrder(OrderStatus::READY, $attributes);
    }
}
