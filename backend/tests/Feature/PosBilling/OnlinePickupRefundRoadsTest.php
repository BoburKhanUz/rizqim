<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Pos\Billing\TillMoney;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\StoreOwnRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * Review LR, E2: money a till took for an online pickup has one road back, the till's refund on its bill (RefundService);
 * RIZQIM's approval and every mark "by hand" are refused while the till holds it and after it paid, so it is never given
 * back twice (TillMoney).
 */
class OnlinePickupRefundRoadsTest extends TestCase
{
    use AdminFixtures;
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->at('2026-12-14 12:05:00');
    }

    private function pickup(OrderStatus $status = OrderStatus::READY): Order
    {
        $order = $this->orderWithItems($status, [
            'channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'total_price' => '226000', 'subtotal' => '226000', 'commission_amount' => '22600', 'commission_rate' => '10',
        ]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '226000', 'status' => 'pending']);

        return $order->refresh();
    }

    private function take(Order $order): Payment
    {
        $uuid = (string) $this->bill($order->refresh())->assertCreated()->json('data.bills.0.uuid');
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '226000']])->assertOk();

        return Payment::where('bill_id', OrderBill::where('uuid', $uuid)->value('id'))->sole();
    }

    private function to(Order $order, OrderStatus $status): void
    {
        app(OrderStatusService::class)->transition($order->refresh(), $status, $this->manager, $status === OrderStatus::CANCELED ? ['cancel_reason' => 'other'] : []);
    }

    private function refund(Payment $payment, string $amount, ?string $key = null, ?string $token = null): TestResponse
    {
        return $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount, 'reason' => 'Taom sovuq', 'approval_token' => $token ?? $this->approval('pos.refund')], null, $key);
    }

    private function ask(Order $order, string $amount): TestResponse
    {
        return $this->asPlatform(fn () => $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR)), ['amount' => $amount, 'reason' => 'Taom sovuq']));
    }

    private function approve(int $request): TestResponse
    {
        return $this->asPlatform(fn () => $this->adminJson('POST', "/refund-requests/{$request}/approve", $this->confirmedSession($this->makeMember()), ['reason' => "To'g'ri"]));
    }

    private function platformMark(Order $order): TestResponse
    {
        return $this->asPlatform(fn () => $this->adminJson('POST', "/orders/{$order->uuid}/store-own-refund/returned", $this->confirmedSession($this->makeMember()), ['reason' => 'Berildi']));
    }

    private function storeMark(Order $order): TestResponse
    {
        return $this->asPlatform(fn () => $this->flushHeaders()->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/cash-refunded"));
    }

    private function payFromList(Order $order, PosShift $shift, string $amount): TestResponse
    {
        return $this->pos('POST', "/order-refunds/{$order->uuid}/pay", ['shift_uuid' => $shift->uuid, 'amount' => $amount, 'approval_token' => $this->approval('pos.refund')]);
    }

    private function asPlatform(callable $ask): TestResponse
    {
        $this->app['auth']->forgetGuards();
        try {
            return $ask();
        } finally {
            $this->app['auth']->forgetGuards();
        }
    }

    private function drawer(PosShift $shift): string
    {
        return app(ShiftReport::class)->build($shift->refresh())['cash']['expected'];
    }

    public function test_a_request_asked_before_the_till_took_the_money_is_not_approved_after_it(): void
    {
        foreach (['226000', '50000'] as $amount) {
            PosShift::query()->update(['status' => 'closed', 'closed_at' => now()]);
            $shift = $this->openShift('500000');
            $order = $this->pickup();
            $this->to($order, OrderStatus::DELIVERED);
            $id = (int) $this->ask($order, $amount)->assertCreated()->json('data.id');
            $payment = $this->take($order);

            $this->approve($id)->assertStatus(422)->assertJsonPath('data.reason', 'till_money')->assertJsonPath('message', TillMoney::GIVEN_BACK_BY . " So'rovni rad eting.");
            $this->assertSame([OrderRefundRequest::PENDING, OrderStatus::DELIVERED], [OrderRefundRequest::findOrFail($id)->status, $order->refresh()->status]);
            // No second debt: nothing in the till's list, no mark by hand
            $this->pos('GET', '/order-refunds')->assertOk()->assertJsonCount(0, 'data');
            $this->assertContains($this->payFromList($order, $shift, $amount)->status(), [409]);
            $this->platformMark($order)->assertStatus(422);
            $this->storeMark($order)->assertStatus(409);

            // The till's refund, once: the same request again is the same refund
            [$key, $token] = [(string) Str::uuid(), $this->approval('pos.refund')];
            $first = $this->refund($payment, '226000', $key, $token)->assertCreated();
            $this->refund($payment, '226000', $key, $token)->assertCreated()->assertJsonPath('data.uuid', $first->json('data.uuid'));
            $this->refund($payment, '1000')->assertStatus(422)->assertJsonPath('data.left', '0.00');
            $this->assertSame('500000.00', $this->drawer($shift));

            // Paid back: the request has nothing left to approve, and nobody marks it a second time
            $this->approve($id)->assertStatus(422)->assertJsonPath('data.reason', 'amount_exceeds_refundable');
            $this->platformMark($order)->assertStatus(422);
            $this->storeMark($order)->assertStatus(409);
            $this->assertSame(1, PosRefund::where('order_id', $order->id)->count());
            $this->assertSame(0, CashMovement::where('category', 'order_refund')->count());
        }
    }

    public function test_the_till_takes_no_money_for_a_bill_once_a_refund_of_the_order_was_approved(): void
    {
        foreach (['226000', '50000'] as $amount) {
            PosShift::query()->update(['status' => 'closed', 'closed_at' => now()]);
            $shift = $this->openShift('500000');
            $order = $this->pickup();
            $this->to($order, OrderStatus::DELIVERED);
            $id = (int) $this->ask($order, $amount)->assertCreated()->json('data.id');
            $bill = (string) $this->bill($order->refresh())->assertCreated()->json('data.bills.0.uuid');
            $this->approve($id)->assertOk();

            $this->pay($bill, [['tender' => 'cash', 'amount' => '226000']])->assertStatus(409)->assertJsonPath('data.reason', 'order_closed');
            $this->assertSame('500000.00', $this->drawer($shift));
            $this->pos('GET', '/order-refunds')->assertOk()->assertJsonPath('data.0.amount', "{$amount}.00");
            $this->payFromList($order, $shift, $amount)->assertOk();
        }
    }

    /** An approval of before this change: its share lies on the till's payment. It is given back at the till, on the bill. */
    public function test_a_share_approved_earlier_on_the_tills_payment_is_given_back_on_the_bill_only(): void
    {
        $shift = $this->openShift('500000');
        $order = $this->pickup();
        $payment = $this->take($order);
        $this->to($order, OrderStatus::DELIVERED);
        $payment->update(['payload' => ['manual_refund_approved' => [['refund_request_id' => 1, 'amount' => '50000.00', 'approved_at' => now()->toIso8601String()]]]]);

        $this->payFromList($order, $shift, '50000')->assertStatus(409)->assertJsonPath('data.reason', 'till_money')
            ->assertJsonPath('message', TillMoney::GIVEN_BACK_BY . " #{$order->short_code} buyurtmasini raqami bilan toping va «Pulni qaytarish»ni bosing.");
        $this->storeMark($order)->assertStatus(409)->assertJsonPath('data.reason', 'till_money');
        $this->platformMark($order)->assertStatus(422)->assertJsonPath('data.reason', 'till_money')->assertJsonPath('data.amount', '50000.00')
            ->assertJsonPath('message', TillMoney::GIVEN_BACK_BY . " Qaytariladigan summa: 50 000 so'm. Ovqatxonaga ayting: kassada #{$order->short_code} buyurtmasini raqami bilan topib, «Pulni qaytarish»ni bossin.");
        $this->asPlatform(fn () => $this->adminJson('POST', '/orders/refunds-owed/settled-earlier', $this->confirmedSession($this->makeMember()), ['reason' => 'Avval qaytarilgan', 'orders' => [['uuid' => $order->uuid, 'amount' => '50000.00']]]))
            ->assertOk()->assertJsonPath('data.skipped.0.reason', 'till_money');
        $this->assertArrayNotHasKey(StoreOwnRefund::MANUAL_BY, $payment->refresh()->payload);
        $this->assertSame((int) $order->id, AccountDeletion::owedOrder((int) $order->user_id)?->id);
        $this->refund($payment, '50000')->assertCreated();
        $this->assertNull(AccountDeletion::owedOrder((int) $order->user_id), 'the till gave the share back');
        $this->assertSame('676000.00', $this->drawer($shift));
        $this->pos('GET', '/order-refunds')->assertOk()->assertJsonCount(0, 'data');
    }

    /** Review G (G4): nobody approved a refund of it; "ask for one first" would send the member to a request that is refused too. */
    public function test_a_mark_of_money_the_till_holds_says_so_when_no_refund_was_approved(): void
    {
        $shift = $this->openShift('500000');
        $order = $this->pickup();
        $payment = $this->take($order);
        $told = fn (string $sum) => TillMoney::GIVEN_BACK_BY . " {$sum} so'm. Ovqatxonaga ayting: kassada #{$order->short_code} buyurtmasini raqami bilan topib, «Pulni qaytarish»ni bossin.";

        // Still being cooked: nothing is owed, the money is in the till
        $this->platformMark($order)->assertStatus(422)->assertJsonPath('code', 'till_money')->assertJsonPath('data.amount', '226000.00')->assertJsonPath('message', $told('Kassadagi summa: 226 000'));
        $this->to($order, OrderStatus::CANCELED);
        $this->refund($payment, '100000')->assertCreated();
        $this->platformMark($order)->assertStatus(422)->assertJsonPath('code', 'till_money')->assertJsonPath('data.amount', '126000.00')->assertJsonPath('message', $told('Qaytariladigan summa: 126 000'));
        $this->asPlatform(fn () => $this->adminJson('POST', '/orders/refunds-owed/settled-earlier', $this->confirmedSession($this->makeMember()), ['reason' => 'Avval qaytarilgan', 'orders' => [['uuid' => $order->uuid, 'amount' => '126000.00']]]))
            ->assertOk()->assertJsonPath('data.skipped.0.reason', 'till_money');
        $this->assertSame('626000.00', $this->drawer($shift));

        // All of it back: there is nothing a till holds, and nothing to mark
        $this->refund($payment, '126000')->assertCreated();
        $this->platformMark($order)->assertStatus(422)->assertJsonPath('code', 'no_approved_refund');
    }

    /** A mark by hand of before this change: the money went back once already, so the till gives back only the rest. */
    public function test_what_was_marked_by_hand_earlier_is_not_given_back_again_by_the_till(): void
    {
        $this->openShift('500000');
        $order = $this->pickup();
        $payment = $this->take($order);
        $this->to($order, OrderStatus::DELIVERED);
        $payment->update(['payload' => [
            'manual_refund_approved' => [['refund_request_id' => 1, 'amount' => '50000.00', 'approved_at' => now()->toIso8601String()]],
            StoreOwnRefund::MANUAL_BY => $this->manager->id, StoreOwnRefund::MANUAL_AMOUNT => '50000.00', StoreOwnRefund::MANUAL_COVERS => 1, StoreOwnRefund::SETTLED => true,
        ]]);

        $this->refund($payment, '226000')->assertStatus(422)->assertJsonPath('data.reason', 'refund_exceeds_payment')->assertJsonPath('data.left', '176000.00');
        $this->refund($payment, '176000')->assertCreated();
        // Nothing is left of it: the payment and the order are given back
        $this->assertSame([PaymentStatus::REFUNDED, PaymentStatus::REFUNDED], [$payment->refresh()->status, $order->refresh()->payment_status]);
    }
}
