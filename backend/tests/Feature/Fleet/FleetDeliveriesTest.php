<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Domain\Fleet\Models\FleetOp;
use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Stage 2 of docs/PHASE8_COURIERS_PLAN.md: a RIZQIM courier carries the orders of two stores through /fleet/courier/*, and sees
 * nothing that is not theirs.
 */
class FleetDeliveriesTest extends TestCase
{
    use FleetFixtures;
    use RefreshDatabase;

    /** CourierShapes::DELIVERY_FIELDS and the store's name */
    private const KEYS = ['uuid', 'order_uuid', 'order_code', 'state', 'version', 'sequence', 'offer_expires_at', 'pickup', 'dropoff', 'customer', 'items', 'payment', 'confirmation',
        'code_attempts_left', 'earning', 'flags', 'fail', 'handover', 'times', 'food_lost_at', 'food_lost_charged', 'store'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleet();
    }

    /** @return array<string, array{bool}> */
    public static function stores(): array
    {
        return ['a store with the courier app' => [false], 'a store without it' => [true]];
    }

    #[DataProvider('stores')]
    public function test_from_the_offer_to_the_door(bool $elsewhere): void
    {
        $this->work()->assertOk()->assertJsonPath('data.shift.state', 'open')->assertJsonPath('data.shift.this_device', true)->assertJsonPath('data.ingest', null);
        $order = $this->rizqimOrder(OrderStatus::READY, $elsewhere);
        $store = $elsewhere ? $this->other : $this->store;
        $this->offer($order);
        $delivery = $this->deliveryOf($order);
        $this->assertNull($order->refresh()->courier_id);

        // The offer: whose food, from where to where, and nothing of the customer
        $offer = $this->fleet($this->rizqimPhone, 'GET', 'deliveries')->assertOk()->json('data.deliveries.0');
        $this->assertSame(self::KEYS, array_keys($offer));
        $this->assertSame(['offered', ['name' => $store->name], null, 'Amir Temur 1'], [$offer['state'], $offer['store'], $offer['customer'], $offer['dropoff']['address']]);
        $this->assertSame(['method' => 'click', 'paid' => true, 'cash_to_collect' => '0.00'], array_intersect_key($offer['payment'], ['method' => 1, 'paid' => 1, 'cash_to_collect' => 1]));

        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk()->assertExactJson(['success' => true, 'message' => 'OK', 'data' => ['state' => 'accepted', 'version' => $delivery->refresh()->version]]);
        $this->assertSame([(int) $this->rizqim->id, 'courier_assigned'], [(int) $order->refresh()->courier_id, $order->status->value]);
        $this->assertSame($this->customer->phone, $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.customer.phone'));

        $this->assertSame('applied', $this->did($this->rizqimPhone, 'picked_up', $delivery)['status']);
        $this->assertSame('on_the_way', $order->refresh()->status->value);
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'arrived', $delivery)['status']);
        $last = $this->did($this->rizqimPhone, 'delivered', $delivery);
        $this->assertSame(['applied', 'delivered', ['name' => $store->name]], [$last['status'], $last['delivery']['state'], $last['delivery']['store']]);
        $this->assertSame(self::KEYS, array_keys($last['delivery']));
        $this->assertSame('delivered', $order->refresh()->status->value);
        $this->assertSame(['delivered'], $this->mirrored($delivery));
        $this->assertSame(3, FleetOp::query()->where('store_id', $store->id)->count());

        // Over: out of the list, in the history without the customer
        $this->fleet($this->rizqimPhone, 'GET', 'deliveries')->assertOk()->assertJsonPath('data.deliveries', []);
        $past = $this->fleet($this->rizqimPhone, 'GET', 'deliveries?scope=history')->assertOk()->json('data');
        $this->assertSame([1, null, null, null], [count($past['deliveries']), $past['deliveries'][0]['customer'], $past['deliveries'][0]['dropoff'], $past['rev']]);
        $this->assertSame(self::KEYS, array_keys($past['deliveries'][0]));
    }

    public function test_the_history_of_two_stores_in_one_order_page_by_page(): void
    {
        $first = $this->carried($this->taken($this->rizqimOrder()), 'delivered');
        $this->travel(1)->minutes();
        $second = $this->carried($this->taken($this->rizqimOrder(OrderStatus::PREPARING, true)), 'delivered');
        $this->assertSame([$second->uuid, $first->uuid], array_column($this->fleet($this->rizqimPhone, 'GET', 'deliveries?scope=history')->assertOk()->json('data.deliveries'), 'uuid'));
        // The rows between them are copies: 50 a page
        $row = FleetAssignment::query()->where('delivery_uuid', $first->uuid)->firstOrFail();
        foreach (range(1, 49) as $n) {
            FleetAssignment::query()->create(['delivery_uuid' => (string) Str::uuid(), 'courier_id' => $row->courier_id, 'store_id' => $row->store_id, 'state' => 'delivered', 'ended_at' => $row->ended_at->copy()->addSeconds($n)]);
        }
        $page = $this->fleet($this->rizqimPhone, 'GET', 'deliveries?scope=history')->assertOk()->json('data');
        $this->assertSame([$second->uuid], array_column($page['deliveries'], 'uuid'));
        $this->assertSame([$first->uuid], array_column($this->fleet($this->rizqimPhone, 'GET', 'deliveries?scope=history&cursor=' . $page['next_cursor'])->assertOk()->json('data.deliveries'), 'uuid'));
        $this->fleet($this->rizqimPhone, 'GET', 'deliveries?scope=history&cursor=no')->assertStatus(422);
    }

    /** Another courier's, a store's own and one that is not there: the same 404. */
    public function test_what_is_not_theirs_is_not_there(): void
    {
        $colleague = $this->phone($this->fleetCourier());
        $theirs = $this->taken(null, $colleague);
        $this->startShift($this->phone($this->courier))->assertOk();
        $own = $this->assigned();
        $this->work()->assertOk();

        foreach ([$theirs->uuid, $own->uuid, (string) Str::uuid(), 'not-a-uuid', '99999999999999999999999'] as $uuid) {
            foreach ([['GET', "deliveries/{$uuid}", []], ['POST', "deliveries/{$uuid}/accept", []], ['POST', "deliveries/{$uuid}/decline", ['reason' => 'too_far']]] as [$method, $path, $body]) {
                $this->fleet($this->rizqimPhone, $method, $path, $body)->assertNotFound()->assertJsonPath('data.reason', 'not_found');
            }
        }
        $before = FleetOp::query()->count();
        foreach ([$theirs, $own] as $delivery) {
            $this->assertSame(['rejected', 'not_assigned', null], array_values(array_intersect_key($this->did($this->rizqimPhone, 'picked_up', $delivery), ['status' => 1, 'reason' => 1, 'delivery' => 1])));
        }
        $this->assertSame([$before, 'accepted', 'offered'], [FleetOp::query()->count(), $theirs->refresh()->state->value, $own->refresh()->state->value]);
        $this->fleet($this->rizqimPhone, 'GET', 'deliveries')->assertOk()->assertJsonPath('data.deliveries', []);
    }

    public function test_declined_it_goes_back_to_the_store_and_never_comes_again(): void
    {
        $delivery = $this->taken();
        $order = $delivery->order;
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        $this->assertSame([null, 'preparing', 'released', ['released']], [$order->refresh()->courier_id, $order->status->value, $delivery->refresh()->state->value, $this->mirrored($delivery)]);
        $this->assertSame('own', $delivery->courier_kind->value);
        // Said again: the same; theirs once: 409, not theirs any more: 404
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertStatus(409)->assertJsonPath('data.reason', 'not_assigned');
        $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->assertNotFound();
        $this->assertSame('courier_refused', strtolower($this->offer($order)->name));
        $this->assertSame('offered', strtolower($this->offer($order, $this->onShift())->name));
    }

    public function test_picked_up_it_cannot_be_declined_and_the_shift_does_not_end(): void
    {
        $delivery = $this->carried($this->taken(), 'picked_up');
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertStatus(409)->assertJsonPath('data.reason', 'already_picked_up');
        $this->fleet($this->rizqimPhone, 'POST', 'shift/end')->assertStatus(409)->assertJsonPath('data.reason', 'active_deliveries')
            ->assertJsonPath('data.deliveries', [['uuid' => $delivery->uuid, 'order_code' => $delivery->order->short_code, 'state' => 'picked_up']]);
    }

    public function test_the_end_of_the_shift_gives_an_accepted_order_back(): void
    {
        $delivery = $this->taken();
        $this->fleet($this->rizqimPhone, 'POST', 'shift/end')->assertOk()->assertJsonPath('data.shift.state', 'ended')->assertJsonPath('data.shift.end_reason', 'manual');
        $this->assertSame([null, 'released'], [$delivery->order->refresh()->courier_id, $delivery->refresh()->state->value]);
        $this->fleet($this->rizqimPhone, 'POST', 'shift/end')->assertOk()->assertJsonPath('data.shift.end_reason', 'manual');
        // A pickup said offline, after it went back
        $late = $this->did($this->rizqimPhone, 'picked_up', $delivery, [], true);
        $this->assertSame(['rejected', 'not_assigned', null], [$late['status'], $late['reason'], $late['delivery']]);
        // Nor with another courier's name on it by now
        $colleague = $this->taken($delivery->order->refresh(), $this->phone($this->fleetCourier()));
        $this->assertSame($delivery->uuid, $colleague->uuid);
        foreach (['picked_up', 'delivered'] as $type) {
            $this->assertNull($this->did($this->rizqimPhone, $type, $delivery)['delivery']);
        }
        $this->assertSame('accepted', $colleague->refresh()->state->value);
        $this->assertSame(0, CourierSyncIssue::query()->count());
    }

    /** The code is the store's to ask, whoever brings the food. */
    public function test_the_customers_code_where_the_store_asks_for_it(): void
    {
        config(['courier.confirmation.code_key' => str_repeat('k', 32)]);
        $this->settings(['confirmation' => ConfirmationMode::CODE->value]);
        $delivery = $this->carried($this->taken(), 'at_customer');
        $this->assertSame('code', $delivery->confirm_mode->value);
        $this->assertSame('confirmation_required', $this->did($this->rizqimPhone, 'delivered', $delivery)['reason']);
        $code = app(DeliveryConfirmation::class)->codeFor($delivery->order);
        $wrong = $this->did($this->rizqimPhone, 'delivered', $delivery, ['code' => $code === '1111' ? '2222' : '1111']);
        $this->assertSame(['code_invalid', 4], [$wrong['reason'], $wrong['data']['attempts_left']]);
        $this->assertStringNotContainsString((string) $code, (string) json_encode($wrong));
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'delivered', $delivery, ['code' => $code])['status']);
    }

    /** RIZQIM's own times, not the store's: the customer is waited for ten minutes, the food comes back after twenty. */
    public function test_failed_and_brought_back_by_rizqims_rules(): void
    {
        $this->settings(['fail_wait_s' => 300, 'fail_return_after_s' => 300]);
        $delivery = $this->carried($this->taken(), 'at_customer');
        $this->travel(400)->seconds();
        $this->assertSame('wait_required', $this->did($this->rizqimPhone, 'failed', $delivery, ['reason' => 'absent'])['reason']);
        $this->travel(201)->seconds();
        $failed = $this->did($this->rizqimPhone, 'failed', $delivery, ['reason' => 'absent']);
        $this->assertSame(['applied', 'failed'], [$failed['status'], $failed['delivery']['state']]);
        $this->assertSame('wait_required', $this->did($this->rizqimPhone, 'returned', $delivery)['reason']);
        $this->travel(1201)->seconds();
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'returned', $delivery)['status']);
        $this->assertSame(['returned'], $this->mirrored($delivery));
        $this->fleet($this->rizqimPhone, 'POST', 'shift/end')->assertOk();
    }

    /** Cancelled with the food out: it is brought back. */
    public function test_cancelled_on_the_way_the_food_comes_back(): void
    {
        $delivery = $this->carried($this->taken(), 'picked_up');
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame(['returning'], $this->mirrored($delivery));
        $listed = $this->fleet($this->rizqimPhone, 'GET', 'deliveries')->assertOk()->json('data.deliveries.0');
        $this->assertSame(['canceled', true, null, null], [$listed['state'], $listed['flags']['return_pending'], $listed['customer'], $listed['dropoff']]);
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'returned', $delivery)['status']);
        $this->assertSame(['canceled'], $this->mirrored($delivery));
        $this->assertSame(0, CourierSyncIssue::query()->count());
    }

    /** One batch, two stores, sent twice: each op in its own store, once. */
    public function test_a_batch_of_two_stores_is_answered_in_the_order_sent_and_once(): void
    {
        $first = $this->carried($this->taken(), 'at_customer');
        $ops = [$this->op('delivered', $first)];
        $this->assertSame('applied', $this->fleetSync($this->rizqimPhone, $ops)->json('data.results.0.status'));
        $second = $this->taken($this->rizqimOrder(OrderStatus::PREPARING, true));
        $ops = [$this->op('picked_up', $second), $ops[0], $this->op('arrived', (string) Str::uuid())];
        $results = $this->fleetSync($this->rizqimPhone, $ops)->assertOk()->json('data.results');
        $this->assertSame(array_column($ops, 'op_id'), array_column($results, 'op_id'));
        $this->assertSame(['applied', 'duplicate', 'rejected'], array_column($results, 'status'));
        $this->assertSame([$this->other->name, $this->store->name], [$results[0]['delivery']['store']['name'], $results[1]['delivery']['store']['name']]);
        // The same op_id for a delivery of the other store is neither its answer nor a new action
        $stolen = ['op_id' => $ops[1]['op_id']] + $this->op('arrived', $second);
        $this->assertSame(['rejected', 'invalid_state'], array_values(array_intersect_key($this->fleetSync($this->rizqimPhone, [$stolen])->json('data.results.0'), ['status' => 1, 'reason' => 1])));
        $this->assertSame('picked_up', $second->refresh()->state->value);
    }

    /** Another phone of theirs: nothing is applied until the shift moves there. */
    public function test_the_ops_come_from_the_phone_of_the_shift(): void
    {
        $delivery = $this->taken();
        $spare = $this->phone($this->rizqim);
        $this->fleetSync($spare, [$this->op('picked_up', $delivery)])->assertStatus(403)->assertJsonPath('data.reason', 'device_mismatch');
        $this->work($spare)->assertStatus(409)->assertJsonPath('data.reason', 'shift_on_other_device')->assertJsonPath('data.takeover', true);
        $this->work($spare, ['takeover' => true])->assertOk()->assertJsonPath('data.shift.this_device', true);
        $this->fleetSync($this->rizqimPhone, [$this->op('picked_up', $delivery)])->assertStatus(403);
        $this->assertSame('applied', $this->did($spare, 'picked_up', $delivery)['status']);
    }

    public function test_me_has_the_shape_of_a_courier_of_a_store(): void
    {
        $this->startShift($this->phone($this->courier))->assertOk();
        $store = $this->api($this->phone($this->courier), 'GET', 'me')->assertOk()->json('data');
        $this->work()->assertOk();
        $answer = $this->fleet($this->rizqimPhone, 'GET', 'me')->assertOk();
        $me = $answer->json('data');
        $this->assertSame(array_keys($store), array_keys($me));
        $this->assertSame(array_keys($store['settings']), array_keys($me['settings']));
        $this->assertSame(array_keys($store['shift']), array_keys($me['shift']));
        $this->assertSame([...array_keys($store['courier']), 'kind', 'state'], array_keys($me['courier']));
        $this->assertSame([null, null, ['deliveries.manage'], 'fleet', 'approved'], [$me['courier']['store'], $me['courier']['branch'], $me['courier']['permissions'], $me['courier']['kind'], $me['courier']['state']]);
        $this->assertSame([null, null, null, 1, 40], [$me['ingest'], $me['gps'], $me['cash'], $me['settings']['max_active'], $me['settings']['offer_timeout_s']]);

        // Nothing changed: 304; an offer changes it
        $etag = (string) $answer->headers->get('ETag');
        $this->assertNotSame('', $etag);
        $this->fleet($this->rizqimPhone, 'GET', 'me', [], ['If-None-Match' => $etag])->assertStatus(304);
        $this->offer($this->rizqimOrder());
        $this->fleet($this->rizqimPhone, 'GET', 'me', [], ['If-None-Match' => $etag])->assertOk();
    }

    /** No answer carries a row of ours: the keys of a delivery are these and the handlers never touch an order. */
    public function test_no_answer_is_a_raw_order(): void
    {
        foreach (glob(app_path('Domain/Fleet/Http/Controllers/*.php')) ?: [] as $file) {
            $this->assertDoesNotMatchRegularExpression('/\b(Order|Delivery)::|->order\b|App\\\\Models\\\\Order;/', (string) file_get_contents($file), basename($file));
        }
        $delivery = $this->taken();
        $answers = [$this->fleet($this->rizqimPhone, 'GET', 'deliveries')->json(), $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->json(), $this->fleetSync($this->rizqimPhone, [$this->op('picked_up', $delivery)])->json()];
        foreach ($answers as $answer) {
            $keys = [];
            array_walk_recursive($answer, function ($value, $key) use (&$keys) { $keys[$key] = true; });
            $this->assertSame([], array_values(array_intersect(['id', 'store_id', 'branch_id', 'user_id', 'commission_amount', 'courier_id', 'delivery_by', 'shipping_address', 'telegram_id'], array_map('strval', array_keys($keys)))));
        }
    }

    /** Beyond the money: two hours after the door the customer is gone from the answers. */
    public function test_the_customer_is_hidden_two_hours_after(): void
    {
        $delivery = $this->carried($this->taken(), 'delivered');
        $this->assertNotNull($this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->json('data.customer'));
        $this->travel(121)->minutes();
        $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->assertJsonPath('data.customer', null)->assertJsonPath('data.dropoff', null);
    }

    /** Accepted before the food is ready: the order gets its courier when it is, with the app of the store or without. */
    #[DataProvider('stores')]
    public function test_accepted_before_the_food_is_ready_the_courier_comes_with_it(bool $elsewhere): void
    {
        $delivery = $this->taken($this->rizqimOrder(OrderStatus::ACCEPTED, $elsewhere));
        $order = $delivery->order->refresh();
        $this->assertSame([null, 'accepted', 'accepted'], [$order->courier_id, $order->status->value, $delivery->state->value]);
        $this->assertSame($this->customer->phone, $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->json('data.customer.phone'));
        $this->setStatus($order, $elsewhere ? $this->otherOwner : $this->owner, 'preparing')->assertOk();
        $this->assertSame([null, 'preparing'], [$order->refresh()->courier_id, $order->status->value], 'the kitchen still has to say that it is ready');
        $this->setStatus($order, $elsewhere ? $this->otherOwner : $this->owner, 'ready')->assertOk();
        if ($order->refresh()->courier_id === null) {
            app(FleetAssignments::class)->tick();
        }
        $this->assertSame([(int) $this->rizqim->id, 'courier_assigned'], [(int) $order->refresh()->courier_id, $order->status->value]);
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'picked_up', $delivery)['status']);
    }

    /** Another courier, on shift. */
    private function onShift(): User
    {
        $phone = $this->phone($this->fleetCourier());
        $this->work($phone)->assertOk();

        return $phone['user'];
    }
}
