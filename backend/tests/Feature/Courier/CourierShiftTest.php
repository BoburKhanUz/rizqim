<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Events\CourierShiftChanged;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Enums\OrderStatus;
use App\Models\PosAppRelease;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Auth\DeviceService;
use App\Services\Admin\System\FeatureFlagAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.1, 7.2): the courier's shift: start, takeover, end, and what the system does to it.
 */
class CourierShiftTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
    }

    public function test_a_shift_starts_once_on_one_phone_and_the_answer_is_the_fixtures(): void
    {
        $phone = $this->phone($this->courier);
        Event::fake([CourierShiftChanged::class]);

        $first = $this->startShift($phone)->assertOk();
        CourierContract::assertMatches('courier.shift_start', $first->json());
        $this->assertSame(['open', true, null, null], [$first->json('data.shift.state'), $first->json('data.shift.this_device'), $first->json('data.ingest'), $first->json('data.gps')]);

        // Again, with a new Idempotency-Key: the same shift, nobody hears of it twice
        $this->assertSame($first->json('data'), $this->startShift($phone)->assertOk()->json('data'));
        $this->assertSame(1, CourierShift::query()->count());
        Event::assertDispatchedTimes(CourierShiftChanged::class, 1);

        $shift = $this->shiftOf($this->courier);
        $this->assertSame([$this->store->id, $this->branch->id, $phone['device']->id], [$shift->store_id, $shift->branch_id, $shift->device_id]);
        $this->assertSame(['courier_id' => $this->courier->id, 'device_id' => $phone['device']->id, 'store_id' => $this->store->id], app(ShiftKey::class)->get($shift->id));
    }

    public function test_a_second_phone_is_refused_and_takes_the_shift_over_when_it_says_so(): void
    {
        $old = $this->phone($this->courier);
        $new = $this->phone($this->courier);
        $uuid = $this->startShift($old)->json('data.shift.uuid');

        $refused = $this->startShift($new)->assertStatus(409);
        $this->assertSame(CourierContract::response('courier.shift_start.409.shift_on_other_device'), $refused->json());
        $this->assertFalse($this->api($new, 'GET', 'me')->json('data.shift.this_device'));

        $taken = $this->startShift($new, ['takeover' => true])->assertOk();
        $this->assertSame([$uuid, true], [$taken->json('data.shift.uuid'), $taken->json('data.shift.this_device')]);
        $this->assertSame(1, CourierShift::query()->count());
        $this->assertSame($new['device']->id, app(ShiftKey::class)->get($this->shiftOf($this->courier)->id)['device_id'], 'the old phone lost its permission key');
        $this->assertFalse($this->api($old, 'GET', 'me')->json('data.shift.this_device'));
        $this->startShift($old)->assertStatus(409);
    }

    public function test_the_device_of_the_body_must_be_the_tokens_own(): void
    {
        $phone = $this->phone($this->courier);
        $other = $this->phone($this->courier);
        foreach ([$other['device']->uuid, (string) Str::uuid(), $this->phone($this->manager)['device']->uuid] as $uuid) {
            $this->assertSame('device_invalid', $this->startShift($phone, ['device_uuid' => $uuid])->assertStatus(403)->json('data.reason'));
        }
        $this->assertSame(0, CourierShift::query()->count());
    }

    public function test_notifications_are_asked_for_only_in_a_store_that_offers_and_only_when_the_app_says_they_are_off(): void
    {
        $phone = $this->phone($this->courier);
        $refused = $this->startShift($phone, ['notifications_enabled' => false])->assertStatus(422);
        $this->assertSame(CourierContract::response('courier.shift_start.422.notifications_required'), $refused->json());

        $this->settings(['offer_mode' => 'assign']);
        $this->startShift($phone, ['notifications_enabled' => false])->assertOk();
    }

    public function test_left_out_notifications_are_unknown_and_not_refused(): void
    {
        $phone = $this->phone($this->courier);
        $this->api($phone, 'POST', 'shift/start', ['device_uuid' => $phone['device']->uuid])->assertOk();
    }

    public function test_an_outdated_app_opens_no_shift_and_reads_no_me_but_its_lists_and_sync_go_on(): void
    {
        $this->release('1.0.0', 1, ['is_minimum' => true, 'minimum_from' => now()->subDay()]);
        $phone = $this->phone($this->courier, '0.9.0+3');

        foreach ([$this->startShift($phone), $this->api($phone, 'GET', 'me')] as $refused) {
            $refused->assertStatus(426);
            CourierContract::assertMatches('courier.shift_start.426.app_outdated', $refused->json());
            $this->assertSame(['app_outdated', '0.9.0+3', '1.0.0+1'], [$refused->json('data.reason'), $refused->json('data.current'), $refused->json('data.minimum')]);
            // Whose phone it is: an outdated app cannot read `me`, and still has to send its own courier's queue
            $this->assertSame(['id' => $this->courier->id, 'store_id' => $this->store->id], $refused->json('data.courier'));
        }
        $this->api($phone, 'GET', 'deliveries')->assertOk();
        $this->sync($phone, [$this->op('picked_up', (string) Str::uuid7())])->assertOk();

        // The version the request carries wins over the stored one
        $this->api($phone, 'GET', 'me', [], ['X-Rizqim-App-Version' => '1.0.0+1'])->assertOk();
    }

    public function test_me_is_the_fixture_with_a_shift_without_one_and_on_another_phone(): void
    {
        $phone = $this->phone($this->courier);
        $this->release('1.0.0', 1);
        $none = $this->api($phone, 'GET', 'me')->assertOk();
        CourierContract::assertMatches('courier.me.no_shift', $none->json());
        $this->assertNull($none->json('data.shift'));

        $this->startShift($phone)->assertOk();
        $me = $this->api($phone, 'GET', 'me')->assertOk();
        CourierContract::assertMatches('courier.me', $me->json());
        $this->assertSame($this->courier->id, $me->json('data.courier.id'));
        $this->assertSame(['id' => $this->branch->id, 'name' => 'Main Branch'], $me->json('data.courier.branch'));
        $this->assertContains('deliveries.manage', $me->json('data.courier.permissions'));
        $this->assertNotContains('orders.assign_courier', $me->json('data.courier.permissions'));
        $this->assertSame(['ok', '1.0.0+1'], [$me->json('data.release.state'), $me->json('data.release.latest')]);
        $this->assertSame(array_keys(CourierContract::response('courier.me')['data']['settings']), array_keys($me->json('data.settings')));
        $this->assertNull($me->json('data.ingest'));
        $this->assertNull($me->json('data.gps'));
        $this->assertSame(['balance' => '0.00', 'held' => '0.00', 'limit' => '100000000.00'], $me->json('data.cash'));

        CourierContract::assertMatches('courier.me.other_device', $this->api($this->phone($this->courier), 'GET', 'me')->json());
        // An owner standing in as a courier has no branch of their own
        $this->assertNull($this->api($this->phone($this->owner), 'GET', 'me')->assertOk()->json('data.courier.branch'));
    }

    /**
     * `me` depends on the caller and on the store (courier_settings): it answers 304 while neither moved.
     */
    public function test_me_is_conditional_on_the_caller_and_the_stores_settings(): void
    {
        $phone = $this->phone($this->courier);
        $this->settings(['fail_wait_s' => 600]);
        $etag = fn () => (string) $this->api($phone, 'GET', 'me')->assertOk()->headers->get('ETag');

        $tag = $etag();
        $this->assertNotSame('', $tag);
        $this->api($phone, 'GET', 'me', [], ['If-None-Match' => $tag])->assertStatus(304);

        $this->settings(['fail_wait_s' => 300]);
        $changed = $this->api($phone, 'GET', 'me', [], ['If-None-Match' => $tag])->assertOk();
        $this->assertSame(300, $changed->json('data.settings.fail_wait_s'));

        $tag = $etag();
        $this->startShift($phone)->assertOk();
        $this->api($phone, 'GET', 'me', [], ['If-None-Match' => $tag])->assertOk();
    }

    public function test_the_end_is_answered_the_same_again_and_lets_go_of_what_was_not_picked_up(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $shiftId = $this->shiftOf($this->courier)->id;
        $offered = $this->assigned();
        $accepted = $this->assigned();
        $this->api($phone, 'POST', "deliveries/{$accepted->uuid}/accept")->assertOk();

        $ended = $this->api($phone, 'POST', 'shift/end')->assertOk();
        CourierContract::assertMatches('courier.shift_end', $ended->json());
        $this->assertSame(['ended', 'manual'], [$ended->json('data.shift.state'), $ended->json('data.shift.end_reason')]);
        $this->assertNull(app(ShiftKey::class)->get($shiftId), 'the permission key dies with the shift');

        foreach ([$offered, $accepted] as $delivery) {
            $delivery->refresh();
            $this->assertSame(['released', null], [$delivery->state->value, $delivery->courier_id]);
            $this->assertSame(OrderStatus::READY, $delivery->order->status);
            $this->assertNull($delivery->order->courier_id);
        }
        $this->assertSame($ended->json('data'), $this->api($phone, 'POST', 'shift/end')->assertOk()->json('data'));
        $this->assertNull($this->api($phone, 'GET', 'me')->json('data.shift'));
    }

    public function test_a_courier_who_never_had_a_shift_has_none_to_end(): void
    {
        $this->assertSame('not_found', $this->api($this->phone($this->courier), 'POST', 'shift/end')->assertStatus(404)->json('data.reason'));
    }

    public function test_a_shift_does_not_end_with_food_on_the_way(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $waiting = $this->assigned();
        foreach (['picked_up', 'at_customer', 'failed'] as $state) {
            $delivery = $this->bring($phone, $this->assigned(), $state);
            $refused = $this->api($phone, 'POST', 'shift/end')->assertStatus(409);
            CourierContract::assertMatches('courier.shift_end.409.active_deliveries', $refused->json());
            $this->assertSame(CourierContract::response('courier.shift_end.409.active_deliveries')['message'], $refused->json('message'));
            $this->assertSame([['uuid' => $delivery->uuid, 'order_code' => $delivery->order->short_code, 'state' => $state]], $refused->json('data.deliveries'));
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        }
        // Refused: nothing was let go
        $this->assertSame('offered', $waiting->refresh()->state->value);
        $this->api($phone, 'POST', 'shift/end')->assertOk();
    }

    /**
     * 5.2, move 11 and move 10: a cancelled order never keeps a shift open, whatever state its delivery was in; nor does
     * a failed one whose food is back.
     */
    public function test_cancelling_in_every_live_state_cancels_the_delivery_and_frees_the_shift(): void
    {
        foreach (['offered', 'accepted', 'picked_up', 'at_customer', 'failed', 'returned'] as $state) {
            $phone = $this->phone($this->courier);
            $this->startShift($phone, ['takeover' => true])->assertOk();
            $delivery = $this->bring($phone, $this->assigned(), $state);
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();

            $delivery->refresh();
            $this->assertSame('canceled', $delivery->state->value, $state);
            $this->assertNotNull($delivery->ended_at, $state);
            $this->assertSame(in_array($state, ['picked_up', 'at_customer', 'failed'], true), $delivery->return_pending, $state);
            $this->assertSame('canceled', $this->events($delivery)[count($this->events($delivery)) - 1]);
            $this->api($phone, 'POST', 'shift/end')->assertOk();
        }
    }

    public function test_failed_and_returned_frees_the_shift(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $delivery = $this->bring($phone, $this->assigned(), 'failed');
        $this->api($phone, 'POST', 'shift/end')->assertStatus(409);

        $this->travel(1201)->seconds();
        $result = $this->act($phone, 'returned', $delivery);
        $this->assertSame(['applied', 'failed'], [$result['status'], $result['delivery']['state']]);
        $this->assertNotNull($result['delivery']['times']['returned_at']);
        $this->api($phone, 'POST', 'shift/end')->assertOk();
        // The order still waits for the staff's decision
        $this->assertSame(OrderStatus::ON_THE_WAY, $delivery->order->refresh()->status);
    }

    public function test_the_system_ends_a_shift_with_its_reason_or_is_told_what_is_on_the_way(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $shifts = app(CourierShifts::class);
        try {
            $shifts->end($this->shiftOf($this->courier), CourierShiftEndReason::MAX);
            $this->fail('A shift with food on the way was ended');
        } catch (\App\Domain\Courier\Http\CourierRefusal $e) {
            $this->assertSame(['active_deliveries', 409], [$e->reason, $e->status]);
        }
        $this->act($phone, 'delivered', $delivery);
        $ended = $shifts->end($this->shiftOf($this->courier), CourierShiftEndReason::MAX);
        $this->assertSame(CourierShiftEndReason::MAX, $ended->end_reason);
        // Ended already: the reason stays
        $this->assertSame(CourierShiftEndReason::MAX, $shifts->end($ended, CourierShiftEndReason::FORCED)->end_reason);
        $this->assertSame(1, $ended->refresh()->deliveries_count);
    }

    public function test_a_blocked_courier_without_food_is_signed_out(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $shift = $this->shiftOf($this->courier);
        $delivery = $this->assigned();

        app(UserBlocking::class)->block($this->courier->refresh(), $this->owner, 'Sinov');

        $this->assertSame(['signed_out', false], [$shift->refresh()->end_reason?->value, $shift->needs_reassign]);
        $this->assertNull(app(ShiftKey::class)->get($shift->id));
        $this->assertSame('released', $delivery->refresh()->state->value);
        $this->api($phone, 'GET', 'me')->assertStatus(401);
    }

    public function test_a_blocked_courier_with_food_needs_a_reassignment_and_is_signed_out_once_it_is_settled(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $shift = $this->shiftOf($this->courier);
        $first = $this->bring($phone, $this->assigned(), 'picked_up');
        $second = $this->bring($phone, $this->assigned(), 'at_customer');

        app(UserBlocking::class)->block($this->courier->refresh(), $this->owner, 'Sinov');
        $this->assertTrue($shift->refresh()->isOpen());
        $this->assertTrue($shift->needs_reassign);
        $this->assertNull(app(ShiftKey::class)->get($shift->id), 'the permission key dies at the block');

        $this->setStatus($first->order, $this->owner, 'canceled')->assertOk();
        $this->assertTrue($shift->refresh()->isOpen(), 'one is still on the way');
        $colleague = $this->makeStaff(\App\Enums\UserRole::COURIER, $this->branch);
        $this->statuses()->transition($second->order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $colleague->id, 'reassign_on_the_way' => true]);
        $this->assertSame('signed_out', $shift->refresh()->end_reason?->value);
    }

    /** @return array<string, array{string, bool, bool}> */
    public static function goneMeanwhile(): array
    {
        return [
            'blocked with food on the way' => ['blocked', true, false],
            'blocked with food on the way, from another phone' => ['blocked', true, true],
            'blocked without food' => ['blocked', false, false],
            'taken out of the store' => ['retired', true, false],
            'no courier any more' => ['waiter', true, false],
        ];
    }

    /**
     * The request passed the guard a moment before the block (the removal, the new role) committed: start() is the first to
     * see it, and neither gives the shift back to them nor opens another.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('goneMeanwhile')]
    public function test_a_start_that_passed_the_guard_before_a_block_gives_nothing_back(string $how, bool $food, bool $takeover): void
    {
        $phone = $this->phone($this->courier);
        $spare = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        if ($food) {
            $this->bring($phone, $this->assigned(), 'picked_up');
        }
        // The controller's first look for the service: past every middleware, before start()
        $done = false;
        $this->app->afterResolving(CourierShifts::class, function () use (&$done, $how) {
            if ($done) {
                return;
            }
            $done = true;
            $user = \App\Models\User::query()->findOrFail($this->courier->id);
            match ($how) {
                'blocked' => app(UserBlocking::class)->block($user, $this->owner, 'Sinov'),
                'retired' => $user->retireFromStore(),
                'waiter' => $user->forceFill(['role' => \App\Enums\UserRole::WAITER])->save(),
            };
        });
        $response = $this->startShift($takeover ? $spare : $phone, ['takeover' => $takeover]);

        $this->assertTrue($done);
        if ($how === 'waiter') {
            $response->assertStatus(403)->assertExactJson(['success' => false, 'message' => 'Bu hisob kuryer sifatida ishlay olmaydi.', 'data' => ['reason' => 'not_courier']]);
        } else {
            // Word for word what the guard says to the next request
            $response->assertStatus(401);
            $this->assertSame($this->api($phone, 'GET', 'me')->assertStatus(401)->json(), $response->json());
        }
        $shift = CourierShift::query()->where('courier_id', $this->courier->id)->sole();
        $this->assertSame([$food, $food && $how !== 'waiter', (int) $phone['device']->id], [$shift->isOpen(), $shift->needs_reassign, (int) $shift->device_id]);
    }

    public function test_the_shift_that_waits_ends_with_the_hand_over_of_what_it_waited_for(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        app(UserBlocking::class)->block($this->courier->refresh(), $this->owner, 'Sinov');
        $this->assertTrue($this->shiftOf($this->courier)->needs_reassign);

        $this->setStatus($delivery->order, $this->manager, 'delivered')->assertOk();
        $shift = $this->shiftOf($this->courier);
        $this->assertSame(['signed_out', false, 1], [$shift->end_reason?->value, $shift->needs_reassign, $shift->deliveries_count]);
    }

    public function test_a_revoked_device_ends_the_shift_that_is_open_on_it_and_no_other(): void
    {
        $phone = $this->phone($this->courier);
        $spare = $this->phone($this->courier);
        $this->startShift($phone);
        app(DeviceService::class)->revoke($spare['device'], $this->owner);
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());

        app(DeviceService::class)->revoke($phone['device'], $this->owner);
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
    }

    public function test_switching_the_flag_off_ends_the_shifts_and_their_keys(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone);
        $busy = $this->phone($this->manager);
        $this->startShift($busy);
        $this->bring($busy, $this->assigned($this->manager), 'picked_up');
        $ids = CourierShift::query()->pluck('id', 'courier_id');

        app(FeatureFlagAdmin::class)->set($this->store, 'courier_app', false);

        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
        $this->assertTrue($this->shiftOf($this->manager)->needs_reassign);
        foreach ($ids as $id) {
            $this->assertNull(app(ShiftKey::class)->get($id));
        }
    }

    /**
     * courier_shifts_open_unique knows no store: a shift left open in a store the courier has left (a row this store
     * does not see) is a refusal, never a 500.
     */
    public function test_a_shift_left_open_in_another_store_is_a_refusal(): void
    {
        $elsewhere = $this->makeStore('Elsewhere');
        $branch = $this->makeBranch($elsewhere, 'There');
        CourierShift::withoutGlobalScopes()->create(['store_id' => $elsewhere->id, 'branch_id' => $branch->id, 'courier_id' => $this->courier->id, 'started_at' => now()]);

        foreach ([false, true] as $takeover) {
            $refused = $this->startShift($this->phone($this->courier), ['takeover' => $takeover])->assertStatus(409);
            CourierContract::assertMatches('courier.shift_start.409.shift_on_other_device', $refused->json());
            $this->assertSame(['shift_on_other_device', false], [$refused->json('data.reason'), $refused->json('data.takeover')], 'a takeover does not help');
        }
        $this->assertSame(1, CourierShift::withoutGlobalScopes()->count());
    }

    /**
     * X15: an order that was a courier's before the flag was switched on is in the app from the first shift on.
     */
    public function test_orders_in_hand_from_before_the_app_come_into_it_with_the_shift(): void
    {
        $this->courierApp(false);
        $waiting = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $away = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($away, $this->courier, 'on_the_way')->assertOk();
        $this->assertNull($this->deliveryOf($waiting));
        $this->courierApp(true);

        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $states = collect($this->api($phone, 'GET', 'deliveries')->assertOk()->json('data.deliveries'))->pluck('state', 'order_uuid')->all();
        $this->assertEquals([$waiting->uuid => 'accepted', $away->uuid => 'picked_up'], $states);
        $this->assertSame($this->courier->id, $this->deliveryOf($away)->cash_held_by);
    }

    private function release(string $version, int $build, array $more = []): PosAppRelease
    {
        return PosAppRelease::create($more + [
            'app' => 'courier', 'platform' => 'android', 'version' => $version, 'build' => $build, 'file_url' => "https://rizqim.uz/releases/courier/{$version}.apk",
            'sha256' => str_repeat('a', 64), 'size_bytes' => 1000, 'released_at' => now(), 'is_minimum' => false,
        ]);
    }
}
