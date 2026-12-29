<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave X round 2 (R4): what a buyer's token reads about their own order (GET /orders in every scope and the answer of
 * POST /orders/{uuid}/cancel). An allowlist (CustomerOrderResource): what the order screens show and nothing of the
 * store's bookkeeping (commission, settlement, the merchant account, staff ids, sync flags) and no menu rows (stock,
 * sku) behind the lines.
 */
class CustomerOrderExposureTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    private const ORDER_KEYS = [
        'id', 'uuid', 'short_code', 'store_id', 'branch_id', 'store_name', 'branch_name', 'store_phone', 'status', 'payment_status', 'payment_method', 'order_type',
        'type', 'currency', 'subtotal', 'discount', 'delivery_price', 'packaging_amount', 'packaging_lines',
        'total_price', 'notes', 'cancel_reason', 'cancel_note', 'address', 'shipping_address', 'queue_number',
        'pickup_status', 'pickup_at', 'payment_expires_at', 'can_cancel', 'created_at', 'updated_at', 'items', 'seller', 'receipts', 'refund', 'refund_amount', 'refund_due', 'refund_returned', 'delivery_code',
    ];

    private const ITEM_KEYS = [
        'id', 'product_name', 'variant_name', 'quantity', 'unit', 'unit_price', 'modifiers', 'modifiers_total',
        'total_price', 'combo_parts',
    ];

    private const SHIPPING = ['address' => 'Amir Temur 1, 45-xonadon, 3-qavat', 'latitude' => 41.299517, 'longitude' => 69.279733, 'apartment' => '45', 'floor' => '3'];

    private const PACKAGING = [
        'rule_id' => 7, 'name' => 'Paket', 'basis' => 'order', 'quantity' => 1, 'unit' => 'dona', 'unit_price' => '1000.00',
        'amount' => '1000.00', 'mxik' => '04819001001000000', 'package_code' => '1500001', 'removed' => false, 'removed_reason' => null,
    ];

    private const MODIFIER = ['id' => 3, 'uuid' => '5f0f6d0e-6a5c-4a55-9d53-2f0d3c0f2a11', 'group_id' => 2, 'group_name' => 'Sous', 'name' => 'Achchiq', 'price_delta' => '500.00', 'quantity' => 1, 'total' => '500.00'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        DB::table('product_variants')->where('id', $this->variant->id)->update(['sku' => 'SKU-SECRET-1', 'stock' => 4321]);
    }

    private function placed(OrderStatus $status, array $attributes = []): Order
    {
        $order = $this->makeOrder($status, array_merge([
            'courier_id' => $this->courier->id,
            'manager_id' => $this->manager->id,
            'subtotal' => 41000,
            'delivery_price' => 9000,
            'commission_rate' => 10,
            'commission_channel' => 'marketplace',
            'payment_owner' => 'STORE',
            'settlement_error' => 'ledger down',
            'settlement_attempts' => 2,
            'sync_flags' => [['code' => 'price_changed']],
            'notes' => 'Domofon 45, it bor',
            'shipping_address' => self::SHIPPING,
            'packaging_amount' => 1000,
            'packaging_lines' => [self::PACKAGING],
        ], $attributes));
        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Cheeseburger',
            'variant_name' => 'Regular',
            'quantity' => 2,
            'unit_price' => 20500,
            'modifiers' => [self::MODIFIER],
            'modifiers_total' => 500,
            'total_price' => 41000,
            'mxik_code' => '10202001001000000',
            'note' => 'kitchen note',
        ]);

        return $order;
    }

    /** @param array<string, mixed> $json */
    private function assertCustomerShape(array $json): void
    {
        $this->assertEqualsCanonicalizing(self::ORDER_KEYS, array_keys($json));
        $this->assertCount(1, $json['items']);
        $this->assertEqualsCanonicalizing(self::ITEM_KEYS, array_keys($json['items'][0]));

        // Everything the order screen shows is still there, under the names it reads
        $this->assertSame($this->store->id, $json['store_id']);
        $this->assertSame('Lifecycle Burger', $json['store_name']);
        $this->assertSame($this->branch->name, $json['branch_name']);
        $this->assertSame('delivery', $json['type']);
        $this->assertSame('delivery', $json['order_type']);
        $this->assertSame('cash', $json['payment_method']);
        $this->assertSame('pending', $json['payment_status']);
        $this->assertSame('50000.00', $json['total_price']);
        $this->assertSame('41000.00', $json['subtotal']);
        $this->assertSame('9000.00', $json['delivery_price']);
        $this->assertSame(self::SHIPPING['address'], $json['address']);
        $this->assertEquals(self::SHIPPING, $json['shipping_address']);
        $this->assertSame('Domofon 45, it bor', $json['notes']);
        $this->assertNotNull($json['short_code']);
        $this->assertNotNull($json['created_at']);
        $this->assertSame([['rule_id' => 7, 'name' => 'Paket', 'quantity' => 1, 'unit' => 'dona', 'unit_price' => '1000.00', 'amount' => '1000.00', 'removed' => false]], $json['packaging_lines']);

        $item = $json['items'][0];
        $this->assertSame('Cheeseburger', $item['product_name']);
        $this->assertSame('Regular', $item['variant_name']);
        $this->assertEquals(2, $item['quantity']);
        $this->assertSame('piece', $item['unit']);
        $this->assertSame('20500.00', $item['unit_price']);
        $this->assertSame('41000.00', $item['total_price']);
        $this->assertEquals([self::MODIFIER], $item['modifiers']);
    }

    private function assertNothingInternal(string $body): void
    {
        foreach ([
            'commission', 'settlement', 'payment_owner', 'manager_id', 'courier_id', 'sync_flags', 'price_changed', 'user_id',
            'promo_code_id', 'address_id', 'device_id', 'shift_id', 'waiter_id', 'external_id', 'fiscalized_by', 'deleted_at',
            'SKU-SECRET-1', '4321', '"stock"', '"sku"', '"variant"', '"product"', 'product_variant_id', 'mxik', '1500001',
            'kitchen', 'batch_id', 'added_by', 'price_source', 'ledger down',
        ] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "The customer's response carries `{$leak}`.");
        }
    }

    public function test_every_list_scope_carries_only_what_the_order_screen_shows(): void
    {
        $this->placed(OrderStatus::NEW);
        $this->placed(OrderStatus::DELIVERED);

        foreach (['' => 2, '?scope=active' => 1, '?scope=history' => 1] as $query => $count) {
            $response = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders' . $query)->assertOk();

            $this->assertCount($count, $response->json('data'), "GET /orders{$query}");
            foreach ($response->json('data') as $order) {
                $this->assertCustomerShape($order);
            }
            $this->assertNothingInternal((string) $response->getContent());
        }
    }

    public function test_the_order_names_the_restaurant_and_whom_to_call(): void
    {
        $this->placed(OrderStatus::NEW);
        $read = fn () => $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data.0');

        $this->store->update(['phone' => '+998712000001']);
        $this->branch->update(['phone' => '+998712000002']);
        $this->assertSame(['Lifecycle Burger', $this->branch->name, '+998712000002'], [$read()['store_name'], $read()['branch_name'], $read()['store_phone']]);
        $this->branch->update(['phone' => ' ']);
        $this->assertSame('+998712000001', $read()['store_phone']);
        $this->store->update(['phone' => null]);
        $this->assertNull($read()['store_phone']);

        // More orders cost no query more
        $count = function () use ($read): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $read();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $one = $count();
        $this->placed(OrderStatus::ACCEPTED);
        $this->placed(OrderStatus::ACCEPTED);
        $this->assertSame($one, $count());
    }

    public function test_the_receipt_extras_stay_on_the_list(): void
    {
        $this->placed(OrderStatus::DELIVERED);

        $order = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders?scope=history')->assertOk()->json('data.0');

        $this->assertIsArray($order['seller']);
        $this->assertArrayHasKey('legal_name', $order['seller']);
        $this->assertSame([], $order['receipts']);
        $this->assertNull($order['refund']);
    }

    public function test_the_cancel_answer_is_the_same_shape(): void
    {
        $order = $this->placed(OrderStatus::NEW);

        $response = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/cancel", ['note' => 'Fikrimdan qaytdim'])->assertOk();

        $this->assertSame('canceled', $response->json('data.status'));
        $this->assertSame('customer_request', $response->json('data.cancel_reason'));
        $this->assertSame('Fikrimdan qaytdim', $response->json('data.cancel_note'));
        $this->assertCustomerShape($response->json('data'));
        $this->assertIsArray($response->json('data.seller'));
        $this->assertNothingInternal((string) $response->getContent());
    }

    public function test_a_voided_line_is_not_listed(): void
    {
        $order = $this->placed(OrderStatus::ACCEPTED);
        OrderItem::create([
            'order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Voided cola',
            'quantity' => 1, 'unit_price' => 5000, 'total_price' => 5000, 'voided_at' => now(),
        ]);

        $items = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk()->json('data.0.items');

        $this->assertSame(['Cheeseburger'], array_column($items, 'product_name'));
    }

    public function test_a_combo_line_lists_its_parts_without_prices_or_ids(): void
    {
        $order = $this->placed(OrderStatus::ACCEPTED);
        DB::table('order_items')->where('order_id', $order->id)->update(['combo_parts' => json_encode([[
            'slot_id' => 1, 'slot_uuid' => 'a', 'slot_name' => 'Ichimlik', 'option_id' => 9, 'option_uuid' => 'b', 'variant_id' => 77,
            'variant_uuid' => 'c', 'product_id' => 5, 'name' => 'Pepsi', 'variant_name' => '0,4 l', 'quantity' => 1, 'unit' => 'piece',
            'modifiers' => [], 'price_delta' => '0.00', 'list_price' => '7000.00', 'label' => 'Ichimlik — Pepsi (0,4 l)', 'item_id' => null,
        ]])]);

        $response = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk();

        $this->assertSame(
            [['slot_name' => 'Ichimlik', 'name' => 'Pepsi', 'variant_name' => '0,4 l', 'quantity' => 1, 'label' => 'Ichimlik — Pepsi (0,4 l)']],
            $response->json('data.0.items.0.combo_parts')
        );
        $this->assertStringNotContainsString('list_price', (string) $response->getContent());
    }

    public function test_placing_an_order_and_its_idempotent_replay_answer_with_the_small_shape(): void
    {
        $body = [
            'store_id' => $this->store->id,
            'type' => 'pickup',
            'payment_method' => 'cash',
            'branch_id' => $this->branch->id,
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]],
        ];
        $keys = ['order_uuid', 'order_number', 'status', 'payment_url', 'payment_expires_at'];

        $first = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', $body, ['Idempotency-Key' => 'r4-replay-1'])->assertCreated();
        $replay = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', $body, ['Idempotency-Key' => 'r4-replay-1'])->assertCreated();

        $this->assertEqualsCanonicalizing($keys, array_keys($first->json('data')));
        $this->assertSame($first->json('data'), $replay->json('data'));
        $this->assertSame('true', $replay->headers->get('Idempotent-Replayed'));
        $this->assertNothingInternal((string) $first->getContent());
        $this->assertNothingInternal((string) $replay->getContent());
    }
}
