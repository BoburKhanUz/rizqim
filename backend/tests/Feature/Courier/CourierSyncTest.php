<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Deliveries\DeliveryMoves;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 7.2, Z5, Z7, Z8): POST /courier/sync: the queue of a courier's phone.
 */
class CourierSyncTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    /** What the phone would send for a whole delivery that ended $minutesAgo minutes ago. */
    private function trip(Delivery $delivery, int $minutesAgo = 0): array
    {
        $at = fn (int $before) => now()->subMinutes($minutesAgo + $before);

        return [
            $this->op('picked_up', $delivery, [], $at(20), true),
            $this->op('arrived', $delivery, ['lat' => 41.3, 'lng' => 69.2, 'far' => true], $at(5), true),
            $this->op('delivered', $delivery, ['lat' => 41.3, 'lng' => 69.2, 'acc' => 15], $at(1), true),
        ];
    }

    private function statusesOf(array $results): array
    {
        return array_map(fn (array $result) => $result['status'] . ($result['reason'] !== null ? ':' . $result['reason'] : ''), $results);
    }

    private function assertRejected(string $reason, array $result): void
    {
        CourierContract::assertMatches("courier.sync.result.rejected.{$reason}", ['success' => true, 'message' => 'OK', 'data' => ['results' => [$result], 'rev' => '1', 'server_time' => '']]);
        $this->assertSame(['rejected', $reason], [$result['status'], $result['reason']], json_encode($result) ?: '');
        $expected = CourierContract::response("courier.sync.result.rejected.{$reason}")['data']['results'][0];
        $this->assertSame($expected['data'] === null, $result['data'] === null, 'data');
        $this->assertSame($expected['delivery'] === null, $result['delivery'] === null, 'delivery');
    }

    public function test_a_whole_delivery_in_one_batch_and_the_same_batch_again(): void
    {
        $this->travel(1)->hours();
        $this->startShift($this->phone);
        $delivery = $this->assigned();
        $this->travel(30)->minutes();
        $ops = $this->trip($delivery);

        $answer = $this->sync($this->phone, $ops)->assertOk();
        CourierContract::assertMatches('courier.sync', $answer->json());
        $this->assertSame(['applied', 'applied', 'applied'], $this->statusesOf($answer->json('data.results')));
        $this->assertSame(array_column($ops, 'op_id'), array_column($answer->json('data.results'), 'op_id'));
        $this->assertSame(['picked_up', 'at_customer', 'delivered'], array_map(fn (array $r) => $r['delivery']['state'], $answer->json('data.results')));
        $this->assertSame(OrderStatus::DELIVERED, $delivery->order->refresh()->status);
        $delivery->refresh();
        // The times are the phone's, not the moment the queue arrived
        $this->assertEqualsWithDelta(20 * 60, $delivery->picked_up_at->diffInSeconds(now()), 2);
        $this->assertEqualsWithDelta(60, $delivery->ended_at->diffInSeconds(now()), 2);
        $this->assertTrue($delivery->arrived_far);
        $this->assertGreaterThan(1000, $delivery->dropoff_distance_m);
        $this->assertTrue($answer->json('data.results.2.delivery.flags.far_from_dropoff'));
        $events = $this->events($delivery);
        $history = DB::table('order_status_histories')->where('order_id', $delivery->order_id)->count();
        $this->assertSame($this->api($this->phone, 'GET', 'me')->json('data.rev'), $answer->json('data.rev'), 'the rev is read after the ops');

        $again = $this->sync($this->phone, $ops)->assertOk();
        CourierContract::assertMatches('courier.sync.result.repeated', $again->json());
        $this->assertSame(['duplicate', 'duplicate', 'duplicate'], $this->statusesOf($again->json('data.results')));
        $this->assertSame($events, $this->events($delivery));
        $this->assertSame($history, DB::table('order_status_histories')->where('order_id', $delivery->order_id)->count());
        $this->assertSame($delivery->version, $delivery->refresh()->version);
        $this->assertSame(3, CourierOp::query()->count());
        $this->assertSame(1, $this->shiftOf($this->courier)->deliveries_count);
    }

    public function test_a_rejected_op_answers_its_stored_reason_and_data_again(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $op = $this->op('failed', $delivery, ['reason' => 'absent']);
        $first = $this->sync($this->phone, [$op])->json('data.results.0');
        $this->assertRejected('wait_required', $first);
        $this->assertSame(['wait_s' => 600], $first['data']);
        // Later the wait is over: the stored answer stays, a new op_id asks again
        $this->travel(601)->seconds();
        $this->assertSame([$first['status'], $first['reason'], $first['data']], array_values(array_intersect_key($this->sync($this->phone, [$op])->json('data.results.0'), array_flip(['status', 'reason', 'data']))));
        $this->assertSame('applied', $this->act($this->phone, 'failed', $delivery, ['reason' => 'absent'])['status']);
    }

    public function test_the_ops_run_in_the_order_they_happened_whatever_order_they_come_in(): void
    {
        $this->travel(1)->hours();
        $delivery = $this->assigned();
        $this->travel(30)->minutes();
        $ops = array_reverse($this->trip($delivery));
        $results = $this->sync($this->phone, $ops)->json('data.results');
        $this->assertSame(['applied', 'applied', 'applied'], $this->statusesOf($results));
        $this->assertSame(array_column($ops, 'op_id'), array_column($results, 'op_id'));
        $this->assertSame(['delivered', 'at_customer', 'picked_up'], array_map(fn (array $r) => $r['delivery']['state'], $results));
    }

    public function test_delivered_from_accepted_fills_the_step_it_skipped(): void
    {
        foreach (['offered', 'accepted'] as $state) {
            $delivery = $this->bring($this->phone, $this->assigned(), $state);
            $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);
            $delivery->refresh();
            $this->assertSame('delivered', $delivery->state->value);
            $this->assertNotNull($delivery->picked_up_at);
            $this->assertNotNull($delivery->accepted_at);
            $events = $delivery->events()->get();
            $this->assertSame(['picked_up', 'delivered'], $events->slice(-2)->map(fn ($e) => $e->type->value)->values()->all());
            $this->assertTrue($events->slice(-2)->firstOrFail()->payload['filled']);
            $this->assertSame([OrderStatus::ON_THE_WAY->value, OrderStatus::DELIVERED->value], $delivery->order->statusHistories()->orderBy('id')->get()->map(fn ($h) => $h->status instanceof OrderStatus ? $h->status->value : $h->status)->slice(-2)->values()->all());
        }
    }

    public function test_failed_then_delivered(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'failed');
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);
        $this->assertSame([OrderStatus::DELIVERED, 'delivered'], [$delivery->order->refresh()->status, $delivery->refresh()->state->value]);
        // By the staff as well, after the food was back
        $returned = $this->bring($this->phone, $this->assigned(), 'returned');
        $this->setStatus($returned->order, $this->manager, 'delivered')->assertOk();
        $this->assertSame('delivered', $returned->refresh()->state->value);
    }

    /**
     * An op that reads as done: done by the Mini App or the staff meanwhile.
     */
    public function test_what_another_client_did_already_is_a_duplicate(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->setStatus($delivery->order, $this->courier, 'on_the_way')->assertOk();
        $this->assertSame('duplicate', $this->act($this->phone, 'picked_up', $delivery)['status']);
        $this->setStatus($delivery->order, $this->manager, 'delivered')->assertOk();
        $late = $this->sync($this->phone, [$this->op('arrived', $delivery, [], now()->subMinute(), true), $this->op('delivered', $delivery, [], null, true)])->json('data.results');
        $this->assertSame(['duplicate', 'duplicate'], $this->statusesOf($late));
        $event = $delivery->events()->reorder('id', 'desc')->firstOrFail();
        $this->assertSame(['arrived', true], [$event->type->value, $event->payload['late']], 'the journal still learns when they were there');
        $this->assertSame('delivered', $delivery->refresh()->state->value);
        $this->assertNull($delivery->arrived_at);
        $this->assertSame([], $this->issues($delivery));
        $this->assertRejected('invalid_state', ['delivery' => CourierContract::response('courier.sync.result.rejected.invalid_state')['data']['results'][0]['delivery']]
            + $this->act($this->phone, 'failed', $delivery, ['reason' => 'refused']));
    }

    public function test_steps_out_of_place_are_invalid_state(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        foreach ([['arrived', []], ['failed', ['reason' => 'refused']], ['returned', []]] as [$type, $payload]) {
            $this->assertRejected('invalid_state', $this->act($this->phone, $type, $delivery, $payload));
        }
        $this->bring($this->phone, $second = $this->assigned(), 'picked_up');
        // Known only at the door; an address that is wrong also on the way, and with no wait
        foreach (['absent', 'refused'] as $reason) {
            $this->assertRejected('invalid_state', $this->act($this->phone, 'failed', $second, ['reason' => $reason]));
        }
        $this->assertSame('applied', $this->act($this->phone, 'failed', $second, ['reason' => 'wrong_address'])['status']);
        $this->assertSame('accepted', $delivery->refresh()->state->value);
    }

    public function test_a_cash_order_is_not_delivered_without_the_cash(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->assertRejected('cash_required', $this->act($this->phone, 'delivered', $delivery, ['cash_collected' => false]));
        $this->assertRejected('cash_required', $this->act($this->phone, 'delivered', $delivery, ['cash_collected' => false], null, true));
        $paid = $this->bring($this->phone, $this->assigned(null, ['payment_method' => 'payme', 'payment_status' => 'paid']), 'at_customer');
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $paid, ['cash_collected' => false])['status']);
        $this->assertFalse($paid->refresh()->unpaid_online);
    }

    /**
     * Hard rule: a hand-over that arrives after the cancellation moves neither the money nor the status, however often
     * it is sent. The staff decide (an issue).
     */
    public function test_an_offline_hand_over_of_a_cancelled_prepaid_order_moves_nothing(): void
    {
        $told = $this->notifier();
        $delivery = $this->bring($this->phone, $this->assigned(null, ['payment_method' => 'payme', 'payment_status' => 'paid']), 'at_customer');
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $snapshot = fn () => [$delivery->order->refresh()->only(['status', 'payment_status', 'total_price', 'commission_amount', 'updated_at']), DB::table('store_wallet_transactions')->count(), DB::table('store_transactions')->count(), DB::table('stock_movements')->count(), DB::table('users')->sum('balance'), $this->variant->refresh()->stock, DB::table('order_status_histories')->count()];
        $before = $snapshot();

        $this->travel(5)->minutes();
        $this->assertRejected('order_canceled', $this->act($this->phone, 'delivered', $delivery, [], now()->subMinutes(6), true));
        $this->act($this->phone, 'delivered', $delivery, [], now()->subMinutes(6), true);

        $this->assertEquals($before, $snapshot());
        $delivery->refresh();
        $this->assertSame(['canceled', true, null], [$delivery->state->value, $delivery->return_pending, $delivery->completed_at]);
        $this->assertSame(['order_canceled:delivered'], $this->issues($delivery), 'one open issue, not one per try');
        $this->assertSame(1, count(array_filter($told->getArrayCopy(), fn (string $line) => str_starts_with($line, 'syncIssue'))));
    }

    public function test_a_hand_over_that_was_refunded_meanwhile_stays_refunded(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->setStatus($delivery->order, $this->manager, 'delivered')->assertOk();
        $this->statuses()->refund($delivery->order->refresh(), null, 'Sinov');
        $history = DB::table('order_status_histories')->count();
        $this->assertSame('duplicate', $this->act($this->phone, 'delivered', $delivery, [], null, true)['status']);
        $this->assertSame([OrderStatus::REFUNDED, $history], [$delivery->order->refresh()->status, DB::table('order_status_histories')->count()]);
        $this->assertSame(['order_canceled:delivered'], $this->issues($delivery));
    }

    /**
     * The food left the store before the courier's phone heard of the cancellation: they have it, and bring it back.
     */
    public function test_a_pickup_after_the_cancellation_leaves_the_food_with_the_courier(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertRejected('order_canceled', $this->act($this->phone, 'picked_up', $delivery, [], null, true));
        $delivery->refresh();
        $this->assertSame([true, $this->courier->id, OrderStatus::CANCELED], [$delivery->return_pending, $delivery->cash_held_by, $delivery->order->refresh()->status]);
        $this->assertSame([$delivery->uuid], array_column($this->api($this->phone, 'GET', 'deliveries')->json('data.deliveries'), 'uuid'));
        // Cancelled food waits for no minutes
        $back = $this->act($this->phone, 'returned', $delivery);
        $this->assertSame(['applied', 'canceled', false], [$back['status'], $back['delivery']['state'], $back['delivery']['flags']['return_pending']]);
        $this->assertSame('duplicate', $this->act($this->phone, 'returned', $delivery)['status']);
    }

    public function test_an_op_of_a_courier_the_order_was_taken_from_is_an_issue_and_of_a_stranger_nothing(): void
    {
        $colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->assign($delivery->order, $colleague);
        $this->assertRejected('not_assigned', $this->act($this->phone, 'delivered', $delivery, [], null, true));
        $this->assertSame(['not_assigned:delivered'], $this->issues($delivery));
        $this->assertSame([$colleague->id, OrderStatus::COURIER_ASSIGNED], [$delivery->refresh()->courier_id, $delivery->order->refresh()->status]);

        $stranger = $this->assigned($colleague);
        foreach ([$stranger, (string) Str::uuid7()] as $target) {
            $this->assertRejected('not_assigned', $this->act($this->phone, 'delivered', $target));
        }
        $this->assertSame([], $this->issues($stranger));
    }

    public function test_an_op_id_another_courier_used_never_shows_their_answer(): void
    {
        $colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        $theirs = $this->phone($colleague);
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $op = $this->op('picked_up', $delivery);
        $this->sync($this->phone, [$op])->assertOk();
        $this->assertRejected('not_assigned', $this->sync($theirs, [$op])->json('data.results.0'));
        $this->assertSame([], $this->issues($delivery));
    }

    public function test_an_op_older_than_three_days_is_for_the_staff_unless_it_is_done(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $this->assertRejected('too_old', $this->act($this->phone, 'delivered', $delivery, [], now()->subHours(73), true));
        $this->assertSame(['too_old:delivered'], $this->issues($delivery));
        $this->assertSame('at_customer', $delivery->refresh()->state->value);
        $this->assertSame('duplicate', $this->act($this->phone, 'picked_up', $delivery, [], now()->subHours(73), true)['status']);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery, [], now()->subHours(71), true)['status']);
    }

    /**
     * A phone whose clock is years off: every time is shifted by the same amount, and two steps of it keep their distance,
     * also when the first one is older than the assignment as the server knows it.
     */
    public function test_arrived_and_failed_from_a_phone_with_a_wrong_clock_need_no_wait(): void
    {
        foreach ([-3 * 365, 0, 400] as $days) {
            $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
            $this->travel(20)->minutes();
            $phoneNow = now()->addDays($days);
            $results = $this->sync($this->phone, [
                $this->op('arrived', $delivery, [], $phoneNow->copy()->subMinutes(12), true),
                $this->op('failed', $delivery, ['reason' => 'absent'], $phoneNow->copy()->subMinute(), true),
            ], $phoneNow)->json('data.results');
            $this->assertSame(['applied', 'applied'], $this->statusesOf($results), "{$days} days");
            $this->assertEqualsWithDelta(12 * 60, $delivery->refresh()->arrived_at->diffInSeconds(now()), 2, "{$days} days");
        }

        // The clock was set right between the presses and the send: both times land before the assignment and are clamped
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $results = $this->sync($this->phone, [
            $this->op('arrived', $delivery, [], now()->subHours(3), true),
            $this->op('failed', $delivery, ['reason' => 'absent'], now()->subHours(3)->addMinutes(11), true),
        ])->json('data.results');
        $this->assertSame(['applied', 'applied'], $this->statusesOf($results));
        $delivery->refresh();
        $this->assertEquals($delivery->assigned_at, $delivery->arrived_at);

        // And a phone that did not wait is told so, clock or no clock
        $hasty = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $results = $this->sync($this->phone, [
            $this->op('arrived', $hasty, [], $phoneNow->copy()->subMinutes(5), true),
            $this->op('failed', $hasty, ['reason' => 'absent'], $phoneNow->copy()->subMinute(), true),
        ], $phoneNow)->json('data.results');
        $this->assertSame(['applied', 'rejected:wait_required'], $this->statusesOf($results));
        $this->assertSame(['wait_s' => 360], $results[1]['data']);
    }

    public function test_the_food_of_a_failed_delivery_is_brought_back_after_its_wait(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'failed');
        $this->travel(960)->seconds();
        $early = $this->act($this->phone, 'returned', $delivery);
        $this->assertRejected('wait_required', $early);
        $this->assertEqualsWithDelta(240, $early['data']['wait_s'], 2);
        $this->travel(241)->seconds();
        $answer = $this->sync($this->phone, [$this->op('returned', $delivery)]);
        $this->assertSame('applied', $answer->json('data.results.0.status'));
        $this->assertSame('duplicate', $this->act($this->phone, 'returned', $delivery)['status']);
    }

    public function test_the_device_is_the_tokens_and_the_shifts(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $spare = $this->phone($this->courier);
        $op = $this->op('picked_up', $delivery);

        $mismatch = $this->sync($spare, [$op])->assertStatus(403);
        $this->assertSame(CourierContract::response('courier.sync.403.device_mismatch'), $mismatch->json());
        $invalid = $this->sync(['device' => $spare['device']] + $this->phone, [$op])->assertStatus(403);
        $this->assertSame(CourierContract::response('courier.sync.403.device_invalid'), $invalid->json());
        $this->assertSame(0, CourierOp::query()->where('op_id', $op['op_id'])->count());

        // The same batch after the takeover
        $this->startShift($spare, ['takeover' => true])->assertOk();
        $this->assertSame('applied', $this->sync($spare, [$op])->json('data.results.0.status'));
        // The queue of a phone whose shift is over
        $done = $this->op('delivered', $delivery, [], null, true);
        $this->courierShiftClosed();
        $this->assertSame('applied', $this->sync($this->phone, [$done])->json('data.results.0.status'));
    }

    private function courierShiftClosed(): void
    {
        $this->shiftOf($this->courier)->update(['ended_at' => now(), 'end_reason' => 'stale']);
    }

    /**
     * A failure of ours in the middle of a batch: nothing of that op is stored, the later ops of its delivery wait with
     * it, the other deliveries go on; the same batch later finishes the rest.
     */
    public function test_a_passing_failure_stops_only_its_own_delivery(): void
    {
        $broken = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $fine = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->partialMock(DeliveryMoves::class)->shouldReceive('arrive')->once()->andThrow(
            new \Illuminate\Database\QueryException('pgsql', 'update "deliveries" set "arrived_lat" = ?', [41.31], new \PDOException('SQLSTATE[XX000]: 41.31 Dilnoza')));
        Exceptions::fake();
        $ops = [$this->op('arrived', $broken, ['lat' => 41.31, 'lng' => 69.24]), $this->op('delivered', $broken), $this->op('picked_up', $fine)];

        $answer = $this->sync($this->phone, $ops)->assertOk();
        CourierContract::assertMatches('courier.sync.result.retry', $answer->json());
        $this->assertSame(['retry', 'retry', 'applied'], $this->statusesOf($answer->json('data.results')));
        $this->assertSame([null, null], [$answer->json('data.results.0.delivery'), $answer->json('data.results.1.data')]);
        $this->assertSame([$ops[2]['op_id']], CourierOp::query()->whereIn('op_id', array_column($ops, 'op_id'))->pluck('op_id')->all());
        $this->assertSame('picked_up', $broken->refresh()->state->value);
        Exceptions::assertReported(fn (\RuntimeException $e) => !str_contains($e->getMessage(), '41.31') && !str_contains($e->getMessage(), 'Dilnoza'));

        $this->app->forgetInstance(DeliveryMoves::class);
        $this->app->offsetUnset(DeliveryMoves::class);
        $this->assertSame(['applied', 'applied', 'duplicate'], $this->statusesOf($this->sync($this->phone, $ops)->json('data.results')));
    }

    /**
     * Every reason of the table, each really answered by POST /courier/sync in the shape of its fixture. `cash_limit` is
     * decided in K2: here a tracker that refuses as that one will.
     */
    public function test_every_reason_is_produced(): void
    {
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->settings(['confirmation' => 'code', 'pickup_requires_ready' => true]);
        \App\Models\Device::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'type' => \App\Enums\DeviceType::KDS->value, 'name' => 'Kitchen']);
        $colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        $at = fn (string $state, OrderStatus $from = OrderStatus::READY) => $this->bring($this->phone, $this->assigned(null, [], $from), $state);
        $wrong = fn (Delivery $delivery) => app(\App\Domain\Courier\Contracts\DeliveryConfirmation::class)->codeFor($delivery->order) === '0000' ? '1111' : '0000';

        $produce = [
            'not_assigned' => fn () => $this->act($this->phone, 'picked_up', $this->assigned($colleague)),
            'order_canceled' => function () use ($at) {
                $delivery = $at('picked_up');
                $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();

                return $this->act($this->phone, 'delivered', $delivery, [], null, true);
            },
            'not_ready' => fn () => $this->act($this->phone, 'picked_up', $at('accepted', OrderStatus::PREPARING)),
            'invalid_state' => fn () => $this->act($this->phone, 'arrived', $at('accepted')),
            'too_old' => fn () => $this->act($this->phone, 'delivered', $at('at_customer'), [], now()->subHours(73), true),
            'cash_limit' => function () use ($at) {
                $delivery = $at('accepted');
                $this->mock(\App\Domain\Courier\Contracts\DeliveryTracker::class)->shouldReceive('guard')->once()
                    ->andThrow(new \App\Services\Order\OrderTransitionException('Limit', 409, 'cash_limit', ['due' => '120000.00']));
                try {
                    return $this->act($this->phone, 'picked_up', $delivery);
                } finally {
                    $this->app->forgetInstance(\App\Domain\Courier\Contracts\DeliveryTracker::class);
                }
            },
            'confirmation_required' => fn () => $this->act($this->phone, 'delivered', $at('at_customer')),
            'code_invalid' => fn () => $this->act($this->phone, 'delivered', $delivery = $at('at_customer'), ['code' => $wrong($delivery)]),
            'code_locked' => function () use ($at, $wrong) {
                $delivery = $at('at_customer');
                $delivery->update(['code_attempts' => 4]);

                return $this->act($this->phone, 'delivered', $delivery, ['code' => $wrong($delivery)]);
            },
            'cash_required' => fn () => $this->act($this->phone, 'delivered', $at('at_customer'), ['cash_collected' => false]),
            'wait_required' => fn () => $this->act($this->phone, 'failed', $at('at_customer'), ['reason' => 'absent']),
        ];
        $this->assertEqualsCanonicalizing(CourierSyncRejectReason::values(), array_keys($produce));
        foreach ($produce as $reason => $work) {
            $this->assertRejected($reason, $work());
        }
    }
}
