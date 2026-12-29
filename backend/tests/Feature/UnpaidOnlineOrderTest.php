<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Events\Broadcast\OrderCreatedBroadcast;
use App\Events\PaymentPaid;
use App\Jobs\CancelUnpaidOnlineOrdersJob;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Order\StaffOrderPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * An online order nobody has paid yet is not the store's work: the store hears nothing of it and nobody can accept it.
 * Paid, it comes to the store once, as a new order that says "To'langan".
 */
class UnpaidOnlineOrderTest extends TestCase
{
    use AcceptsUnpaidOrders;
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    private const STAFF = ['5001', '-1005'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => '123456:unpaid-token', 'orders.unpaid_online_ttl_minutes' => 30]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);
        $this->setUpLifecycleStore();
        $this->store->update(['telegram_admin_chat_id' => '-1005']);
        $this->manager->update(['telegram_id' => '5001']);
        $this->owner->update(['telegram_id' => null]);
        $this->customer->update(['telegram_id' => '5009']);
    }

    /** @return list<string> */
    private function sentTo(string ...$chats): array
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage') && in_array((string) $request['chat_id'], $chats, true))
            ->map(fn ($pair) => (string) $pair[0]['text'])->values()->all();
    }

    private function order(string $method = 'click'): Order
    {
        $uuid = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', [
            'store_id' => $this->store->id, 'type' => 'pickup', 'branch_id' => $this->branch->id, 'payment_method' => $method,
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertSuccessful()->json('data.order_uuid');

        return Order::where('uuid', $uuid)->sole();
    }

    private function pay(Order $order, bool $replay = false): void
    {
        $payment = Payment::firstOrCreate(['order_id' => $order->id, 'provider_transaction_id' => "click-{$order->id}"], [
            'store_id' => $order->store_id, 'provider' => 'click', 'amount' => $order->total_price, 'status' => PaymentStatus::PAID, 'paid_at' => now(),
        ]);
        $order->update(['payment_status' => PaymentStatus::PAID->value]);
        event(new PaymentPaid($payment, $replay));
    }

    private function staffFeed(Order $order): int
    {
        return NotificationLog::where('order_id', $order->id)->whereIn('user_id', [$this->manager->id, $this->owner->id])->count();
    }

    public function test_the_store_hears_nothing_until_it_is_paid_and_then_of_one_new_paid_order(): void
    {
        Event::fake([OrderCreatedBroadcast::class]);
        $order = $this->order();
        $this->assertSame([], $this->sentTo(...self::STAFF));
        $this->assertSame(0, $this->staffFeed($order));
        Event::assertNotDispatched(OrderCreatedBroadcast::class);

        $this->pay($order);
        $this->pay($order, true); // the provider asks again
        $this->assertSame(OrderStatus::ACCEPTED, $order->refresh()->status);
        foreach (self::STAFF as $chat) {
            $cards = $this->sentTo($chat);
            $this->assertCount(1, $cards, $chat);
            $this->assertStringContainsString("To'langan (Click)", $cards[0]);
        }
        $this->assertSame(2, $this->staffFeed($order), 'one row each for the owner and the manager');
    }

    public function test_a_cash_order_is_told_at_once_as_ever(): void
    {
        Event::fake([OrderCreatedBroadcast::class]);
        $order = $this->order('cash');
        $this->assertCount(3, $this->sentTo(...self::STAFF)); // the group's card, the manager's card and "kirib qabul qiling"
        $this->assertStringNotContainsString("To'lan", implode('', $this->sentTo(...self::STAFF)));
        $this->assertGreaterThanOrEqual(2, $this->staffFeed($order));
        Event::assertDispatched(OrderCreatedBroadcast::class, 1);
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
    }

    public function test_nobody_can_accept_it_before_it_is_paid(): void
    {
        $order = $this->order();
        $why = "Bu buyurtma hali to'lanmagan. To'langach sizga xabar beramiz.";
        $this->setStatus($order, $this->manager, 'accepted')->assertStatus(422)->assertJsonPath('message', $why);
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'accepted'])
            ->assertStatus(422)->assertJsonPath('data.reason', 'awaiting_payment');
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->actingAs($cashier, 'sanctum')->postJson("/api/v1/pos/orders/{$order->uuid}/accept", [], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422)->assertJsonPath('message', $why);
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);

        // The board may show it, greyed; the till's queue does not have it
        $card = app(StaffOrderPresenter::class)->order($order, $this->manager);
        $this->assertTrue($card['awaits_payment']);
        $incoming = fn () => $this->actingAs($cashier, 'sanctum')->getJson('/api/v1/pos/orders?scope=incoming')->assertOk()->json('data.*.uuid');
        $this->assertSame([], $incoming());
        $cash = $this->order('cash');
        $this->assertSame([$cash->uuid], $incoming());
        $this->assertFalse(app(StaffOrderPresenter::class)->order($cash, $this->manager)['awaits_payment']);
    }

    public function test_an_unpaid_order_ends_and_the_customer_alone_is_told(): void
    {
        $expired = $this->order();
        $this->travel(31)->minutes();
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);
        $this->assertSame(OrderStatus::CANCELED, $expired->refresh()->status);
        $this->assertStringContainsString('bekor qilindi', implode('', $this->sentTo('5009')));

        // The customer changes their mind and pays in cash: the unpaid one ends quietly, the store hears of the new one only
        $cancelled = $this->order();
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$cancelled->uuid}/cancel")->assertOk();
        $this->assertSame([], $this->sentTo(...self::STAFF));
        $this->assertSame(10, (int) $this->variant->fresh()->stock, 'the food is free again');
        $cash = $this->order('cash');
        $this->assertStringContainsString($cash->short_code, $this->sentTo('-1005')[0]);
    }

    public function test_an_order_accepted_unpaid_can_be_cancelled_and_its_payment_is_told(): void
    {
        $order = $this->acceptUnpaid($this->order(), $this->manager);
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/cancel")->assertOk();
        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
        $this->assertStringContainsString('Mijoz buyurtmani bekor qildi', implode('', $this->sentTo('5001')));

        // Cooked already: the store's to end
        $cooking = $this->acceptUnpaid($this->order(), $this->manager);
        $cooking->update(['status' => OrderStatus::PREPARING]);
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$cooking->uuid}/cancel")->assertStatus(422);
        $before = count($this->sentTo('5001'));
        $this->pay($cooking);
        $this->pay($cooking, true);
        $news = array_slice($this->sentTo('5001'), $before);
        $this->assertCount(1, $news);
        $this->assertStringContainsString("#{$cooking->short_code} to'landi", $news[0]);
        $this->assertSame(OrderStatus::PREPARING, $cooking->refresh()->status);

        // Accepted by the store for cash: nothing of this
        $cash = $this->order('cash');
        $this->setStatus($cash, $this->manager, 'accepted')->assertOk();
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$cash->uuid}/cancel")->assertStatus(422);
    }

    public function test_a_paid_order_that_could_not_be_accepted_by_itself_comes_to_the_store_to_accept(): void
    {
        $order = $this->order();
        $this->mock(\App\Services\Order\OrderStatusService::class)->shouldReceive('transition')->andThrow(new \RuntimeException('the database is gone'));
        try {
            $this->pay($order);
            $this->fail('the failure is the caller\'s to log');
        } catch (\RuntimeException) {
        }
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);
        $cards = $this->sentTo('-1005');
        $this->assertCount(1, $cards);
        $this->assertStringContainsString("To'langan (Click)", $cards[0]);
    }
}
