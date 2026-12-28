<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Deliveries\CourierDeliveryTracker;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Events\DeliveryOffered;
use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Notifications\OrderAlertService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.2, 7.4): the delivery follows every live path that moves an order: the Mini App,
 * the staff's status buttons, the assignment, the cancellation. They answer what they did; the app sees the same state.
 */
class CourierTrackerTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
    }

    private function onShift(User $courier): array
    {
        $phone = $this->phone($courier);
        $this->startShift($phone)->assertOk();

        return $phone;
    }

    private function events_(Delivery $delivery): array
    {
        return DeliveryEvent::query()->where('delivery_id', $delivery->id)->orderBy('id')->get()
            ->map(fn (DeliveryEvent $e) => "{$e->type->value}/{$e->source->value}/{$e->courier_id}")->all();
    }

    public function test_the_mini_app_taking_an_offered_order_away_accepts_it(): void
    {
        $this->onShift($this->courier);
        Event::fake([DeliveryOffered::class]);
        $told = $this->notifier();
        $delivery = $this->assigned();
        $this->assertSame(['offered', 1, $this->manager->id], [$delivery->state->value, $delivery->offers_count, $delivery->assigned_by]);
        Event::assertDispatched(DeliveryOffered::class);
        $this->assertSame(["offered:{$delivery->id}:{$this->courier->id}"], $told->getArrayCopy());

        $this->setStatus($delivery->order, $this->courier, 'on_the_way')->assertOk();

        $delivery->refresh();
        $this->assertSame(['picked_up', null, 1], [$delivery->state->value, $delivery->offer_expires_at, $delivery->sequence]);
        $this->assertNotNull($delivery->accepted_at);
        $this->assertSame([$this->courier->id, '50000.00', 'none'], [$delivery->cash_held_by, $delivery->cash_held_amount, $delivery->pay_mode?->value]);
        $this->assertSame(["offered/legacy/{$this->courier->id}", "picked_up/legacy/{$this->courier->id}"], $this->events_($delivery));

        $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$delivery->order->uuid}/complete")->assertOk();
        $delivery->refresh();
        $this->assertSame(['delivered', 'none', null, null], [$delivery->state->value, $delivery->confirm_result?->value, $delivery->cash_held_by, $delivery->cash_held_amount]);
        $this->assertEquals($delivery->completed_at, $delivery->ended_at);
        $this->assertSame(1, $this->shiftOf($this->courier)->deliveries_count);
        $this->assertSame([], $this->issues($delivery));
    }

    /**
     * Nobody waits for an answer of a courier who is not on shift (the app's "smenasiz ishlaydigan" courier, the Mini App).
     */
    public function test_an_order_is_offered_only_to_a_courier_on_shift_in_a_store_that_offers(): void
    {
        $told = $this->notifier();
        $off = $this->assigned();
        $this->assertSame(['accepted', null, 0, 1], [$off->state->value, $off->offer_expires_at, $off->offers_count, $off->sequence]);
        $this->assertSame(["assigned/legacy/{$this->courier->id}"], $this->events_($off));
        $this->assertSame(["assigned:{$off->id}:{$this->courier->id}"], $told->getArrayCopy());

        $this->onShift($this->courier);
        $this->settings(['offer_mode' => 'assign']);
        $this->assertSame('accepted', $this->assigned()->state->value);
        $this->settings(['offer_mode' => 'offer', 'offer_timeout_s' => 300]);
        $offer = $this->assigned();
        $this->assertSame('offered', $offer->state->value);
        $this->assertEqualsWithDelta(300, now()->diffInSeconds($offer->offer_expires_at), 2);
    }

    public function test_an_order_given_to_another_courier_before_the_pickup_moves_and_the_first_one_hears_of_it(): void
    {
        $this->onShift($this->courier);
        $this->onShift($this->colleague);
        $delivery = $this->assigned();
        $told = $this->notifier();
        Event::fake([DeliveryReleased::class]);
        $this->assign($delivery->order, $this->colleague);

        $delivery->refresh();
        $this->assertSame([$this->colleague->id, 'offered', 1, 2], [$delivery->courier_id, $delivery->state->value, $delivery->offers_count, $delivery->version]);
        $this->assertSame(["offered/legacy/{$this->courier->id}", "reassigned/legacy/{$this->courier->id}", "offered/legacy/{$this->colleague->id}"], $this->events_($delivery));
        $this->assertSame(["released:{$delivery->id}:{$this->courier->id}", "offered:{$delivery->id}:{$this->colleague->id}"], $told->getArrayCopy());
        Event::assertDispatchedTimes(DeliveryReleased::class, 1);
        $this->assertSame(1, Delivery::query()->count());
    }

    public function test_the_steps_a_client_skipped_are_filled_in(): void
    {
        // "Tayyor" -> "yetkazildi" by the staff through on_the_way with a courier named in the same move
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->courier->id]);
        $delivery = $this->deliveryOf($order);
        $this->assertSame(['picked_up', $this->courier->id], [$delivery->state->value, $delivery->courier_id]);
        $this->assertSame(["assigned/legacy/{$this->courier->id}", "picked_up/legacy/{$this->courier->id}"], $this->events_($delivery));
        $this->setStatus($order, $this->manager, 'delivered')->assertOk();
        $this->assertSame('delivered', $delivery->refresh()->state->value);
        // Refunding a delivered order is the money's business
        $version = $delivery->version;
        $this->statuses()->refund($order->refresh(), null, 'Sinov');
        $this->assertSame(OrderStatus::REFUNDED, $order->refresh()->status);
        $this->assertSame(['delivered', $version], [$delivery->refresh()->state->value, $delivery->version]);
    }

    /**
     * X15: the app is switched on with orders already with couriers: each comes into it with its first move.
     */
    public function test_an_order_from_before_the_app_gets_its_delivery_with_the_first_move(): void
    {
        $this->courierApp(false);
        $orders = [];
        foreach (['on_the_way', 'delivered', 'canceled', 'hand_over'] as $next) {
            $orders[$next] = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
            if ($next !== 'on_the_way') {
                $this->setStatus($orders[$next], $this->courier, 'on_the_way')->assertOk();
            }
        }
        $this->assertSame(0, Delivery::query()->count());
        $this->courierApp(true);

        $this->setStatus($orders['on_the_way'], $this->courier, 'on_the_way')->assertOk();
        $this->setStatus($orders['delivered'], $this->courier, 'delivered')->assertOk();
        $this->setStatus($orders['canceled'], $this->owner, 'canceled')->assertOk();
        $this->statuses()->transition($orders['hand_over']->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->colleague->id, 'reassign_on_the_way' => true]);

        $this->assertSame(['picked_up', 'delivered', 'canceled', 'picked_up'], array_map(fn (Order $order) => $this->deliveryOf($order)?->state->value, array_values($orders)));
        $this->assertTrue($this->deliveryOf($orders['canceled'])?->return_pending);
        $over = $this->deliveryOf($orders['hand_over']);
        $this->assertSame([$this->colleague->id, $this->courier->id, true], [$over?->courier_id, $over?->cash_held_by, $over?->handover_pending]);
    }

    /**
     * Switched off for a while and on again: the deliveries catch up with what their orders did meanwhile.
     */
    public function test_a_delivery_left_behind_by_a_switched_off_flag_catches_up(): void
    {
        $phone = $this->onShift($this->courier);
        [$done, $gone, $moved, $waits] = [$this->bring($phone, $this->assigned(), 'picked_up'), $this->bring($phone, $this->assigned(), 'at_customer'), $this->bring($phone, $this->assigned(), 'accepted'), $this->bring($phone, $this->assigned(), 'picked_up')];
        $this->courierApp(false);
        $this->setStatus($done->order, $this->courier, 'delivered')->assertOk();
        $this->setStatus($gone->order, $this->owner, 'canceled')->assertOk();
        $this->assign($moved->order, $this->colleague);
        $this->courierApp(true);

        $this->assertSame('duplicate', $this->act($phone, 'delivered', $done)['status']);
        $this->assertSame('delivered', $done->refresh()->state->value);
        $this->assertSame('order_canceled', $this->act($phone, 'delivered', $gone)['reason']);
        $this->assertSame('canceled', $gone->refresh()->state->value);
        $this->assertSame('not_assigned', $this->act($phone, 'picked_up', $moved)['reason']);
        $this->assertSame($this->colleague->id, $moved->refresh()->courier_id);
        $this->assertSame('applied', $this->act($phone, 'delivered', $waits)['status']);
    }

    /**
     * The same, when it is the Mini App that moves the orders next and no late op of the phone comes first.
     */
    public function test_a_delivery_left_behind_catches_up_on_the_mini_apps_moves_too(): void
    {
        $phone = $this->onShift($this->courier);
        [$moved, $waits, $gone] = [$this->bring($phone, $this->assigned(), 'accepted'), $this->bring($phone, $this->assigned(), 'picked_up'), $this->bring($phone, $this->assigned(), 'accepted')];
        $this->courierApp(false);
        $this->assign($moved->order, $this->colleague);
        $this->assign($gone->order, $this->colleague);
        $this->courierApp(true);

        $this->setStatus($moved->order, $this->colleague, 'on_the_way')->assertOk();
        $this->assertSame([$this->colleague->id, $this->colleague->id, 'picked_up'], [$moved->refresh()->courier_id, $moved->cash_held_by, $moved->state->value]);
        $this->setStatus($moved->order, $this->colleague, 'delivered')->assertOk();
        $this->assertSame([$this->colleague->id, 'delivered'], [$moved->refresh()->courier_id, $moved->state->value]);
        $this->setStatus($gone->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame([$this->colleague->id, 'canceled'], [$gone->refresh()->courier_id, $gone->state->value]);
        $this->setStatus($waits->order, $this->courier, 'delivered')->assertOk();
        $this->assertSame([$this->courier->id, 'delivered'], [$waits->refresh()->courier_id, $waits->state->value]);
        $this->assertSame(1, $this->shiftOf($this->courier)->deliveries_count);
        $this->api($phone, 'POST', 'shift/end')->assertOk();
    }

    /**
     * 5.2 move 4: nobody presses "olaman" of an assignment that is over, and an order the kitchen finished while the
     * courier waited is announced as ready.
     */
    public function test_a_release_kills_the_take_buttons_and_announces_a_ready_order(): void
    {
        $phone = $this->onShift($this->courier);
        $cooking = $this->assigned(null, [], OrderStatus::PREPARING);
        $cooked = $this->assigned(null, [], OrderStatus::PREPARING);
        $cooked->order->items()->update(['kitchen_status' => 'ready']);
        $action = fn (Delivery $delivery, string $name) => TelegramAction::create(['order_id' => $delivery->order_id, 'action' => $name, 'token' => \Illuminate\Support\Str::random(32), 'expires_at' => now()->addDay()]);
        $action($cooked, 'take');
        $action($cooked, 'abort');
        $action($cooking, 'take');

        $alerts = [];
        $this->mock(OrderAlertService::class)->shouldReceive('statusChanged')->andReturnUsing(function (Order $order, string $status) use (&$alerts) {
            $alerts[] = "{$order->id}:{$status}";
        });
        foreach ([$cooking, $cooked] as $delivery) {
            $this->api($phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        }

        $this->assertSame([OrderStatus::PREPARING, OrderStatus::READY], [$cooking->order->refresh()->status, $cooked->order->refresh()->status]);
        $this->assertSame(["{$cooked->order_id}:ready"], $alerts);
        $this->assertSame(['abort'], TelegramAction::query()->pluck('action')->all());
    }

    /**
     * The least loaded courier that transition() picks by itself knows no shift and no decline.
     */
    public function test_a_courier_picked_automatically_must_be_on_shift_and_not_have_declined(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $go = fn () => $this->statuses()->transition($order->refresh(), OrderStatus::ON_THE_WAY, $this->manager);
        $refused = function () use ($go, $order) {
            try {
                $go();
                $this->fail('An unfit courier was sent off');
            } catch (OrderTransitionException $e) {
                $this->assertSame([409, 'courier_unavailable'], [$e->status, $e->reason]);
            }
            $this->assertNull($order->refresh()->courier_id);
        };
        $refused();

        $this->colleague->delete();
        $phone = $this->onShift($this->courier);
        $this->assign($order, $this->courier);
        $this->api($phone, 'POST', "deliveries/{$this->deliveryOf($order)->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        $refused();

        DeliveryDecline::query()->get()->each->delete();
        $go();
        $this->assertSame(['picked_up', $this->courier->id, null], [$this->deliveryOf($order)->state->value, $this->deliveryOf($order)->courier_id, $this->deliveryOf($order)->assigned_by]);
    }

    /**
     * 5.2 move 11: the food of a failed delivery is gone: nothing goes back on the shelf, whoever cancels and why.
     */
    public function test_cancelling_a_failed_delivery_puts_nothing_back_on_the_shelf(): void
    {
        $phone = $this->onShift($this->courier);
        $told = $this->notifier();
        $failed = $this->bring($phone, $this->assigned(), 'failed');
        $this->assertContains("deliveryFailed:{$failed->id}", $told->getArrayCopy());
        $this->setStatus($failed->order, $this->owner, 'canceled', ['reason' => 'customer_request'])->assertOk();
        $this->assertSame(8, (int) $this->variant->refresh()->stock);
        $this->assertContains("canceled:{$failed->id}:{$this->courier->id}", $told->getArrayCopy());

        $accepted = $this->bring($phone, $this->assigned(), 'accepted');
        $this->setStatus($accepted->order, $this->owner, 'canceled', ['reason' => 'customer_request'])->assertOk();
        $this->assertSame(10, (int) $this->variant->refresh()->stock, 'not picked up: as before');
    }

    public function test_the_food_does_not_leave_before_the_kitchen_is_done_when_the_store_says_so(): void
    {
        $this->settings(['pickup_requires_ready' => true]);
        $phone = $this->onShift($this->courier);
        $delivery = $this->bring($phone, $this->assigned(null, [], OrderStatus::PREPARING), 'accepted');
        // The kitchen says "ready" on its display (a store without that step: ReadyStep)
        \App\Models\Device::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'type' => \App\Enums\DeviceType::KDS->value, 'name' => 'Kitchen']);
        $refused = $this->setStatus($delivery->order, $this->courier, 'on_the_way')->assertStatus(409);
        $this->assertSame('not_ready', $refused->json('data.reason'));
        $this->assertSame('not_ready', $this->act($phone, 'picked_up', $delivery)['reason']);
        $this->assertSame('accepted', $delivery->refresh()->state->value);

        // Given to the customer already: that food was ready
        $this->assertSame('applied', $this->act($phone, 'delivered', $delivery)['status']);

        $second = $this->bring($phone, $this->assigned(null, [], OrderStatus::PREPARING), 'accepted');
        $second->order->items()->update(['kitchen_status' => 'ready']);
        $this->assertSame('applied', $this->act($phone, 'picked_up', $second)['status']);
    }

    /** 5.4: what the food is worth in cash: the whole sum, or without the fee that is the courier's; nothing when paid online. */
    public function test_a_pickup_writes_down_who_holds_what(): void
    {
        $order = ['total_price' => 60000, 'delivery_price' => 10000];
        $phone = $this->onShift($this->courier);
        foreach ([['none', $order, '60000.00', '60000.00'], ['per_delivery', $order, '60000.00', '60000.00'], ['delivery_fee', $order, '50000.00', '60000.00'],
            ['delivery_fee', $order + ['payment_method' => 'payme', 'payment_status' => 'paid'], '0.00', '0.00'],
            ['none', $order + ['payment_status' => 'paid'], '0.00', '0.00'], ['delivery_fee', $order + ['payment_status' => 'paid'], '0.00', '0.00'],
            ['delivery_fee', ['total_price' => 5000, 'delivery_price' => 10000], '0.00', '5000.00']] as [$mode, $attributes, $held, $collect]) {
            $this->settings(['pay_mode' => $mode]);
            $delivery = $this->bring($phone, $this->assigned(null, $attributes), 'picked_up');
            $this->assertSame([$mode, $held, $collect, $this->courier->id], [$delivery->pay_mode?->value, $delivery->cash_held_amount, $delivery->cash_to_collect, $delivery->cash_held_by], json_encode($attributes) ?: '');
        }
    }

    /**
     * An online order nobody paid, delivered: by whatever path, the staff hear of it.
     */
    public function test_an_unpaid_online_order_delivered_opens_an_issue(): void
    {
        $told = $this->notifier();
        $delivery = $this->assigned(null, ['payment_method' => 'payme', 'payment_status' => 'pending']);
        $this->setStatus($delivery->order, $this->courier, 'on_the_way')->assertOk();
        $this->setStatus($delivery->order, $this->courier, 'delivered')->assertOk();
        $this->assertTrue($delivery->refresh()->unpaid_online);
        $this->assertSame(['unpaid_online:delivered'], $this->issues($delivery));
        $this->assertContains("syncIssue:{$delivery->id}:unpaid_online", $told->getArrayCopy());
        $this->assertSame('pending', $delivery->order->refresh()->payment_status->value);
    }

    /**
     * Cancelled in the middle of a hand-over: the one with the food in hand brings it back, the new courier has nothing.
     */
    public function test_a_hand_over_cut_short_by_a_cancellation_leaves_the_food_with_its_holder(): void
    {
        $old = $this->onShift($this->courier);
        $new = $this->onShift($this->colleague);
        $delivery = $this->bring($old, $this->assigned(), 'picked_up');
        $this->statuses()->transition($delivery->order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->colleague->id, 'reassign_on_the_way' => true]);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();

        $this->assertSame([], $this->api($new, 'GET', 'deliveries')->json('data.deliveries'));
        $list = $this->api($old, 'GET', 'deliveries')->json('data.deliveries');
        $this->assertSame([[$delivery->uuid, true]], array_map(fn (array $row) => [$row['uuid'], $row['flags']['return_pending']], $list));
        $this->assertSame('invalid_state', $this->act($new, 'returned', $delivery)['reason']);
        $this->assertSame('applied', $this->act($old, 'returned', $delivery)['status']);
        $this->assertFalse($delivery->refresh()->return_pending);
        $this->assertSame($this->courier->id, $delivery->cash_held_by, 'until the staff have the food');
        $this->assertSame([], $this->api($old, 'GET', 'deliveries')->json('data.deliveries'));
    }

    /** Given back to the one who still has the food: there is nothing to confirm. */
    public function test_a_hand_over_taken_back_waits_for_nobody(): void
    {
        $phone = $this->onShift($this->courier);
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        foreach ([$this->colleague, $this->courier] as $courier) {
            $this->statuses()->transition($delivery->order->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $courier->id, 'reassign_on_the_way' => true]);
        }
        $delivery->refresh();
        $this->assertSame([$this->courier->id, false], [$delivery->courier_id, $delivery->handover_pending]);
    }

    public function test_who_moved_it_is_in_the_journal(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id, CourierDeliveryTracker::SOURCE => DeliveryEventSource::DISPATCH]);
        $this->statuses()->releaseCourier($order->refresh(), null, [CourierDeliveryTracker::CAUSE => DeliveryEventType::OFFER_EXPIRED]);
        $this->assertSame(["assigned/dispatch/{$this->courier->id}", "offer_expired/system/{$this->courier->id}"], $this->events_($this->deliveryOf($order)));
    }

    /**
     * No code, point, phone, address or word of the courier's in the journal.
     */
    public function test_the_journal_holds_nothing_personal(): void
    {
        $this->customer->update(['phone' => '+998901234567']);
        $phone = $this->onShift($this->courier);
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->act($phone, 'arrived', $delivery, ['lat' => 41.3111, 'lng' => 69.2406, 'acc' => 12]);
        $this->travel(601)->seconds();
        $this->act($phone, 'failed', $delivery, ['reason' => 'absent', 'note' => 'Eshikni ochmadi', 'call_attempts' => 3]);
        $journal = json_encode(DB::table('delivery_events')->pluck('payload')->all()) . json_encode(DB::table('courier_ops')->get()->all());
        foreach (['41.31', '69.24', 'Eshikni', '901234567', 'Amir Temur'] as $secret) {
            $this->assertStringNotContainsString($secret, $journal);
        }
        $delivery->refresh();
        $this->assertSame(['Eshikni ochmadi', 41.3111], [$delivery->fail_note, $delivery->arrived_lat]);
        $this->assertLessThan(10, $delivery->arrived_distance_m);
    }
}
