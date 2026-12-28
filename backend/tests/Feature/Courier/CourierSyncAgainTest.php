<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\DeliveryMove;
use App\Domain\Courier\Contracts\DeliveryTracker;
use App\Domain\Courier\Deliveries\CourierDeliveryTracker;
use App\Domain\Courier\Deliveries\DeliveryMoves;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Enums\OrderStatus;
use App\Models\User;
use App\Services\Order\OrderTransitionException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 review (docs/PHASE7_PLAN.md 7.2 "sync qoidalari"): an op of POST /courier/sync that comes again: refused
 * online and sent once more by a phone that heard no answer, reused for something else, failing every time, or left for
 * the next batch.
 */
class CourierSyncAgainTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->setUpCourierApp(['confirmation' => 'code']);
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    private function wrong(Delivery $delivery): string
    {
        return app(\App\Domain\Courier\Contracts\DeliveryConfirmation::class)->codeFor($delivery->order) === '0000' ? '1111' : '0000';
    }

    /** @return array<string, mixed> the result of the one op */
    private function send(array $op): array
    {
        return $this->sync($this->phone, [$op])->assertOk()->json('data.results.0');
    }

    private function row(array $op): CourierOp
    {
        return CourierOp::query()->where('op_id', $op['op_id'])->sole();
    }

    /**
     * The answer of the refusal was lost: the courier went on without it, so the phone marks the op `offline` and sends it
     * with the same op_id. The food is with the customer: it is applied and marked, as any offline op (Z5).
     */
    public function test_an_op_refused_online_for_its_code_is_decided_once_more_as_an_offline_one(): void
    {
        foreach (['confirmation_required', 'code_invalid', 'code_locked'] as $reason) {
            $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
            if ($reason === 'code_locked') {
                $delivery->update(['code_attempts' => 4]);
            }
            $op = $this->op('delivered', $delivery, $reason === 'confirmation_required' ? [] : ['code' => $this->wrong($delivery)]);
            $this->assertSame(['rejected', $reason], [($first = $this->send($op))['status'], $first['reason']]);
            // The same op once more, still online: the stored refusal, nothing counted twice
            $attempts = $delivery->refresh()->code_attempts;
            $this->assertSame($first, $this->send($op), $reason);
            $this->assertSame($attempts, $delivery->refresh()->code_attempts);

            $answer = $this->sync($this->phone, [['offline' => true] + $op])->assertOk();
            CourierContract::assertMatches('courier.sync.offline_no_code', $answer->json());
            $this->assertSame(['applied', null, true], [$answer->json('data.results.0.status'), $answer->json('data.results.0.reason'), $answer->json('data.results.0.delivery.flags.disputed')], $reason);
            $this->assertSame(['delivered', 'code_mismatch', OrderStatus::DELIVERED], [$delivery->refresh()->state->value, $delivery->confirm_result?->value, $delivery->order->refresh()->status], $reason);
            $this->assertSame(['code_mismatch:delivered'], $this->issues($delivery));
            $this->assertSame(['applied', null, null], [$this->row($op)->status->value, $this->row($op)->reason, $this->row($op)->result_data], $reason);
            // One line of the journal carries the op: the one that was applied
            $this->assertSame(['delivered'], DeliveryEvent::query()->where('op_id', $op['op_id'])->get()->map(fn (DeliveryEvent $event) => $event->type->value)->all(), $reason);

            $version = $delivery->version;
            foreach ([true, false] as $offline) {
                $this->assertSame('duplicate', $this->send(['offline' => $offline] + $op)['status'], $reason);
            }
            $this->assertSame($version, $delivery->refresh()->version);
        }
    }

    /** What the second decision says is final, whatever it is; and only the refusals an offline op never gets are decided again. */
    public function test_the_second_decision_is_the_last_and_other_refusals_stay(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $op = $this->op('delivered', $delivery);
        $this->assertSame('confirmation_required', $this->send($op)['reason']);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame('order_canceled', $this->send(['offline' => true] + $op)['reason']);
        $events = $this->events($delivery);
        $this->assertSame('order_canceled', $this->send(['offline' => true] + $op)['reason']);
        $this->assertSame([['order_canceled:delivered'], $events], [$this->issues($delivery), $this->events($delivery)]);

        $unpaid = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $op = $this->op('delivered', $unpaid, ['cash_collected' => false]);
        $this->assertSame('cash_required', $this->send($op)['reason']);
        $this->assertSame('cash_required', $this->send(['offline' => true, 'payload' => ['cash_collected' => true]] + $op)['reason']);
        $this->assertSame('at_customer', $unpaid->refresh()->state->value);
    }

    /** `cash_limit` (K2 decides it in the tracker's guard()) is asked of an online pickup only, as the code is. */
    public function test_a_pickup_refused_online_for_the_cash_limit_is_applied_offline(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->app->bind(DeliveryTracker::class, fn ($app) => new class($app->make(CourierDeliveryTracker::class)) implements DeliveryTracker
        {
            public function __construct(private CourierDeliveryTracker $tracker) {}

            public function guard(DeliveryMove $move): void
            {
                if (DeliveryOp::in($move->options)?->offline === false) {
                    throw new OrderTransitionException('Limit', 409, 'cash_limit', ['due' => '120000.00']);
                }
                $this->tracker->guard($move);
            }

            public function record(DeliveryMove $move): void
            {
                $this->tracker->record($move);
            }
        });

        $op = $this->op('picked_up', $delivery);
        $refused = $this->send($op);
        $this->assertSame(['cash_limit', ['due' => '120000.00']], [$refused['reason'], $refused['data']]);
        $this->assertSame('applied', $this->send(['offline' => true] + $op)['status']);
        $this->assertSame('picked_up', $delivery->refresh()->state->value);
        $this->assertSame(['applied', null, null], [$this->row($op)->status->value, $this->row($op)->reason, $this->row($op)->result_data]);
    }

    public function test_an_op_id_used_for_something_else_is_refused_and_its_stored_answer_stays(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $other = $this->bring($this->phone, $this->assigned(), 'accepted');
        $op = $this->op('picked_up', $delivery);
        $this->assertSame('applied', $this->send($op)['status']);
        $stored = $this->row($op)->getAttributes();

        foreach ([['type' => 'arrived'], ['delivery_uuid' => $other->uuid]] as $change) {
            $result = $this->send($change + $op);
            CourierContract::assertMatches('courier.sync.result.rejected.invalid_state', ['success' => true, 'message' => 'OK', 'data' => ['results' => [$result], 'rev' => '1', 'server_time' => '']]);
            $this->assertSame(['rejected', 'invalid_state', $change['delivery_uuid'] ?? $delivery->uuid], [$result['status'], $result['reason'], $result['delivery']['uuid']]);
        }
        $this->assertSame($stored, $this->row($op)->getAttributes());
        $this->assertSame(['picked_up', 'accepted'], [$delivery->refresh()->state->value, $other->refresh()->state->value]);

        // Nor is a refusal of one delivery decided again for another
        $refused = $this->op('delivered', $this->bring($this->phone, $delivery, 'offered'));
        $this->assertSame('confirmation_required', $this->send($refused)['reason']);
        $this->assertSame('invalid_state', $this->send(['offline' => true, 'delivery_uuid' => $other->uuid] + $refused)['reason']);
        $this->assertSame('accepted', $other->refresh()->state->value);
    }

    /**
     * A mistake of ours that comes back every time must not hold the phone's queue for good: after ten tries the op is
     * refused for good and the staff decide.
     */
    public function test_an_op_that_fails_every_time_is_handed_to_the_staff(): void
    {
        $told = $this->notifier();
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->partialMock(DeliveryMoves::class)->shouldReceive('arrive')->times(10)->andThrow(new \LogicException('Ours'));
        Exceptions::fake();
        $ops = [$this->op('arrived', $delivery), $this->op('delivered', $delivery, [], null, true)];

        for ($try = 1; $try < 10; $try++) {
            $this->assertSame(['retry', 'retry'], array_column($this->sync($this->phone, $ops)->json('data.results'), 'status'), "try {$try}");
        }
        $this->assertSame(0, CourierOp::query()->where('op_id', $ops[0]['op_id'])->count());
        $this->assertSame([], $this->issues($delivery));

        $results = $this->sync($this->phone, $ops)->assertOk()->json('data.results');
        CourierContract::assertMatches('courier.sync.result.rejected.too_old', ['success' => true, 'message' => 'OK', 'data' => ['results' => [$results[0]], 'rev' => '1', 'server_time' => '']]);
        $this->assertSame([['rejected', 'too_old'], ['applied', null]], array_map(fn (array $result) => [$result['status'], $result['reason']], $results));
        $this->assertContains('too_old:arrived', $this->issues($delivery));
        $this->assertContains("syncIssue:{$delivery->id}:too_old", $told->getArrayCopy());
        Exceptions::assertReportedCount(10);
        // Stored: the same answer without another try
        $this->assertSame('too_old', $this->send($ops[0])['reason']);
    }

    /** Neither a lock that is taken for long nor another op's failures are counted. */
    public function test_a_passing_failure_is_never_the_last(): void
    {
        config(['courier.sync.max_failures' => 2]);
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $busy = new \PDOException('SQLSTATE[55P03]: canceling statement due to lock timeout');
        (new \ReflectionProperty(\Exception::class, 'code'))->setValue($busy, '55P03');
        $this->partialMock(DeliveryMoves::class)->shouldReceive('arrive')->andThrow(new QueryException('pgsql', 'select 1', [], $busy));
        $op = $this->op('arrived', $delivery);
        for ($try = 0; $try < 4; $try++) {
            $this->assertSame('retry', $this->send($op)['status']);
        }

        $this->partialMock(DeliveryMoves::class)->shouldReceive('arrive')->andThrow(new \LogicException('Ours'));
        foreach ([1, 2, 3] as $ignored) {
            $this->assertSame('retry', $this->send($this->op('arrived', $delivery))['status'], 'another op each time');
        }
        $this->assertSame([], $this->issues($delivery));
    }

    /** The refused op of the first test, when its second decision is what fails. */
    public function test_a_second_decision_that_fails_every_time_ends_as_well(): void
    {
        config(['courier.sync.max_failures' => 3]);
        $delivery = $this->bring($this->phone, $this->assigned(), 'at_customer');
        $op = $this->op('delivered', $delivery, ['code' => $this->wrong($delivery)]);
        $this->assertSame('code_invalid', $this->send($op)['reason']);
        // The key was lost: a delivery in code mode cannot be checked any more
        config(['courier.confirmation.code_key' => '']);
        $this->assertSame(['retry', 'retry', 'rejected'], array_map(fn () => $this->send(['offline' => true] + $op)['status'], [1, 2, 3]));
        $this->assertSame(['too_old', null], [$this->row($op)->reason?->value, $this->row($op)->result_data]);
        $this->assertSame(['too_old:delivered'], $this->issues($delivery));
        $this->assertSame('at_customer', $delivery->refresh()->state->value);
    }

    /**
     * A batch that takes too long (50 ops that each wait for a lock) answers before nginx and the phone give up: what was
     * not reached is `retry`, untouched.
     */
    public function test_a_batch_out_of_time_leaves_the_rest_untouched(): void
    {
        $first = $this->bring($this->phone, $this->assigned(), 'accepted');
        $second = $this->bring($this->phone, $this->assigned(), 'accepted');
        $ops = [$this->op('picked_up', $first), $this->op('arrived', $first), $this->op('picked_up', $second)];
        config(['courier.sync.batch_budget_ms' => 0]);

        $answer = $this->sync($this->phone, $ops)->assertOk();
        // One op at least goes through, so a phone that sends again always gets on
        $statuses = array_column($answer->json('data.results'), 'status');
        $this->assertSame(['applied' => 1, 'retry' => 2], array_count_values($statuses));
        $this->assertSame(1, CourierOp::query()->whereIn('op_id', array_column($ops, 'op_id'))->count());

        config(['courier.sync.batch_budget_ms' => 15000]);
        $again = array_count_values(array_column($this->sync($this->phone, $ops)->json('data.results'), 'status'));
        $this->assertSame(['applied' => 2, 'duplicate' => 1], collect($again)->sortKeys()->all());
    }

    /** 5.4: the short wait is for the order's lock; what runs under it waits as any other move does. */
    public function test_the_short_lock_timeout_ends_once_the_order_is_locked(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('lock_timeout is PostgreSQL\'s');
        }
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        DB::statement("SET LOCAL lock_timeout = '7s'");
        $setting = fn () => DB::selectOne("SELECT current_setting('lock_timeout') AS value")->value;
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            if (str_starts_with($query->sql, 'SET LOCAL lock_timeout')) {
                $seen[] = $query->sql;
            } elseif (str_contains($query->sql, 'from "orders"') && str_ends_with($query->sql, 'for update')) {
                $seen[] = 'order locked';
            }
        });
        $this->partialMock(DeliveryMoves::class)->shouldReceive('arrive')->once()->andReturnUsing(function () use (&$seen, $setting) {
            $seen[] = $setting();
        });

        $this->assertSame('applied', $this->send($this->op('arrived', $delivery))['status']);
        $this->assertSame(["SET LOCAL lock_timeout = '3000ms'", 'order locked', "SET LOCAL lock_timeout = '7s'", '7s'], $seen);
    }
}
