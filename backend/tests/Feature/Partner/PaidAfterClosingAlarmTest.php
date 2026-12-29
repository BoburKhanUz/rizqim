<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\AlertEngine;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentPaid;
use App\Jobs\AskStoreAtOpeningJob;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * An order paid just after closing is the store's to decide, and its customer was told from when: that is when the alarm
 * rings (AskStoreAtOpeningJob), once, by the rules of any new order. At night the store has the card and a plain push.
 */
class PaidAfterClosingAlarmTest extends TestCase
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
        Cache::flush();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse("2027-01-{$time}", 'Asia/Tashkent')->utc());
    }

    private function paidAt(string $time, string $ordered = '15 22:55'): Order
    {
        $this->at($ordered);
        $order = $this->checkout($this->customer, 1, 'click');
        $this->at($time);
        $payment = Payment::create(['order_id' => $order->id, 'provider_transaction_id' => "click-{$order->id}", 'store_id' => $order->store_id,
            'provider' => 'click', 'amount' => $order->total_price, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        $order->update(['payment_status' => PaymentStatus::PAID->value]);
        event(new PaymentPaid($payment, false));

        return $order->refresh();
    }

    /** What the scheduler runs, minute by minute, with the alarm's own steps between. */
    private function live(int $minutes): void
    {
        for ($i = 0; $i < $minutes; $i++) {
            dispatch_sync(new AskStoreAtOpeningJob);
            Artisan::call('alerts:sweep');
            $end = now()->addMinute();
            while (($next = OrderAlert::query()->ringing()->where('next_ring_at', '<=', $end)->orderBy('next_ring_at')->first()) !== null) {
                Carbon::setTestNow($next->next_ring_at->max(now()));
                app(AlertEngine::class)->step($next->id);
            }
            Carbon::setTestNow($end);
        }
    }

    /** @return list<string> the store's cards of its orders, new or waiting */
    private function cards(): array
    {
        return array_values(array_filter($this->telegramTo('-100123'), fn (string $text) => !str_starts_with($text, '⚠️')));
    }

    /** The plain push of a new order (not the alarm). */
    private function plainPushes(): int
    {
        return $this->fcmRequests()->filter(fn (Request $request) => ($request['message']['data']['type'] ?? null) === 'staff_new_order')->count();
    }

    public function test_the_alarm_rings_when_the_store_opens_and_not_at_night(): void
    {
        $this->provenPhone($this->manager);
        $this->ready($this->manager);
        $order = $this->paidAt('15 23:05');
        $this->live(15);
        $this->assertNull($this->alertOf($order), 'nobody has to answer before nine');
        $this->assertSame([1, 1, []], [count($this->cards()), $this->plainPushes(), $this->sms]);

        $this->at('16 08:58');
        $this->live(2);
        $this->assertNull($this->alertOf($order));
        $this->live(1);
        $alert = $this->alertOf($order);
        $this->assertSame([OrderAlertKind::ACCEPT, OrderAlertState::RINGING], [$alert?->kind, $alert?->state]);
        $this->assertSame('09:00', $alert->started_at->copy()->setTimezone('Asia/Tashkent')->format('H:i'));
        $this->assertNotEmpty($this->pushes('ring'));
        $this->assertCount(2, $this->cards());
        $this->assertStringContainsString("Javobingizni kutmoqda #{$order->short_code}", $this->cards()[1]);
        $this->assertSame(1, $this->plainPushes(), 'the phone that rings gets no second message');

        // Nobody answers: as with any new order
        $this->live(4);
        $this->assertCount(1, $this->reminders());
        $this->assertNotEmpty($this->sms);
        $this->live(40);
        $this->assertSame(OrderAlertState::EXPIRED, $this->alertOf($order)?->state);
        $this->assertCount(20, $this->pushes('ring'), 'one alarm of ten minutes');
        $this->assertSame([2, 1], [count($this->cards()), count($this->reminders())]);
    }

    public function test_a_store_without_the_partner_app_is_reminded_too(): void
    {
        $this->partnerApp(false);
        $this->phone($this->manager, DeviceType::WEB, 'panel');
        $this->paidAt('15 23:05');
        $this->assertSame([1, 1], [count($this->cards()), $this->plainPushes()]);
        $this->at('16 09:00');
        $this->live(30);
        $this->assertSame([2, 2], [count($this->cards()), $this->plainPushes()]);
        $this->assertSame([], $this->pushes());
    }

    public function test_an_order_that_was_answered_at_night_is_not_asked_about_again(): void
    {
        $this->ready($this->manager);
        $orders = [];
        foreach (['accepted', 'rejected', 'money back'] as $what) {
            $orders[$what] = $this->paidAt('15 23:05');
        }
        $this->setStatus($orders['accepted'], $this->manager, 'accepted')->assertOk();
        $this->setStatus($orders['rejected'], $this->manager, 'rejected', ['reason' => 'store_closed'])->assertOk();
        $orders['money back']->update(['payment_status' => PaymentStatus::PENDING->value]);
        $cards = count($this->cards());
        $this->at('16 09:00');
        $this->live(15);
        $this->assertCount($cards, $this->cards());
        $this->assertSame(0, OrderAlert::query()->count());
        $this->assertSame([], $this->pushes());
    }

    public function test_a_store_that_can_answer_at_once_is_asked_at_once_and_only_then(): void
    {
        $this->ready($this->manager);
        $this->at('15 12:00');
        $this->store->update(['is_open' => true]);
        $order = $this->checkout($this->customer, 1, 'click');
        $this->store->update(['is_open' => false]);
        $payment = Payment::create(['order_id' => $order->id, 'provider_transaction_id' => 'click-now', 'store_id' => $order->store_id,
            'provider' => 'click', 'amount' => $order->total_price, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        $order->update(['payment_status' => PaymentStatus::PAID->value]);
        event(new PaymentPaid($payment, false));
        $this->assertSame(OrderStatus::NEW, $order->refresh()->status);
        $this->assertSame(OrderAlertState::RINGING, $this->alertOf($order)?->state);
        $this->live(20);
        $this->assertCount(1, $this->cards());
        $this->assertCount(20, $this->pushes('ring'));
        $this->assertSame(1, OrderAlert::query()->count());
    }

    public function test_the_flag_switched_on_at_night_does_not_ring_before_opening(): void
    {
        $this->ready($this->manager);
        $this->partnerApp(false);
        $order = $this->paidAt('15 23:05');
        $this->partnerApp(true);
        $this->live(3);
        $this->assertNull($this->alertOf($order));
        // The scheduler was down at nine: it is asked as soon as it runs again
        $this->at('16 10:10');
        $this->live(1);
        $this->assertSame(OrderAlertState::RINGING, $this->alertOf($order)?->state);
        $this->assertCount(2, $this->cards());
    }
}
