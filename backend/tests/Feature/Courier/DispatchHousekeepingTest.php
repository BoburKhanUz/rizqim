<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Admin\System\FeatureFlagAdmin;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7, K1-S2: what runs by the clock and what is left when somebody or the whole app goes: shifts nobody ends, old
 * rows, a store switched off with couriers out, an employee who is removed.
 */
class DispatchHousekeepingTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;
    use ScheduleEntries;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->phone = $this->phone($this->courier);
    }

    private function sweep(): void
    {
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
    }

    /** With an order that was accepted: OverHoursShiftTest. */
    public function test_a_shift_ends_after_16_hours_and_what_was_not_accepted_goes_on(): void
    {
        $this->startShift($this->phone)->assertOk();
        $this->travel(15)->hours();
        $this->travel(59)->minutes();
        $waiting = $this->assigned();
        $this->sweep();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());

        $this->travel(1)->minutes();
        $this->sweep();
        $shift = $this->shiftOf($this->courier);
        $this->assertSame('max', $shift->end_reason->value);
        $this->assertNotSame((int) $this->courier->id, (int) $waiting->refresh()->courier_id);
        // Again: nothing more to end
        $this->sweep();
        $this->assertTrue($shift->ended_at->equalTo($this->shiftOf($this->courier)->ended_at));
    }

    public function test_food_on_the_way_keeps_the_shift_open_until_it_is_over(): void
    {
        $this->startShift($this->phone)->assertOk();
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->travel(17)->hours();
        $this->sweep();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());
        $this->assertSame('picked_up', $delivery->refresh()->state->value);

        // With its last order, not with the next sweep
        $this->setStatus($delivery->order, $this->owner, 'delivered')->assertOk();
        $this->assertSame('max', $this->shiftOf($this->courier)->end_reason->value);
    }

    public function test_a_shift_waiting_for_nothing_any_more_is_ended_and_with_the_flag_off_none_is_touched(): void
    {
        $this->startShift($this->phone)->assertOk();
        CourierShift::query()->update(['needs_reassign' => true]);
        $this->courierApp(false);
        $this->travel(17)->hours();
        $this->sweep();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());

        $this->courierApp(true);
        $this->sweep();
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason->value);
    }

    public function test_the_journals_and_the_door_coordinates_go_after_their_time(): void
    {
        $this->startShift($this->phone)->assertOk();
        $old = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->act($this->phone, 'delivered', $old, ['lat' => 41.31, 'lng' => 69.24, 'accuracy_m' => 10]);
        DeliveryDecline::record($old, (int) $this->courier->id, DeclineReason::TOO_FAR);
        $renewed = DeliveryDecline::record($old, (int) $this->manager->id, DeclineReason::TOO_FAR);
        Delivery::query()->update(['arrived_lat' => 41.3, 'arrived_lng' => 69.2, 'arrived_distance_m' => 12]);
        TelegramOrderMessage::create(['store_id' => $this->store->id, 'order_id' => $old->order_id, 'user_id' => $this->courier->id, 'chat_id' => 1, 'message_id' => 1, 'kind' => TelegramOrderMessageKind::COURIER_CARD]);

        $this->travel(29)->days();
        $this->artisan('courier:prune')->assertSuccessful();
        $this->assertSame([2, 1], [CourierOp::query()->count(), TelegramOrderMessage::query()->count()]);
        $this->assertNotNull($old->refresh()->arrived_lat);

        $this->travel(2)->days();
        $running = $this->assigned();
        $this->artisan('courier:prune')->assertSuccessful();
        $this->assertSame([0, 0], [CourierOp::query()->count(), TelegramOrderMessage::query()->count()]);
        $old->refresh();
        $this->assertSame([null, null, null, null, 12], [$old->arrived_lat, $old->arrived_lng, $old->done_lat, $old->done_lng, $old->arrived_distance_m]);
        $this->assertNotEmpty($this->events($old));

        $renewed->update(['declined_at' => now()]);
        $this->travel(150)->days();
        $this->artisan('courier:prune')->assertSuccessful();
        $this->assertSame([], $this->events($old));
        $this->assertNotEmpty($this->events($running));
        $this->assertSame([(int) $renewed->id], DeliveryDecline::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['delivered', 0], [$old->refresh()->state->value, DeliveryEvent::query()->where('received_at', '<', now()->subDays(180))->count()]);
    }

    /** The check for late couriers is LateCourierTest's. */
    public function test_everything_with_a_clock_is_on_the_schedule_once(): void
    {
        $times = fn (string $needle) => array_map(fn (Event $event) => [$event->expression, (string) $event->timezone], $this->scheduled($needle));
        $here = (string) config('app.timezone');
        $this->assertSame([[['* * * * *', $here]], [['*/5 * * * *', $here]], [['47 3 * * *', 'Asia/Tashkent']], [['23 * * * *', $here]]],
            [$times('courier:offers-expire'), $times('courier:shifts-sweep'), $times('courier:prune'), $times('courier:cards-sweep')]);
    }

    public function test_reconcile_follows_the_orders_of_a_store_switched_off_and_only_when_told(): void
    {
        $this->startShift($this->phone)->assertOk();
        [$delivered, $canceled, $passed, $out, $waiting] = [
            $this->bring($this->phone, $this->assigned(), 'picked_up'), $this->bring($this->phone, $this->assigned(), 'accepted'),
            $this->bring($this->phone, $this->assigned(), 'accepted'), $this->bring($this->phone, $this->assigned(), 'picked_up'), $this->assigned(),
        ];
        $flags = app(FeatureFlagAdmin::class);
        $this->assertSame(['live_deliveries' => 5, 'open_shifts' => 1, 'cash_outstanding' => 0], $flags->storeRows([$this->store])[0]['courier_app']);

        // The app is on: its deliveries are alive
        $this->artisan("courier:reconcile {$this->store->id} --apply")->assertFailed();
        $this->artisan('courier:reconcile 999999')->assertFailed();

        $flags->set($this->store, 'courier_app', false);
        $this->app['auth']->forgetGuards();
        $other = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->setStatus($delivered->order, $this->owner, 'delivered')->assertOk();
        $this->setStatus($canceled->order, $this->owner, 'canceled')->assertOk();
        $this->assign($passed->order->refresh(), $other);
        $states = fn () => array_map(fn (Delivery $delivery) => $delivery->refresh()->state->value . ':' . ($delivery->courier_id === (int) $other->id ? 'other' : 'own'), [$delivered, $canceled, $passed, $out, $waiting]);
        $orders = fn () => array_map(fn (Delivery $delivery) => [$delivery->order->refresh()->status->value, $delivery->order->courier_id], [$delivered, $canceled, $passed, $out, $waiting]);
        $before = [$states(), $orders()];
        $this->assertTrue($this->shiftOf($this->courier)->needs_reassign);

        $this->artisan("courier:reconcile {$this->store->id}")->expectsOutputToContain('3 delivery row(s) to change, 1 open shift(s) to end')->assertSuccessful();
        $this->assertSame($before, [$states(), $orders()]);
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());

        $this->artisan("courier:reconcile {$this->store->id} --apply")->expectsOutputToContain('3 delivery row(s) changed, 1 open shift(s) ended')->assertSuccessful();
        $this->assertSame(['delivered:own', 'canceled:own', 'accepted:other', 'picked_up:own', 'offered:own'], $states());
        $this->assertSame($before[1], $orders());
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason->value);
        // What still goes on the old way is shown until it is over; a store that never had the app shows nothing
        $this->assertSame(['live_deliveries' => 3, 'open_shifts' => 0, 'cash_outstanding' => 0], $flags->storeRows([$this->store])[0]['courier_app']);
        $this->assertNull($flags->storeRows([$this->makeStore('Boshqa')])[0]['courier_app']);
        $this->artisan("courier:reconcile {$this->store->id} --apply")->expectsOutputToContain('0 delivery row(s) changed, 0 open shift(s) ended')->assertSuccessful();
    }

    /** Cancelled on the way: the order is over, its food is still with the courier. */
    public function test_the_control_centre_counts_the_food_of_a_cancelled_order_that_is_not_back(): void
    {
        $this->startShift($this->phone)->assertOk();
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertTrue($delivery->refresh()->return_pending);
        $flags = app(FeatureFlagAdmin::class);
        $this->assertSame(['live_deliveries' => 1, 'open_shifts' => 1, 'cash_outstanding' => 0], $flags->storeRows([$this->store])[0]['courier_app']);

        $flags->set($this->store, 'courier_app', false);
        $this->assertSame(['live_deliveries' => 1, 'open_shifts' => 0, 'cash_outstanding' => 0], $flags->storeRows([$this->store])[0]['courier_app']);
        $flags->set($this->store, 'courier_app', true);

        $this->dispatch($this->owner, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->assertSame(['live_deliveries' => 0, 'open_shifts' => 0, 'cash_outstanding' => 0], $flags->storeRows([$this->store])[0]['courier_app']);
    }

    public function test_an_employee_with_a_delivery_is_not_removed_and_removing_one_ends_the_shift(): void
    {
        $remove = function () {
            $this->app['auth']->forgetGuards();

            return $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$this->courier->id}");
        };
        $this->startShift($this->phone)->assertOk();
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->assertSame(['reason' => 'courier_has_deliveries'], $remove()->assertStatus(409)->json('data'));

        // Somebody else has the order now, the food is still with this courier
        $other = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $other->id])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->assertTrue($delivery->refresh()->handover_pending);
        // Given already: what is missing is that the other one says they have it
        $refused = $remove()->assertStatus(409)->assertJsonPath('data', ['reason' => 'courier_has_deliveries', 'cause' => 'handover_pending', 'courier' => $other->name]);
        $this->assertStringContainsString("buyurtma {$other->name}ga berilgan, lekin u ovqatni olganini hali tasdiqlamagan", $refused->json('message'));
        $this->assertStringNotContainsString('boshqa kuryerga bering', $refused->json('message'));
        $this->assertSame(UserRole::COURIER, $this->courier->refresh()->role);

        $this->setStatus($delivery->order->refresh(), $this->owner, 'canceled')->assertOk();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());
        // K2 (I-13): cancelled, and the food is still with them
        $refused = $remove()->assertStatus(409)->assertJsonPath('data', ['reason' => 'courier_has_cash', 'balance' => '0.00', 'held' => (string) $delivery->refresh()->cash_held_amount]);
        $this->assertStringContainsString("ovqati nima bo'lganini belgilang (restoranga qaytdi yoki yo'qoldi)", $refused->json('message'));
        $this->assertSame(UserRole::COURIER, $this->courier->refresh()->role);

        $this->app['auth']->forgetGuards();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $remove()->assertOk();
        $this->assertNull($this->courier->refresh()->store_id);
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason->value);
    }

    public function test_with_the_flag_off_an_employee_is_removed_as_before(): void
    {
        $this->bring($this->phone + ['x' => $this->startShift($this->phone)->assertOk()], $this->assigned(), 'accepted');
        $this->courierApp(false);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$this->courier->id}")->assertOk();
    }
}
