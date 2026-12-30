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
        $this->app->offsetUnset(DeliveryTracker::class);
        $this->assertFalse($this->app->bound(DeliveryTracker::class));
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

    // ---- review of K0-S, M2: a refusal carries its reason and data to the client ----------------------------------

    public function test_a_refusal_carries_data(): void
    {
        $refusal = new OrderTransitionException('Naqd limiti oshdi.', 409, 'cash_limit', ['limit' => '500000.00', 'balance' => '480000.00']);

        $this->assertSame(['limit' => '500000.00', 'balance' => '480000.00'], $refusal->data);
        $this->assertSame([], OrderTransitionException::alreadyPickedUp()->data);
        $this->assertSame([], OrderTransitionException::forbidden()->data);
    }

    public function test_the_order_endpoints_answer_a_409_of_the_guard_with_its_reason_and_data(): void
    {
        $this->courierApp(true);
        $refuse = false;
        $this->bindTracker(function (DeliveryMove $move) use (&$refuse) {
            if ($refuse) {
                throw new OrderTransitionException('Naqd limiti oshdi.', 409, 'cash_limit', ['limit' => '500000.00', 'reason' => 'ignored']);
            }
        });
        $waiting = $this->deliveryOrder(OrderStatus::READY);
        $assigned = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $onTheWay = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($onTheWay, $this->courier, 'on_the_way')->assertOk();
        $refuse = true;
        $expected = ['success' => false, 'message' => 'Naqd limiti oshdi.', 'data' => ['reason' => 'cash_limit', 'limit' => '500000.00']];

        // PUT /orders/{uuid}/status, POST /orders/{uuid}/assign-courier, POST /orders/{uuid}/complete
        $this->setStatus($assigned, $this->courier, 'on_the_way')->assertStatus(409)->assertExactJson($expected);
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$waiting->uuid}/assign-courier", ['courier_id' => $this->courier->id])
            ->assertStatus(409)->assertExactJson($expected);
        $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$onTheWay->uuid}/complete")
            ->assertStatus(409)->assertExactJson($expected);

        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $assigned->refresh()->status);
        $this->assertNull($waiting->refresh()->courier_id);
        $this->assertSame(OrderStatus::ON_THE_WAY, $onTheWay->refresh()->status);
    }

    public function test_every_other_refusal_of_those_endpoints_is_answered_as_before(): void
    {
        // Flag off: 422 and 403 keep an empty `data`
        $order = $this->deliveryOrder(OrderStatus::READY);
        $done = $this->deliveryOrder(OrderStatus::DELIVERED, ['courier_id' => $this->courier->id]);

        $this->setStatus($order, $this->manager, 'delivered')->assertStatus(422)->assertJsonPath('success', false)->assertJsonPath('data', []);
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$done->uuid}/assign-courier", ['courier_id' => $this->courier->id])
            ->assertStatus(422)->assertJsonPath('data', []);
        $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$done->uuid}/complete")->assertOk();
        $refunded = $this->deliveryOrder(OrderStatus::REFUNDED, ['courier_id' => $this->courier->id]);
        $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$refunded->uuid}/complete")
            ->assertStatus(403)->assertJsonPath('data', []);
        $this->setStatus($order, $this->makeStaff(UserRole::COOK, $this->branch), 'on_the_way')->assertStatus(403)->assertJsonPath('data', []);
        // A reason the order does not allow stays a validation error on the field
        $this->setStatus($this->deliveryOrder(OrderStatus::NEW), $this->manager, 'canceled', ['reason' => 'no_show'])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
    }

    // ---- review of K0-S, M3: what the contract still lacked -------------------------------------------------------

    public function test_locked_runs_a_move_that_changes_no_status_under_the_orders_row_lock(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $level = DB::transactionLevel();
        DB::enableQueryLog();

        $answer = $this->statuses()->locked($order, function (Order $locked) use ($order, $level) {
            $this->assertSame($level + 1, DB::transactionLevel());
            $this->assertSame($order->id, $locked->id);
            $this->assertNotSame($order, $locked);
            // transition() for the same order inside it: the lock is held already
            $this->statuses()->transition($locked, OrderStatus::ON_THE_WAY, $this->courier);

            return 'arrived';
        });

        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertSame('arrived', $answer);
        $this->assertSame($level, DB::transactionLevel());
        $this->assertStringContainsString('for update', (string) collect($queries)->first(fn (string $sql) => str_contains($sql, 'from "orders"')));
        $this->assertSame(OrderStatus::ON_THE_WAY, $order->refresh()->status);
    }

    public function test_locked_rolls_back_what_its_callback_wrote_when_it_throws(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);

        try {
            $this->statuses()->locked($order, function (Order $locked) {
                $this->statuses()->transition($locked, OrderStatus::ON_THE_WAY, $this->courier);

                throw new OrderTransitionException('Buyurtma hali tayyor emas.', 409, 'not_ready');
            });
            $this->fail('The callback did not throw.');
        } catch (OrderTransitionException $e) {
            $this->assertSame('not_ready', $e->reason);
        }

        $this->assertSame(OrderStatus::COURIER_ASSIGNED, Order::findOrFail($order->id)->status);
    }

    public function test_the_move_says_whether_its_courier_was_picked_automatically(): void
    {
        $this->courierApp(true);
        $picked = [];
        $this->bindTracker(function (DeliveryMove $move) use (&$picked) {
            $picked[] = [$move->to->value, $move->courier?->id, $move->courierAutoPicked];
        });

        // A status request without a courier: the dispatcher's first one on shift is taken (K1-S2)
        \App\Domain\Courier\Models\CourierShift::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $this->courier->id,
            'device_id' => \App\Models\Device::create(['user_id' => $this->courier->id, 'store_id' => $this->store->id, 'type' => 'courier', 'name' => 'Phone'])->id, 'started_at' => now()]);
        $this->setStatus($this->deliveryOrder(OrderStatus::READY), $this->manager, 'on_the_way')->assertOk();
        // A named courier, and a move that assigns nobody
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();

        $this->assertSame([
            ['on_the_way', $this->courier->id, true],
            ['courier_assigned', $this->courier->id, false],
            ['on_the_way', null, false],
        ], $picked);
    }

    public function test_the_guard_can_keep_a_cancellation_of_any_reason_from_restocking(): void
    {
        $this->courierApp(true);
        $this->bindTracker(function (DeliveryMove $move) {
            $this->assertTrue($move->restocks());
            // K1: the order's delivery had failed at the door; the food is gone whatever reason the staff choose now
            $move->withholdRestock();
        });
        $order = $this->deliveryOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);

        // The panel's ordinary cancel, reason "other"
        $this->setStatus($order, $this->manager, 'canceled', ['reason' => 'other', 'note' => 'Mijoz topilmadi'])->assertOk();

        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
        $this->assertSame(CancelReason::OTHER, $order->cancel_reason);
        $this->assertSame(8.0, (float) $this->variant->fresh()->stock);
        $this->assertStringContainsString('qoldiqqa qaytarilmadi', (string) OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->value('notes'));
        $log = \App\Models\AuditLog::where('action', 'order.cancelled')->where('model_id', $order->id)->sole();
        $this->assertSame('other', $log->payload_json['reason']);
        $this->assertTrue($log->payload_json['no_restock']);
        $this->assertSame([['product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2]], $log->payload_json['wasted_items']);
    }

    public function test_withholding_the_restock_means_nothing_for_a_move_that_cancels_nothing(): void
    {
        $this->courierApp(true);
        $this->bindTracker(fn (DeliveryMove $move) => $move->withholdRestock());
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);

        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();

        $this->assertSame(8.0, (float) $this->variant->fresh()->stock);
        $this->assertStringNotContainsString('qoldiqqa qaytarilmadi', (string) OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->value('notes'));
    }

    // ---- second review, N2: the staff status endpoint ---------------------------------------------------------------

    public function test_the_staff_status_endpoint_answers_a_409_of_the_guard_with_its_reason_and_data(): void
    {
        $this->courierApp(true);
        $assigned = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->bindTracker(function (DeliveryMove $move) {
            throw new OrderTransitionException('Naqd limiti oshdi.', 409, 'cash_limit', ['limit' => '500000.00']);
        });

        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$assigned->uuid}/status", ['status' => 'on_the_way'])
            ->assertStatus(409)
            ->assertExactJson(['success' => false, 'message' => 'Naqd limiti oshdi.', 'data' => ['reason' => 'cash_limit', 'limit' => '500000.00']]);
        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $assigned->refresh()->status);

        // Any other refusal keeps its empty `data`
        $this->app->forgetInstance(DeliveryTracker::class);
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$assigned->uuid}/status", ['status' => 'preparing'])
            ->assertStatus(422)->assertJsonPath('data', []);
    }
}
