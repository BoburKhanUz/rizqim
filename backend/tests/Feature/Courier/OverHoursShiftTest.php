<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 7, K3-F2 (docs/PHASE7_PLAN.md 5.1): a shift past its most hours (`courier.shift.max_hours`). It gets no new offer, what was
 * not accepted goes back, and what was accepted stays: the food may be with the courier already, unsent on the phone. It ends by
 * itself with the last of those orders, and the store hears of it once.
 */
class OverHoursShiftTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    /** @var \ArrayObject<int, string> */
    private \ArrayObject $told;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->told = $this->notifier();
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    private function sweep(): void
    {
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
    }

    private function overHours(): void
    {
        $this->travelTo($this->shiftOf($this->courier)->started_at->copy()->addHours(16));
        $this->sweep();
    }

    /** @return array{0: bool, 1: string|null} */
    private function shift(): array
    {
        $shift = $this->shiftOf($this->courier);

        return [$shift->isOpen(), $shift->end_reason?->value];
    }

    /** @return int how often the store and the courier were told $what */
    private function told(string $what): int
    {
        return count(array_keys($this->told->getArrayCopy(), $what, true));
    }

    private function colleague(): User
    {
        $colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->startShift($this->phone($colleague))->assertOk();

        return $colleague;
    }

    public function test_an_accepted_order_stays_the_offers_go_back_and_the_store_hears_it_once(): void
    {
        $this->travel(15)->hours();
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->travel(59)->minutes();
        $offered = $this->assigned();
        $this->sweep();
        $this->assertSame(0, $this->told("shiftOverHours:{$this->courier->id}"));

        $this->travel(1)->minutes();
        foreach (range(1, 3) as $_) {
            $this->sweep();
            $this->assertSame([true, null], $this->shift());
            $this->assertSame(['accepted', $this->courier->id], [$accepted->refresh()->state->value, $accepted->courier_id]);
            $this->assertNotSame($this->courier->id, $offered->refresh()->courier_id);
            $this->assertSame(1, $this->told("shiftOverHours:{$this->courier->id}"));
            $this->travel(5)->minutes();
        }
        $this->assertSame(0, $this->told("released:{$accepted->id}:{$this->courier->id}"));
        $this->assertFalse($this->shiftOf($this->courier)->needs_reassign, 'the phone goes on working');
        $this->api($this->phone, 'GET', 'me')->assertOk()->assertJsonPath('data.shift.state', 'open');
    }

    public function test_the_live_list_says_it_of_that_shift_alone(): void
    {
        $colleague = $this->colleague();
        $rows = fn () => collect($this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk()->json('data'))->keyBy('courier.id');
        $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->travel(15)->hours();
        $this->assertArrayNotHasKey('over_hours', $rows()[$this->courier->id]);

        $this->overHours();
        $this->app['auth']->forgetGuards();
        $rows = $rows();
        $this->assertSame([true, 16], [$rows[$this->courier->id]['on_shift'], $rows[$this->courier->id]['over_hours'] ?? null]);
        $this->assertArrayNotHasKey('over_hours', $rows[$colleague->id], 'nothing in hand: that shift has ended');
        $this->assertFalse($rows[$colleague->id]['on_shift']);
    }

    public function test_the_system_gives_that_courier_nothing_more_but_the_staff_may(): void
    {
        $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->overHours();
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->assertNull(app(DeliveryDispatcher::class)->choose($order));
        $this->assertFalse(app(CourierShifts::class)->onShift($this->courier->id, $this->store->id));
        $colleague = $this->colleague();
        $this->assertTrue(app(DeliveryDispatcher::class)->choose($order)?->is($colleague));

        // Chosen by a person: theirs at once, no offer that would wait for an answer
        $chosen = $this->assigned();
        $this->assertSame(['accepted', $this->courier->id], [$chosen->state->value, $chosen->courier_id]);
        $this->assertTrue($this->shift()[0]);
    }

    /** @return array<string, array{0: string}> */
    public static function ends(): array
    {
        return array_combine($ends = ['delivered', 'delivered by the staff', 'failed and back', 'canceled', 'reassigned', 'released'], array_map(fn (string $end) => [$end], $ends));
    }

    #[DataProvider('ends')]
    public function test_the_shift_ends_by_itself_with_its_last_accepted_order(string $end): void
    {
        $first = $this->bring($this->phone, $this->assigned(), 'accepted');
        $last = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->overHours();
        $this->bring($this->phone, $first, 'picked_up');
        $this->act($this->phone, 'delivered', $first);
        $this->assertSame([true, null], $this->shift(), 'one is left');

        match ($end) {
            'delivered' => $this->act($this->bringUp($last), 'delivered', $last),
            'delivered by the staff' => $this->setStatus($this->up($last)->order, $this->owner, 'delivered')->assertOk(),
            'failed and back' => $this->failedAndBack($last),
            'canceled' => $this->setStatus($last->order->refresh(), $this->owner, 'canceled')->assertOk(),
            'reassigned' => $this->dispatch($this->manager, 'POST', "deliveries/{$last->uuid}/reassign", ['courier_id' => $this->colleague()->id])->assertOk(),
            'released' => $this->dispatch($this->manager, 'POST', "deliveries/{$last->uuid}/release")->assertOk(),
        };

        // Without the sweep
        $this->assertSame([false, 'max'], $this->shift());
        $this->assertSame(1, $this->told("shiftEnded:{$this->courier->id}:max"));
    }

    private function up(Delivery $delivery): Delivery
    {
        return $this->bring($this->phone, $delivery, 'picked_up');
    }

    /** @return array{device: \App\Models\Device, token: string, user: User} */
    private function bringUp(Delivery $delivery): array
    {
        $this->up($delivery);

        return $this->phone;
    }

    /** Failed at the door it is not dealt with: the food is with the courier until it is back. */
    private function failedAndBack(Delivery $delivery): void
    {
        $this->bring($this->phone, $delivery, 'failed');
        $this->sweep();
        $this->assertSame([true, null], $this->shift());
        $this->travel(1201)->seconds();
        $this->assertSame('applied', $this->act($this->phone, 'returned', $delivery)['status']);
    }

    public function test_food_on_the_way_at_that_hour_gives_the_offers_back_and_ends_with_its_delivery(): void
    {
        $away = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->travelTo($this->shiftOf($this->courier)->started_at->copy()->addHours(16));
        $offered = $this->assigned();
        $this->sweep();
        $this->assertSame([true, null], $this->shift());
        $this->assertNotSame($this->courier->id, $offered->refresh()->courier_id);
        $this->assertSame(1, $this->told("shiftOverHours:{$this->courier->id}"));

        $this->act($this->phone, 'delivered', $away);
        $this->assertSame([false, 'max'], $this->shift());
    }

    /** What the rule is for: picked up, brought and paid without a connection, over the sixteenth hour. */
    public function test_a_pickup_and_a_delivery_said_without_a_connection_are_booked_with_their_cash(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, ['total_price' => 50000]), 'accepted');
        [$pickedUp, $delivered] = [now()->addHours(15)->addMinutes(50), now()->addHours(16)->addMinutes(5)];
        $this->overHours();
        $this->travel(30)->minutes();
        $this->sweep();

        $answer = $this->sync($this->phone, [$this->op('picked_up', $delivery, [], $pickedUp, true), $this->op('delivered', $delivery, [], $delivered, true)])->assertOk();
        $this->assertSame(['applied', 'applied'], array_column($answer->json('data.results'), 'status'));
        $this->assertSame(['delivered', $this->courier->id], [$delivery->refresh()->state->value, $delivery->courier_id]);
        $this->assertSame('50000.00', app(CourierCashBook::class)->outstanding($this->courier->id, $this->store->id)['balance'] ?? null);
        $this->assertSame([false, 'max'], $this->shift());
    }

    /** Another phone, or a session that ran out and came back: the shift is the same one, and as old. */
    public function test_another_phone_and_a_new_session_make_the_shift_no_younger(): void
    {
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->overHours();
        $phone = $this->phone($this->courier);
        $this->startShift($phone, ['takeover' => true])->assertOk();
        $this->assertFalse(app(CourierShifts::class)->onShift($this->courier->id, $this->store->id));

        $this->app['auth']->forgetGuards();
        $this->withToken($phone['token'])->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertTrue($this->shiftOf($this->courier)->needs_reassign);
        $phone = $this->phone($this->courier->refresh());
        $this->startShift($phone, ['takeover' => true])->assertOk();
        $this->assertFalse($this->shiftOf($this->courier)->needs_reassign);
        $this->sweep();
        $this->assertFalse(app(CourierShifts::class)->onShift($this->courier->id, $this->store->id));
        $this->assertSame(1, $this->told("shiftOverHours:{$this->courier->id}"));

        $this->bring($phone, $accepted->refresh(), 'picked_up');
        $this->act($phone, 'delivered', $accepted);
        $this->assertSame([false, 'max'], $this->shift());
        // The next one is a shift like any other
        $this->startShift($phone)->assertOk();
        $this->assertTrue(app(CourierShifts::class)->onShift($this->courier->id, $this->store->id));
    }

    /** A person's own act does what it did: the courier's end, the staff's. */
    #[DataProvider('persons')]
    public function test_the_courier_and_the_staff_end_it_as_before(string $who): void
    {
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->overHours();
        if ($who === 'manual') {
            $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        } else {
            $this->dispatch($this->manager, 'POST', "couriers/{$this->courier->id}/shift/end")->assertOk();
        }
        $this->assertSame([false, $who], $this->shift());
        $this->assertNotSame($this->courier->id, $accepted->refresh()->courier_id);
    }

    /** @return array<string, array{0: string}> */
    public static function persons(): array
    {
        return ['the courier' => ['manual'], 'the staff' => ['forced']];
    }

    /** An offer written at the very moment, unseen by the other transaction, goes back; one accepted in between stays. */
    public function test_what_was_accepted_at_that_very_moment_stays(): void
    {
        $this->bring($this->phone, $this->assigned(), 'accepted');
        $offered = $this->assigned();
        $taken = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->shiftOf($this->courier)->forceFill(['over_hours_at' => now()])->save();
        app(CourierShifts::class)->passOnIfGone($this->courier->id, $this->store->id);
        $this->assertNotSame($this->courier->id, $offered->refresh()->courier_id);
        $this->assertSame($this->courier->id, $taken->refresh()->courier_id);
    }

    public function test_with_nothing_accepted_it_ends_at_once(): void
    {
        $offered = $this->assigned();
        $this->overHours();
        $this->assertSame([false, 'max'], $this->shift());
        $this->assertNotSame($this->courier->id, $offered->refresh()->courier_id);
        $this->assertSame([0, 1], [$this->told("shiftOverHours:{$this->courier->id}"), $this->told("shiftEnded:{$this->courier->id}:max")]);
    }

    public function test_with_the_flag_off_nothing_is_marked(): void
    {
        $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->courierApp(false);
        $this->overHours();
        $this->assertSame([true, null], $this->shift());
        $this->assertNull($this->shiftOf($this->courier)->over_hours_at);
        $this->assertSame(0, $this->told("shiftOverHours:{$this->courier->id}"));
    }

    /** The words: the order's code and what happens now, nothing of the customer; and only while it is so. */
    public function test_what_the_store_reads(): void
    {
        $this->app->forgetInstance(CourierNotifier::class);
        $this->setUpMessages();
        $this->manager->update(['telegram_id' => '5001']);
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->forgetMessages();
        $this->overHours();
        $sent = $this->telegram('sendMessage', '5001');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString("smenasi 16 soatdan oshdi", $sent[0]['text']);
        $this->assertStringContainsString("#{$delivery->order->short_code}", $sent[0]['text']);
        $this->assertNamesNoCustomer($delivery->order, $sent);

        $this->forgetMessages();
        $this->sweep();
        $this->assertSame([], $this->telegram('sendMessage', '5001'));
    }

    public function test_max_refuses_an_accepted_order_as_stale_does(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        foreach ([CourierShiftEndReason::MAX, CourierShiftEndReason::STALE] as $reason) {
            try {
                app(CourierShifts::class)->end($this->shiftOf($this->courier), $reason);
                $this->fail($reason->value);
            } catch (CourierRefusal $refusal) {
                $this->assertSame('active_deliveries', $refusal->reason);
            }
            $this->assertSame('accepted', $delivery->refresh()->state->value);
        }
    }
}
