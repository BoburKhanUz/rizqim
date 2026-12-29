<?php

namespace Tests\Feature\Paylov;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Jobs\RefundPaylovPayment;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Attention\AttentionCollector;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\Paylov\PaylovPayments;
use App\Services\Push\OrderPushMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\AdminOrders\AdminOrdersFixtures;
use Tests\TestCase;

/**
 * L review, D3: Paylov gives money back by itself, from the account that took it: the store and the customer are told whose.
 * When Paylov refuses for good, whoever owes it, the customer and "Bugun" hear of it, once.
 */
class PaylovRefundNewsTest extends TestCase
{
    use AdminOrdersFixtures;
    use PaylovFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpPaylov();
        config(['services.telegram.bot_token' => '1:test']);
        $this->paylovRoutes['/bot1:test/sendMessage'] = fn (Request $request) => Http::response(['ok' => true, 'result' => ['message_id' => 1]]);
        $this->manager->forceFill(['telegram_id' => '777001'])->save();
        $this->customer = $this->makeCustomer();
        $this->customer->forceFill(['telegram_id' => '555001'])->save();
        // The store's own Paylov account
        $this->store->forceFill(['payment_settings' => array_merge($this->store->payment_settings ?? [], ['paylov' => ['enabled' => true] + self::makeAccount()])])->save();
        Bus::fake([RefundPaylovPayment::class]);
    }

    #[TestWith(['STORE', "o'z Paylov hisobingizdan avtomatik qaytariladi", "ovqatxonaning Paylov hisobidan qaytariladi"])]
    #[TestWith(['PLATFORM', 'Pulni RIZQIM qaytaradi', "pul qaytariladi"])]
    public function test_the_store_and_the_customer_are_told_whose_money_goes_back(string $owner, string $store, string $customer): void
    {
        $order = $this->paid($owner, OrderStatus::DELIVERED);
        $this->refundWhole($order);

        $this->assertStringContainsString($store, $this->lastTo('777001'));
        $this->assertStringContainsString('sizdan hech narsa kerak emas', $this->lastTo('777001'));
        $this->assertSame($owner === 'PLATFORM', str_contains($this->lastTo('777001'), 'RIZQIM'));
        $this->assertStringContainsString($customer, $this->lastTo('555001'));
        $this->assertStringContainsString($customer, app(OrderPushMessages::class)->forCustomer($order->fresh())->body);
        $this->assertDoesNotMatchRegularExpression('/qaytarildi/u', $this->lastTo('555001') . $this->lastTo('777001'));
    }

    public function test_a_cancelled_order_names_the_stores_paylov_account_until_the_money_is_back(): void
    {
        $order = $this->paid('STORE', OrderStatus::NEW);
        app(OrderStatusService::class)->transition($order, OrderStatus::CANCELED, $this->manager, ['cancel_reason' => CancelReason::STORE_CLOSED]);
        $this->assertStringContainsString('ovqatxonaning Paylov hisobidan qaytariladi', $this->lastTo('555001'));

        $this->assertSame('refunded', app(PaylovPayments::class)->refund((int) Payment::where('order_id', $order->id)->sole()->id));
        $this->assertStringContainsString("To'lovingiz qaytarildi.", app(OrderPushMessages::class)->forCustomer($order->fresh())->body);
    }

    #[TestWith(['STORE', 'canceled'])]
    #[TestWith(['STORE', 'delivered'])]
    #[TestWith(['PLATFORM', 'canceled'])]
    #[TestWith(['PLATFORM', 'delivered'])]
    public function test_a_refund_paylov_refuses_for_good_is_told_once_to_everybody_it_concerns(string $owner, string $how): void
    {
        $order = $this->paid($owner, $how === 'canceled' ? OrderStatus::NEW : OrderStatus::DELIVERED);
        $how === 'canceled'
            ? app(OrderStatusService::class)->transition($order, OrderStatus::CANCELED, $this->manager, ['cancel_reason' => CancelReason::STORE_CLOSED])
            : $this->refundWhole($order);
        $payment = Payment::where('order_id', $order->id)->sole();
        $waiting = $payment->payload;
        [$store, $customer] = [$this->countTo('777001'), $this->countTo('555001')];

        $this->paylovCancelError = 'not_allowed';
        $this->assertSame('manual', app(PaylovPayments::class)->refund((int) $payment->id));

        $this->assertSame($store + ($owner === 'STORE' ? 1 : 0), $this->countTo('777001'));
        $this->assertSame($customer + 1, $this->countTo('555001'));
        if ($owner === 'STORE') {
            $this->assertStringContainsString("50 000 so'mni o'z Paylov kabinetingizdan qaytaring", $this->lastTo('777001'));
            $this->assertStringNotContainsString((string) $this->customer->phone, $this->lastTo('777001'));
        }
        $this->assertStringContainsString($owner === 'STORE' ? "50 000 so'mni ovqatxona o'z to'lov hisobidan qaytaradi" : "50 000 so'mni RIZQIM to'lagan usulingizga qaytaradi", $this->lastTo('555001'));
        $today = collect(app(AttentionCollector::class)->collect($this->makeMember(), 5))->firstWhere('kind', 'refund_owed');
        $this->assertSame([1, "/orders/{$order->uuid}"], [$today['count'] ?? 0, $today['items'][0]['href'] ?? null]);

        // Asked again, also by a run that read the payment before the flag was written: nobody hears it twice
        $flagged = $payment->fresh()->payload;
        app(PaylovPayments::class)->refund((int) $payment->id);
        $payment->fresh()->forceFill(['payload' => ['manual_refund_required' => true, 'manual_refund_flagged_at' => $flagged['manual_refund_flagged_at']] + $waiting])->save();
        app(PaylovPayments::class)->refund((int) $payment->id);
        $this->assertSame([$store + ($owner === 'STORE' ? 1 : 0), $customer + 1], [$this->countTo('777001'), $this->countTo('555001')]);
        $this->assertSame($flagged['manual_refund_flagged_at'], $payment->fresh()->payload['manual_refund_flagged_at']);
    }

    private function paid(string $owner, OrderStatus $status): Order
    {
        $order = $this->makeOrder($status === OrderStatus::DELIVERED ? OrderStatus::ON_THE_WAY : $status, ['user_id' => $this->customer->id, 'courier_id' => $this->courier->id]);
        $order = $this->payThroughPaylov($order);
        $order->update(['payment_owner' => $owner]);
        Payment::where('order_id', $order->id)->sole()->update(['merchant_scope' => Payment::merchantScopeOf($order), 'status' => PaymentStatus::PAID]);
        if ($status === OrderStatus::DELIVERED) {
            app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::DELIVERED, $this->courier);
        }

        return $order->refresh();
    }

    private function refundWhole(Order $order): void
    {
        $id = $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)), ['amount' => '50000', 'reason' => 'Kelmadi'])->assertCreated()->json('data.id');
        $this->adminJson('POST', "/refund-requests/{$id}/approve", $this->confirmedSession($this->makeMember()), ['reason' => "To'g'ri"])->assertOk();
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function to(string $chat): \Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())->filter(fn ($data) => (string) ($data['chat_id'] ?? '') === $chat)->pluck('text')->values();
    }

    private function lastTo(string $chat): string
    {
        return (string) $this->to($chat)->last();
    }

    private function countTo(string $chat): int
    {
        return $this->to($chat)->count();
    }
}
