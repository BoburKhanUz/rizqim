<?php

namespace Tests\Feature\Courier;

use App\Enums\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave K0 (docs/PHASE7_PLAN.md 7.3 "GET /orders (mavjud, kuryer)", D6): what a courier's token reads from GET /orders,
 * the one answer K0 leaves reduced on purpose (wave X built it: CourierOrderPresenter; the exact key set is
 * CourierOrderExposureTest's). Here the two halves of the K0 criterion: nothing internal (commission, the customer's
 * balance, a Telegram id) is in the answer, AND every field the Mini App's courier screen reads through
 * `packages/ts/staff` is.
 */
class HooksCourierOrderShapeTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    /**
     * The fields of an order the courier's screens read: customer/miniapp/src/pages/CourierDashboard.tsx and the
     * `packages/ts/staff` helpers it calls (orders/status.ts courierActions: `status`; orders/display.ts
     * getShippingAddress: `shipping_address.{address,latitude,longitude}`; orders/cache.ts: `id`, `updated_at`;
     * api/orders.ts: `uuid`; formatOrderCode: `short_code`, `id`). `channel` (status.ts isPosChannel) and
     * `status_histories` (stages.ts) are read as optional and belong to the staff board, never to a courier's order.
     * A field added to the courier screen must be added here and to CourierOrderPresenter.
     */
    private const READ_BY_THE_COURIER_SCREEN = [
        'id', 'uuid', 'short_code', 'status', 'order_type', 'created_at', 'updated_at',
        'address', 'shipping_address', 'notes',
        'payment_status', 'payment_method', 'total_price', 'delivery_price',
        'items', 'user',
    ];

    private const READ_OF_A_LINE = ['product_name', 'quantity', 'unit'];

    private const READ_OF_THE_CUSTOMER = ['name', 'phone'];

    private const READ_OF_THE_DELIVERY_POINT = ['address', 'latitude', 'longitude'];

    /** Never in a courier's answer, at any depth. */
    private const INTERNAL = [
        'commission_amount', 'commission_rate', 'balance', 'telegram_id', 'telegram_username', 'payment_owner',
        'settlement_error', 'settlement_attempts', 'email', 'referrer_id', 'staff_code',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        DB::table('users')->where('id', $this->customer->id)->update(['telegram_id' => '987654321', 'telegram_username' => 'secret_handle', 'balance' => 12345]);
    }

    /**
     * @param  array<int|string, mixed>  $json
     * @return list<string> every key of the answer, at any depth
     */
    private function keysOf(array $json): array
    {
        $keys = [];
        array_walk_recursive($json, function ($value, $key) use (&$keys) {
            $keys[] = (string) $key;
        });
        foreach ($json as $key => $value) {
            $keys[] = (string) $key;
            if (is_array($value)) {
                array_push($keys, ...$this->keysOf($value));
            }
        }

        return array_values(array_unique($keys));
    }

    public function test_the_couriers_list_has_nothing_internal_and_every_field_the_screen_reads(): void
    {
        foreach ([false, true] as $flag) {
            $this->courierApp($flag);
            $open = $this->deliveryOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id, 'commission_rate' => 10, 'delivery_price' => 9000, 'notes' => 'Domofon 45']);
            $done = $this->deliveryOrder(OrderStatus::DELIVERED, ['courier_id' => $this->courier->id]);

            $answers = [
                $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk()->json('data'),
                $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders?scope=history')->assertOk()->json('data'),
                $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data'),
            ];

            foreach ($answers as $orders) {
                $this->assertNotEmpty($orders);
                $text = json_encode($orders);
                foreach (['987654321', 'secret_handle', '12345'] as $secret) {
                    $this->assertStringNotContainsString($secret, $text);
                }
                $this->assertSame([], array_values(array_intersect(self::INTERNAL, $this->keysOf($orders))));

                foreach ($orders as $order) {
                    foreach (self::READ_BY_THE_COURIER_SCREEN as $field) {
                        $this->assertArrayHasKey($field, $order, $field);
                    }
                    foreach ($order['items'] as $line) {
                        foreach (self::READ_OF_A_LINE as $field) {
                            $this->assertArrayHasKey($field, $line, "items.{$field}");
                        }
                    }
                    foreach (self::READ_OF_THE_CUSTOMER as $field) {
                        $this->assertArrayHasKey($field, $order['user'], "user.{$field}");
                    }
                    if ($order['id'] === $open->id) {
                        foreach (self::READ_OF_THE_DELIVERY_POINT as $field) {
                            $this->assertArrayHasKey($field, $order['shipping_address'], "shipping_address.{$field}");
                        }
                        $this->assertNotNull($order['user']['phone']);
                    }
                }
            }
            $this->assertNotNull($done);
        }
    }

    public function test_the_flag_changes_no_other_order_answer(): void
    {
        // D6: with the flag off or on, the owner's and the customer's lists are the same documents
        $this->deliveryOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);
        $read = fn () => [
            $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk()->json('data'),
            $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk()->json('data'),
            $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/orders?scope=active')->assertOk()->json('data'),
        ];

        $off = $read();
        $this->courierApp(true);

        $this->assertSame($off, $read());
    }
}
