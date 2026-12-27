<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave X (X8): what a courier's token reads about an order. Only what the delivery screen shows: no commission,
 * settlement or other internal columns, of the customer only the name and (while the delivery is open) the phone,
 * and once the order is final (delivered, canceled, rejected, refunded) no phone, address, coordinates, apartment or
 * comment any more. Owner and manager responses keep the order's own columns (their people are reduced by round 2,
 * StaffOrderRelationExposureTest); a customer's are CustomerOrderExposureTest's.
 */
class CourierOrderExposureTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    private const ORDER_KEYS = [
        'id', 'uuid', 'short_code', 'status', 'payment_status', 'payment_method', 'order_type', 'type', 'currency',
        'total_price', 'delivery_price', 'notes', 'address', 'shipping_address', 'branch_id', 'courier_id',
        'created_at', 'updated_at', 'items', 'user', 'branch',
    ];

    private const ITEM_KEYS = ['id', 'product_name', 'variant_name', 'quantity', 'unit'];

    private const BRANCH_KEYS = ['id', 'name', 'address', 'phone', 'latitude', 'longitude'];

    // Not the branch's own point (the fixture's): the pick-up point stays in every answer
    private const SHIPPING = ['address' => 'Amir Temur 1, 45-xonadon, 3-qavat', 'latitude' => 41.299517, 'longitude' => 69.279733, 'apartment' => '45', 'floor' => '3'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        // Everything a whole User model would serialize beyond the name and the phone
        DB::table('users')->where('id', $this->customer->id)->update([
            'telegram_id' => '987654321',
            'telegram_username' => 'secret_handle',
            'balance' => 12345,
            'email' => 'customer@example.test',
            'address' => 'Uy manzili 77',
        ]);
    }

    private function delivery(OrderStatus $status, array $attributes = []): Order
    {
        $order = $this->makeOrder($status, array_merge([
            'courier_id' => $this->courier->id,
            'delivery_price' => 9000,
            'commission_rate' => 10,
            'payment_owner' => 'STORE',
            'settlement_error' => 'ledger down',
            'settlement_attempts' => 2,
            'notes' => 'Domofon 45, it bor',
            'shipping_address' => self::SHIPPING,
        ], $attributes));
        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Cheeseburger',
            'variant_name' => 'Regular',
            'quantity' => 2,
            'unit_price' => 20500,
            'total_price' => 41000,
        ]);

        return $order;
    }

    /** @param array<string, mixed> $json */
    private function assertOpenDelivery(array $json): void
    {
        $this->assertEqualsCanonicalizing(self::ORDER_KEYS, array_keys($json));
        $this->assertSame(['name' => $this->customer->name, 'phone' => $this->customer->phone], $json['user']);
        $this->assertSame(self::SHIPPING['address'], $json['address']);
        $this->assertEquals(self::SHIPPING, $json['shipping_address']);
        $this->assertSame('Domofon 45, it bor', $json['notes']);
        $this->assertSame('50000.00', $json['total_price']);
        $this->assertSame('9000.00', $json['delivery_price']);
        $this->assertCount(1, $json['items']);
        $this->assertEqualsCanonicalizing(self::ITEM_KEYS, array_keys($json['items'][0]));
        $this->assertSame('Cheeseburger', $json['items'][0]['product_name']);
        $this->assertEqualsCanonicalizing(self::BRANCH_KEYS, array_keys($json['branch']));
    }

    /** @param array<string, mixed> $json */
    private function assertFinalDelivery(array $json): void
    {
        $this->assertEqualsCanonicalizing(self::ORDER_KEYS, array_keys($json));
        // The "delivered today" list and its totals: the name, the code, the time and the two amounts stay
        $this->assertSame(['name' => $this->customer->name, 'phone' => null], $json['user']);
        $this->assertNull($json['address']);
        $this->assertNull($json['shipping_address']);
        $this->assertNull($json['notes']);
        $this->assertSame('50000.00', $json['total_price']);
        $this->assertSame('9000.00', $json['delivery_price']);
        $this->assertNotNull($json['updated_at']);
        $this->assertNotNull($json['short_code']);
    }

    private function assertNothingPersonalOrInternal(string $body, bool $final): void
    {
        foreach (['987654321', 'secret_handle', '12345', 'customer@example.test', 'Uy manzili', 'commission', 'settlement', 'payment_owner', 'telegram_id', 'balance', 'user_id', 'manager_id', 'promo_code_id', 'unit_price'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "The courier's response carries `{$leak}`.");
        }
        if ($final) {
            foreach ([$this->customer->phone, 'Amir Temur', '41.299517', '69.279733', '45-xonadon', 'Domofon'] as $leak) {
                $this->assertStringNotContainsString((string) $leak, $body, "A final order still carries `{$leak}` for the courier.");
            }
        }
    }

    public function test_the_active_list_carries_only_what_the_delivery_screen_shows(): void
    {
        $this->delivery(OrderStatus::ON_THE_WAY);

        $response = $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk();

        $this->assertOpenDelivery($response->json('data.0'));
        $this->assertNothingPersonalOrInternal((string) $response->getContent(), false);
    }

    public function test_the_legacy_unscoped_list_is_shaped_the_same(): void
    {
        $this->delivery(OrderStatus::COURIER_ASSIGNED);
        $this->delivery(OrderStatus::DELIVERED);

        $response = $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders')->assertOk();
        $byStatus = collect($response->json('data'))->keyBy('status');

        $this->assertOpenDelivery($byStatus['courier_assigned']);
        $this->assertFinalDelivery($byStatus['delivered']);
        $this->assertNothingPersonalOrInternal((string) $response->getContent(), false);
    }

    public function test_final_orders_lose_the_phone_the_address_and_the_comment(): void
    {
        foreach ([OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED] as $status) {
            $this->delivery($status);
        }

        $response = $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders?scope=history')->assertOk();

        $this->assertCount(4, $response->json('data'));
        foreach ($response->json('data') as $order) {
            $this->assertFinalDelivery($order);
        }
        $this->assertNothingPersonalOrInternal((string) $response->getContent(), true);
    }

    public function test_the_complete_response_is_already_the_final_shape(): void
    {
        $order = $this->delivery(OrderStatus::ON_THE_WAY);

        $response = $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/complete")->assertOk();

        $this->assertSame('delivered', $response->json('data.status'));
        $this->assertFinalDelivery($response->json('data'));
        $this->assertNothingPersonalOrInternal((string) $response->getContent(), true);
    }

    public function test_the_status_response_of_a_pick_up_keeps_the_delivery_details(): void
    {
        $order = $this->delivery(OrderStatus::COURIER_ASSIGNED);

        $response = $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'on_the_way'])->assertOk();

        $this->assertSame('on_the_way', $response->json('data.status'));
        $this->assertOpenDelivery($response->json('data'));
        $this->assertNothingPersonalOrInternal((string) $response->getContent(), false);
    }

    public function test_the_status_response_of_a_delivery_is_the_final_shape(): void
    {
        $order = $this->delivery(OrderStatus::ON_THE_WAY);

        $response = $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'delivered'])->assertOk();

        $this->assertFinalDelivery($response->json('data'));
        $this->assertNothingPersonalOrInternal((string) $response->getContent(), true);
    }

    public function test_a_voided_line_is_not_listed(): void
    {
        $order = $this->delivery(OrderStatus::ON_THE_WAY);
        OrderItem::create([
            'order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Voided cola',
            'quantity' => 1, 'unit_price' => 5000, 'total_price' => 5000, 'voided_at' => now(),
        ]);

        $items = $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk()->json('data.0.items');

        $this->assertSame(['Cheeseburger'], array_column($items, 'product_name'));
    }

    public function test_owner_manager_and_customer_responses_keep_what_their_screens_read(): void
    {
        $this->delivery(OrderStatus::ON_THE_WAY);
        $this->delivery(OrderStatus::DELIVERED);

        foreach ([$this->owner, $this->manager] as $staff) {
            foreach (['', '?scope=active', '?scope=history'] as $query) {
                $order = $this->actingAs($staff, 'sanctum')->getJson('/api/v1/orders' . $query)->assertOk()->json('data.0');
                $this->assertSame(self::SHIPPING['address'], $order['address']);
                $this->assertSame($this->customer->phone, $order['user']['phone']);
                $this->assertArrayHasKey('commission_amount', $order);
                $this->assertArrayHasKey('status_histories', $order);
                $this->assertArrayHasKey('category', $order['items'][0]['variant']['product']);
            }
        }

        $own = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders?scope=history')->assertOk()->json('data.0');
        $this->assertSame(self::SHIPPING['address'], $own['address']);
        $this->assertSame('Domofon 45, it bor', $own['notes']);
        $this->assertArrayHasKey('seller', $own);
        // Round 2 (R4): the buyer's own shape (CustomerOrderExposureTest): the line's snapshot, no menu row behind it
        $this->assertSame('Cheeseburger', $own['items'][0]['product_name']);
        $this->assertArrayNotHasKey('variant', $own['items'][0]);
    }
}
