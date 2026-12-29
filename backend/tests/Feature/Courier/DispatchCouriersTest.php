<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Tracking\Gps;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Features\Features;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.1, 7.3): who is on shift, the end of a shift by the staff, the courier settings.
 */
class DispatchCouriersTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
    }

    /** @return array<int, array<string, mixed>> by courier id */
    private function live(User $staff): array
    {
        return collect($this->dispatch($staff, 'GET', 'couriers/live')->assertOk()->json('data'))->keyBy('courier.id')->all();
    }

    public function test_the_store_sees_who_is_on_shift_and_what_they_carry(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $this->assigned();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $away = $this->makeStaff(UserRole::COURIER, $this->otherBranch);
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $other = $this->makeStaff(UserRole::COURIER, null, $this->makeStore('Boshqa'));

        $answer = $this->dispatch($this->manager, 'GET', 'couriers/live')->assertOk();
        CourierContract::assertMatches('dispatch.couriers_live.cash', $answer->json());
        $this->assertSame(['courier' => ['id' => $this->courier->id, 'name' => $this->courier->name], 'on_shift' => true, 'online' => true,
            'needs_reassign' => false, 'active_deliveries' => 2, 'last_seen_s' => null, 'position' => null, 'cash_balance' => '0.00'], $answer->json('data.0'));

        $live = $this->live($this->manager);
        $this->assertFalse($live[$this->manager->id]['on_shift']);
        $this->assertSame([], array_intersect_key($live, array_flip([$away->id, $cook->id, $other->id])));
        $this->assertArrayHasKey($away->id, $this->live($this->owner));
    }

    public function test_a_blocked_courier_with_food_on_the_way_stays_in_sight(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->courier->forceFill(['blocked_at' => now()])->save();
        app(\App\Domain\Courier\Shifts\CourierShifts::class)->signOutCourier($this->courier->id);

        $row = $this->live($this->manager)[$this->courier->id];
        $this->assertSame([true, false, true, 1], [$row['on_shift'], $row['online'], $row['needs_reassign'], $row['active_deliveries']]);

        // The order given to somebody else, the shift is over and they are gone
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->manager->id])->assertOk();
        $this->assertArrayNotHasKey($this->courier->id, $this->live($this->manager));
    }

    public function test_the_staff_end_a_shift_and_what_was_waiting_goes_on(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->assigned();

        $answer = $this->dispatch($this->manager, 'POST', "couriers/{$this->courier->id}/shift/end")->assertOk();

        CourierContract::assertMatches('dispatch.shift_end', $answer->json());
        $this->assertSame(['ended', 'forced', false], [$answer->json('data.shift.state'), $answer->json('data.shift.end_reason'), $answer->json('data.shift.this_device')]);
        $this->assertSame(['released', null], [$delivery->refresh()->state->value, $delivery->courier_id]);
        $this->assertSame((int) $this->manager->id, (int) AuditLog::query()->where('action', 'courier.shift_ended')->sole()->user_id);

        $this->assertSame($answer->json(), $this->dispatch($this->manager, 'POST', "couriers/{$this->courier->id}/shift/end")->assertOk()->json());
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.shift_ended')->count());
    }

    public function test_a_shift_with_an_order_on_the_way_is_not_ended(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $waiting = $this->assigned();
        $away = $this->bring($phone, $this->assigned(), 'picked_up');

        $answer = $this->dispatch($this->manager, 'POST', "couriers/{$this->courier->id}/shift/end")->assertStatus(409);

        CourierContract::assertMatches('dispatch.shift_end.409.active_deliveries', $answer->json());
        $this->assertSame(CourierContract::response('dispatch.shift_end.409.active_deliveries')['message'], $answer->json('message'));
        $this->assertSame([['uuid' => $away->uuid, 'order_code' => $away->order->short_code, 'state' => 'picked_up']], $answer->json('data.deliveries'));
        $this->assertSame([true, 'offered'], [$this->shiftOf($this->courier)->isOpen(), $waiting->refresh()->state->value]);
    }

    public function test_only_a_courier_of_the_store_and_branch_is_found(): void
    {
        $this->startShift($this->phone($this->courier))->assertOk();
        $store = $this->makeStore('Boshqa');
        $this->courierApp(true, $store);
        $never = $this->makeStaff(UserRole::COURIER, $this->branch);

        foreach ([[$this->makeStaff(UserRole::OWNER, null, $store), $this->courier], [$this->makeStaff(UserRole::MANAGER, $this->otherBranch), $this->courier], [$this->manager, $never]] as [$staff, $courier]) {
            $answer = $this->dispatch($staff, 'POST', "couriers/{$courier->id}/shift/end")->assertStatus(404);
            $this->assertSame(CourierContract::response('dispatch.shift_end.404.not_found'), $answer->json());
        }
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());
    }

    /** The panel offers the two switches of the location only where the couriers are tracked. */
    public function test_a_tracked_store_is_told_so_beside_its_settings(): void
    {
        config(['courier.settings.cash_limit' => '0.00', 'courier.gps.enabled' => true, 'courier.gps.ingest_key' => str_repeat('k', Gps::MIN_KEY_LENGTH)]);
        $this->assertSame(CourierContract::response('dispatch.settings'), $this->dispatch($this->owner, 'GET', 'settings')->assertOk()->json());

        Feature::for($this->store)->activate(Features::COURIER_GPS);
        $this->assertSame(CourierContract::response('dispatch.settings.tracking'), $this->dispatch($this->owner, 'GET', 'settings')->assertOk()->json());

        $changed = $this->dispatch($this->owner, 'PUT', 'settings', ['tracking_required' => true, 'track_idle' => true, 'courier_gps' => false])->assertOk()->json('data');
        $this->assertSame([true, true, true], [$changed['tracking_required'], $changed['track_idle'], $changed['courier_gps']]);
        $audit = AuditLog::query()->where('action', 'courier.settings_updated')->sole();
        $this->assertEquals([['tracking_required' => false, 'track_idle' => false], ['tracking_required' => true, 'track_idle' => true]], [$audit->before, $audit->after]);
    }

    public function test_the_settings_are_the_defaults_until_they_are_changed(): void
    {
        // As it is without the fixtures' own (HooksFixtures::courierApp)
        config(['courier.settings.cash_limit' => '0.00']);
        $answer = $this->dispatch($this->owner, 'GET', 'settings')->assertOk();
        $this->assertSame(CourierContract::response('dispatch.settings'), $answer->json());
        $this->assertSame(0, CourierSettings::query()->count());

        $changed = $this->dispatch($this->owner, 'PUT', 'settings', ['confirmation' => 'code', 'fail_wait_s' => 300])->assertOk();
        $this->assertSame(CourierContract::response('dispatch.settings_update'), $changed->json());
        $this->assertSame($changed->json(), $this->dispatch($this->owner, 'GET', 'settings')->json());

        $audit = AuditLog::query()->where('action', 'courier.settings_updated')->sole();
        $this->assertEquals(['confirmation' => 'none', 'fail_wait_s' => 600], $audit->before);
        $this->assertEquals(['confirmation' => 'code', 'fail_wait_s' => 300], $audit->after);

        // The same again: nothing new to tell
        $this->dispatch($this->owner, 'PUT', 'settings', ['fail_wait_s' => 300, 'cash_limit' => 0])->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.settings_updated')->count());
        $this->dispatch($this->owner, 'PUT', 'settings', ['pay_mode' => 'per_delivery', 'pay_amount' => 7000])->assertOk()->assertJsonPath('data.pay_amount', '7000.00');
        $this->dispatch($this->owner, 'PUT', 'settings', ['max_active' => 99])->assertStatus(422);
    }
}
