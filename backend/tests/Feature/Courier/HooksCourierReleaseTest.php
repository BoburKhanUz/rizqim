<?php

namespace Tests\Feature\Courier;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Events\Broadcast\OrderAssignedBroadcast;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Events\OrderStatusUpdated;
use App\Models\AuditLog;
use App\Models\OrderAssignment;
use App\Models\OrderStatusHistory;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Wave K0 (docs/PHASE7_PLAN.md 5.2, move 4): a waiting courier is released. The order goes back to the status it had
 * before `courier_assigned` (from its history), without a courier, quietly, and its kitchen lines stay as they are.
 */
class HooksCourierReleaseTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
    }

    public function test_release_takes_the_order_back_to_the_status_before_the_assignment(): void
    {
        // Assigned while the kitchen still cooks (preparing -> courier_assigned): the line is pending
        $order = $this->assign($this->deliveryOrder(OrderStatus::PREPARING), $this->courier);
        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $order->status);

        $result = $this->statuses()->releaseCourier($order, $this->manager);

        $order->refresh();
        $this->assertTrue($result->changed);
        $this->assertTrue($result->quiet);
        $this->assertSame($this->courier->id, $result->releasedCourierId);
        $this->assertSame(OrderStatus::PREPARING, $order->status);
        $this->assertNull($order->courier_id);
        // The kitchen line is not touched: the cook still has it
        $this->assertSame(['pending'], $this->kitchenStatuses($order));
        // No current assignment is left
        $this->assertSame(0, OrderAssignment::where('order_id', $order->id)->where('is_current', true)->count());
        $this->assertNotNull(OrderAssignment::where('order_id', $order->id)->where('courier_id', $this->courier->id)->sole()->unassigned_at);

        $history = OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->first();
        $this->assertSame('courier_assigned', $history->from_status instanceof OrderStatus ? $history->from_status->value : $history->from_status);
        $this->assertSame(OrderStatus::PREPARING->value, $history->status instanceof OrderStatus ? $history->status->value : $history->status);
        $this->assertSame($this->manager->id, $history->user_id);
        $this->assertStringContainsString($this->courier->name, (string) $history->notes);
        $this->assertTrue(AuditLog::where('action', 'order.status_changed')->where('model_id', $order->id)->where('user_id', $this->manager->id)
            ->get()->contains(fn (AuditLog $log) => ($log->payload_json['released_courier_id'] ?? null) === $this->courier->id));
    }

    public function test_release_of_a_ready_order_keeps_it_ready_and_marks_no_line(): void
    {
        // A line recalled to the kitchen after the order was ready stays "pending" through the release
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);

        $this->statuses()->releaseCourier($order, $this->manager);

        $order->refresh();
        $this->assertSame(OrderStatus::READY, $order->status);
        $this->assertNull($order->courier_id);
        // A plain move to `ready` would have made every line ready (OrderStatusService, P2-11)
        $this->assertSame(['pending'], $this->kitchenStatuses($order));
    }

    public function test_release_after_a_reassignment_still_finds_the_status_before(): void
    {
        $second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $order = $this->assign($this->deliveryOrder(OrderStatus::PREPARING), $this->courier);
        $order = $this->assign($order, $second);

        $this->statuses()->releaseCourier($order, $this->manager);

        $this->assertSame(OrderStatus::PREPARING, $order->refresh()->status);
        $this->assertNull($order->courier_id);
    }

    public function test_an_order_without_history_goes_back_to_ready(): void
    {
        $order = $this->makeOrder(OrderStatus::COURIER_ASSIGNED, ['courier_id' => $this->courier->id]);

        $this->statuses()->releaseCourier($order, $this->manager);

        $this->assertSame(OrderStatus::READY, $order->refresh()->status);
    }

    public function test_release_is_quiet_and_tells_the_released_courier_over_the_socket(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        Event::fake([OrderStatusUpdated::class, OrderStatusChangedBroadcast::class, OrderAssignedBroadcast::class]);

        $this->statuses()->releaseCourier($order, $this->manager);

        Event::assertDispatched(OrderStatusUpdated::class, fn (OrderStatusUpdated $event) => $event->quiet === true && $event->status === 'ready');
        Event::assertDispatched(OrderStatusChangedBroadcast::class, fn (OrderStatusChangedBroadcast $event) => $event->previousCourierId === $this->courier->id);
        Event::assertNotDispatched(OrderAssignedBroadcast::class);
    }

    public function test_repeating_a_release_changes_nothing(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->statuses()->releaseCourier($order, $this->manager);
        $rows = OrderStatusHistory::where('order_id', $order->id)->count();

        $again = $this->statuses()->releaseCourier($order->refresh(), $this->manager);

        $this->assertFalse($again->changed);
        $this->assertSame($rows, OrderStatusHistory::where('order_id', $order->id)->count());
        $this->assertSame(OrderStatus::READY, $order->refresh()->status);
    }

    public function test_an_order_already_picked_up_is_not_released(): void
    {
        $order = $this->makeOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);

        try {
            $this->statuses()->releaseCourier($order, $this->manager);
            $this->fail('An order on its way was released.');
        } catch (OrderTransitionException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('already_picked_up', $e->reason);
        }

        $this->assertSame(OrderStatus::ON_THE_WAY, $order->refresh()->status);
        $this->assertSame($this->courier->id, $order->courier_id);
    }

    public function test_the_assigned_courier_gives_the_order_back_and_the_system_takes_it_back(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->statuses()->releaseCourier($order, $this->courier);
        $this->assertNull($order->refresh()->courier_id);

        // The system (an expired offer, a shift that ended): no actor
        $order = $this->assign($order, $this->courier);
        $this->statuses()->releaseCourier($order, null);
        $this->assertNull($order->refresh()->courier_id);
        $this->assertSame(OrderStatus::READY, $order->status);
    }

    public function test_another_courier_a_cook_and_another_stores_manager_cannot_release(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $otherStore = $this->makeStore('Other Store');
        $outsiders = [
            $this->makeStaff(UserRole::COURIER, $this->branch),
            $this->makeStaff(UserRole::COOK, $this->branch),
            // Another branch's manager acts in their own branch only
            $this->makeStaff(UserRole::MANAGER, $this->otherBranch),
            $this->makeStaff(UserRole::OWNER, null, $otherStore),
            $this->makeStaff(UserRole::MANAGER, $this->makeBranch($otherStore, 'Other Branch'), $otherStore),
            $this->customer,
        ];

        foreach ($outsiders as $outsider) {
            try {
                $this->statuses()->releaseCourier($order, $outsider);
                $this->fail("{$outsider->name} released another one's order.");
            } catch (OrderTransitionException $e) {
                $this->assertSame(403, $e->status, $outsider->name);
            }
        }

        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $order->refresh()->status);
        $this->assertSame($this->courier->id, $order->courier_id);
    }

    public function test_the_status_endpoint_cannot_ask_for_a_release(): void
    {
        // `courier_release` is an option of the service only: a request field of that name is ignored
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);

        $this->setStatus($order, $this->manager, 'ready', ['courier_release' => true])->assertStatus(422);

        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $order->refresh()->status);
        $this->assertSame($this->courier->id, $order->courier_id);
    }
}
