<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Models\CourierShift;
use App\Enums\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\Cash\CashFixtures;
use Tests\TestCase;

/** The owner gives a courier another role: not while food is in their hands, and their shift ends with it. */
class CourierRoleChangeTest extends TestCase
{
    use CashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCash('1000000');
    }

    private function role(string $role): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();

        return $this->actingAs($this->owner->refresh(), 'sanctum')->putJson("/api/v1/owner/staff/{$this->courier->id}/role", ['role' => $role, 'branch_id' => $this->branch->id]);
    }

    public function test_a_courier_with_food_in_hand_keeps_the_role_until_it_is_delivered(): void
    {
        $delivery = $this->away();
        $this->role('cook')->assertStatus(409)->assertJsonPath('data.reason', 'courier_has_deliveries');
        $this->assertSame('courier', $this->courier->refresh()->role->value);
        $this->assertNull($this->shiftOf($this->courier)->ended_at);

        // The same role in the same words (another branch, say) is no change of the role: nothing is asked and the shift goes on
        $this->role('courier')->assertOk();
        $this->assertNull($this->shiftOf($this->courier)->ended_at);

        $this->applied($this->phone, 'delivered', $delivery);
        $this->role('cook')->assertOk()->assertJsonPath('data.role', 'cook');
        $shift = CourierShift::query()->where('courier_id', $this->courier->id)->sole();
        $this->assertNotNull($shift->ended_at);
        $this->assertSame(CourierShiftEndReason::FORCED, $shift->end_reason);

        // What they owe is still there to be taken
        $this->assertNotSame('0.00', $this->balance());
        $this->receive($this->courier, $this->balance())->assertOk();
        $this->assertSame('0.00', $this->balance());
    }

    public function test_an_order_not_picked_up_yet_and_the_food_of_a_cancelled_one_hold_the_role_too(): void
    {
        $waiting = $this->assigned();
        $this->role('cook')->assertStatus(409);
        $delivery = $this->bring($this->phone, $waiting, 'picked_up');

        $this->dispatch($this->manager, 'GET', 'cash')->assertOk();
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/orders/{$delivery->order->uuid}/status", ['status' => OrderStatus::CANCELED->value, 'reason' => 'customer_request'])->assertOk();
        $this->assertNotSame('0.00', $this->held());
        $refused = $this->role('cook')->assertStatus(409)->assertJsonPath('data', ['reason' => 'courier_has_deliveries', 'cause' => 'food_not_returned']);
        $this->assertStringContainsString("bekor qilingan buyurtma ovqati", $refused->json('message'));

        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->role('cook')->assertOk();
    }
}
