<?php

namespace Tests\Feature\Courier;

use App\Enums\KitchenItemStatus;
use App\Enums\OrderStatus;
use App\Features\Features;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Store;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use Laravel\Pennant\Feature;
use Tests\Feature\OrderLifecycleFixtures;

/**
 * Wave K0 (docs/PHASE7_PLAN.md, row K0-S): the order hooks of the courier app. The lifecycle store, an order that went
 * through the real status endpoint, and the `courier_app` flag of a store.
 */
trait HooksFixtures
{
    use OrderLifecycleFixtures;

    protected function courierApp(bool $on, ?Store $store = null): void
    {
        // K2: a store that never set a limit asks for the cash before the food leaves (0). The cash has tests of its own
        // (Cash/); elsewhere the couriers may carry as much as they are given
        config(['courier.settings.cash_limit' => '100000000.00']);
        $on ? Feature::for($store ?? $this->store)->activate(Features::COURIER_APP)
            : Feature::for($store ?? $this->store)->deactivate(Features::COURIER_APP);
    }

    protected function statuses(): OrderStatusService
    {
        return app(OrderStatusService::class);
    }

    /**
     * A delivery order with one line of 2 x Cheeseburger that took 2 from the variant's stock (10 -> 8). Its kitchen
     * line is what the order's status says unless $kitchen names it: cooked from `ready` on, to cook before.
     */
    protected function deliveryOrder(OrderStatus $status, array $attributes = [], ?string $kitchen = null): Order
    {
        $kitchen ??= in_array($status, [OrderStatus::NEW, OrderStatus::ACCEPTED, OrderStatus::PREPARING], true) ? 'pending' : 'ready';
        $order = $this->makeOrder($status, $attributes);
        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Cheeseburger',
            'variant_name' => 'Regular',
            'quantity' => 2,
            'unit_price' => 25000,
            'total_price' => 50000,
            'stock_taken' => 2,
            'kitchen_status' => $kitchen,
        ]);
        $this->variant->update(['stock' => 8]);
        OrderStatusHistory::create(['order_id' => $order->id, 'status' => OrderStatus::NEW->value, 'notes' => 'created']);

        return $order->refresh();
    }

    /**
     * The order handed to $courier by the manager through POST /orders/{uuid}/assign-courier.
     */
    protected function assign(Order $order, User $courier): Order
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $courier->id])
            ->assertOk();

        return $order->refresh();
    }

    /** @return list<string> */
    protected function kitchenStatuses(Order $order): array
    {
        return OrderItem::where('order_id', $order->id)->orderBy('id')->get()
            ->map(fn (OrderItem $item) => $item->kitchen_status instanceof KitchenItemStatus ? $item->kitchen_status->value : (string) $item->kitchen_status)
            ->all();
    }
}
