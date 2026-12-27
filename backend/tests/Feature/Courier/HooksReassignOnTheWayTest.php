<?php

namespace Tests\Feature\Courier;

use App\Events\OrderStatusUpdated;
use App\Models\TelegramAction;
use Illuminate\Support\Facades\Http;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Events\Broadcast\OrderAssignedBroadcast;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Models\OrderAssignment;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Wave K0 (docs/PHASE7_PLAN.md 5.2, move 13): an order that is already on its way is handed to another courier. The
 * order stays on its way; exactly one assignment row is current. Only with the service option `reassign_on_the_way`:
 * the endpoints of today never send it, so nothing changes for them.
 */
class HooksReassignOnTheWayTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
    }

    private function onTheWay(OrderStatus $status = OrderStatus::ON_THE_WAY)
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($order, $this->courier, $status->value)->assertOk();

        return $order->refresh();
    }

    public function test_an_order_on_its_way_is_handed_to_another_courier_with_one_current_assignment(): void
    {
        $order = $this->onTheWay();
        Event::fake([OrderStatusChangedBroadcast::class, OrderAssignedBroadcast::class]);

        $result = $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, [
            'courier_id' => $this->second->id,
            'reassign_on_the_way' => true,
        ]);

        $order->refresh();
        $this->assertTrue($result->changed);
        $this->assertSame($this->second->id, $result->assignedCourier?->id);
        $this->assertSame(OrderStatus::ON_THE_WAY, $order->status);
        $this->assertSame($this->second->id, $order->courier_id);

        $current = OrderAssignment::where('order_id', $order->id)->where('is_current', true)->get();
        $this->assertCount(1, $current);
        $this->assertSame($this->second->id, $current->first()->courier_id);
        $this->assertSame(2, OrderAssignment::where('order_id', $order->id)->count());
        $this->assertNotNull(OrderAssignment::where('order_id', $order->id)->where('courier_id', $this->courier->id)->sole()->unassigned_at);

        $history = OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->first();
        $this->assertStringContainsString($this->second->name, (string) $history->notes);
        // Both couriers hear it: the one who lost the order and the one who got it
        Event::assertDispatched(OrderStatusChangedBroadcast::class, fn (OrderStatusChangedBroadcast $event) => $event->previousCourierId === $this->courier->id);
        Event::assertDispatched(OrderAssignedBroadcast::class);
    }

    public function test_the_older_delivery_status_is_handed_over_the_same_way(): void
    {
        $order = $this->onTheWay(OrderStatus::DELIVERY);

        $this->statuses()->transition($order, OrderStatus::DELIVERY, $this->manager, ['courier_id' => $this->second->id, 'reassign_on_the_way' => true]);

        $this->assertSame(OrderStatus::DELIVERY, $order->refresh()->status);
        $this->assertSame($this->second->id, $order->courier_id);
        $this->assertSame(1, OrderAssignment::where('order_id', $order->id)->where('is_current', true)->count());
    }

    public function test_the_same_courier_again_is_a_no_op(): void
    {
        $order = $this->onTheWay();

        $result = $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->courier->id, 'reassign_on_the_way' => true]);

        $this->assertFalse($result->changed);
        $this->assertSame(1, OrderAssignment::where('order_id', $order->id)->count());
    }

    public function test_without_the_option_an_order_on_its_way_keeps_its_courier(): void
    {
        $order = $this->onTheWay();

        // The service as every caller of today uses it
        try {
            $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->second->id]);
            $this->fail('Reassigned without the option.');
        } catch (OrderTransitionException $e) {
            $this->assertSame(422, $e->status);
        }
        // The endpoints: assign-courier, and a status request naming a courier and the option
        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->second->id, 'reassign_on_the_way' => true])
            ->assertStatus(422);
        $this->setStatus($order, $this->manager, 'on_the_way', ['courier_id' => $this->second->id, 'reassign_on_the_way' => true]);

        $this->assertSame($this->courier->id, $order->refresh()->courier_id);
        $this->assertSame(1, OrderAssignment::where('order_id', $order->id)->count());
    }

    public function test_a_delivered_order_is_not_handed_over(): void
    {
        $order = $this->onTheWay();
        $this->setStatus($order, $this->courier, 'delivered')->assertOk();

        $this->expectException(OrderTransitionException::class);
        $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->second->id, 'reassign_on_the_way' => true]);
    }

    public function test_only_who_assigns_couriers_hands_over_and_only_to_the_stores_own_staff(): void
    {
        $order = $this->onTheWay();
        $otherStore = $this->makeStore('Other Store');
        $foreignCourier = $this->makeStaff(UserRole::COURIER, $this->makeBranch($otherStore, 'Other Branch'), $otherStore);
        $foreignOwner = $this->makeStaff(UserRole::OWNER, null, $otherStore);

        $attempts = [
            // The courier who has it, another courier, another store's owner: no right to assign
            [$this->courier, $this->second->id, 403],
            [$this->second, $this->second->id, 403],
            [$foreignOwner, $this->second->id, 403],
            // Another store's courier is not found for this store
            [$this->manager, $foreignCourier->id, 422],
            [$this->owner, $this->customer->id, 422],
        ];
        foreach ($attempts as [$actor, $courierId, $status]) {
            try {
                $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $actor, ['courier_id' => $courierId, 'reassign_on_the_way' => true]);
                $this->fail("{$actor->name} handed the order to {$courierId}.");
            } catch (OrderTransitionException $e) {
                $this->assertSame($status, $e->status, "{$actor->name} -> {$courierId}");
            }
        }

        $this->assertSame($this->courier->id, $order->refresh()->courier_id);
        $this->assertSame(1, OrderAssignment::where('order_id', $order->id)->where('is_current', true)->count());
    }

    // ---- review of K0-S, M4: who hears a hand-over ----------------------------------------------------------------

    /** How many Telegram messages with $needle went to $chat. */
    private function told(string $chat, string $needle): int
    {
        return Http::recorded(fn ($request) => (string) ($request['chat_id'] ?? '') === $chat && str_contains((string) ($request['text'] ?? ''), $needle))->count();
    }

    public function test_a_handover_is_quiet_towards_the_customer_and_the_new_courier_gets_their_card(): void
    {
        config(['services.telegram.bot_token' => '123456:fake-token']);
        Http::fake();
        $this->customer->update(['telegram_id' => '9001']);
        $order = $this->onTheWay();
        // Setting off told the customer once and gave the first courier the card with the "delivered" button
        $this->assertSame(1, $this->told('9001', "yo'lga chiqdi"));
        $this->assertSame(1, $this->told((string) $this->courier->telegram_id, "Buyurtma yo'lda"));
        $buttons = TelegramAction::where('order_id', $order->id)->where('action', 'complete')->count();
        $toCustomer = Http::recorded(fn ($request) => (string) ($request['chat_id'] ?? '') === '9001')->count();
        $toFirst = Http::recorded(fn ($request) => (string) ($request['chat_id'] ?? '') === (string) $this->courier->telegram_id)->count();

        $result = $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->second->id, 'reassign_on_the_way' => true]);

        // Callers send no staff alert; the customer does not hear "set off" a second time (K1 tells who the courier is)
        $this->assertTrue($result->quiet);
        $this->assertSame(1, $this->told('9001', "yo'lga chiqdi"));
        $this->assertSame($toCustomer, Http::recorded(fn ($request) => (string) ($request['chat_id'] ?? '') === '9001')->count());
        // The new courier's card, with a button of its own
        $this->assertSame(1, $this->told((string) $this->second->telegram_id, "Buyurtma yo'lda"));
        $this->assertSame($buttons + 1, TelegramAction::where('order_id', $order->id)->where('action', 'complete')->count());
        // The old courier gets nothing more over Telegram (K1: the `reassigned` push)
        $this->assertSame($toFirst, Http::recorded(fn ($request) => (string) ($request['chat_id'] ?? '') === (string) $this->courier->telegram_id)->count());
    }

    public function test_a_handover_event_is_marked_for_the_listener_and_both_couriers_get_the_socket_event(): void
    {
        $order = $this->onTheWay();
        Event::fake([OrderStatusUpdated::class, OrderStatusChangedBroadcast::class, OrderAssignedBroadcast::class]);

        $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->second->id, 'reassign_on_the_way' => true]);

        // Not `quiet` (the listener still runs for the courier's card), `customerQuiet`
        Event::assertDispatched(OrderStatusUpdated::class, fn (OrderStatusUpdated $event) => $event->quiet === false && $event->customerQuiet === true && $event->status === 'on_the_way');
        Event::assertDispatched(OrderStatusChangedBroadcast::class, fn (OrderStatusChangedBroadcast $event) => $event->previousCourierId === $this->courier->id);
        Event::assertDispatched(OrderAssignedBroadcast::class);
    }

    public function test_setting_off_still_tells_the_customer_and_is_not_quiet(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        Event::fake([OrderStatusUpdated::class]);

        $result = $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->courier);

        $this->assertFalse($result->quiet);
        Event::assertDispatched(OrderStatusUpdated::class, fn (OrderStatusUpdated $event) => $event->quiet === false && $event->customerQuiet === false);
    }
}
