<?php

namespace Tests\Feature\AreaDemand;

use App\Models\Address;
use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketplace\MarketplaceFixtures;
use Tests\TestCase;

/**
 * Round X2: a customer nobody delivers to collects an order from the nearest store. The cart's own store list (GET
 * /stores?for=checkout, narrowed to the stores that deliver to the point) does not hold that store, so the cart reads
 * the store from its menu (GET /catalog?store_id=: the same branches and payment settings) and orders a pickup. The
 * preview and the order take it: a pickup asks which branch, never how far the customer lives.
 */
class PickupCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use MarketplaceFixtures;

    // A pin in Andijon tumani that no store's delivery circle reaches
    private const LAT = 40.8000;

    private const LNG = 72.3000;

    public function test_a_store_out_of_delivery_reach_is_read_from_its_menu_and_takes_a_pickup_order(): void
    {
        $customer = User::create(['name' => 'Mijoz', 'phone' => '+998901110081', 'password' => bcrypt('x')]);
        // The same point as the account's own default address (what the list falls back to without lat and lng)
        Address::create(['user_id' => $customer->id, 'title' => 'Uy', 'address' => 'Oq yor', 'latitude' => self::LAT, 'longitude' => self::LNG, 'is_default' => true]);

        $store = $this->marketStore('Andijon kabob', 40.7800, 72.3400, 2); // about 4 km away, delivers 2 km
        $far = Branch::create(['store_id' => $store->id, 'name' => 'Asaka filiali', 'latitude' => 40.6400, 'longitude' => 72.2400, 'radius_km' => 3, 'status' => 'active']);
        $near = Branch::where('store_id', $store->id)->where('id', '!=', $far->id)->firstOrFail();
        $kabob = $this->marketProduct($store, 'Kabob', '30000.00');
        $point = 'lat='.self::LAT.'&lng='.self::LNG;

        foreach ([true, false] as $readModel) {
            $this->withReadModel($readModel);

            // The checkout list does not hold the store, asked with the point or with the account's default address
            foreach (['/api/v1/stores?for=checkout&'.$point, '/api/v1/stores?for=checkout'] as $url) {
                $this->assertSame([], $this->actingAs($customer, 'sanctum')->getJson($url)->assertOk()->json('data'));
            }

            // The pickup list names it, with the nearest branch to start the pickup at
            $this->actingAs($customer, 'sanctum')->getJson('/api/v1/stores?fulfilment=pickup&'.$point)
                ->assertOk()
                ->assertJsonPath('data.0.id', $store->id)
                ->assertJsonPath('data.0.pickup_branch_id', $near->id);

            // Its menu carries what the cart needs: the branches and the payment settings
            $menu = $this->actingAs($customer, 'sanctum')->getJson('/api/v1/catalog?store_id='.$store->uuid)->assertOk();
            $this->assertEqualsCanonicalizing([$near->id, $far->id], array_column($menu->json('data.store.branches'), 'id'));
            $this->assertTrue($menu->json('data.store.payment_settings.pickup_enabled'));
            $this->assertTrue($menu->json('data.store.payment_settings.cash.enabled'));
            $this->assertFalse($menu->json('data.store.is_order_locked'));
        }

        $pickup = [
            'store_id' => $store->id,
            'type' => 'pickup',
            'branch_id' => $near->id,
            'items' => [['variant_id' => $kabob->uuid, 'quantity' => 2]],
        ];

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders/preview', $pickup)
            ->assertOk()
            ->assertJsonPath('data.subtotal', '60000.00')
            ->assertJsonPath('data.delivery_price', '0.00')
            ->assertJsonPath('data.total', '60000.00')
            ->assertJsonPath('data.branch_id', $near->id);
        $this->assertSame(0, Order::count());

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', $pickup + ['payment_method' => 'cash', 'expected_total' => '60000.00'])
            ->assertCreated();
        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame('pickup', $order->type instanceof \BackedEnum ? $order->type->value : $order->type);
        $this->assertSame($near->id, (int) $order->branch_id);
        $this->assertSame($customer->id, (int) $order->user_id);

        // The other branch is as good: the customer may pick any working branch of the store
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders/preview', ['branch_id' => $far->id] + $pickup)
            ->assertOk()
            ->assertJsonPath('data.branch_id', $far->id);
    }

    /**
     * The other side of the same list: it is narrowed by the branches' radius, but a store with delivery zones is routed
     * by its zones (CreateOrderAction), whatever the radius. A zone that reaches past the radius delivers: the store is
     * not in the checkout list for the point, yet the quote, the preview and the order take the delivery. So the cart
     * must ask the quote before it calls such a store out of reach.
     */
    public function test_a_zone_that_reaches_past_the_radius_still_takes_a_delivery_order(): void
    {
        $customer = User::create(['name' => 'Mijoz', 'phone' => '+998901110082', 'password' => bcrypt('x')]);
        $store = $this->marketStore('Andijon kabob', 40.7800, 72.3400, 2); // about 4 km away, radius 2 km
        $branch = Branch::where('store_id', $store->id)->firstOrFail();
        $kabob = $this->marketProduct($store, 'Kabob', '30000.00');
        DeliveryZone::create([
            'store_id' => $store->id, 'name' => 'Tuman', 'delivery_price' => 15000, 'min_order_amount' => 0,
            'polygon' => ['type' => 'Polygon', 'coordinates' => [[[72.25, 40.75], [72.40, 40.75], [72.40, 40.85], [72.25, 40.85], [72.25, 40.75]]]],
        ]);
        $point = 'lat='.self::LAT.'&lng='.self::LNG;

        // Not listed for the point (the radius)...
        $this->assertSame([], $this->actingAs($customer, 'sanctum')->getJson('/api/v1/stores?for=checkout&'.$point)->assertOk()->json('data'));

        // ...but the server's delivery rule delivers there
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/delivery/quote?store='.$store->uuid.'&'.$point.'&subtotal=60000')
            ->assertOk()
            ->assertJsonPath('data.delivery_price', '15000.00')
            ->assertJsonPath('data.branch.id', $branch->id);

        $delivery = [
            'store_id' => $store->id,
            'type' => 'delivery',
            'address' => 'Oq yor, 5-uy',
            'latitude' => self::LAT,
            'longitude' => self::LNG,
            'items' => [['variant_id' => $kabob->uuid, 'quantity' => 2]],
        ];
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders/preview', $delivery)
            ->assertOk()
            ->assertJsonPath('data.delivery_price', '15000.00')
            ->assertJsonPath('data.total', '75000.00')
            ->assertJsonPath('data.branch_id', $branch->id);

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', $delivery + ['payment_method' => 'cash', 'expected_total' => '75000.00'])
            ->assertCreated();
        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame('delivery', $order->type instanceof \BackedEnum ? $order->type->value : $order->type);
        $this->assertSame($branch->id, (int) $order->branch_id);

        // A point outside the zone is refused by the same rule, though the radius would not matter either way
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/delivery/quote?store='.$store->uuid.'&lat=40.9500&lng=72.3000')
            ->assertStatus(422)
            ->assertJsonPath('data.reason', 'outside_zone');
    }
}
