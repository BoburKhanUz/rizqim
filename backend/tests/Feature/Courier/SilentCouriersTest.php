<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Device;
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

    /** Somebody else gets through to the server: a till of the store that is on */
    private bool $till = true;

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
            if ($this->till) {
                Device::query()->updateOrCreate(['uuid' => '0b7f2c1e-55b1-4b0e-9d6c-3a1f6f0d7a11'], ['store_id' => $this->store->id, 'type' => 'pos', 'name' => 'Kassa', 'last_seen_at' => now()]);
            }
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

    /** Its food may be with the courier already, `picked_up` unsent: the store is told once, and decides by hand. */
    public function test_an_accepted_order_keeps_the_shift_and_the_staff_are_told(): void
    {
        $id = $this->courier->id;
        $phone = $this->onShift();
        $delivery = $this->bring($phone, $this->assigned(), 'accepted');
        $other = $this->staffMember();
        $this->artisan('courier:signals-sweep');
        $this->assertSame(["locationLost:{$id}", "courierSilent:{$id}"], $this->silent(600));
        $this->onShift($other);
        $this->assertNotContains("courierSilent:{$id}", $this->silent(3000), 'once');
        $this->assertTrue($this->open());
        $delivery->refresh();
        $this->assertSame([(int) $id, DeliveryState::ACCEPTED], [$delivery->courier_id, $delivery->state]);

        // The store gives it to somebody else: nothing holds the shift any more
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/dispatch/deliveries/{$delivery->uuid}/reassign", ['courier_id' => $other->id],
            ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $this->assertContains("shiftEnded:{$id}:stale", $this->silent(60));
        $this->assertSame((int) $other->id, $delivery->refresh()->courier_id);
    }

    public function test_an_offer_nobody_accepted_goes_back_with_the_end(): void
    {
        $this->onShift();
        $offered = $this->assigned();
        $offered->forceFill(['state' => DeliveryState::OFFERED, 'accepted_at' => null, 'offer_expires_at' => now()->addDay()])->save();
        $this->artisan('courier:signals-sweep');
        $this->silent(1800);
        $this->assertFalse($this->open());
        $this->assertNotSame((int) $this->courier->id, $offered->refresh()->courier_id);
    }

    /** Accepted, then the whole of it without a connection: picked up, brought, paid for. All of it counts when the phone is back. */
    public function test_food_picked_up_and_handed_over_offline(): void
    {
        $phone = $this->onShift();
        $delivery = $this->bring($phone, $this->assigned(), 'accepted');
        $other = $this->staffMember();
        $this->artisan('courier:signals-sweep');
        $this->silent(120);
        $ops = [$this->op('picked_up', $delivery, [], now(), true)];
        $this->onShift($other);
        $this->silent(1380);
        $ops[] = $this->op('arrived', $delivery, [], now(), true);
        $ops[] = $this->op('delivered', $delivery, [], now()->addSecond(), true);
        $this->silent(900);
        $this->startShift($phone, ['location_enabled' => true])->assertOk();
        $this->assertSame(['applied', 'applied', 'applied'], array_column($this->sync($phone, $ops)->assertOk()->json('data.results'), 'status'));
        $delivery->refresh();
        $this->assertSame([(int) $this->courier->id, OrderStatus::DELIVERED], [$delivery->courier_id, $delivery->order->refresh()->status]);
        $this->assertSame('50000.00', $this->row()['cash_balance'] ?? null);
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

    /** @return list<User> five couriers on shift */
    private function five(): array
    {
        $couriers = [$this->courier, ...array_map(fn () => $this->staffMember(), range(1, 4))];
        foreach ($couriers as $one) {
            $this->onShift($one);
        }
        $this->artisan('courier:signals-sweep');

        return $couriers;
    }

    /** The way from the phones to the server is shut (the edge, the network, a deploy); the scheduler and redis-geo work. */
    public function test_nobody_heard_at_all_is_our_outage(): void
    {
        $couriers = $this->five();
        $this->bring($this->phone($this->courier), $this->assigned(), 'accepted');
        foreach (range(1, 5) as $_) {
            $this->silent(60);
            array_map(fn (User $one) => $this->locate($this->ingest($one), [])->assertOk(), $couriers);
        }
        $this->till = false;
        $this->assertSame([], $this->silent(3 * 3600));
        foreach ($couriers as $one) {
            $this->assertTrue($this->shiftOf($one)?->isOpen(), 'punished by our outage');
        }
        // One is heard again, and with that the count starts for the others, from nothing
        $this->till = true;
        $this->locate($this->ingest($couriers[1]), [])->assertOk();
        $said = [];
        foreach (range(1, 14) as $minute) {
            $said = [...$said, ...$this->silent(60)];
            $this->locate($this->ingest($couriers[1]), [])->assertOk();
            if ($minute === 4) {
                $this->assertSame([], $said);
            }
        }
        $this->assertSame(["locationLost:{$this->courier->id}", "courierSilent:{$this->courier->id}"], $said, 'the one with an order');
        $this->assertCount(3, array_filter($this->silent(120), fn (string $line) => str_starts_with($line, 'locationLost')));
    }

    /** Only the route of the positions is shut: the tills get through, and five phones still do not die in the same minute. */
    public function test_the_route_of_the_positions_alone_is_shut(): void
    {
        $this->five();
        $this->assertSame([], $this->silent(3600));
    }

    /** One courier in the whole network and nothing else that gets through: nobody can tell. It is held against us for an hour, not for ever. */
    public function test_one_phone_does_not_hide_behind_an_outage_for_ever(): void
    {
        $id = $this->courier->id;
        $phone = $this->onShift();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $this->artisan('courier:signals-sweep');
        $this->till = false;
        $this->assertSame([], $this->silent(3600));
        $this->assertSame(["locationLost:{$id}", "courierSilent:{$id}"], $this->silent(720));
    }

    public function test_one_phone_is_missed_as_soon_as_somebody_else_gets_through(): void
    {
        $id = $this->courier->id;
        $phone = $this->onShift();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $this->artisan('courier:signals-sweep');
        $this->till = false;
        $this->assertSame([], $this->silent(1200));
        // A customer's page is as good as a till
        $page = $this->customer->createToken('page')->accessToken;
        $said = [];
        foreach (range(1, 6) as $minute) {
            $page->forceFill(['last_used_at' => now()])->save();
            $said[$minute] = $this->silent(60);
        }
        $this->assertSame([], array_merge(...array_slice($said, 0, 4)));
        $this->assertSame(["locationLost:{$id}"], array_merge(...array_slice($said, 4)));
    }

    /** Three phones that died and one that dozes: nobody is heard for minutes on end, and the dead ones are missed all the same. */
    public function test_dead_phones_do_not_hide_behind_one_that_seldom_speaks(): void
    {
        $couriers = array_slice($this->five(), 0, 4);
        app(\App\Domain\Courier\Shifts\CourierShifts::class)->end($this->shiftOf($this->lastCourier()), CourierShiftEndReason::FORCED);
        foreach (range(1, 5) as $_) {
            $this->silent(540);
            $this->locate($this->ingest($couriers[0]), [])->assertOk();
        }
        $this->assertSame([true, false, false, false], array_map(fn (User $one) => $this->shiftOf($one)?->isOpen(), $couriers));
    }

    private function lastCourier(): User
    {
        return User::query()->where('role', UserRole::COURIER)->orderByDesc('id')->firstOrFail();
    }

    /** The shared Redis was not there when a shift ended: its key is found and dropped, and the phone is told to stop. */
    public function test_the_key_of_an_ended_shift_does_not_stay(): void
    {
        $this->onShift();
        $token = $this->ingest();
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');
        app(\App\Domain\Courier\Shifts\CourierShifts::class)->end($shift, CourierShiftEndReason::FORCED);
        app(ShiftKey::class)->put($shift);
        $this->travel(61)->seconds();
        $this->artisan('courier:signals-sweep');
        $this->locate($token, [$this->at(41.2)])->assertStatus(401);
        $this->assertSame([], $this->geo->read([(int) $this->courier->id])->records);
    }

    /** A phone without an order gives a sign every five minutes: an order given to it changes what is asked of it from then on. */
    public function test_an_order_given_to_a_waiting_courier_does_not_make_them_lost(): void
    {
        $id = $this->courier->id;
        $this->onShift();
        $this->artisan('courier:signals-sweep');
        $this->silent(360);
        $this->travel(40)->seconds();
        $delivery = $this->assigned();
        $this->assertSame(DeliveryState::ACCEPTED, $delivery->state);
        $this->artisan('courier:signals-sweep');
        $this->assertNotContains("locationLost:{$id}", $this->told->getArrayCopy());
        $this->assertSame([true, 400], [$this->row()['online'], $this->row()['last_seen_s']]);
        // The short clocks run from the acceptance: 180 and 300 seconds
        $this->assertSame([], $this->silent(180));
        $this->assertTrue($this->row()['online']);
        $this->travel(1)->seconds();
        $this->assertFalse($this->row()['online']);
        $this->assertSame([], $this->silent(60));
        $this->assertSame(["locationLost:{$id}"], $this->silent(60));
    }

    /** Whoever was silent for too long already is not heard of because an order was given to them. */
    public function test_an_order_does_not_bring_a_silent_courier_back(): void
    {
        $id = $this->courier->id;
        $this->onShift();
        $this->artisan('courier:signals-sweep');
        $this->silent(780);
        $this->assertFalse($this->row()['online']);
        $this->assigned();
        $this->assertFalse($this->row()['online']);
        $this->assertSame([], $this->silent(60));
        $this->assertSame(["locationLost:{$id}", "courierSilent:{$id}"], $this->silent(60), 'fifteen minutes, as without the order; and there is an order');
    }

    /** Food handed over on the way: the new courier's clocks run from the hand-over, those of one with an order already do not start anew. */
    public function test_the_clocks_of_a_hand_over_and_of_a_second_order(): void
    {
        $phone = $this->onShift();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $other = $this->staffMember();
        $this->onShift($other);
        $this->artisan('courier:signals-sweep');
        $this->silent(420);
        $before = count($this->told);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/dispatch/deliveries/{$delivery->uuid}/reassign", ['courier_id' => $other->id],
            ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $this->artisan('courier:signals-sweep');
        $this->assertTrue($this->row($other)['online']);
        $this->assertNotContains("locationLost:{$other->id}", array_slice($this->told->getArrayCopy(), $before));
        $this->assertSame(["locationLost:{$other->id}"], array_values(array_filter($this->silent(300), fn (string $line) => str_ends_with($line, ":{$other->id}"))));

        // Heard of, and silent with that order in hand: another one given to them now changes nothing
        $this->locate($this->ingest($other), [])->assertOk();
        $this->travel(181)->seconds();
        $this->assertFalse($this->row($other)['online']);
        $this->assigned($other);
        $this->assertFalse($this->row($other)['online']);
    }

    /** The pressure is taken off: a phone hears of it with its next batch, which may be five minutes away. */
    public function test_a_phone_that_was_slowed_down_is_not_lost_when_the_pressure_ends(): void
    {
        $phone = $this->onShift();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $this->artisan('courier:signals-sweep');
        $this->geo->press(300, 600);
        $this->locate($this->ingest(), [])->assertOk()->assertJsonPath('data.upload_s', 300);
        $this->geo->press(null, 0);
        $this->assertSame([], $this->silent(360));
        $this->assertTrue($this->row()['online']);
        $this->locate($this->ingest(), [])->assertOk()->assertJsonPath('data.upload_s', 30);
        $this->travel(181)->seconds();
        $this->assertFalse($this->row()['online'], 'told the usual pace again');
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
        $this->assertStringContainsString("Unda restoran puli bor", $said[0]);
        $this->assertStringNotContainsString('olib ketilmagan', $said[0]);
        $this->assertDoesNotMatchRegularExpression('/50.?000/', $said[0]);

        // Ended for the silence, with the money: said as well. Ended by themselves: nobody's business here
        $shift->update(['ended_at' => now(), 'end_reason' => CourierShiftEndReason::STALE]);
        app(\App\Domain\Courier\Notify\StaffNotices::class)->courierSilent((int) $shift->id);
        $this->assertCount(2, $said);
        $this->assertStringContainsString("Unda restoran puli bor", $said[1]);
        $shift->update(['end_reason' => CourierShiftEndReason::MANUAL]);
        app(\App\Domain\Courier\Notify\StaffNotices::class)->courierSilent((int) $shift->id);
        $this->assertCount(2, $said);
    }

    /** Nothing on the way but an order they said yes to: which one, and that it can go to somebody else. */
    public function test_the_notice_about_an_order_that_was_not_collected(): void
    {
        $this->app->forgetInstance(CourierNotifier::class);
        $phone = $this->onShift();
        $waiting = $this->bring($phone, $this->assigned(), 'accepted');
        $said = [];
        $router = \Mockery::mock(\App\Services\Notifications\NotificationRouter::class)->shouldIgnoreMissing();
        $router->shouldReceive('withoutBlocked')->andReturnUsing(fn ($query) => $query);
        $router->shouldReceive('send')->andReturnUsing(function ($user, $message) use (&$said) {
            $said[] = $message->push->body;

            return ['push'];
        });
        $this->app->instance(\App\Services\Notifications\NotificationRouter::class, $router);
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');
        $notices = app(\App\Domain\Courier\Notify\StaffNotices::class);
        $notices->courierSilent((int) $shift->id);
        $this->assertStringContainsString("Hali olib ketilmagan buyurtmalari: #{$waiting->order->short_code}", $said[0]);
        $this->assertStringContainsString("boshqa kuryerga berishingiz mumkin", $said[0]);
        // Beside food on the way both are said, once
        $away = $this->bring($phone, $this->assigned(), 'picked_up');
        $said = [];
        $notices->courierSilent((int) $shift->id);
        $this->assertCount(1, $said);
        $this->assertStringContainsString("Yo'ldagi buyurtmalari: #{$away->order->short_code}", $said[0]);
        $this->assertStringContainsString((string) $waiting->order->short_code, $said[0]);
    }

    private function staffMember(): User
    {
        return User::factory()->create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::COURIER, 'name' => 'Jasur Tursunov']);
    }
}
