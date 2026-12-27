<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave X round 2 (R4): the people on an order as the store's owner and manager read them (GET /orders and the answers
 * of POST /orders/{uuid}/status, /assign-courier and /complete): the customer and the courier as {id, name, phone},
 * the manager as {id, name}. Never a whole users row (Telegram id and handle, balance, e-mail, staff code, referrer).
 */
class StaffOrderRelationExposureTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    private const PERSONAL = [
        '987654321', 'secret_handle', 'customer@example.test', 'Uy manzili', '555000111', 'courier_handle', 'courier@example.test',
        '555000222', 'manager_handle', 'telegram_id', 'telegram_username', 'telegram_photo_url', 'balance', 'email', 'staff_code',
        'referred_by', 'referral_code', 'courier_type', 'phone_verified_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        DB::table('users')->where('id', $this->customer->id)->update([
            'telegram_id' => '987654321', 'telegram_username' => 'secret_handle', 'balance' => 12345,
            'email' => 'customer@example.test', 'address' => 'Uy manzili 77',
        ]);
        DB::table('users')->where('id', $this->courier->id)->update([
            'telegram_id' => '555000111', 'telegram_username' => 'courier_handle', 'email' => 'courier@example.test',
        ]);
        DB::table('users')->where('id', $this->manager->id)->update(['telegram_id' => '555000222', 'telegram_username' => 'manager_handle']);
    }

    private function delivery(OrderStatus $status, array $attributes = []): Order
    {
        return $this->makeOrder($status, array_merge(['courier_id' => $this->courier->id, 'manager_id' => $this->manager->id], $attributes));
    }

    /** @param array<string, mixed> $order */
    private function assertPeople(array $order, bool $withManager = true): void
    {
        $this->assertSame(['id' => $this->customer->id, 'name' => $this->customer->name, 'phone' => $this->customer->phone], $order['user']);
        $this->assertSame(['id' => $this->courier->id, 'name' => $this->courier->name, 'phone' => $this->courier->phone], $order['courier']);
        if ($withManager) {
            $this->assertSame(['id' => $this->manager->id, 'name' => $this->manager->name], $order['manager']);
        }
    }

    private function assertNothingPersonal(string $body): void
    {
        foreach (self::PERSONAL as $leak) {
            $this->assertStringNotContainsString($leak, $body, "The staff response carries `{$leak}`.");
        }
    }

    public function test_owner_and_manager_lists_carry_people_as_a_name_and_a_phone(): void
    {
        $this->delivery(OrderStatus::ON_THE_WAY);
        $this->delivery(OrderStatus::DELIVERED);

        foreach ([$this->owner, $this->manager] as $staff) {
            foreach (['', '?scope=active', '?scope=history'] as $query) {
                $response = $this->actingAs($staff, 'sanctum')->getJson('/api/v1/orders' . $query)->assertOk();

                $this->assertNotEmpty($response->json('data'));
                foreach ($response->json('data') as $order) {
                    $this->assertPeople($order);
                    // The rest of the staff list is as it was
                    $this->assertArrayHasKey('commission_amount', $order);
                    $this->assertArrayHasKey('status_histories', $order);
                    $this->assertArrayHasKey('branch', $order);
                }
                $this->assertNothingPersonal((string) $response->getContent());
            }
        }
    }

    public function test_the_status_answer_carries_people_as_a_name_and_a_phone(): void
    {
        $order = $this->delivery(OrderStatus::COURIER_ASSIGNED);

        $response = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'on_the_way'])->assertOk();

        $this->assertSame('on_the_way', $response->json('data.status'));
        $this->assertPeople($response->json('data'), false);
        $this->assertArrayHasKey('items', $response->json('data'));
        $this->assertNothingPersonal((string) $response->getContent());
    }

    public function test_the_assign_courier_answer_carries_people_as_a_name_and_a_phone(): void
    {
        $order = $this->delivery(OrderStatus::READY, ['courier_id' => null]);

        $response = $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->courier->id])->assertOk();

        $this->assertSame('courier_assigned', $response->json('data.status'));
        $this->assertPeople($response->json('data'), false);
        $this->assertNothingPersonal((string) $response->getContent());
    }

    public function test_the_complete_answer_of_a_manager_carries_no_whole_user(): void
    {
        $order = $this->delivery(OrderStatus::ON_THE_WAY);

        $response = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/complete");

        if ($response->status() === 200) {
            $this->assertPeople($response->json('data'), false);
        }
        $this->assertNothingPersonal((string) $response->getContent());
    }
}
