<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 7.1, 7.2): what a courier reads of their deliveries, and the accept and the decline.
 */
class CourierDeliveriesTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        // A new number is an unproven one (User): proven again, so that the customer can read a code
        $this->customer->update(['name' => 'Dilnoza Karimova', 'phone' => '+998901234567']);
        $this->customer->forceFill(['phone_verified_at' => now()])->save();
        $this->colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    private function show(Delivery $delivery, ?array $phone = null): array
    {
        return $this->api($phone ?? $this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json();
    }

    public function test_an_offer_shows_the_place_and_the_money_and_not_whose_it_is(): void
    {
        $offer = $this->show($this->assigned());
        CourierContract::assertMatches('courier.delivery', $offer);
        $this->assertSame('offered', $offer['data']['state']);
        $this->assertNull($offer['data']['customer']);
        $this->assertSame('Amir Temur 1', $offer['data']['dropoff']['address']);
        $this->assertSame(['50000.00', '50000.00', 'cash', false], [$offer['data']['payment']['cash_to_collect'], $offer['data']['payment']['total'], $offer['data']['payment']['method'], $offer['data']['payment']['paid']]);
        $this->assertSame([['name' => 'Cheeseburger (Regular)', 'quantity' => 2, 'note' => null]], $offer['data']['items']);
        $this->assertStringNotContainsString('+998901234567', json_encode($offer) ?: '');
        $this->assertStringNotContainsString('Dilnoza', json_encode($offer) ?: '');
        $this->assertSame('Chilonzor 9', $offer['data']['pickup']['address']);
        $this->assertEqualsWithDelta(180, now()->diffInSeconds($offer['data']['offer_expires_at']), 2);
    }

    /**
     * Every state's answer has the shape of its fixture, and the customer is in it exactly while the courier needs them.
     */
    public function test_every_state_is_its_fixture_and_the_customer_is_shown_only_on_the_way(): void
    {
        $seen = [];
        foreach (['accepted' => 'courier.delivery.accepted', 'at_customer' => 'courier.delivery.at_customer', 'failed' => 'courier.delivery.failed'] as $state => $fixture) {
            $delivery = $seen[$state] = $this->bring($this->phone, $this->assigned(), $state);
            $answer = $this->show($delivery);
            CourierContract::assertMatches($fixture, $answer);
            $this->assertSame($state, $answer['data']['state']);
            $this->assertSame(['first_name' => 'Dilnoza', 'phone' => '+998901234567'], $answer['data']['customer'], $state);
        }
        $fail = $this->show($seen['failed'])['data']['fail'];
        $this->assertSame('absent', $fail['reason']);
        $this->assertEquals(1200, \Illuminate\Support\Carbon::parse($fail['failed_at'])->diffInSeconds($fail['can_return_at']));

        // Cancelled with the food out: nothing of the customer, bring it back
        $this->setStatus($seen['at_customer']->order, $this->owner, 'canceled')->assertOk();
        $canceled = $this->show($seen['at_customer']);
        CourierContract::assertMatches('courier.delivery.canceled_return', $canceled);
        $this->assertSame([null, null, true], [$canceled['data']['customer'], $canceled['data']['dropoff'], $canceled['data']['flags']['return_pending']]);

        // Delivered: for two hours more
        $delivered = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->act($this->phone, 'delivered', $delivered);
        $answer = $this->show($delivered);
        CourierContract::assertMatches('courier.delivery.delivered', $answer);
        $this->assertSame('+998901234567', $answer['data']['customer']['phone']);
        $this->travel(119)->minutes();
        $this->assertNotNull($this->show($delivered)['data']['customer']);
        $this->travel(2)->minutes();
        $answer = $this->show($delivered);
        $this->assertSame([null, null], [$answer['data']['customer'], $answer['data']['dropoff']]);
    }

    /** The customer's words about a line ("the door code is 12, ask for Dilnoza") are the customer's as their phone is. */
    public function test_the_notes_of_the_lines_are_read_with_the_customer_only(): void
    {
        $delivery = $this->assigned();
        $delivery->order->items()->update(['note' => 'Dilnozaga bering']);
        $read = function () use (&$delivery) {
            $data = $this->show($delivery)['data'];
            $this->assertSame([$data['customer'] !== null ? 'Dilnozaga bering' : null], array_column($data['items'], 'note'), $data['state']);

            return $data['customer'] !== null;
        };
        $this->assertFalse($read(), 'an offer');
        $this->bring($this->phone, $delivery, 'picked_up');
        $this->assertTrue($read());
        // Handed over: the new courier reads them, the former one, who still has the food, does not
        $theirs = $this->phone($this->colleague);
        $this->statuses()->transition($delivery->order->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->colleague->id, 'reassign_on_the_way' => true]);
        $this->assertFalse($read());
        $this->assertSame('Dilnozaga bering', $this->show($delivery, $theirs)['data']['items'][0]['note']);
        $this->act($theirs, 'delivered', $delivery);
        $history = $this->api($theirs, 'GET', 'deliveries?scope=history')->assertOk()->json('data.deliveries.0');
        $this->assertSame([null, null], [$history['customer'], $history['items'][0]['note']]);

        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $delivery->order->items()->update(['note' => 'Dilnozaga bering']);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertFalse($read());
    }

    public function test_a_line_voided_at_the_till_is_not_in_the_bag(): void
    {
        $delivery = $this->assigned();
        $delivery->order->items()->update(['voided_at' => now()]);
        $this->assertSame([], $this->show($delivery)['data']['items']);
    }

    public function test_the_active_list_is_the_couriers_own_in_the_order_they_accepted(): void
    {
        $first = $this->assigned();
        $second = $this->assigned();
        $this->assigned($this->colleague);
        $offer = $this->assigned();
        $released = $this->assigned();
        $this->setStatus($this->bring($this->phone, $this->assigned(), 'accepted')->order, $this->owner, 'canceled')->assertOk();
        foreach ([$second, $first] as $delivery) {
            $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        }
        $this->api($this->phone, 'POST', "deliveries/{$released->uuid}/decline", ['reason' => 'too_far'])->assertOk();

        $list = $this->api($this->phone, 'GET', 'deliveries')->assertOk();
        CourierContract::assertMatches('courier.deliveries.active', $list->json());
        $this->assertSame([$offer->uuid, $second->uuid, $first->uuid], array_column($list->json('data.deliveries'), 'uuid'));
        $this->assertNull($list->json('data.next_cursor'));
        $this->assertSame($list->json('data.rev'), $this->api($this->phone, 'GET', 'me')->json('data.rev'));

        $tag = (string) $list->headers->get('ETag');
        $this->api($this->phone, 'GET', 'deliveries', [], ['If-None-Match' => $tag])->assertStatus(304);
        // Another courier's order is no news; an own one is
        $this->assigned($this->colleague);
        $this->api($this->phone, 'GET', 'deliveries', [], ['If-None-Match' => $tag])->assertStatus(304);
        $this->assigned();
        $changed = $this->api($this->phone, 'GET', 'deliveries', [], ['If-None-Match' => $tag])->assertOk();
        $this->assertCount(4, $changed->json('data.deliveries'));
        $this->assertNotSame($list->json('data.rev'), $changed->json('data.rev'));
    }

    public function test_what_is_not_theirs_does_not_exist(): void
    {
        $others = $this->assigned($this->colleague);
        $released = $this->assigned();
        $this->api($this->phone, 'POST', "deliveries/{$released->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        foreach ([$others->uuid, $released->uuid, (string) Str::uuid()] as $uuid) {
            $this->assertSame(CourierContract::response('courier.delivery.404.not_found'), $this->api($this->phone, 'GET', "deliveries/{$uuid}")->assertStatus(404)->json());
        }
        foreach ([['accept', []], ['decline', ['reason' => 'too_far']]] as [$action, $body]) {
            $this->assertSame('not_found', $this->api($this->phone, 'POST', "deliveries/{$others->uuid}/{$action}", $body)->assertStatus(404)->json('data.reason'));
        }
        // The manager reads them on the dispatch page, not here
        $this->api($this->phone($this->manager), 'GET', "deliveries/{$others->uuid}")->assertStatus(404);
        // Theirs at once: the colleague is not on shift, and nobody is offered an order they would not see
        $this->assertSame(['accepted', $this->colleague->id], [$others->refresh()->state->value, $others->courier_id]);
    }

    public function test_the_history_has_the_finished_ones_by_the_day_they_ended_without_the_customer(): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        $this->startShift($this->phone);
        $delivered = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->act($this->phone, 'delivered', $delivered);
        // 23:30 in Tashkent on the 11th
        $this->travelTo('2027-01-11 18:30:00');
        $canceled = $this->assigned();
        $this->setStatus($canceled->order, $this->owner, 'canceled')->assertOk();
        $this->assigned($this->colleague);
        $this->assigned();

        $page = $this->api($this->phone, 'GET', 'deliveries?scope=history')->assertOk();
        CourierContract::assertMatches('courier.deliveries.history', $page->json());
        $this->assertSame([$canceled->uuid, $delivered->uuid], array_column($page->json('data.deliveries'), 'uuid'));
        $this->assertSame([null, null], array_column($page->json('data.deliveries'), 'customer'));
        $this->assertSame([null, null], array_column($page->json('data.deliveries'), 'dropoff'));
        $this->assertSame([null, null], [$page->json('data.rev'), $page->json('data.next_cursor')]);

        $of = fn (string $from, string $to) => array_column($this->api($this->phone, 'GET', "deliveries?scope=history&from={$from}&to={$to}")->assertOk()->json('data.deliveries'), 'uuid');
        $this->assertSame([$canceled->uuid], $of('2027-01-11', '2027-01-11'));
        $this->assertSame([], $of('2027-01-12', '2027-01-12'));
        $this->assertSame([$delivered->uuid], $of('2027-01-10', '2027-01-10'));
    }

    /** Paid in cash at the store before the courier left: nothing to collect, and nothing to confirm about the cash. */
    public function test_a_cash_order_paid_already_is_not_collected_again(): void
    {
        $this->startShift($this->phone)->assertOk();
        $payment = fn (Delivery $delivery) => array_intersect_key($this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.payment'), array_flip(['method', 'paid', 'cash_to_collect', 'total']));
        $paid = $this->bring($this->phone, $this->assigned(), 'accepted');
        $unpaid = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->assertEquals(['method' => 'cash', 'paid' => false, 'cash_to_collect' => '50000.00', 'total' => '50000.00'], $payment($paid));

        $paid->order->refresh()->update(['payment_status' => 'paid']);
        $this->assertEquals(['method' => 'cash', 'paid' => true, 'cash_to_collect' => '0.00', 'total' => '50000.00'], $payment($paid));
        foreach ([$paid, $unpaid] as $delivery) {
            $this->assertSame('applied', $this->act($this->phone, 'picked_up', $delivery)['status']);
        }
        $this->assertSame(['0.00', '50000.00'], [$paid->refresh()->cash_held_amount, $unpaid->refresh()->cash_held_amount]);
        $this->assertSame('cash_required', $this->act($this->phone, 'delivered', $unpaid, ['cash_collected' => false])['reason']);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $paid, ['cash_collected' => false])['status']);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $unpaid, ['cash_collected' => true])['status']);

        // What was collected at the door stays in the history, also once the order is marked paid with that very cash
        $unpaid->order->refresh()->update(['payment_status' => 'paid']);
        $this->assertSame(['0.00', '50000.00'], [$payment($paid)['cash_to_collect'], $payment($unpaid)['cash_to_collect']]);
    }

    public function test_the_history_comes_fifty_a_page(): void
    {
        $uuids = [];
        foreach (range(1, 53) as $i) {
            $order = $this->makeOrder(OrderStatus::DELIVERED, ['courier_id' => $this->courier->id]);
            // Three moments only: the id breaks the tie
            $uuids[] = Delivery::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $order->id, 'courier_id' => $this->courier->id,
                'state' => 'delivered', 'ended_at' => now()->subHours(intdiv($i, 20)), 'completed_at' => now(), 'cash_to_collect' => 0])->uuid;
        }
        $first = $this->api($this->phone, 'GET', 'deliveries?scope=history')->assertOk();
        $this->assertCount(50, $first->json('data.deliveries'));
        $second = $this->api($this->phone, 'GET', 'deliveries?scope=history&cursor=' . $first->json('data.next_cursor'))->assertOk();
        $this->assertCount(3, $second->json('data.deliveries'));
        $this->assertNull($second->json('data.next_cursor'));
        $this->assertEqualsCanonicalizing($uuids, array_merge(array_column($first->json('data.deliveries'), 'uuid'), array_column($second->json('data.deliveries'), 'uuid')));
        $this->assertSame('validation', $this->api($this->phone, 'GET', 'deliveries?scope=history&cursor=abc')->assertStatus(422)->json('data.reason'));
    }

    public function test_accepting_twice_is_one_event(): void
    {
        $delivery = $this->assigned();
        $first = $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        CourierContract::assertMatches('courier.accept', $first->json());
        $this->assertSame(['state' => 'accepted', 'version' => 2], $first->json('data'));
        // A new Idempotency-Key: the handler itself is asked again
        $this->assertSame($first->json(), $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk()->json());
        $this->assertSame(['offered', 'accepted'], $this->events($delivery));
        $delivery->refresh();
        $this->assertSame([null, 1], [$delivery->offer_expires_at, $delivery->sequence]);
    }

    public function test_an_offer_that_ran_out_and_an_order_that_went_elsewhere_are_refused(): void
    {
        $expired = $this->assigned();
        $this->travel(181)->seconds();
        $this->assertSame(CourierContract::response('courier.accept.409.offer_expired'), $this->api($this->phone, 'POST', "deliveries/{$expired->uuid}/accept")->assertStatus(409)->json());

        $moved = $this->assigned();
        $this->assign($moved->order, $this->colleague);
        $canceled = $this->assigned();
        $this->setStatus($canceled->order, $this->owner, 'canceled')->assertOk();
        foreach ([$moved, $canceled] as $delivery) {
            $this->assertSame(CourierContract::response('courier.accept.409.not_assigned'), $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertStatus(409)->json());
        }
        $refused = $this->api($this->phone, 'POST', "deliveries/{$moved->uuid}/decline", ['reason' => 'too_far'])->assertStatus(409);
        $this->assertSame(CourierContract::response('courier.decline.409.not_assigned'), $refused->json());
        $this->assertSame($this->colleague->id, $moved->refresh()->courier_id);
    }

    public function test_a_declined_order_goes_back_to_the_store_and_is_remembered(): void
    {
        $told = $this->notifier();
        foreach (['offered', 'accepted'] as $i => $state) {
            $delivery = $this->bring($this->phone, $this->assigned(), $state);
            $declined = $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'other', 'note' => 'Bolam kasal'])->assertOk();
            CourierContract::assertMatches('courier.decline', $declined->json());
            $this->assertStringContainsString('"data":{}', (string) $declined->getContent());
            $delivery->refresh();
            $this->assertSame(['released', null, 0], [$delivery->state->value, $delivery->courier_id, $delivery->sequence]);
            $this->assertSame([OrderStatus::READY, null], [$delivery->order->status, $delivery->order->courier_id]);
            $events = $this->events($delivery);
            $this->assertSame('declined', end($events));
            $this->assertSame('app', $delivery->events()->reorder('id', 'desc')->firstOrFail()->source->value);
            $this->assertStringNotContainsString('Bolam', (string) $delivery->events()->reorder('id', 'desc')->firstOrFail()->toJson(), 'the reason in words stays out of the journal');
            $this->assertSame(['other', 'Bolam kasal'], [DeliveryDecline::query()->where('delivery_id', $delivery->id)->firstOrFail()->reason->value, DeliveryDecline::query()->where('delivery_id', $delivery->id)->firstOrFail()->note]);
            $this->assertContains("released:{$delivery->id}:{$this->courier->id}", $told->getArrayCopy());

            // Pressed again: done already
            $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();
            $this->assertSame($i + 1, DeliveryDecline::query()->count());
        }
        // Given again by hand: the staff may
        $again = $this->assign($delivery->order, $this->courier);
        $this->assertSame('offered', $this->deliveryOf($again)?->state->value);
        $this->assertSame($delivery->id, $this->deliveryOf($again)?->id);
    }

    public function test_a_decline_is_refused_after_the_pickup_and_where_the_store_switched_it_off(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->assertSame(CourierContract::response('courier.decline.409.already_picked_up'), $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertStatus(409)->json());
        $offer = $this->assigned();
        $this->settings(['decline_enabled' => false]);
        $this->assertSame(CourierContract::response('courier.decline.403.decline_disabled'), $this->api($this->phone, 'POST', "deliveries/{$offer->uuid}/decline", ['reason' => 'too_far'])->assertStatus(403)->json());
        $this->assertSame(0, DeliveryDecline::query()->count());
        $this->assertSame('offered', $offer->refresh()->state->value);
    }

    /**
     * K1-S2's dispatcher decides where a declined order goes: the decline hands it over inside the order's lock, with the
     * decline already written (so that nobody offers it to the same courier).
     */
    public function test_a_bound_dispatcher_is_asked_where_the_order_goes(): void
    {
        $calls = new \ArrayObject();
        $this->app->instance(DeliveryDispatcher::class, new class($calls, $this->colleague) implements DeliveryDispatcher
        {
            public function __construct(private \ArrayObject $calls, private User $next) {}

            public function candidates(\App\Models\Order $order, ?User $assigner = null, array $except = []): Collection { return collect([$this->next]); }

            public function next(Delivery $delivery): ?User { return $this->next; }

            public function passOn(Delivery $delivery, DeliveryEventType $cause, ?User $actor = null): Delivery
            {
                $this->calls[] = [$cause->value, $actor?->id, DeliveryDecline::query()->where('delivery_id', $delivery->id)->count(), \Illuminate\Support\Facades\DB::transactionLevel() > 1];
                app(\App\Services\Order\OrderStatusService::class)->transition($delivery->order, OrderStatus::COURIER_ASSIGNED, null, ['courier_id' => $this->next->id, 'delivery_cause' => $cause]);

                return $delivery->refresh();
            }
        });
        $this->startShift($this->phone($this->colleague))->assertOk();
        $delivery = $this->assigned();

        $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();

        $this->assertSame([['declined', $this->courier->id, 1, true]], $calls->getArrayCopy());
        $delivery->refresh();
        $this->assertSame(['offered', $this->colleague->id, 2, null], [$delivery->state->value, $delivery->courier_id, $delivery->offers_count, $delivery->assigned_by]);
        $this->assertSame(['offered', 'declined', 'offered'], $this->events($delivery));
    }

    /**
     * Given to a colleague on the way: both read it until the colleague confirms, each with the other's name; the former
     * one no longer reads the customer.
     */
    public function test_a_hand_over_on_the_way_is_in_both_lists_until_it_is_confirmed(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $new = $this->phone($this->colleague);
        $this->startShift($new)->assertOk();
        $told = $this->notifier();
        $this->statuses()->transition($delivery->order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->colleague->id, 'reassign_on_the_way' => true]);

        $this->assertSame(["reassigned:{$delivery->id}:{$this->courier->id}", "assigned:{$delivery->id}:{$this->colleague->id}"], $told->getArrayCopy());
        $to = $this->show($delivery);
        CourierContract::assertMatches('courier.delivery.handover_pending', $to);
        $this->assertSame(['role' => 'to', 'name' => $this->colleague->name, 'phone' => $this->colleague->phone], $to['data']['handover']);
        $this->assertSame([null, null], [$to['data']['customer'], $to['data']['dropoff']]);
        $from = $this->show($delivery, $new);
        CourierContract::assertMatches('courier.delivery.handover_from', $from);
        $this->assertSame(['role' => 'from', 'name' => $this->courier->name, 'phone' => $this->courier->phone], $from['data']['handover']);
        $this->assertNotNull($from['data']['customer']);
        $this->assertSame(['picked_up', null], [$from['data']['state'], $from['data']['times']['arrived_at']]);
        foreach ([$this->phone, $new] as $phone) {
            $this->assertSame([$delivery->uuid], array_column($this->api($phone, 'GET', 'deliveries')->json('data.deliveries'), 'uuid'));
        }
        // The former courier has nothing of their own on the way: their shift may end
        $this->assertSame('applied', $this->act($new, 'picked_up', $delivery)['status']);
        $this->assertSame($this->colleague->id, $delivery->refresh()->cash_held_by);
        $this->assertSame([], $this->api($this->phone, 'GET', 'deliveries')->json('data.deliveries'));
        $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertStatus(404);
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
    }

    /**
     * The closed list of what a courier's answers may hold: a new key is a decision (and never the code, 7.1).
     */
    public function test_the_keys_of_the_answers_are_these_and_the_code_is_nowhere(): void
    {
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->settings(['confirmation' => 'code']);
        $delivery = $this->bring($this->phone, $this->assigned(), 'failed');
        $code = app(\App\Domain\Courier\Contracts\DeliveryConfirmation::class)->codeFor($delivery->order);
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $code);

        $answers = [
            $this->show($delivery),
            $this->api($this->phone, 'GET', 'deliveries')->json(),
            $this->api($this->phone, 'GET', 'me')->json(),
            $this->sync($this->phone, [$this->op('delivered', $delivery, ['code' => null])])->json(),
        ];
        $keys = [];
        $walk = function (mixed $value) use (&$walk, &$keys, $code) {
            if (is_array($value)) {
                foreach ($value as $key => $inner) {
                    is_string($key) && $keys[$key] = true;
                    $walk($inner);
                }
            } else {
                $this->assertNotSame($code, is_scalar($value) ? (string) $value : null);
            }
        };
        $walk($answers);
        ksort($keys);
        $this->assertSame([
            'accepted_at', 'address', 'apartment', 'arrival_radius_m', 'arrived_at', 'assigned_at', 'balance', 'branch', 'branch_name', 'can_return_at', 'cash', 'cash_to_collect',
            'code_attempts_left', 'completed_at', 'confirmation', 'courier', 'customer', 'data', 'decline_enabled', 'decline_reasons', 'deliveries', 'delivery',
            'delivery_fee', 'disputed', 'dropoff', 'due_at_pickup', 'earning', 'end_reason', 'end_shift_with_cash', 'ended_at', 'entrance', 'fail', 'fail_reasons',
            'fail_return_after_s', 'fail_wait_s', 'failed_at', 'far_from_dropoff', 'first_name', 'flags', 'floor', 'food_lost_at', 'food_lost_charged', 'gps', 'handover', 'handover_pending', 'held', 'id', 'ingest',
            'items', 'lat', 'latest', 'limit', 'lng', 'max_active', 'message', 'method', 'name', 'needs_reassign', 'next_cursor', 'note', 'offer_expires_at', 'offer_mode',
            'offer_timeout_s', 'op_id', 'order_code', 'order_uuid', 'paid', 'pay_mode', 'payment', 'permissions', 'phone', 'picked_up_at', 'pickup', 'quantity', 'reason',
            'release', 'results', 'return_pending', 'returned_at', 'rev', 'sequence', 'server_time', 'settings', 'shift', 'started_at', 'state', 'status', 'store',
            'success', 'this_device', 'times', 'total', 'tracking_required', 'unpaid_online', 'url', 'uuid', 'version',
        ], array_keys($keys));
    }
}
