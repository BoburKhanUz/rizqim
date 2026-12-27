<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\DeliveryMove;
use App\Domain\Courier\Contracts\DeliveryTracker;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave K0 (docs/PHASE7_PLAN.md 5.2 "Qoidalar", 8 K0-S): the DeliveryTracker contract. OrderStatusService::transition
 * calls the bound tracker for every real move of an order of a store with the `courier_app` flag, inside the move's
 * transaction and under the order's row lock: guard() before anything is written (it may refuse), record() after the
 * order, its assignment and its history are written. With the flag off (the default) the tracker is never called and
 * the flag is not even read when no tracker is bound.
 */
class HooksDeliveryTrackerTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    /** @var list<array<string, mixed>> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
    }

    private function bindTracker(?\Closure $guard = null): void
    {
        $calls = &$this->calls;
        $this->app->instance(DeliveryTracker::class, new class($calls, $guard) implements DeliveryTracker
        {
            /** @param list<array<string, mixed>> $calls */
            public function __construct(private array &$calls, private ?\Closure $guard) {}

            public function guard(DeliveryMove $move): void
            {
                $this->calls[] = $this->seen('guard', $move);
                if ($this->guard) {
                    ($this->guard)($move);
                }
            }

            public function record(DeliveryMove $move): void
            {
                $this->calls[] = $this->seen('record', $move);
            }

            /** @return array<string, mixed> */
            private function seen(string $hook, DeliveryMove $move): array
            {
                return [
                    'hook' => $hook,
                    'from' => $move->from->value,
                    'to' => $move->to->value,
                    // The order as the hook finds it
                    'status' => $move->order->status->value,
                    'courier_id' => $move->order->courier_id,
                    'previous_courier_id' => $move->previousCourierId,
                    'assigned' => $move->courier?->id,
                    'release' => $move->release,
                    'actor' => $move->actor?->id,
                    'options' => $move->options,
                    'in_transaction' => DB::transactionLevel() > 0,
                    'history_rows' => OrderStatusHistory::where('order_id', $move->order->id)->count(),
                ];
            }
        });
    }

    public function test_with_the_flag_off_the_tracker_is_never_called(): void
    {
        $this->bindTracker();
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        $this->setStatus($order, $this->courier, 'delivered')->assertOk();
        $this->setStatus($this->deliveryOrder(OrderStatus::NEW), $this->manager, 'rejected')->assertOk();

        $this->assertSame([], $this->calls);
    }

    public function test_without_a_tracker_the_flag_is_not_read_and_nothing_is_written_for_it(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        DB::enableQueryLog();

        $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);

        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertSame([], array_values(array_filter($queries, fn (string $sql) => str_contains($sql, '"features"'))));
        $this->assertSame(0, DB::table('features')->count());
    }

    public function test_reading_the_flag_inside_the_move_writes_nothing(): void
    {
        // Pennant stores a flag's value the first time it is resolved: an INSERT inside the order's transaction (and a
        // unique violation that would abort it when two moves race). The hook reads the stored value only
        $this->bindTracker();
        $order = $this->deliveryOrder(OrderStatus::READY);

        $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);

        $this->assertSame(0, DB::table('features')->count());
        $this->assertSame([], $this->calls);
    }

    public function test_with_the_flag_on_every_real_move_is_guarded_then_recorded_inside_the_transaction(): void
    {
        $this->courierApp(true);
        $this->bindTracker();
        $order = $this->deliveryOrder(OrderStatus::READY);

        $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id, 'override_limit' => true]);

        $this->assertCount(2, $this->calls);
        [$guard, $record] = $this->calls;
        $this->assertSame(['guard', 'ready', 'courier_assigned', 'ready', null], [$guard['hook'], $guard['from'], $guard['to'], $guard['status'], $guard['courier_id']]);
        $this->assertSame(['record', 'ready', 'courier_assigned', 'courier_assigned', $this->courier->id], [$record['hook'], $record['from'], $record['to'], $record['status'], $record['courier_id']]);
        foreach ($this->calls as $call) {
            $this->assertTrue($call['in_transaction']);
            $this->assertSame($this->courier->id, $call['assigned']);
            $this->assertNull($call['previous_courier_id']);
            $this->assertFalse($call['release']);
            $this->assertSame($this->manager->id, $call['actor']);
            // The caller's options reach the tracker as given (K2: override_limit)
            $this->assertTrue($call['options']['override_limit']);
        }
        // guard() runs before the history row of the move, record() after it
        $this->assertSame($guard['history_rows'] + 1, $record['history_rows']);
    }

    public function test_a_repeated_request_is_a_no_op_and_calls_nothing(): void
    {
        $this->courierApp(true);
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->bindTracker();

        $result = $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);

        $this->assertFalse($result->changed);
        $this->assertSame([], $this->calls);
    }

    public function test_a_cancellation_by_any_path_a_release_and_a_handover_reach_the_tracker(): void
    {
        $this->courierApp(true);
        $second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->bindTracker();

        $this->statuses()->releaseCourier($order, $this->manager);
        $this->assign($order, $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $second->id, 'reassign_on_the_way' => true]);
        // The system cancels (no actor)
        $this->statuses()->transition($order, OrderStatus::CANCELED, null, ['cancel_reason' => CancelReason::OTHER]);

        $records = array_values(array_filter($this->calls, fn (array $call) => $call['hook'] === 'record'));
        $this->assertSame(
            [
                ['courier_assigned', 'ready', true, $this->courier->id, null],
                ['ready', 'courier_assigned', false, null, $this->courier->id],
                ['courier_assigned', 'on_the_way', false, $this->courier->id, null],
                ['on_the_way', 'on_the_way', false, $this->courier->id, $second->id],
                ['on_the_way', 'canceled', false, $second->id, null],
            ],
            array_map(fn (array $call) => [$call['from'], $call['to'], $call['release'], $call['previous_courier_id'], $call['assigned']], $records),
        );
        $this->assertCount(count($records), array_filter($this->calls, fn (array $call) => $call['hook'] === 'guard'));
    }

    public function test_a_guard_that_refuses_leaves_the_order_untouched(): void
    {
        $this->courierApp(true);
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->bindTracker(function (DeliveryMove $move) {
            throw new OrderTransitionException('Buyurtma hali tayyor emas.', 409, 'not_ready');
        });
        $rows = OrderStatusHistory::where('order_id', $order->id)->count();

        $this->setStatus($order, $this->courier, 'on_the_way')->assertStatus(409);

        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $order->refresh()->status);
        $this->assertSame($rows, OrderStatusHistory::where('order_id', $order->id)->count());
        $this->assertSame(['guard'], array_column($this->calls, 'hook'));
    }

    public function test_a_record_that_fails_rolls_the_whole_move_back(): void
    {
        $this->courierApp(true);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->app->instance(DeliveryTracker::class, new class implements DeliveryTracker
        {
            public function guard(DeliveryMove $move): void {}

            public function record(DeliveryMove $move): void
            {
                throw new \RuntimeException('deliveries row not written');
            }
        });

        try {
            $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);
            $this->fail('The move went through.');
        } catch (\RuntimeException $e) {
            $this->assertSame('deliveries row not written', $e->getMessage());
        }

        $this->assertSame(OrderStatus::READY, Order::findOrFail($order->id)->status);
        $this->assertNull(Order::findOrFail($order->id)->courier_id);
    }

    public function test_the_flag_of_another_store_does_not_call_the_tracker(): void
    {
        $this->courierApp(true, $this->makeStore('Other Store'));
        $this->bindTracker();

        $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);

        $this->assertSame([], $this->calls);
    }
}
