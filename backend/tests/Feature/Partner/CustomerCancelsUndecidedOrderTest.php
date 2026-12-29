<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\OrderAlertState;
use App\Enums\CancelReason;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentPaid;
use App\Jobs\AskStoreAtOpeningJob;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * The customer changes their mind about an order paid after the closing and not decided by the store: they may cancel it
 * until the store accepts, and the money goes back as of any cancelled paid order.
 */
class CustomerCancelsUndecidedOrderTest extends TestCase
{
    use AlertEngineFixtures;
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
        config(['orders.unpaid_online_ttl_minutes' => 30]);
        $this->store->update(['payment_settings' => array_replace($this->store->payment_settings, ['working_hours' => ['open' => '09:00', 'close' => '23:00']])]);
        $this->branch->update(['open_time' => null, 'close_time' => null]);
        $this->customer->update(['telegram_id' => '5009']);
        $this->phone($this->manager, DeviceType::WEB, 'panel');
        Cache::flush();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse("2027-01-{$time}", 'Asia/Tashkent')->utc());
    }

    /** Ordered at 22:58, paid at $paid: after 23:00 the store decides from 09:00 on. */
    private function paid(string $paid = '15 23:03', string $owner = 'PLATFORM'): Order
    {
        $this->at('15 22:58');
        $order = $this->checkout($this->customer, 1, 'click');
        $order->forceFill(['payment_owner' => $owner])->save();
        $this->at($paid);
        $payment = Payment::updateOrCreate(['order_id' => $order->id, 'provider' => 'click'], ['store_id' => $order->store_id,
            'provider_transaction_id' => "click-{$order->id}", 'amount' => $order->total_price, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        $order->update(['payment_status' => PaymentStatus::PAID->value]);
        event(new PaymentPaid($payment));

        return $order->refresh();
    }

    private function cancel(Order $order): TestResponse
    {
        return $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/cancel", ['reason' => 'customer_request']);
    }

    private function mayCancel(Order $order): bool
    {
        return collect($this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data'))
            ->firstWhere('uuid', $order->uuid)['can_cancel'];
    }

    public function test_the_money_goes_back_and_the_store_is_told(): void
    {
        $this->ready($this->manager);
        $order = $this->paid();
        $this->assertSame(OrderStatus::NEW, $order->status);
        $this->assertTrue($this->mayCancel($order));
        $this->at('16 09:00');
        dispatch_sync(new AskStoreAtOpeningJob);
        $this->assertSame(OrderAlertState::RINGING, $this->alertOf($order)?->state);
        $before = count($this->telegramTo('-100123'));

        $this->cancel($order)->assertOk()->assertJsonPath('data.status', 'canceled')->assertJsonPath('data.can_cancel', false);
        $this->cancel($order)->assertOk(); // a lost answer, asked again

        $order->refresh();
        $this->assertSame([OrderStatus::CANCELED, CancelReason::CUSTOMER_REQUEST, $this->customer->id], [$order->status, $order->cancel_reason, (int) $order->cancelled_by]);
        $this->assertTrue(Payment::where('order_id', $order->id)->sole()->payload['manual_refund_required']);
        $this->assertSame(10, (int) $this->variant->fresh()->stock);
        $this->assertSame(OrderAlertState::VOID, $this->alertOf($order)?->state);
        $this->assertStringContainsString("To'lovingiz qaytariladi.", array_slice($this->telegramTo('5009'), -1)[0]);

        $store = array_slice($this->telegramTo('-100123'), $before);
        $this->assertCount(1, $store);
        $this->assertStringContainsString('Mijoz buyurtmani bekor qildi', $store[0]);
        $this->assertStringContainsString('Click', $store[0]);
        $this->assertStringContainsString('platforma qaytaradi', $store[0]);
        $pushes = $this->fcmRequests()->filter(fn (Request $request) => ($request['message']['data']['type'] ?? null) === 'staff_new_order'
            && str_contains(json_encode($request['message'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'Mijoz bekor qildi'))
            ->map(fn (Request $request) => $request['message']['token'])->values()->all();
        $this->assertNotEmpty($pushes);
        $this->assertSame(array_unique($pushes), $pushes); // once to each of the manager's phones
    }

    public function test_the_store_gives_back_what_came_to_its_own_account(): void
    {
        $order = $this->paid(owner: 'STORE');
        $this->cancel($order)->assertOk();
        $this->assertStringContainsString("Pulni ovqatxona o'z hisobidan qaytaradi", array_slice($this->telegramTo('5009'), -1)[0]);
        $this->assertStringContainsString("mijozga o'zingiz qaytaring", array_slice($this->telegramTo('-100123'), -1)[0]);
    }

    public function test_an_order_the_store_took_stays(): void
    {
        $order = $this->paid();
        app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, $this->manager);
        $this->assertFalse($this->mayCancel($order));
        $this->cancel($order)->assertStatus(422);
        $this->assertArrayNotHasKey('manual_refund_required', (array) Payment::where('order_id', $order->id)->sole()->payload);

        // Paid in time: accepted by the payment itself
        $inTime = $this->paid('15 22:59');
        $this->assertSame(OrderStatus::ACCEPTED, $inTime->status);
        $this->cancel($inTime)->assertStatus(422);
    }

    public function test_the_store_cannot_accept_what_the_customer_cancelled(): void
    {
        $order = $this->paid();
        $this->cancel($order)->assertOk();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'accepted'])->assertStatus(422);
        $this->assertSame(OrderStatus::CANCELED, $order->fresh()->status);
    }

    public function test_an_unpaid_order_ends_without_a_word_to_the_store_as_before(): void
    {
        $this->at('15 22:58');
        $order = $this->checkout($this->customer, 1, 'click');
        $this->assertTrue($this->mayCancel($order));
        $this->cancel($order)->assertOk();
        $this->assertSame([], $this->telegramTo('-100123'));
    }
}
