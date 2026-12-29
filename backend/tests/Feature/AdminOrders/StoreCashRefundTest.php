<?php

namespace Tests\Feature\AdminOrders;

use App\Domain\Pos\Shifts\CashMovementType;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderLedgerReversal;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\StoreOwnRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * L wave (owner's decision): the cash of a marketplace order is in the store's till, so the store gives it back: from the
 * open shift, or, without a till, by a mark in the panel. The store and the customer are told; the sum is written once.
 */
class StoreCashRefundTest extends TestCase
{
    use AdminOrdersFixtures;
    use PosBillingFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
        config(['services.telegram.bot_token' => '1:test']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $this->manager->forceFill(['telegram_id' => '777001'])->save();
        $this->customer = $this->makeCustomer();
        $this->customer->forceFill(['telegram_id' => '555001'])->save();
    }

    public function test_the_store_and_the_customer_hear_who_gives_the_cash_back(): void
    {
        $this->store->forceFill(['phone' => '+998712000000'])->save();
        $order = $this->deliveredForCash();
        $heard = count(Http::recorded());
        $approved = $this->approvePart($order, '20000');

        $approved->assertJsonPath('data.refund_by', 'store_cash')->assertJsonPath('data.execution.refund_by', 'store_cash')
            ->assertJsonPath('message', "Tasdiqlandi. 20 000 so'mni mijozga ovqatxona naqd qaytaradi: ovqatxonaga va mijozga xabar yuborildi.");
        $store = $this->sentTo('777001', $heard);
        $customer = $this->sentTo('555001', $heard);
        $this->assertCount(1, $store);
        $this->assertStringContainsString("Mijozga 20 000 so'm naqd qaytaring", $store[0]);
        $this->assertStringContainsString("#{$order->short_code}", $store[0]);
        $this->assertCount(1, $customer);
        $this->assertStringContainsString("20 000 so'mni ovqatxona naqd qaytaradi", $customer[0]);
        $this->assertStringContainsString('+998712000000', $customer[0]);
        $this->assertSame(['refund_promised'], $this->feed($this->customer));
        $this->assertContains('refund_store_cash', $this->feed($this->manager));

        // The customer's own order and the store's detail say it until the money is back
        $this->assertSame(['refund_by' => 'store_cash', 'returned' => false], $this->customerOrder($order)['refund']);
        $this->detail($order)->assertJsonPath('data.refund_by', 'store_cash')->assertJsonPath('data.refund_returned', false)->assertJsonPath('data.refund_due', '20000.00');

        // Approving again (a lost answer) tells nobody a second time
        $heard = count(Http::recorded());
        $this->adminJson('POST', "/refund-requests/{$approved->json('data.id')}/approve", $this->boss(), ['reason' => "To'g'ri"]);
        $this->assertCount($heard, Http::recorded());
    }

    public function test_the_whole_cash_order_refunded_tells_the_customer_once(): void
    {
        $order = $this->deliveredForCash();
        $heard = count(Http::recorded());
        $this->approvePart($order, '50000')->assertJsonPath('data.execution.mode', 'order_refunded')->assertJsonPath('data.execution.refund_by', 'store_cash');

        $customer = $this->sentTo('555001', $heard);
        $this->assertCount(1, $customer);
        $this->assertStringContainsString('Pulni ovqatxona naqd qaytaradi', $customer[0]);
        $this->assertStringContainsString("Mijozga 50 000 so'm naqd qaytaring", implode("\n", $this->sentTo('777001', $heard)));
    }

    public function test_the_till_gives_it_back_from_the_open_shift_once(): void
    {
        $shift = $this->openShift('100000');
        $order = $this->deliveredForCash();
        $this->pos('GET', '/order-refunds')->assertOk()->assertJsonCount(0, 'data');
        $this->approvePart($order, '20000');
        $debt = $this->store->fresh()->debt_balance;
        $reversals = OrderLedgerReversal::where('order_id', $order->id)->count();
        $before = $this->expected($shift);

        $this->pos('GET', '/order-refunds')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_uuid', $order->uuid)->assertJsonPath('data.0.short_code', $order->short_code)->assertJsonPath('data.0.amount', '20000.00');

        $heard = count(Http::recorded());
        $key = (string) Str::uuid();
        $pay = fn (?string $with = null, string $amount = '20000.00') => $this->pos('POST', "/order-refunds/{$order->uuid}/pay", ['shift_uuid' => $shift->uuid, 'amount' => $amount], key: $with);
        $pay(null, '30000')->assertStatus(409)->assertJsonPath('data.reason', 'amount_changed')->assertJsonPath('data.amount', '20000.00');
        $pay($key)->assertOk()->assertJsonPath('data.amount', '20000.00');
        // The answer was lost and the till asks again; another person asks with a key of their own
        $pay($key)->assertOk();
        $pay()->assertStatus(409)->assertJsonPath('data.reason', 'already_returned');

        $movement = CashMovement::where('shift_id', $shift->id)->where('category', CashMovementType::ORDER_REFUND_CATEGORY)->sole();
        $this->assertSame(['cash_out', '20000.00', "#{$order->short_code}"], [$movement->type->value, (string) $movement->amount, $movement->note]);
        $this->assertSame('20000.00', $before->minus($this->expected($shift))->toString());
        $payment = Payment::where('order_id', $order->id)->sole();
        $this->assertSame(['20000.00', 'till', [$movement->uuid], 'paid'], [$payment->payload[StoreOwnRefund::MANUAL_AMOUNT], $payment->payload[StoreOwnRefund::MANUAL_VIA], $payment->payload[StoreOwnRefund::MANUAL_MOVEMENTS], $payment->status->value]);
        // The commission and the statement were changed by the approval, once
        $this->assertSame([$debt, $reversals], [$this->store->fresh()->debt_balance, OrderLedgerReversal::where('order_id', $order->id)->count()]);
        $this->assertSame(1, AuditLog::where('action', 'order.cash_refund_returned')->count());

        $this->pos('GET', '/order-refunds')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(['refund_by' => 'store_cash', 'returned' => true], $this->customerOrder($order)['refund']);
        $told = $this->sentTo('555001', $heard);
        $this->assertCount(1, $told);
        $this->assertStringContainsString('Ovqatxona pulingizni naqd qaytardi', $told[0]);

        // RIZQIM's mark after it writes nothing either; a second part is a new sum of its own
        $this->adminJson('POST', "/orders/{$order->uuid}/store-own-refund/returned", $this->boss(), ['reason' => 'Berildi'])->assertOk()->assertJsonPath('message', 'Allaqachon belgilangan: ovqatxona pulni naqd qaytargan.');
        $this->approvePart($order, '10000');
        $this->pos('GET', '/order-refunds')->assertJsonPath('data.0.amount', '10000.00');
        $pay(null, '10000')->assertOk();
        $this->assertSame('30000.00', Payment::where('order_id', $order->id)->sole()->payload[StoreOwnRefund::MANUAL_AMOUNT]);
    }

    public function test_the_till_refuses_what_it_may_not_or_cannot_pay(): void
    {
        $shift = $this->openShift('5000');
        $order = $this->deliveredForCash();
        $pay = fn (?string $token = null, array $more = []) => $this->pos('POST', "/order-refunds/{$order->uuid}/pay", $more + ['shift_uuid' => $shift->uuid, 'amount' => '20000'], $token);
        $pay()->assertStatus(409)->assertJsonPath('data.reason', 'nothing_to_return');
        $this->approvePart($order, '20000');

        $held = $this->expected($shift)->toString();
        $pay()->assertStatus(409)->assertJsonPath('data.reason', 'not_enough_cash')->assertJsonPath('data.expected_cash', $held);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->withToken($this->cashierToken)->postJson("/api/v1/pos/order-refunds/{$order->uuid}/pay", ['shift_uuid' => $shift->uuid, 'amount' => '20000'])->assertStatus(428);

        // By hand the category is not one of the cashier's: the order would still read as owing the money
        $this->pos('POST', "/shifts/{$shift->uuid}/cash-movements", ['type' => 'cash_out', 'category' => 'order_refund', 'amount' => '1000'])->assertStatus(422);

        // The till worked without the server and the shift was closed meanwhile: refused, nothing written
        $shift->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $pay()->assertStatus(409)->assertJsonPath('data.reason', 'shift_closed');
        $this->assertSame(0, CashMovement::where('category', 'order_refund')->count());
        $this->detail($order)->assertJsonPath('data.refund_due', '20000.00');
        $pay($this->pinSession($this->till, $this->waiter))->assertForbidden();
    }

    public function test_a_store_without_a_till_marks_it_by_hand_and_one_with_a_till_does_not(): void
    {
        $order = $this->deliveredForCash();
        $this->approvePart($order, '20000');
        $mark = fn (User $user) => $this->staff($user)->postJson("/api/v1/staff/orders/{$order->uuid}/cash-refunded");

        $shift = $this->openShift('100000');
        $this->detail($order)->assertJsonPath('data.can_mark_cash_refunded', false);
        $mark($this->manager)->assertStatus(409)->assertJsonPath('data.reason', 'use_till');
        $shift->forceFill(['status' => 'closed', 'closed_at' => now(), 'opened_at' => now()->subDays(8)])->save();

        $this->detail($order)->assertJsonPath('data.can_mark_cash_refunded', true);
        $mark($this->waiter)->assertForbidden();
        $stranger = $this->makeStaff(\App\Enums\UserRole::OWNER, null, $this->makeStore('begona-oshxona'));
        $mark($stranger)->assertNotFound();
        $mark($this->manager)->assertOk()->assertJsonPath('data.refund_returned', true)->assertJsonPath('data.refund_due', '0.00')->assertJsonPath('data.can_mark_cash_refunded', false);
        $mark($this->manager)->assertStatus(409)->assertJsonPath('data.reason', 'already_returned');
        $this->assertSame(0, CashMovement::where('category', 'order_refund')->count());
        $this->assertSame('store', Payment::where('order_id', $order->id)->sole()->payload[StoreOwnRefund::MANUAL_VIA]);
    }

    public function test_rizqims_mark_works_for_the_store_that_could_not(): void
    {
        $order = $this->deliveredForCash();
        $this->approvePart($order, '20000');
        $done = $this->adminJson('POST', "/orders/{$order->uuid}/store-own-refund/returned", $this->boss(), ['reason' => "Qo'ng'iroqda tasdiqladi"])->assertOk()
            ->assertJsonPath('message', 'Belgilandi: ovqatxona pulni mijozga naqd qaytardi.');
        $this->assertSame(['store_cash', true, '0.00'], [$done->json('data.payments.0.refund_by'), $done->json('data.payments.0.refund_returned'), $done->json('data.payments.0.refund_due')]);
        $audit = AuditLog::where('action', 'admin.orders.store_own_refund.returned')->sole();
        $this->assertSame(['store_cash', '20000.00'], [$audit->payload_json['refund_by'], $audit->payload_json['amount']]);
    }

    public function test_cash_given_back_for_a_cancelled_order_cannot_be_asked_for_again(): void
    {
        $order = $this->makeOrder(OrderStatus::ACCEPTED, ['user_id' => $this->customer->id, 'payment_method' => 'cash', 'order_type' => 'pickup']);
        $this->paidPayment($order, 'cash', '50000.00');
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => \App\Enums\CancelReason::cases()[0]]);
        $shift = $this->openShift('100000');
        $this->pos('POST', "/order-refunds/{$order->uuid}/pay", ['shift_uuid' => $shift->uuid, 'amount' => '50000'])->assertOk();

        $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->boss(), ['amount' => '50000', 'reason' => 'Yana'])->assertStatus(422);
    }

    private function deliveredForCash(): Order
    {
        $order = $this->makeOrder(OrderStatus::ON_THE_WAY, ['user_id' => $this->customer->id, 'courier_id' => $this->courier->id, 'payment_method' => 'cash', 'payment_owner' => 'STORE']);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '50000.00', 'status' => 'pending']); // CreateOrderAction
        app(OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, $this->courier);
        // Nobody writes the courier's or the counter's cash down as paid; the food was handed over for it all the same
        $this->assertSame('pending', Payment::where('order_id', $order->id)->sole()->status->value);

        return $order->refresh();
    }

    private function approvePart(Order $order, string $amount): TestResponse
    {
        $asked = $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)), ['amount' => $amount, 'reason' => 'Somsa kelmadi'])
            ->assertCreated()->assertJsonPath('data.refund_by', 'store_cash')->json('data');

        return $this->adminJson('POST', "/refund-requests/{$asked['id']}/approve", $this->boss(), ['reason' => "To'g'ri"])->assertOk();
    }

    private function boss(): string
    {
        return $this->confirmedSession($this->makeMember());
    }

    private function expected(PosShift $shift): \App\Support\Money
    {
        return app(ShiftReport::class)->expectedCash($shift->fresh());
    }

    private function staff(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum');
    }

    private function detail(Order $order): TestResponse
    {
        return $this->staff($this->manager)->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk();
    }

    /** @return array<string, mixed> */
    private function customerOrder(Order $order): array
    {
        return collect($this->staff($this->customer)->getJson('/api/v1/orders')->assertOk()->json('data'))->firstWhere('uuid', $order->uuid);
    }

    /** @return list<string> */
    private function sentTo(string $chat, int $after): array
    {
        return collect(Http::recorded())->slice($after)->map(fn ($pair) => $pair[0]->data())
            ->filter(fn ($data) => (string) ($data['chat_id'] ?? '') === $chat)->pluck('text')->values()->all();
    }

    /** @return list<string> the kinds of refund rows in the person's feed */
    private function feed(User $user): array
    {
        return NotificationLog::where('user_id', $user->id)->where('type', 'like', 'refund_%')->orderBy('id')->pluck('type')->all();
    }
}
