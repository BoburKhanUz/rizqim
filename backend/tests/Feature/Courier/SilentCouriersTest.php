<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md "Signal yo'qolsa"): a phone that went silent: what the staff see, whom the push and the
 * notice reach and how often, when a shift ends for it and when it never does, and that an outage of ours is nobody's silence.
 */
class SilentCouriersTest extends TestCase
{
    use RefreshDatabase;
    use TrackingFixtures;

    /** @var \ArrayObject<int, string> */
    private \ArrayObject $told;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp(['offer_mode' => 'assign']);
        $this->gps();
        $this->told = $this->notifier();
    }

    /** The minutes pass, and the sweep runs in each. @return list<string> what was said of a silence */
    private function silent(int $seconds): array
    {
        $before = count($this->told);
        foreach (range(1, intdiv($seconds, 60)) as $_) {
            $this->travel(60)->seconds();
            $this->artisan('courier:signals-sweep')->assertSuccessful();
        }

        return array_values(array_filter(array_slice($this->told->getArrayCopy(), $before), fn (string $line) => preg_match('/^(locationLost|courierSilent|shiftEnded)/', $line) === 1));
    }

    private function open(): bool
    {
        return $this->shiftOf($this->courier)?->isOpen() ?? false;
    }

    /** @return array<string, mixed> */
    private function row(?User $courier = null): array
    {
        $this->app['auth']->forgetGuards();
        $live = $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk();
        // `cash_balance` is K2's, for who may see it: a fixture of its own
        $rows = array_map(fn (array $row) => array_diff_key($row, ['cash_balance' => 1]), $live->json('data'));
        foreach ($rows as $row) {
            CourierContract::assertMatches('dispatch.couriers_live', ['data' => [array_diff_key($row, ['mock_location' => 1])]] + $live->json());
        }

        return collect($live->json('data'))->firstWhere('courier.id', ($courier ?? $this->courier)->id);
    }

    public function test_food_on_the_way_one_push_one_notice_and_the_shift_stays(): void
    {
        $id = $this->courier->id;
        $phone = $this->onShift();
        $this->artisan('courier:signals-sweep');
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->assertSame([], $this->silent(240));
        $this->assertSame(["locationLost:{$id}"], $this->silent(60), 'five minutes');
        $this->assertSame([], $this->silent(240));
        $this->assertSame(["courierSilent:{$id}"], $this->silent(60), 'ten minutes');
        // Hours: once per silence, and never ended under the food
        $this->assertSame([], $this->silent(3 * 3600));
        $this->assertTrue($this->open());
        $this->assertSame(DeliveryState::PICKED_UP, $delivery->refresh()->state);

        // Heard of again, and silent again: a silence of its own
        $this->locate($this->ingest(), [])->assertOk();
        $this->assertSame(["locationLost:{$id}", "courierSilent:{$id}"], $this->silent(600));
        // But the push at most once in half an hour
        $this->locate($this->ingest(), [])->assertOk();
        $this->assertSame(["courierSilent:{$id}"], $this->silent(600));
        $this->assertSame(["locationLost:{$id}"], $this->silent(1200));
    }

    public function test_without_an_order_the_clocks_are_longer_and_the_shift_ends_after_half_an_hour(): void
    {
        $id = $this->courier->id;
        $this->onShift();
        $this->artisan('courier:signals-sweep');
        $this->assertSame([], $this->silent(840));
        $this->assertSame(["locationLost:{$id}"], $this->silent(60), 'fifteen minutes');
        $this->assertSame([], $this->silent(840));
        $this->assertTrue($this->open());
        $this->assertSame(["shiftEnded:{$id}:stale"], $this->silent(60));
        $shift = $this->shiftOf($this->courier);
        $this->assertSame(CourierShiftEndReason::STALE, $shift?->end_reason);
        $this->assertNull(app(ShiftKey::class)->get((int) $shift->id));
        $this->assertSame([], $this->geo->read([(int) $id])->records);
    }

    public function test_what_was_not_picked_up_goes_to_somebody_else(): void
    {
        $phone = $this->onShift();
        $delivery = $this->bring($phone, $this->assigned(), 'accepted');
        $other = $this->staffMember();
        $this->artisan('courier:signals-sweep');
        $this->silent(1500);
        $this->onShift($other);
        $this->assertTrue($this->open());
        $this->silent(300);
        $this->assertFalse($this->open());
        $delivery->refresh();
        $this->assertNotSame((int) $this->courier->id, $delivery->courier_id);
        $this->assertTrue($delivery->state->isBeforePickup() || $delivery->state === DeliveryState::RELEASED);
    }

    /** Failed at the door and not brought back; handed over and not confirmed; cancelled and with the courier: food all the same. */
    public function test_food_in_the_hands_whatever_the_delivery_says_keeps_the_shift(): void
    {
        $phone = $this->onShift();
        $failed = $this->bring($phone, $this->assigned(), 'failed');
        $this->artisan('courier:signals-sweep');
        $this->assertSame(["locationLost:{$this->courier->id}", "courierSilent:{$this->courier->id}"], $this->silent(900));
        $this->assertSame([], $this->silent(2700));
        $this->assertTrue($this->open());

        // The new courier has it by the order, the old one in the bag
        $other = $this->staffMember();
        $this->onShift($other);
        $failed->order->forceFill(['courier_id' => $other->id])->save();
        $failed->forceFill(['courier_id' => $other->id, 'handover_pending' => true, 'state' => DeliveryState::PICKED_UP, 'cash_held_by' => $this->courier->id])->save();
        $this->silent(1200);
        $this->assertTrue($this->open());
        $failed->forceFill(['handover_pending' => false, 'cash_held_by' => $other->id])->save();
        $this->silent(60);
        $this->assertFalse($this->open());
    }

    public function test_not_known_is_not_silent(): void
    {
        // An app that never tracks: a request of it makes no record
        $phone = $this->onShift(located: null);
        $this->api($phone, 'GET', 'me')->assertOk();
        $this->artisan('courier:signals-sweep');
        $this->assertSame([], $this->silent(3 * 3600));
        $this->assertTrue($this->open());
        $this->assertSame([true, null, null], [$this->row()['online'], $this->row()['last_seen_s'], $this->row()['position']]);
    }

    public function test_an_outage_of_ours_is_nobodys_silence(): void
    {
        $this->onShift();
        $this->artisan('courier:signals-sweep');
        // redis-geo is down for an hour: no phone could be heard, and nothing ends
        $this->geo->down = true;
        $this->assertSame([], $this->silent(3600));
        $this->geo->down = false;
        $this->assertSame([], $this->silent(840), 'every silence starts anew');
        $this->assertTrue($this->open());
        $this->assertSame(["locationLost:{$this->courier->id}"], $this->silent(120));
        // The scheduler itself did not run
        $this->locate($this->ingest(), [])->assertOk();
        $this->travel(2)->hours();
        $this->artisan('courier:signals-sweep');
        $this->assertTrue($this->open());
        $this->assertSame([], $this->silent(600));
    }

    public function test_under_pressure_the_slower_phones_are_not_lost(): void
    {
        $phone = $this->onShift();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $this->artisan('courier:signals-sweep');
        $this->geo->press(300, 86400);
        $this->assertSame([], $this->silent(840));
        $this->assertTrue($this->row()['online'], 'three of the batches it was asked for');
        $this->assertCount(2, $this->silent(60));
        $this->travel(1)->seconds();
        $this->assertFalse($this->row()['online']);
    }

    /** `stale` closes the shift alone: the balance stays, `block` does not stop it, and the staff hear that there is money. */
    public function test_a_courier_with_the_stores_money(): void
    {
        $this->settings(['end_shift_with_cash' => 'block']);
        $phone = $this->onShift();
        $this->act($phone, 'delivered', $this->bring($phone, $this->assigned(), 'at_customer'));
        $balance = $this->row()['cash_balance'] ?? null;
        $this->assertSame('50000.00', $balance);
        $this->api($phone, 'POST', 'shift/end')->assertStatus(409)->assertJsonPath('data.reason', 'cash_in_hand');
        $entries = \Illuminate\Support\Facades\DB::table('courier_cash_entries')->count();

        $this->artisan('courier:signals-sweep');
        $said = $this->silent(1800);
        $this->assertFalse($this->open());
        $this->assertSame(["locationLost:{$this->courier->id}", "shiftEnded:{$this->courier->id}:stale", "courierSilent:{$this->courier->id}"], $said);
        $this->assertSame($balance, $this->row()['cash_balance'] ?? null);
        $this->assertSame($entries, \Illuminate\Support\Facades\DB::table('courier_cash_entries')->count());
    }

    /** The table of the staff: `dispatch.couriers_live.tracking`. */
    public function test_the_staff_see_who_is_heard_of_and_where(): void
    {
        $phone = $this->onShift();
        $this->assertSame([true, 0, null], [$this->row()['online'], $this->row()['last_seen_s'], $this->row()['position']]);
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->locate($this->ingest(), [$this->at(41.28433, 69.20518, 14)])->assertOk();
        $this->travel(2)->seconds();
        $this->assertSame([true, 2, ['lat' => 41.28433, 'lng' => 69.20518, 'age_s' => 16]], [$this->row()['online'], $this->row()['last_seen_s'], $this->row()['position']]);
        $this->assertArrayNotHasKey('mock_location', $this->row());
        $contact = fn () => $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/deliveries')->assertOk()->json('data.deliveries.0.last_contact_s');
        $this->assertSame(2, $contact());

        $this->locate($this->ingest(), [$this->at(41.5, more: ['mock' => true])])->assertOk();
        $this->assertSame([true, null, true], [$this->row()['online'], $this->row()['position'], $this->row()['mock_location']]);

        $this->travel(180)->seconds();
        $this->assertTrue($this->row()['online']);
        $this->travel(1)->seconds();
        $this->assertSame([false, 181, null], [$this->row()['online'], $this->row()['last_seen_s'], $this->row()['position']]);
        $this->assertSame(181, $contact());
        // Without an order the phone is asked for a sign every five minutes
        $this->act($phone, 'delivered', $delivery);
        $this->travel(720)->seconds();
        $this->assertTrue($this->row()['online']);
        $this->travel(1)->seconds();
        $this->assertFalse($this->row()['online']);
    }

    /** Who is out of contact comes last in the queue, and is not left out of it. */
    public function test_a_new_order_goes_to_who_can_be_reached(): void
    {
        $other = $this->staffMember();
        $this->onShift();
        $this->travel(721)->seconds();
        $this->onShift($other);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $dispatcher = app(DeliveryDispatcher::class);
        $this->assertSame($other->id, $dispatcher->choose($order)?->id);
        // Both silent, redis-geo silent, or a store that is not tracked: the order of K1
        $this->travel(721)->seconds();
        $this->assertSame($this->courier->id, $dispatcher->choose($order)?->id);
        $this->locate($this->ingest($other), [])->assertOk();
        $this->assertSame($other->id, $dispatcher->choose($order)?->id);
        $this->geo->down = true;
        $this->assertSame($this->courier->id, $dispatcher->choose($order)?->id);
        $this->geo->down = false;
        // The only one there is
        $this->api(['token' => app(\App\Services\Auth\TokenService::class)->createDeviceToken($other, $this->phone($other)['device'], 'access', ['*'], now()->addDay())->plainTextToken], 'GET', 'me');
        app(\App\Domain\Courier\Shifts\CourierShifts::class)->end($this->shiftOf($other), CourierShiftEndReason::FORCED);
        $this->assertSame($this->courier->id, $dispatcher->choose($order)?->id);
    }

    /** What an update that emptied the cache took from the phones is there again within a minute. */
    public function test_a_lost_key_of_an_open_shift_comes_back(): void
    {
        $this->onShift();
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');
        app(ShiftKey::class)->forget((int) $shift->id);
        $this->artisan('courier:signals-sweep');
        $this->locate($this->ingest(), [])->assertOk();
        // Not for a phone with no session left
        app(ShiftKey::class)->forget((int) $shift->id);
        \Laravel\Sanctum\PersonalAccessToken::query()->where('tokenable_id', $this->courier->id)->delete();
        \App\Models\RefreshToken::query()->where('user_id', $this->courier->id)->delete();
        $this->artisan('courier:signals-sweep');
        $this->assertNull(app(ShiftKey::class)->get((int) $shift->id));
    }

    public function test_the_notice_says_that_there_is_money_and_never_how_much(): void
    {
        $this->app->forgetInstance(CourierNotifier::class);
        $phone = $this->onShift();
        $this->act($phone, 'delivered', $this->bring($phone, $this->assigned(), 'at_customer'));
        $this->bring($phone, $this->assigned(), 'picked_up');
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');
        $said = [];
        $router = \Mockery::mock(\App\Services\Notifications\NotificationRouter::class)->shouldIgnoreMissing();
        $router->shouldReceive('withoutBlocked')->andReturnUsing(fn ($query) => $query);
        $router->shouldReceive('send')->andReturnUsing(function ($user, $message) use (&$said) {
            $said[] = $message->push->body;

            return ['push'];
        });
        $this->app->instance(\App\Services\Notifications\NotificationRouter::class, $router);
        app(\App\Domain\Courier\Notify\StaffNotices::class)->courierSilent((int) $shift->id);
        $this->assertStringContainsString("Unda do'kon puli bor", $said[0]);
        $this->assertDoesNotMatchRegularExpression('/50.?000/', $said[0]);

        // Ended for the silence, with the money: said as well. Ended by themselves: nobody's business here
        $shift->update(['ended_at' => now(), 'end_reason' => CourierShiftEndReason::STALE]);
        app(\App\Domain\Courier\Notify\StaffNotices::class)->courierSilent((int) $shift->id);
        $this->assertCount(2, $said);
        $this->assertStringContainsString("Unda do'kon puli bor", $said[1]);
        $shift->update(['end_reason' => CourierShiftEndReason::MANUAL]);
        app(\App\Domain\Courier\Notify\StaffNotices::class)->courierSilent((int) $shift->id);
        $this->assertCount(2, $said);
    }

    private function staffMember(): User
    {
        return User::factory()->create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::COURIER, 'name' => 'Jasur Tursunov']);
    }
}
