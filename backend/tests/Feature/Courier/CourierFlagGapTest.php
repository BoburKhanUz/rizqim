<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 review (docs/PHASE7_PLAN.md section 10, X15): the store switched the courier app off for a while and its
 * orders went on without it. Back on, a delivery is whose its order is, whatever its row says, by whichever path the
 * order moves next: the app, the Mini App or the end of a shift.
 */
class CourierFlagGapTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    private User $colleague;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->phone = $this->phone($this->courier);
        $this->theirs = $this->phone($this->colleague);
        $this->startShift($this->phone)->assertOk();
        $this->startShift($this->theirs)->assertOk();
    }

    /** What happens to the orders while the app is off. */
    private function whileOff(\Closure $work): void
    {
        $this->courierApp(false);
        $work();
        $this->courierApp(true);
    }

    /** @return array<string, array<string, mixed>> what the phone's active list shows, by delivery */
    private function listed(array $phone): array
    {
        return collect($this->api($phone, 'GET', 'deliveries')->assertOk()->json('data.deliveries'))->keyBy('uuid')->all();
    }

    private function assertEnds(array $phone): void
    {
        $this->assertSame('ended', $this->api($phone, 'POST', 'shift/end')->assertOk()->json('data.shift.state'));
    }

    /** @return array<int, mixed> */
    private function facts(Delivery $delivery): array
    {
        $delivery->refresh();

        return [$delivery->state->value, $delivery->courier_id, $delivery->cash_held_by];
    }

    public function test_reassigned_while_off_and_carried_on_in_the_mini_app(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->whileOff(fn () => $this->assign($delivery->order, $this->colleague));

        // Before anything moves: the former courier reads no customer of an order that is not theirs
        $this->assertNull($this->listed($this->phone)[$delivery->uuid]['customer'] ?? null);
        $this->assertNull($this->listed($this->phone)[$delivery->uuid]['dropoff'] ?? null);

        Event::fake([DeliveryReleased::class]);
        $this->setStatus($delivery->order, $this->colleague, 'on_the_way')->assertOk();
        $this->assertSame(['picked_up', $this->colleague->id, $this->colleague->id], $this->facts($delivery));
        Event::assertDispatched(DeliveryReleased::class, fn (DeliveryReleased $event) => $event->deliveryUuid === $delivery->uuid);
        $this->assertSame([[], [$delivery->uuid]], [array_keys($this->listed($this->phone)), array_keys($this->listed($this->theirs))]);
        $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertStatus(404);
        $this->assertEnds($this->phone);

        $this->setStatus($delivery->order, $this->colleague, 'delivered')->assertOk();
        $this->assertSame(['delivered', $this->colleague->id, null], $this->facts($delivery));
        $this->assertSame([0, 1], [$this->shiftOf($this->courier)->deliveries_count, $this->shiftOf($this->colleague)->deliveries_count]);
        $this->assertSame(['offered', 'accepted', 'reassigned', 'assigned', 'picked_up', 'delivered'], $this->events($delivery));
        $this->assertEnds($this->theirs);
    }

    /** The other moves of the Mini App and the panel start from the same truth. */
    public function test_every_move_after_the_gap_starts_from_the_order_and_not_from_the_row(): void
    {
        $third = $this->makeStaff(UserRole::COURIER, $this->branch);
        $given = [];
        foreach (['delivered', 'canceled', 'reassigned', 'released', 'handed over'] as $case) {
            $given[$case] = $this->bring($this->phone, $this->assigned(), 'accepted');
        }
        $this->whileOff(function () use ($given) {
            foreach ($given as $case => $delivery) {
                $this->assign($delivery->order, $this->colleague);
                if (in_array($case, ['delivered', 'canceled', 'handed over'], true)) {
                    $this->setStatus($delivery->order, $this->colleague, 'on_the_way')->assertOk();
                }
            }
        });

        $this->setStatus($given['delivered']->order, $this->colleague, 'delivered')->assertOk();
        $this->setStatus($given['canceled']->order, $this->owner, 'canceled')->assertOk();
        $this->assign($given['reassigned']->order, $third);
        $this->statuses()->releaseCourier($given['released']->order->refresh(), $this->manager);
        $this->statuses()->transition($given['handed over']->order->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $third->id, 'reassign_on_the_way' => true]);

        $this->assertSame([
            'delivered' => ['delivered', $this->colleague->id, null],
            // The food is with the one who carried it
            'canceled' => ['canceled', $this->colleague->id, $this->colleague->id],
            'reassigned' => ['accepted', $third->id, null],
            'released' => ['released', null, null],
            'handed over' => ['picked_up', $third->id, $this->colleague->id],
        ], array_map(fn (Delivery $delivery) => $this->facts($delivery), $given));
        $this->assertTrue($given['canceled']->return_pending);
        $this->assertTrue($given['handed over']->handover_pending);
        $this->assertSame([], $this->listed($this->phone));
        $this->assertEnds($this->phone);
    }

    public function test_delivered_by_another_courier_while_off_and_the_late_op_of_the_first(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->whileOff(function () use ($delivery) {
            $this->assign($delivery->order, $this->colleague);
            $this->setStatus($delivery->order, $this->colleague, 'on_the_way')->assertOk();
            $this->setStatus($delivery->order, $this->colleague, 'delivered')->assertOk();
        });

        $results = $this->sync($this->phone, [$this->op('picked_up', $delivery, [], null, true), $this->op('delivered', $delivery, [], null, true)])->assertOk()->json('data.results');
        $this->assertSame([['rejected', 'not_assigned', null], ['rejected', 'not_assigned', null]], array_map(fn (array $result) => [$result['status'], $result['reason'], $result['delivery']], $results));
        $this->assertSame(['delivered', $this->colleague->id, null], $this->facts($delivery));
        // Both say it, and only one of them has the customer's cash: a person says who (K2-FM2)
        $this->assertSame(['not_assigned:delivered'], $this->issues($delivery));
        $this->assertSame([], $this->listed($this->phone));
        $history = fn (array $phone) => array_column($this->api($phone, 'GET', 'deliveries?scope=history')->assertOk()->json('data.deliveries'), 'uuid');
        $this->assertSame([[], [$delivery->uuid]], [$history($this->phone), $history($this->theirs)]);
        $this->assertEnds($this->phone);
    }

    public function test_released_while_off(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $again = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->whileOff(function () use ($delivery, $again) {
            $this->statuses()->releaseCourier($delivery->order->refresh(), $this->manager);
            $this->statuses()->releaseCourier($again->order->refresh(), $this->manager);
        });

        $this->assertSame('not_assigned', $this->act($this->phone, 'picked_up', $delivery, [], null, true)['reason']);
        $this->assertSame(['released', null, null], $this->facts($delivery));
        $this->assertSame(OrderStatus::READY, $delivery->order->refresh()->status);
        $this->assertContains('released', $this->events($delivery));
        // And by the panel's next assignment, without a word from the first courier
        $this->assign($again->order, $this->colleague);
        $this->assertSame(['offered', $this->colleague->id, null], $this->facts($again));
        $this->assertSame([], $this->listed($this->phone));
        $this->assertEnds($this->phone);
        $this->assertSame($this->colleague->id, $again->order->refresh()->courier_id);
    }

    /** What the former courier does with the row they still see never takes the order from the one who has it. */
    public function test_a_decline_and_the_end_of_the_shift_leave_the_other_courier_the_order(): void
    {
        [$declined, $ended, $offered] = [$this->bring($this->phone, $this->assigned(), 'accepted'), $this->bring($this->phone, $this->assigned(), 'accepted'), $this->assigned()];
        $this->whileOff(fn () => collect([$declined, $ended, $offered])->each(fn (Delivery $delivery) => $this->assign($delivery->order, $this->colleague)));

        $this->assertSame('not_assigned', $this->api($this->phone, 'POST', "deliveries/{$declined->uuid}/decline", ['reason' => 'too_far'])->assertStatus(409)->json('data.reason'));
        $this->assertSame('not_assigned', $this->api($this->phone, 'POST', "deliveries/{$offered->uuid}/accept")->assertStatus(409)->json('data.reason'));
        $this->assertEnds($this->phone);
        foreach ([$declined, $ended, $offered] as $delivery) {
            $this->assertSame(['accepted', $this->colleague->id, null], $this->facts($delivery));
            $this->assertSame([$this->colleague->id, OrderStatus::COURIER_ASSIGNED], [$delivery->order->refresh()->courier_id, $delivery->order->status]);
        }
    }

    /**
     * The food was on the way when the app went off: the shift waits (`needs_reassign`) and the order ends in the Mini App.
     * Nothing of that may hold the shift open for good.
     */
    public function test_a_shift_the_switch_left_open_ends_once_its_orders_are_over(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $other = $this->bring($this->theirs, $this->assigned($this->colleague), 'picked_up');
        app(CourierShifts::class)->signOutStore($this->store->id);
        $this->assertSame([true, true], [$this->shiftOf($this->courier)->needs_reassign, $this->shiftOf($this->colleague)->needs_reassign]);
        $this->whileOff(function () use ($delivery, $other) {
            $this->setStatus($delivery->order, $this->courier, 'delivered')->assertOk();
            $this->setStatus($other->order, $this->colleague, 'delivered')->assertOk();
        });

        // Their late op settles it
        $this->assertSame('duplicate', $this->act($this->phone, 'delivered', $delivery, [], null, true)['status']);
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
        // Or the courier comes back and works on, and ends it themselves
        $this->startShift($this->theirs)->assertOk();
        $this->assertSame(['delivered', $this->colleague->id, null], $this->facts($other));
        $this->assertEnds($this->theirs);
    }

    /** Nothing moved the orders since: the end of the shift itself looks at them, by the courier's hand and by a block. */
    public function test_a_shift_is_not_held_by_what_ended_while_off(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $other = $this->bring($this->theirs, $this->assigned($this->colleague), 'picked_up');
        $this->whileOff(function () use ($delivery, $other) {
            $this->setStatus($delivery->order, $this->courier, 'delivered')->assertOk();
            $this->setStatus($other->order, $this->colleague, 'delivered')->assertOk();
        });

        $this->assertEnds($this->phone);
        $this->assertSame(['delivered', $this->courier->id, null], $this->facts($delivery));
        app(\App\Services\Admin\Customers\UserBlocking::class)->block($this->colleague->refresh(), $this->owner, 'Sinov');
        $shift = $this->shiftOf($this->colleague);
        $this->assertSame(['signed_out', false], [$shift->end_reason?->value, $shift->needs_reassign]);
        $this->assertSame(['delivered', $this->colleague->id, null], $this->facts($other));
    }

    /** The same courier, further on: the row catches up without losing whose it is. */
    public function test_picked_up_in_the_mini_app_while_off(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $assigned = $delivery->assigned_at;
        $this->whileOff(fn () => $this->setStatus($delivery->order, $this->courier, 'on_the_way')->assertOk());

        $this->assertSame('duplicate', $this->act($this->phone, 'picked_up', $delivery, [], null, true)['status']);
        $this->assertSame(['picked_up', $this->courier->id, $this->courier->id], $this->facts($delivery));
        $this->assertEquals($assigned, $delivery->assigned_at);
        $this->api($this->phone, 'POST', 'shift/end')->assertStatus(409);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);
        $this->assertEnds($this->phone);
    }

    /** A row that agrees with its order is not written again. */
    public function test_a_store_whose_app_stayed_on_has_nothing_to_catch_up_with(): void
    {
        foreach (['offered', 'accepted', 'picked_up', 'at_customer', 'failed', 'returned'] as $state) {
            $delivery = $this->bring($this->phone, $this->assigned(), $state);
            $version = $delivery->version;
            $events = $this->events($delivery);
            app(\App\Services\Order\OrderStatusService::class)->locked($delivery->order, fn (Order $order) => app(\App\Domain\Courier\Deliveries\DeliveryAdoption::class)->adopt($order));
            $this->startShift($this->phone)->assertOk();
            $this->assertSame([$version, $events], [$delivery->refresh()->version, $this->events($delivery)], $state);
        }
    }
}
