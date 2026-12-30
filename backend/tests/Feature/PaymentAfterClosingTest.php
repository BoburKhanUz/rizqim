<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\StoreStatus;
use App\Events\PaymentPaid;
use App\Jobs\CancelUnpaidOnlineOrdersJob;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Orders\AdminOrderQuery;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Order\PaymentLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The time to pay an online order ends when the branch closes, if that comes before the usual 30 minutes. Money that
 * comes all the same (the provider's page was open) is not lost and promises nothing: the store decides.
 */
class PaymentAfterClosingTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => '123456:closing-token',
            'orders.unpaid_online_ttl_minutes' => 30,
            'services.payme.merchant_id' => 'payme-merchant',
            'services.payme.secret_key' => 'test-payme-key',
        ]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);
        $this->setUpLifecycleStore();
        $this->store->update(['telegram_admin_chat_id' => '-1005', 'payment_settings' => array_replace($this->store->payment_settings, [
            'payme' => ['enabled' => true], 'working_hours' => ['open' => '09:00', 'close' => '23:00'],
        ])]);
        $this->branch->update(['open_time' => null, 'close_time' => null]);
        $this->customer->update(['telegram_id' => '5009']);
        Cache::flush();
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse("2026-12-29 {$time}", 'Asia/Tashkent')->utc());
    }

    private function until(Order $order): ?string
    {
        return PaymentLinkService::expiresAt($order->fresh())?->copy()->setTimezone('Asia/Tashkent')->format('d H:i');
    }

    private function pay(Order $order, bool $replay = false): void
    {
        $payment = Payment::firstOrCreate(['order_id' => $order->id, 'provider_transaction_id' => "click-{$order->id}"], [
            'store_id' => $order->store_id, 'provider' => 'click', 'amount' => $order->total_price, 'status' => PaymentStatus::PAID, 'paid_at' => now(),
        ]);
        $order->update(['payment_status' => PaymentStatus::PAID->value]);
        event(new PaymentPaid($payment, $replay));
    }

    /** @return list<string> */
    private function sentTo(string $chat): array
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage') && (string) $request['chat_id'] === $chat)
            ->map(fn ($pair) => (string) $pair[0]['text'])->values()->all();
    }

    private function expire(Order $order): OrderStatus
    {
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);

        return $order->refresh()->status;
    }

    public function test_the_time_to_pay_ends_at_closing_when_that_is_sooner(): void
    {
        $this->at('15:00');
        $this->assertSame('29 15:30', $this->until($this->checkout($this->customer, 1, 'click')));
        $this->assertNull($this->until($this->checkout($this->customer, 1, 'cash')));
        $this->at('22:55');
        $late = $this->checkout($this->customer, 1, 'click');
        $this->assertSame('29 23:00', $this->until($late));
        $shown = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data');
        $this->assertStringContainsString('"payment_expires_at":"2026-12-29T18:00:00', (string) json_encode($shown), 'the customer sees until when');

        // The branch's own hours count before the store's; over midnight; round the clock
        $this->branch->update(['open_time' => '10:00:00', 'close_time' => '00:30:00']);
        $this->at('23:50');
        $this->assertSame('30 00:20', $this->until($this->checkout($this->customer, 1, 'click')));
        $this->travel(20)->minutes();
        $this->assertSame('30 00:30', $this->until($this->checkout($this->customer, 1, 'click')));
        $this->branch->update(['open_time' => '00:00:00', 'close_time' => '00:00:00']);
        $this->assertSame('30 00:40', $this->until($this->checkout($this->customer, 1, 'click')));
    }

    public function test_an_order_from_before_this_keeps_its_thirty_minutes(): void
    {
        $this->at('22:55');
        $order = $this->checkout($this->customer, 1, 'click');
        $order->forceFill(['payment_due_at' => null])->save();
        $this->assertSame('29 23:25', $this->until($order));
        $this->at('23:24');
        $this->assertSame(OrderStatus::NEW, $this->expire($order));
        $this->at('23:25');
        $this->assertSame(OrderStatus::CANCELED, $this->expire($order));
    }

    public function test_the_link_ends_at_closing_and_the_order_a_little_later(): void
    {
        $this->at('22:55');
        $order = $this->checkout($this->customer, 1, 'click');
        $this->at('23:01');
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/payment-link")->assertStatus(422)->assertJsonPath('data.reason', 'payment_expired');
        $this->assertSame(OrderStatus::NEW, $this->expire($order), 'the open payment page is waited for');
        $this->at('23:10');
        $this->assertSame(OrderStatus::CANCELED, $this->expire($order));
        $this->assertStringContainsString('23:00', (string) $order->statusHistories()->latest('id')->value('notes'));
        $this->assertSame([], $this->sentTo('-1005'));
        $this->assertSame(10, (int) $this->variant->fresh()->stock);
    }

    public function test_money_that_comes_after_closing_goes_to_the_store_to_decide(): void
    {
        $this->at('22:55');
        $order = $this->checkout($this->customer, 1, 'click');
        $this->at('23:05');
        $this->pay($order);
        $this->pay($order, true); // the provider asks again
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);
        $this->assertSame(PaymentStatus::PAID, $order->payment_status);

        $told = $this->sentTo('5009');
        $this->assertCount(1, $told);
        $this->assertStringNotContainsString('tayyorlashni boshlaydi', $told[0]);
        $this->assertStringContainsString('yopiq', $told[0]);
        $cards = $this->sentTo('-1005');
        $this->assertCount(1, $cards);
        $this->assertStringContainsString("To'langan (Click)", $cards[0]);
        $this->assertStringContainsString('yopilgandan keyin', $cards[0]);

        // Nobody's time to pay any more: neither expired nor late before the store opens again
        $this->at('23:59');
        $this->assertSame(OrderStatus::NEW, $this->expire($order));
        $late = fn () => app(AdminOrderQuery::class)->whereSla(app(AdminOrderQuery::class)->base(), OrderSla::LATE, ['accept' => 10, 'prepare' => 30, 'deliver' => 60])->pluck('orders.id')->all();
        $this->assertSame('ok', app(OrderSla::class)->current($order, null, null)['state'] ?? null);
        $this->assertSame([], $late());
        $this->travelTo(Carbon::parse('2026-12-30 09:11', 'Asia/Tashkent')->utc());
        $this->assertSame([$order->id], $late());

        // The store takes it on, and it goes on like any other
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $this->assertSame(OrderStatus::ACCEPTED, $order->refresh()->status);
    }

    public function test_a_store_closed_by_hand_meanwhile_decides_too(): void
    {
        $this->at('15:00');
        $order = $this->checkout($this->customer, 1, 'click');
        $paused = $this->checkout($this->customer, 1, 'click');
        $open = $this->checkout($this->customer, 1, 'click');
        $this->pay($open);
        $this->assertSame(OrderStatus::ACCEPTED, $open->refresh()->status);
        $this->store->update(['is_open' => false]);
        $this->pay($order);
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);
        // Open again: what the provider repeats does not accept it behind the store's back
        $this->store->update(['is_open' => true]);
        $this->pay($order, true);
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);

        $this->branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
        $this->pay($paused);
        $this->assertSame(OrderStatus::NEW, $paused->refresh()->status);
    }

    public function test_a_later_pickup_is_judged_by_its_own_time(): void
    {
        $this->at('22:55');
        $order = $this->checkout($this->customer, 1, 'click');
        $order->forceFill(['pickup_at' => Carbon::parse('2026-12-30 12:00', 'Asia/Tashkent')->utc(), 'kitchen_fire_at' => Carbon::parse('2026-12-30 11:30', 'Asia/Tashkent')->utc()])->save();
        $this->at('23:05');
        $this->pay($order);
        $this->assertSame(OrderStatus::ACCEPTED, $order->refresh()->status, 'the store is open when it is wanted');
    }

    /**
     * What the checkout would refuse at the moment the money comes: the hour is not asked for a later pickup, whether the
     * store and the branch take orders at all is.
     *
     * @return array<string, array{\Closure(self): mixed}>
     */
    public static function switchedOff(): array
    {
        return [
            'the store closed by hand' => [fn (self $test) => $test->store->update(['is_open' => false])],
            'the branch closed for a while' => [fn (self $test) => $test->branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED])],
            'the store switched off' => [fn (self $test) => $test->store->forceFill(['is_active' => false])->save()],
            'the store suspended' => [fn (self $test) => $test->store->forceFill(['status' => StoreStatus::SUSPENDED])->save()],
        ];
    }

    /** @param  \Closure(self): mixed  $switchOff */
    #[DataProvider('switchedOff')]
    public function test_a_store_or_branch_switched_off_meanwhile_promises_neither_now_nor_later(\Closure $switchOff): void
    {
        $this->at('12:00');
        $now = $this->checkout($this->customer, 1, 'click');
        $later = $this->checkout($this->customer, 1, 'click');
        $later->forceFill(['pickup_at' => Carbon::parse('2026-12-29 14:00', 'Asia/Tashkent')->utc()])->save();
        $switchOff($this);
        $this->at('12:10');
        foreach ([$now, $later] as $order) {
            $this->pay($order);
            $this->assertSame(OrderStatus::NEW, $order->refresh()->status);
            $this->assertSame('2026-12-29 07:10', $order->store_decides_from?->format('Y-m-d H:i'), 'it is asked now, not in the morning');
        }
    }

    public function test_a_later_pickup_paid_after_its_own_time_is_not_told_that_the_store_is_closed(): void
    {
        $this->at('12:00');
        $order = $this->pickup($this->checkout($this->customer, 1, 'click'), '12:20');
        $this->at('12:22');
        $this->pay($order);
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);
        [$told] = $this->sentTo('5009');
        $this->assertStringNotContainsString('yopiq', $told, 'the store works from nine to eleven at night');
        $this->assertStringContainsString("Olib ketish vaqti (12:20) o'tib ketdi", $told);
        $this->assertStringContainsString('pulingiz qaytariladi', $told);
        [$card] = $this->sentTo('-1005');
        $this->assertStringNotContainsString('yopilgandan keyin', $card);
        $this->assertStringContainsString("Olib ketish vaqti o'tgandan keyin to'landi", $card);
    }

    public function test_a_later_pickup_the_store_cannot_answer_is_told_why(): void
    {
        // Its time went by and the hours are over too: the customer waits for the morning
        $this->at('22:40');
        $missed = $this->pickup($this->checkout($this->customer, 1, 'click'), '22:59');
        $this->at('23:05');
        $this->pay($missed);
        $this->assertStringContainsString("Restoran hozir yopiq, 09:00 da ochiladi", $this->sentTo('5009')[0]);
        $this->assertStringContainsString("Olib ketish vaqti o'tgandan keyin to'landi", $this->sentTo('-1005')[0]);

        // Its time is still to come, the store was closed by hand
        $this->travelTo(Carbon::parse('2026-12-30 12:00', 'Asia/Tashkent')->utc());
        $paused = $this->checkout($this->customer, 1, 'click');
        $paused->forceFill(['pickup_at' => Carbon::parse('2026-12-30 14:00', 'Asia/Tashkent')->utc()])->save();
        $this->store->update(['is_open' => false]);
        $this->pay($paused);
        $this->assertStringContainsString("Restoran hozir yopiq. ", $this->sentTo('5009')[1]);
        $this->assertStringContainsString('yopilgandan keyin', $this->sentTo('-1005')[1]);
    }

    /** The earliest pickup a checkout gives is 20 minutes away, sooner than the 30 minutes to pay. */
    private function pickup(Order $order, string $time): Order
    {
        $at = Carbon::parse("2026-12-29 {$time}", 'Asia/Tashkent')->utc();
        $order->forceFill(['pickup_at' => $at, 'payment_due_at' => $at])->save();

        return $order;
    }

    public function test_payme_in_two_steps_over_the_closing(): void
    {
        $this->at('22:58');
        $order = $this->checkout($this->customer, 1, 'payme');
        $rpc = fn (string $method, array $params) => $this->postJson('/api/v1/payments/payme/webhook', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
            ['Authorization' => 'Basic ' . base64_encode('Paycom:test-payme-key')]);
        $tiyin = (int) round((float) $order->total_price * 100);
        $create = fn (string $id) => $rpc('CreateTransaction', ['id' => $id, 'time' => now()->getTimestampMs(), 'amount' => $tiyin, 'account' => ['order_id' => $order->uuid]]);
        $create('65f0000000000000000000a1')->assertJsonPath('result.state', 1);
        $this->at('23:02');
        $this->assertSame(OrderStatus::NEW, $this->expire($order));
        $rpc('PerformTransaction', ['id' => '65f0000000000000000000a1'])->assertJsonPath('result.state', 2);
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);
        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertCount(1, $this->sentTo('-1005'));

        // The order ended first: the second step takes no money
        $this->travelTo(Carbon::parse('2026-12-30 22:58', 'Asia/Tashkent')->utc());
        $order = $this->checkout($this->customer, 1, 'payme');
        $create = $rpc('CreateTransaction', ['id' => '65f0000000000000000000a2', 'time' => now()->getTimestampMs(), 'amount' => $tiyin, 'account' => ['order_id' => $order->uuid]]);
        $create->assertJsonPath('result.state', 1);
        $this->travelTo(Carbon::parse('2026-12-30 23:10', 'Asia/Tashkent')->utc());
        $this->assertSame(OrderStatus::CANCELED, $this->expire($order));
        $rpc('PerformTransaction', ['id' => '65f0000000000000000000a2'])->assertJsonPath('error.code', -31008);
        $this->assertNotSame(PaymentStatus::PAID, $order->refresh()->payment_status);
        $this->assertCount(1, $this->sentTo('-1005'), 'nothing of an order nobody paid');
    }
}
