<?php

namespace Tests\Feature\Courier;

use Illuminate\Support\Facades\Http;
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

    private ?\App\Models\User $cook = null;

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
        // A voided line stays voided and a served one served: the release writes no kitchen line
        $order = $this->deliveryOrder(OrderStatus::READY);
        \App\Models\OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Fries',
            'quantity' => 1, 'unit_price' => 1, 'total_price' => 1, 'kitchen_status' => 'served']);
        $order = $this->assign($order, $this->courier);

        $result = $this->statuses()->releaseCourier($order, $this->manager);

        $order->refresh();
        $this->assertTrue($result->quiet);
        $this->assertSame(OrderStatus::READY, $order->status);
        $this->assertNull($order->courier_id);
        $this->assertSame(['ready', 'served'], $this->kitchenStatuses($order));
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

    // ---- review of K0-S, M1: the kitchen finished (or took a line back) while the courier waited ----------------------

    private function bump(\App\Models\Order $order, string $action = 'ready')
    {
        $this->cook ??= $this->makeStaff(UserRole::COOK, $this->branch);
        $itemId = $order->items()->orderBy('id')->value('id');

        return $this->actingAs($this->cook, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/items/{$itemId}/{$action}");
    }

    /** How many Telegram messages with $needle went to $chat. */
    private function told(string $chat, string $needle): int
    {
        return Http::recorded(fn ($request) => (string) ($request['chat_id'] ?? '') === $chat && str_contains((string) ($request['text'] ?? ''), $needle))->count();
    }

    private function telegram(): void
    {
        config(['services.telegram.bot_token' => '123456:fake-token']);
        Http::fake();
        $this->customer->update(['telegram_id' => '9001']);
    }

    public function test_a_release_after_the_kitchen_finished_makes_the_order_ready_and_says_so_once(): void
    {
        $this->telegram();
        // Assigned while it cooked; the cook bumps the last line: P2-33 keeps `courier_assigned`, nobody hears "ready"
        $order = $this->assign($this->deliveryOrder(OrderStatus::PREPARING), $this->courier);
        $this->bump($order)->assertOk()->assertJsonPath('data.status', 'courier_assigned');
        $this->assertSame(['ready'], $this->kitchenStatuses($order));
        $this->assertSame(0, $this->told('9001', 'Buyurtmangiz tayyor!'));

        $result = $this->statuses()->releaseCourier($order, $this->manager);

        $order->refresh();
        // Not back to `preparing`: no bump is left that would ever move it on
        $this->assertSame(OrderStatus::READY, $order->status);
        $this->assertNull($order->courier_id);
        $this->assertSame($this->courier->id, $result->releasedCourierId);
        $this->assertSame(['ready'], $this->kitchenStatuses($order));
        // The "ready" nobody heard: the customer now (the listener), the staff from the caller (result->quiet false)
        $this->assertFalse($result->quiet);
        $this->assertSame(1, $this->told('9001', 'Buyurtmangiz tayyor!'));
        $history = OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->first();
        $this->assertStringContainsString("Kuryer bo'shatildi", (string) $history->notes);
        $this->assertStringContainsString('tayyorlab', (string) $history->notes);

        // Exactly once: a repeated release, a "ready" press and a bump say nothing more
        $this->assertFalse($this->statuses()->releaseCourier($order, $this->manager)->changed);
        $this->setStatus($order, $this->manager, 'ready');
        $this->assertSame(1, $this->told('9001', 'Buyurtmangiz tayyor!'));
        $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('status', 'ready')->count());
    }

    public function test_that_release_is_quiet_when_the_order_had_been_ready_before(): void
    {
        $this->telegram();
        // Ready (told once), a line recalled, assigned while it cooks again, bumped again, released
        $order = $this->deliveryOrder(OrderStatus::PREPARING);
        $this->bump($order)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->bump($order, 'recall')->assertOk()->assertJsonPath('data.status', 'preparing');
        $order = $this->assign($order->refresh(), $this->courier);
        $this->bump($order)->assertOk()->assertJsonPath('data.status', 'courier_assigned');
        $this->assertSame(1, $this->told('9001', 'Buyurtmangiz tayyor!'));

        $result = $this->statuses()->releaseCourier($order, $this->manager);

        $this->assertSame(OrderStatus::READY, $order->refresh()->status);
        $this->assertTrue($result->quiet);
        $this->assertSame(1, $this->told('9001', 'Buyurtmangiz tayyor!'));
    }

    public function test_a_release_while_a_line_still_cooks_goes_back_to_preparing_and_the_last_bump_makes_it_ready(): void
    {
        $this->telegram();
        $order = $this->assign($this->deliveryOrder(OrderStatus::PREPARING), $this->courier);
        // A second line, still to cook
        \App\Models\OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Fries',
            'quantity' => 1, 'unit_price' => 1, 'total_price' => 1, 'kitchen_status' => 'pending']);
        $this->bump($order)->assertOk();

        $result = $this->statuses()->releaseCourier($order, $this->manager);

        $this->assertTrue($result->quiet);
        $this->assertSame(OrderStatus::PREPARING, $order->refresh()->status);
        $this->assertSame(['ready', 'pending'], $this->kitchenStatuses($order));
        $this->assertSame(0, $this->told('9001', 'Buyurtmangiz tayyor!'));

        $last = $order->items()->orderByDesc('id')->value('id');
        $this->actingAs($this->cook, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/items/{$last}/ready")->assertOk()->assertJsonPath('data.status', 'ready');
        $this->assertSame(1, $this->told('9001', 'Buyurtmangiz tayyor!'));
    }

    public function test_a_line_recalled_while_the_courier_waited_takes_a_ready_order_back_to_the_kitchen(): void
    {
        $this->telegram();
        // The mirror case: ready (told), assigned, a line recalled (P2-33: no status move), released
        $order = $this->deliveryOrder(OrderStatus::PREPARING);
        $this->bump($order)->assertOk()->assertJsonPath('data.status', 'ready');
        $order = $this->assign($order->refresh(), $this->courier);
        $this->bump($order, 'recall')->assertOk()->assertJsonPath('data.status', 'courier_assigned');

        $result = $this->statuses()->releaseCourier($order, $this->manager);

        // Where the recall would have taken it without a courier (P2-30); as `ready` its line could not be bumped (422)
        $this->assertTrue($result->quiet);
        $this->assertSame(OrderStatus::PREPARING, $order->refresh()->status);
        $this->assertSame(['pending'], $this->kitchenStatuses($order));
        // The cook's bump makes it ready again, quietly: everyone heard "ready" once
        $this->bump($order)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->assertSame(['ready'], $this->kitchenStatuses($order));
        $this->assertSame(1, $this->told('9001', 'Buyurtmangiz tayyor!'));
    }

    public function test_the_from_option_refuses_a_release_offered_for_a_status_the_order_left(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);

        try {
            $this->statuses()->releaseCourier($order, $this->manager, ['from' => [OrderStatus::READY]]);
            $this->fail('Released an order that is not in the status the action was offered for.');
        } catch (OrderTransitionException $e) {
            $this->assertSame([422, 'stale'], [$e->status, $e->reason]);
        }
        $this->assertSame($this->courier->id, $order->refresh()->courier_id);

        $result = $this->statuses()->releaseCourier($order, $this->manager, ['from' => [OrderStatus::COURIER_ASSIGNED], 'notes' => 'Taklif muddati tugadi']);
        $this->assertTrue($result->changed);
        $this->assertStringContainsString('Taklif muddati tugadi', (string) OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->value('notes'));
    }

    public function test_a_platform_member_releases_only_with_the_right_to_intervene(): void
    {
        $member = function (\App\Enums\PlatformRole $role): \App\Models\User {
            $user = new \App\Models\User();
            $user->forceFill(['name' => ucfirst($role->value), 'email' => "{$role->value}@rizqim.test", 'password' => bcrypt('password'), 'platform_role' => $role])->save();

            return $user->refresh();
        };
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);

        // A viewer reads orders and intervenes in none
        $viewer = $member(\App\Enums\PlatformRole::VIEWER);
        $this->assertFalse(app(\App\Services\Admin\AdminPermissionService::class)->has($viewer, \App\Enums\AdminPermission::ORDERS_INTERVENE));
        try {
            $this->statuses()->releaseCourier($order, $viewer);
            $this->fail('A viewer released a courier.');
        } catch (OrderTransitionException $e) {
            $this->assertSame(403, $e->status);
        }
        $this->assertSame($this->courier->id, $order->refresh()->courier_id);

        $this->assertTrue($this->statuses()->releaseCourier($order, $member(\App\Enums\PlatformRole::SUPERADMIN))->changed);
        $this->assertNull($order->refresh()->courier_id);
    }

    public function test_an_owner_or_a_manager_who_holds_the_order_gives_it_back(): void
    {
        // Staff standing in as the courier (also another branch's manager, who may assign nobody here)
        foreach ([$this->owner, $this->manager, $this->makeStaff(UserRole::MANAGER, $this->otherBranch)] as $holder) {
            $order = $this->deliveryOrder(OrderStatus::READY);
            $order->forceFill(['status' => OrderStatus::COURIER_ASSIGNED, 'courier_id' => $holder->id])->save();
            OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => 'ready', 'status' => 'courier_assigned']);

            $result = $this->statuses()->releaseCourier($order, $holder);

            $this->assertSame($holder->id, $result->releasedCourierId, $holder->name);
            $this->assertSame(OrderStatus::READY, $order->refresh()->status);
            $this->assertNull($order->courier_id);
        }
    }
}
