<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\OrderAlertState;
use App\Enums\CancelReason;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\AskStoreAtOpeningJob;
use App\Jobs\CancelUnpaidOnlineOrdersJob;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Orders\StoreQualityService;
use App\Services\Order\CancellationReportService;
use App\Services\Order\OwnerQualityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\Feature\Paylov\PaylovFixtures;
use Tests\TestCase;

/**
 * The provider gives the money back (Payme CancelTransaction, Paylov transaction.cancel) while the paid order still
 * waits for the store. The order ends within a minute, and nobody is told that the customer did not pay in time.
 */
class MoneyBackBeforeTheStoreDecidedTest extends TestCase
{
    use AlertEngineFixtures;
    use OrderLifecycleFixtures;
    use PaylovFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
        config(['orders.unpaid_online_ttl_minutes' => 30, 'services.payme.merchant_id' => 'payme-merchant', 'services.payme.secret_key' => 'test-payme-key']);
        $this->store->update(['payment_settings' => array_replace($this->store->payment_settings, [
            'payme' => ['enabled' => true], 'paylov' => ['enabled' => true], 'working_hours' => ['open' => '09:00', 'close' => '23:00'],
        ])]);
        $this->branch->update(['open_time' => null, 'close_time' => null]);
        $this->customer->update(['telegram_id' => '5009']);
        $this->phone($this->customer, DeviceType::CUSTOMER_MOBILE, 'customer');
        $this->phone($this->manager, DeviceType::WEB, 'panel');
        Cache::flush();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse("2027-01-{$time}", 'Asia/Tashkent')->utc());
    }

    private function payme(string $method, array $params): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/payments/payme/webhook', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
            ['Authorization' => 'Basic ' . base64_encode('Paycom:test-payme-key')]);
    }

    /** Ordered at 22:58, paid by Payme at 23:03: the store decides from 09:00 on. */
    private function undecided(string $owner = 'PLATFORM'): Order
    {
        $this->at('15 22:58');
        $order = $this->checkout($this->customer, 1, 'payme');
        $order->forceFill(['payment_owner' => $owner])->save();
        $this->payme('CreateTransaction', ['id' => '65f0000000000000000000b1', 'time' => now()->getTimestampMs(), 'amount' => (int) round((float) $order->total_price * 100), 'account' => ['order_id' => $order->uuid]])
            ->assertJsonPath('result.state', 1);
        $this->at('15 23:03');
        $this->payme('PerformTransaction', ['id' => '65f0000000000000000000b1'])->assertJsonPath('result.state', 2);
        $this->assertSame([OrderStatus::NEW, PaymentStatus::PAID], [$order->refresh()->status, $order->payment_status]);

        return $order;
    }

    private function giveBack(): void
    {
        $this->payme('CancelTransaction', ['id' => '65f0000000000000000000b1', 'reason' => 5])->assertJsonPath('result.state', -2);
    }

    /** @return list<string> title and body of the plain pushes to the holder of $token */
    private function pushedTo(string $token): array
    {
        return $this->fcmRequests()->map(fn (Request $request) => $request['message'])
            ->filter(fn (array $message) => str_starts_with($message['token'], $token) && ($message['data']['type'] ?? null) !== 'order_alert')
            ->map(fn (array $message) => json_encode($message, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->values()->all();
    }

    public function test_payme_takes_the_money_back_at_night(): void
    {
        $order = $this->undecided();
        [$cards, $staff] = [count($this->telegramTo('-100123')), count($this->pushedTo('panel'))];
        $this->at('15 23:05'); // well within the time to pay: the money has come and gone, nothing is waited for
        $this->giveBack();
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);

        $order->refresh();
        $this->assertSame([OrderStatus::CANCELED, PaymentStatus::REFUNDED, CancelReason::OTHER, null], [$order->status, $order->payment_status, $order->cancel_reason, $order->cancelled_by]);
        $this->assertSame(10, (int) $this->variant->fresh()->stock);
        $told = array_slice($this->telegramTo('5009'), -1)[0];
        $this->assertStringContainsString('Payme', $told);
        $this->assertStringContainsString("To'lovingiz qaytarildi.", $told);
        $this->assertStringNotContainsString('amalga oshirilmadi', $told);
        $this->assertStringContainsString("To'lovingiz qaytarildi.", array_slice($this->pushedTo('customer'), -1)[0]);

        $store = array_slice($this->telegramTo('-100123'), $cards);
        $this->assertCount(1, $store);
        $this->assertStringContainsString("#{$order->short_code}", $store[0]);
        $this->assertStringContainsString('Payme pulni mijozga qaytardi', $store[0]);
        $this->assertStringContainsString('Tayyorlamang', $store[0]);
        $push = array_slice($this->pushedTo('panel'), $staff);
        $this->assertCount(1, $push);
        $this->assertStringContainsString('Payme pulni mijozga qaytardi', $push[0]);

        // No refund is asked of anybody: the money is back already
        $this->assertFalse(Payment::where('order_id', $order->id)->get()->contains(fn (Payment $payment) => !empty($payment->payload['manual_refund_required'])));
        $this->at('16 09:00');
        dispatch_sync(new AskStoreAtOpeningJob);
        $this->assertNull($this->alertOf($order));
    }

    public function test_the_alarm_that_rings_stops(): void
    {
        $this->ready($this->manager);
        $order = $this->undecided();
        $this->at('16 09:00');
        dispatch_sync(new AskStoreAtOpeningJob);
        $this->assertSame(OrderAlertState::RINGING, $this->alertOf($order)?->state);
        $this->giveBack();
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);
        $this->assertSame(OrderAlertState::VOID, $this->alertOf($order)?->state);
    }

    public function test_the_time_to_pay_switched_off_does_not_leave_it_waiting(): void
    {
        config(['orders.unpaid_online_ttl_minutes' => 0]);
        $order = $this->undecided();
        $unpaid = $this->makeOrder(OrderStatus::NEW, ['payment_method' => 'click', 'payment_status' => 'pending']);
        $this->giveBack();
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);
        $this->assertSame([OrderStatus::CANCELED, OrderStatus::NEW], [$order->refresh()->status, $unpaid->refresh()->status]);
    }

    public function test_paylov_takes_the_money_back(): void
    {
        Http::swap(new Factory(app('events'))); // Paylov answers for itself; the first fake would answer for it
        $this->setUpPaylov();
        $this->at('15 22:58');
        $order = $this->checkout($this->customer, 1, 'paylov');
        $order->forceFill(['payment_owner' => 'PLATFORM'])->save();
        $this->at('15 23:03');
        $txn = (string) Str::uuid();
        $this->perform($order, $txn)->assertExactJson(self::answer());
        $this->assertSame([OrderStatus::NEW, PaymentStatus::PAID], [$order->refresh()->status, $order->payment_status]);
        $this->paylovStatus = 'cancel';
        $this->cancelWebhook($order, $txn)->assertJsonPath('result.status', '0');
        $this->assertSame(PaymentStatus::PENDING, $order->refresh()->payment_status);
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);
        $this->assertSame([OrderStatus::CANCELED, PaymentStatus::REFUNDED], [$order->refresh()->status, $order->payment_status]);
        $this->assertStringContainsString("To'lovni Paylov qaytardi", (string) $order->cancel_note);
    }

    public function test_it_is_not_held_against_the_store(): void
    {
        $this->undecided();
        $this->giveBack();
        dispatch_sync(new CancelUnpaidOnlineOrdersJob);
        $this->at('15 23:10');
        $this->assertSame(0, app(StoreQualityService::class)->report($this->store->id)['stores'][0]['orders']);
        $day = CarbonImmutable::parse('2027-01-15', 'Asia/Tashkent');
        $this->assertSame(0, app(OwnerQualityService::class)->report($this->store, null, $day, $day)['orders']);
        $report = app(CancellationReportService::class)->report($this->store, null, $day, $day);
        $this->assertSame(['system'], array_column(array_filter($report['by_actor'], fn (array $row) => $row['count'] > 0), 'actor'));
    }
}
