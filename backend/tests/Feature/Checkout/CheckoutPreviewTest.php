<?php

namespace Tests\Feature\Checkout;

use App\Models\Order;
use App\Models\PromoCode;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosTakeaway\PosTakeawayFixtures;
use Tests\TestCase;

/**
 * Audit au4 F1/F4/F5: POST /orders/preview prices the cart with the code POST /orders places it with, so the total the
 * customer confirms (packaging lines, the promo code with its cap, the delivery fee) is the one the order is charged
 * at; nothing is written. An order sent with a stale `expected_total` is refused.
 */
class CheckoutPreviewTest extends TestCase
{
    use PosTakeawayFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosTakeaway();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     */
    private function preview(array $items, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders/preview', array_merge([
            'store_id' => $this->store->id,
            'type' => 'pickup',
            'branch_id' => $this->branch->id,
            'items' => $items,
        ], $overrides));
    }

    public function test_the_preview_total_carries_the_packaging_and_is_what_the_order_is_charged(): void
    {
        $items = [['variant_id' => $this->soup->uuid, 'quantity' => 2]];
        $stock = $this->soup->fresh()->stock;

        $this->preview($items)
            ->assertOk()
            ->assertJsonPath('data.subtotal', '50000.00')
            ->assertJsonPath('data.discount', '0.00')
            ->assertJsonPath('data.delivery_price', '0.00')
            ->assertJsonPath('data.packaging_amount', '7000.00')
            ->assertJsonPath('data.packaging_lines.0.name', 'Paket')
            ->assertJsonPath('data.packaging_lines.0.quantity', 1)
            ->assertJsonPath('data.packaging_lines.0.amount', '1000.00')
            ->assertJsonPath('data.packaging_lines.1.name', "Sho'rva idishi")
            ->assertJsonPath('data.packaging_lines.1.amount', '6000.00')
            ->assertJsonPath('data.total', '57000.00')
            ->assertJsonPath('data.branch_id', $this->branch->id)
            ->assertJsonPath('data.meets_min_order', true);

        // Nothing was written: no order, no stock taken
        $this->assertSame(0, Order::where('channel', 'telegram')->count());
        $this->assertEquals($stock, $this->soup->fresh()->stock);

        // The order is charged exactly the previewed total
        $this->order($items, ['expected_total' => '57000.00'])->assertCreated();
        $order = Order::where('channel', 'telegram')->latest('id')->firstOrFail();
        $this->assertSame('57000.00', Money::of($order->total_price)->toString());
    }

    public function test_the_preview_needs_no_payment_method_and_ignores_the_stores_payment_switches(): void
    {
        $settings = $this->store->payment_settings ?? [];
        $settings['cash'] = ['enabled' => false];
        $this->store->forceFill(['payment_settings' => $settings])->save();

        $this->preview([['variant_id' => $this->soup->uuid, 'quantity' => 1]])->assertOk()->assertJsonPath('data.total', '29000.00');
    }

    public function test_the_promo_cap_and_minimum_are_applied_by_the_preview(): void
    {
        PromoCode::create(['code' => 'CAP', 'type' => 'percentage', 'value' => 50, 'max_discount_amount' => 5000, 'min_order_amount' => 40000, 'is_active' => true]);

        // 50% of 50 000 is capped at 5 000; the packaging is never discounted
        $this->preview([['variant_id' => $this->soup->uuid, 'quantity' => 2]], ['promo_code' => 'cap'])
            ->assertOk()
            ->assertJsonPath('data.discount', '5000.00')
            ->assertJsonPath('data.total', '52000.00');

        // Below the code's minimum: refused on the promo_code field, as POST /orders refuses it
        $this->preview([['variant_id' => $this->soup->uuid, 'quantity' => 1]], ['promo_code' => 'CAP'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('promo_code');
    }

    public function test_a_delivery_preview_adds_the_delivery_fee_and_matches_the_order_placed(): void
    {
        $settings = $this->store->payment_settings ?? [];
        $settings['delivery_fee'] = 9000;
        $settings['delivery_enabled'] = true;
        $this->store->forceFill(['payment_settings' => $settings])->save();
        $delivery = [
            'type' => 'delivery', 'branch_id' => null, 'address' => 'Chilonzor 12',
            'latitude' => (float) $this->branch->latitude, 'longitude' => (float) $this->branch->longitude,
        ];
        $items = [['variant_id' => $this->soup->uuid, 'quantity' => 1]];

        $preview = $this->preview($items, $delivery)->assertOk()
            ->assertJsonPath('data.subtotal', '25000.00')
            ->assertJsonPath('data.delivery_price', '9000.00')
            ->json('data');

        // The order placed for the same cart is stored with exactly the previewed figures
        $placed = $this->order($items, $delivery + ['expected_total' => $preview['total']])->assertCreated();
        $order = Order::where('uuid', $placed->json('data.order_uuid'))->firstOrFail();
        $this->assertSame($preview['total'], Money::of($order->total_price)->toString());
        $this->assertSame($preview['packaging_amount'], Money::of($order->packaging_amount)->toString());
        $this->assertSame($preview['delivery_price'], Money::of($order->delivery_price)->toString());
        $this->assertSame($preview['branch_id'], (int) $order->branch_id);
        $this->assertSame(
            Money::of('34000')->plus($preview['packaging_amount'])->toString(),
            $preview['total'],
        );
        // The bowl rule is for takeaway and pickup only: a delivery never carries it
        $this->assertNotContains("Sho'rva idishi", array_column($preview['packaging_lines'], 'name'));
    }

    public function test_below_the_stores_minimum_the_preview_still_prices_and_says_so(): void
    {
        $this->store->forceFill(['min_order_amount' => 100000])->save();

        $this->preview([['variant_id' => $this->soup->uuid, 'quantity' => 1]])
            ->assertOk()
            ->assertJsonPath('data.meets_min_order', false)
            ->assertJsonPath('data.min_order_amount', '100000.00')
            ->assertJsonPath('data.total', '29000.00');

        // ...the order itself is still refused
        $this->order([['variant_id' => $this->soup->uuid, 'quantity' => 1]])->assertStatus(400);
    }

    public function test_a_dish_that_cannot_be_sold_is_refused_by_the_preview_as_by_the_order(): void
    {
        $this->soup->forceFill(['stock' => 1])->save();

        $this->preview([['variant_id' => $this->soup->uuid, 'quantity' => 2]])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->preview([['variant_id' => $this->soup->uuid, 'quantity' => 1]], ['type' => 'dine_in'])->assertStatus(422);
        $this->postJson('/api/v1/orders/preview', [])->assertStatus(422);
    }

    public function test_an_order_sent_with_a_stale_expected_total_is_refused_and_nothing_is_written(): void
    {
        $items = [['variant_id' => $this->soup->uuid, 'quantity' => 2]];
        $stock = $this->soup->fresh()->stock;

        // The total the old cart showed: without the packaging
        $this->order($items, ['expected_total' => '50000.00'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'total_changed')
            ->assertJsonPath('data.reason', 'total_changed')
            ->assertJsonPath('data.total', '57000.00');

        $this->assertSame(0, Order::where('channel', 'telegram')->count());
        $this->assertEquals($stock, $this->soup->fresh()->stock);

        // Whole so'm as a number, as an app would send it, is the same amount
        $this->order($items, ['expected_total' => 57000])->assertCreated();
    }

    public function test_the_apartment_and_floor_reach_the_order_and_the_address_staff_read(): void
    {
        $response = $this->order([['variant_id' => $this->soup->uuid, 'quantity' => 1]], [
            'type' => 'delivery', 'branch_id' => null, 'address' => 'Chilonzor 12',
            'latitude' => (float) $this->branch->latitude, 'longitude' => (float) $this->branch->longitude,
            'apartment' => ' 45 ', 'floor' => '3',
        ])->assertCreated();

        $order = Order::where('uuid', $response->json('data.order_uuid'))->firstOrFail();
        $this->assertSame('Chilonzor 12, 45-xonadon, 3-qavat', $order->shipping_address['address']);
        $this->assertSame('45', $order->shipping_address['apartment']);
        $this->assertSame('3', $order->shipping_address['floor']);

        // Without them the address is as it was sent
        $plain = $this->order([['variant_id' => $this->soup->uuid, 'quantity' => 1]], [
            'type' => 'delivery', 'branch_id' => null, 'address' => 'Chilonzor 12',
            'latitude' => (float) $this->branch->latitude, 'longitude' => (float) $this->branch->longitude,
        ])->assertCreated();
        $address = Order::where('uuid', $plain->json('data.order_uuid'))->firstOrFail()->shipping_address;
        $this->assertSame('Chilonzor 12', $address['address']);
        $this->assertArrayNotHasKey('apartment', $address);
    }
}
