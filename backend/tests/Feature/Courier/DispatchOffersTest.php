<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.2 moves 1, 2, 4): who an order is offered to, where it goes when a courier lets
 * go of it, and what the minute's job does with an offer nobody answered.
 */
class DispatchOffersTest extends TestCase
{
    use CourierAppFixtures;
    use RefreshDatabase;

    private User $second;

    private User $third;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->third = $this->makeStaff(UserRole::COURIER, $this->branch);
    }

    /** @return array<int, array{device: \App\Models\Device, token: string, user: User}> by user id */
    private function onShift(User ...$couriers): array
    {
        $phones = [];
        foreach ($couriers as $courier) {
            $phones[$courier->id] = $this->phone($courier);
            $this->startShift($phones[$courier->id])->assertOk();
        }

        return $phones;
    }

    /** An order the system gives to somebody itself: the status alone, no courier named. */
    private function auto(array $attributes = []): Delivery
    {
        $order = $this->deliveryOrder(OrderStatus::READY, $attributes);
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'courier_assigned'])->assertOk();

        return $this->deliveryOf($order) ?? $this->fail('The assignment made no delivery');
    }

    private function decline(array $phone, Delivery $delivery): void
    {
        $this->api($phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        $delivery->refresh();
    }

    /** @return list<int> */
    private function candidates(Order $order, ?User $assigner = null, array $except = []): array
    {
        return app(DeliveryDispatcher::class)->candidates($order, $assigner, $except)->map(fn (User $user) => (int) $user->id)->all();
    }

    public function test_the_candidates_come_on_shift_first_then_those_of_the_branch_then_with_the_fewest_orders(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $elsewhere = $this->makeStaff(UserRole::COURIER, $this->otherBranch);
        $everywhere = $this->makeStaff(UserRole::COURIER);
        $this->onShift($this->courier, $this->third, $elsewhere, $everywhere, $this->manager);
        $this->assigned($this->courier);

        $this->assertSame(
            [$this->manager->id, $this->third->id, $everywhere->id, $this->courier->id, $elsewhere->id, $this->second->id, $this->owner->id],
            $this->candidates($order),
            'on shift: of the branch or of none by the orders in hand, then another branch however idle; then off shift, the owner last',
        );
        $this->assertNotContains($elsewhere->id, $this->candidates($order, $this->manager), 'a branch manager gives orders to their branch');
        $this->assertNotContains($this->third->id, $this->candidates($order, null, [$this->third->id]));
    }

    /** Review, minor 7: an idle courier across the town is no reason to leave out a busier one of the branch. */
    public function test_the_system_looks_in_the_orders_branch_first_and_elsewhere_only_when_nobody_there_can(): void
    {
        $this->settings(['max_active' => 2, 'offer_mode' => 'assign']);
        $elsewhere = $this->makeStaff(UserRole::COURIER, $this->otherBranch);
        $everywhere = $this->makeStaff(UserRole::COURIER);
        $this->onShift($elsewhere, $this->courier, $everywhere);
        $got = [];
        for ($i = 0; $i < 5; $i++) {
            $got[] = $this->auto()->courier_id;
        }
        // One each, the branch's own before the store-wide one, until both have their two; only then the other branch
        $this->assertSame([$this->courier->id, $everywhere->id, $this->courier->id, $everywhere->id, $elsewhere->id], $got);
    }

    /** Today a manager of another branch may do nothing with this branch's order: the system never gives them one. */
    public function test_the_system_never_picks_somebody_who_may_not_deliver_for_the_branch(): void
    {
        $manager = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $this->onShift($manager);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'courier_assigned'])->assertStatus(409);
        $this->assertSame([OrderStatus::READY, null], [$order->refresh()->status, $order->courier_id]);

        // Of their own branch they stand in as ever, and a courier of another branch does as a last resort
        $this->assertSame($manager->id, app(\App\Domain\Courier\Dispatch\OrderDispatcher::class)->choose($this->deliveryOrder(OrderStatus::READY, ['branch_id' => $this->otherBranch->id]))?->id);
        $this->onShift($elsewhere = $this->makeStaff(UserRole::COURIER, $this->otherBranch));
        $this->assertSame($elsewhere->id, $this->auto()->courier_id);

        // Nor a declined order: it does not go on to that manager either
        $delivery = $this->deliveryOf($order) ?? $this->auto();
        $this->assertNotSame($manager->id, app(DeliveryDispatcher::class)->next($delivery)?->id);
    }

    public function test_nobody_blocked_full_or_who_declined_the_order_is_a_candidate(): void
    {
        $this->settings(['max_active' => 2]);
        $phones = $this->onShift($this->courier, $this->second, $this->third);
        $this->assigned($this->second);
        $this->assertContains($this->second->id, $this->candidates($this->deliveryOrder(OrderStatus::READY)));
        $this->assigned($this->second);

        $delivery = $this->assigned($this->courier);
        $this->decline($phones[$this->courier->id], $delivery);
        $this->third->forceFill(['blocked_at' => now()])->save();

        $left = $this->candidates($delivery->order);
        $this->assertSame([], array_intersect([$this->courier->id, $this->second->id, $this->third->id], $left));
        $this->assertContains($this->manager->id, $left, 'the staff who stand in are candidates too');
        $this->assertContains($this->courier->id, $this->candidates($this->deliveryOrder(OrderStatus::READY)), 'of this order only');
    }

    public function test_an_order_left_to_the_system_goes_to_a_courier_on_shift(): void
    {
        // The rule of today picks the first courier of the branch, who is at home
        $this->onShift($this->third);
        $delivery = $this->auto();
        $this->assertSame([$this->third->id, 'offered', null], [$delivery->courier_id, $delivery->state->value, $delivery->assigned_by]);
    }

    public function test_a_declined_order_goes_to_the_next_one_and_never_back(): void
    {
        $phones = $this->onShift($this->courier, $this->second);
        $told = $this->notifier();
        $delivery = $this->auto();
        $this->assertSame($this->courier->id, $delivery->courier_id);

        $this->decline($phones[$this->courier->id], $delivery);
        $this->assertSame([$this->second->id, 'offered', 2, null], [$delivery->courier_id, $delivery->state->value, $delivery->offers_count, $delivery->assigned_by]);
        $this->assertSame([OrderStatus::COURIER_ASSIGNED, $this->second->id], [$delivery->order->status, (int) $delivery->order->courier_id]);
        $this->assertSame(['offered', 'declined', 'offered'], $this->events($delivery));
        $declined = $delivery->events()->where('type', 'declined')->firstOrFail();
        $this->assertSame([$this->courier->id, $this->courier->id, 'app'], [$declined->courier_id, $declined->actor_id, $declined->source->value]);

        // Nobody is left who has not declined it
        $this->decline($phones[$this->second->id], $delivery);
        $this->assertSame(['released', null], [$delivery->state->value, $delivery->courier_id]);
        $this->assertSame([OrderStatus::READY, null], [$delivery->order->refresh()->status, $delivery->order->courier_id]);
        $this->assertSame([
            "offered:{$delivery->id}:{$this->courier->id}",
            "released:{$delivery->id}:{$this->courier->id}", "offered:{$delivery->id}:{$this->second->id}",
            "released:{$delivery->id}:{$this->second->id}", "offersExhausted:{$delivery->id}",
        ], $told->getArrayCopy());
    }

    public function test_after_three_offers_the_order_is_the_stores_again(): void
    {
        $fourth = $this->makeStaff(UserRole::COURIER, $this->branch);
        $phones = $this->onShift($this->courier, $this->second, $this->third, $fourth);
        $told = $this->notifier();
        $delivery = $this->auto();
        foreach ([$this->courier, $this->second, $this->third] as $courier) {
            $this->assertSame($courier->id, $delivery->courier_id);
            $this->decline($phones[$courier->id], $delivery);
        }

        $this->assertSame(['released', null, 3], [$delivery->state->value, $delivery->courier_id, $delivery->offers_count]);
        $this->assertSame(1, count(array_filter($told->getArrayCopy(), fn (string $line) => $line === "offersExhausted:{$delivery->id}")));
        $this->assertNotContains("offered:{$delivery->id}:{$fourth->id}", $told->getArrayCopy());

        // Given by hand it starts over
        $this->assign($delivery->order, $fourth);
        $this->assertSame(['offered', 1, $this->manager->id], [$delivery->refresh()->state->value, $delivery->offers_count, $delivery->assigned_by]);
    }

    public function test_a_courier_chosen_by_hand_who_declines_leaves_the_choice_to_the_staff(): void
    {
        $phones = $this->onShift($this->courier, $this->second);
        $told = $this->notifier();
        $delivery = $this->assigned();
        $this->decline($phones[$this->courier->id], $delivery);

        $this->assertSame(['released', null], [$delivery->state->value, $delivery->courier_id]);
        $this->assertContains("offersExhausted:{$delivery->id}", $told->getArrayCopy());
    }

    public function test_nobody_off_shift_is_sent_an_order_by_the_system(): void
    {
        $phones = $this->onShift($this->courier);
        $delivery = $this->auto();
        $this->decline($phones[$this->courier->id], $delivery);
        $this->assertSame('released', $delivery->state->value, 'the second courier and the owner are at home');
    }

    public function test_an_offer_nobody_answered_goes_on_to_the_next_one(): void
    {
        $this->onShift($this->courier, $this->second);
        $told = $this->notifier();
        $delivery = $this->auto();
        $told->exchangeArray([]);

        $this->travel(179)->seconds();
        $this->artisan('courier:offers-expire')->assertOk();
        $this->assertSame($this->courier->id, $delivery->refresh()->courier_id);

        $this->travel(2)->seconds();
        $told->exchangeArray([]);
        $this->artisan('courier:offers-expire')->assertOk();
        $delivery->refresh();
        $this->assertSame([$this->second->id, 'offered', 2], [$delivery->courier_id, $delivery->state->value, $delivery->offers_count]);
        $this->assertSame(180, (int) round(now()->diffInSeconds($delivery->offer_expires_at)), 'the next one has the whole time');
        $this->assertSame(['offered', 'offer_expired', 'offered'], $this->events($delivery));
        $this->assertSame('system', $delivery->events()->where('type', 'offer_expired')->firstOrFail()->source->value);
        $this->assertSame([$this->courier->id, 'no_answer'], [DeliveryDecline::query()->sole()->courier_id, DeliveryDecline::query()->sole()->reason->value]);
        $this->assertSame(["released:{$delivery->id}:{$this->courier->id}", "offered:{$delivery->id}:{$this->second->id}"], $told->getArrayCopy());
        $this->assertNotContains($this->courier->id, $this->candidates($delivery->order));

        $this->travel(181)->seconds();
        $this->artisan('courier:offers-expire')->assertOk();
        $this->assertSame('released', $delivery->refresh()->state->value);
        $this->assertSame("offersExhausted:{$delivery->id}", $told->getArrayCopy()[count($told) - 1]);
    }

    public function test_an_offer_made_by_hand_that_ran_out_comes_back_to_the_staff(): void
    {
        $this->onShift($this->courier, $this->second);
        $told = $this->notifier();
        $delivery = $this->assigned();
        $this->travel(181)->seconds();
        $this->artisan('courier:offers-expire')->assertOk();
        $this->assertSame('released', $delivery->refresh()->state->value);
        $this->assertContains("offersExhausted:{$delivery->id}", $told->getArrayCopy());
    }

    public function test_the_second_push_goes_out_once_at_half_of_the_time(): void
    {
        $this->onShift($this->courier);
        $delivery = $this->assigned();
        $reminded = new \ArrayObject();
        $this->app->instance(\App\Domain\Courier\Contracts\CourierNotifier::class, \Mockery::mock(\App\Domain\Courier\Contracts\CourierNotifier::class)->shouldIgnoreMissing()
            ->shouldReceive('offered')->andReturnUsing(function (Delivery $delivery, bool $reminder = false) use ($reminded) {
                $reminded[] = [$delivery->id, $reminder];
            })->getMock());

        $this->travel(80)->seconds();
        $this->artisan('courier:offers-expire')->assertOk();
        $this->assertSame([], $reminded->getArrayCopy());
        foreach ([15, 30] as $later) {
            $this->travel($later)->seconds();
            $this->artisan('courier:offers-expire')->assertOk();
        }
        $this->assertSame([[$delivery->id, true]], $reminded->getArrayCopy());
    }

    public function test_a_store_that_switched_the_app_off_is_left_alone_by_the_job(): void
    {
        $this->onShift($this->courier);
        $delivery = $this->assigned();
        $this->courierApp(false);
        $this->travel(1)->hours();
        $this->artisan('courier:offers-expire')->assertOk();
        $this->assertSame(['offered', $this->courier->id], [$delivery->refresh()->state->value, (int) $delivery->order->courier_id]);
    }

    /** Risk X15: the row still says "offered to A"; the order went to B, or on its way, while the app was off. */
    public function test_an_offer_older_than_a_flag_gap_never_takes_the_order_from_whoever_has_it(): void
    {
        $this->onShift($this->courier, $this->third);
        [$expired, $passed] = [$this->auto(), $this->auto()];
        $stale = $passed->replicate()->forceFill(['id' => $passed->id])->syncOriginal();
        $stale->exists = true;
        $this->courierApp(false);
        $this->assign($expired->order->refresh(), $this->second);
        $this->assign($passed->order->refresh(), $this->second);
        $this->courierApp(true);

        $this->travel(181)->seconds();
        $this->artisan('courier:offers-expire')->assertOk();
        app(DeliveryDispatcher::class)->passOn($stale, \App\Domain\Courier\Enums\DeliveryEventType::DECLINED);

        foreach ([$expired, $passed] as $delivery) {
            $this->assertSame([$this->second->id, $this->second->id, 'accepted'], [$delivery->refresh()->courier_id, (int) $delivery->order->refresh()->courier_id, $delivery->state->value]);
        }
        $this->assertSame(0, DeliveryDecline::query()->count());
    }

    public function test_one_order_that_cannot_be_moved_does_not_stop_the_others(): void
    {
        $this->onShift($this->courier);
        [$bad, $good] = [$this->assigned(), $this->assigned()];
        $this->travel(181)->seconds();
        $real = app(DeliveryDispatcher::class);
        $this->app->instance(DeliveryDispatcher::class, new class($real, $bad->id) implements DeliveryDispatcher
        {
            public function __construct(private DeliveryDispatcher $real, private int $bad) {}

            public function candidates(Order $order, ?User $assigner = null, array $except = []): \Illuminate\Support\Collection { return $this->real->candidates($order, $assigner, $except); }

            public function next(Delivery $delivery): ?User { return $this->real->next($delivery); }

            public function passOn(Delivery $delivery, \App\Domain\Courier\Enums\DeliveryEventType $cause, ?User $actor = null): Delivery
            {
                return $delivery->id === $this->bad ? throw new \RuntimeException('broken') : $this->real->passOn($delivery, $cause, $actor);
            }
        });
        $this->artisan('courier:offers-expire');
        $this->assertSame(['offered', 'released'], [$bad->refresh()->state->value, $good->refresh()->state->value]);
        $this->assertSame(0, DeliveryDecline::query()->where('delivery_id', $bad->id)->count(), 'nothing of it was written');
    }

    public function test_a_shift_that_ends_passes_what_the_system_gave_and_returns_what_the_staff_gave(): void
    {
        $phones = $this->onShift($this->courier, $this->second);
        $auto = $this->auto();
        $byHand = $this->assigned();
        $told = $this->notifier();
        $this->api($phones[$this->courier->id], 'POST', 'shift/end')->assertOk();

        $this->assertSame([$this->second->id, 'offered'], [$auto->refresh()->courier_id, $auto->state->value]);
        $this->assertSame('released', $byHand->refresh()->state->value);
        $this->assertContains("offersExhausted:{$byHand->id}", $told->getArrayCopy());
        $this->assertSame(0, DeliveryDecline::query()->count(), 'ending a shift is no decline');
    }

    /**
     * Decision 3: the shift ended while the offer was being written: neither saw the other. The offer goes on at once.
     */
    public function test_an_offer_that_met_the_end_of_the_shift_is_passed_on_at_once(): void
    {
        $this->onShift($this->courier, $this->second);
        $ended = false;
        // The end commits between the offer's own check and its commit
        Delivery::saved(function (Delivery $delivery) use (&$ended) {
            if (!$ended && $delivery->state->value === 'offered' && $delivery->courier_id === $this->courier->id) {
                $ended = true;
                CourierShift::query()->where('courier_id', $this->courier->id)->update(['ended_at' => now(), 'end_reason' => 'manual']);
            }
        });
        $delivery = $this->auto();
        $this->assertTrue($ended);
        $this->assertSame([$this->second->id, 'offered'], [$delivery->courier_id, $delivery->state->value]);
    }

    public function test_an_offer_the_ending_shift_could_not_see_is_passed_on_when_it_has_ended(): void
    {
        $this->onShift($this->courier, $this->second);
        $made = null;
        // The offer commits after the end has looked for offers
        CourierShift::updated(function (CourierShift $shift) use (&$made) {
            if ($made === null && $shift->courier_id === $this->courier->id && !$shift->isOpen()) {
                $made = false;
                CourierShift::query()->whereKey($shift->id)->update(['ended_at' => null, 'end_reason' => null]);
                $made = $this->auto();
                CourierShift::query()->whereKey($shift->id)->update(['ended_at' => now(), 'end_reason' => 'manual']);
            }
        });
        $shift = $this->shiftOf($this->courier);
        app(CourierShifts::class)->end($shift, \App\Domain\Courier\Enums\CourierShiftEndReason::MANUAL, $this->courier);
        $this->assertInstanceOf(Delivery::class, $made);
        $this->assertSame([$this->second->id, 'offered'], [$made->refresh()->courier_id, $made->state->value]);
    }
}
