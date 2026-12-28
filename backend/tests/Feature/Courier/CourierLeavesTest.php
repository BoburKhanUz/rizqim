<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Admin\Customers\UserBlocking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 7, K2-S7 (docs/PHASE7_K2_PLAN.md I-13): a courier is not taken off a store's staff while the store and they still owe
 * each other, whatever the store's flag says. A block is still possible, and settles nothing.
 */
class CourierLeavesTest extends TestCase
{
    use CourierAppFixtures;
    use OpenCashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->useCashBook();
    }

    private function remove(User $employee): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$employee->id}");
    }

    /** @return array<string, array{bool, string, string}> */
    public static function balances(): array
    {
        $cases = [];
        foreach (['on' => true, 'off' => false] as $flag => $on) {
            $cases["app {$flag}, the courier owes"] = [$on, '70000.00', "kuryer do'konga 70 000 so'm qarz"];
            $cases["app {$flag}, the store owes"] = [$on, '-15000.00', "do'kon kuryerga 15 000 so'm qarz"];
        }

        return $cases;
    }

    #[DataProvider('balances')]
    public function test_the_owner_cannot_remove_a_courier_with_an_open_balance(bool $on, string $balance, string $words): void
    {
        $this->courierApp($on);
        $this->balance($this->courier, $balance);

        $refused = $this->remove($this->courier)->assertStatus(409)->assertJsonPath('data', ['reason' => 'courier_has_cash', 'balance' => $balance, 'held' => '0.00']);
        $this->assertStringContainsString($words, $refused->json('message'));
        $this->assertSame([UserRole::COURIER, (int) $this->store->id], [$this->courier->refresh()->role, (int) $this->courier->store_id]);

        // Settled: they go, and the account with its name stays
        $this->balance($this->courier, '0.00');
        $this->remove($this->courier)->assertOk();
        $this->assertSame([UserRole::CUSTOMER, null], [$this->courier->refresh()->role, $this->courier->store_id]);
        $this->assertDatabaseHas('courier_cash_accounts', ['courier_id' => $this->courier->id, 'balance' => '0.00']);
    }

    public function test_goods_in_hand_and_cash_not_booked_yet_count_too_and_a_live_delivery_is_named_first(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->assertSame((int) $this->courier->id, $delivery->cash_held_by);
        $this->remove($this->courier)->assertStatus(409)->assertJsonPath('data.reason', 'courier_has_deliveries');

        // Switched off, the delivery holds nobody; what they carry still does
        $this->courierApp(false);
        $this->remove($this->courier)->assertStatus(409)->assertJsonPath('data', ['reason' => 'courier_has_cash', 'balance' => '0.00', 'held' => (string) $delivery->cash_held_amount]);

        // Delivered, and the booking failed: the job has yet to book it
        Delivery::query()->whereKey($delivery->id)->update(['state' => 'delivered', 'cash_held_by' => null, 'cash_held_amount' => null, 'completed_at' => now(), 'ended_at' => now(), 'cash_booking' => 'due']);
        $this->remove($this->courier)->assertStatus(409)->assertJsonPath('data.reason', 'courier_has_cash');

        Delivery::query()->whereKey($delivery->id)->update(['cash_booking' => 'booked', 'cash_booked_at' => now()]);
        $this->remove($this->courier)->assertOk();
    }

    public function test_the_cash_of_another_store_and_a_colleagues_hold_nobody_here(): void
    {
        $colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->balance($colleague, '90000.00');
        $this->balance($this->courier, '40000.00', $this->makeStore('Neighbour')->id);

        $this->remove($this->courier)->assertOk();
    }

    public function test_a_courier_with_cash_can_be_blocked_and_the_account_does_not_move(): void
    {
        $this->balance($this->courier, '70000.00');
        app(UserBlocking::class)->block($this->courier, $this->owner, 'Pul bilan ketib qoldi');

        $this->assertTrue($this->courier->refresh()->isBlocked());
        $this->assertDatabaseHas('courier_cash_accounts', ['courier_id' => $this->courier->id, 'balance' => '70000.00']);
        $this->remove($this->courier)->assertStatus(409)->assertJsonPath('data.reason', 'courier_has_cash');
    }
}
