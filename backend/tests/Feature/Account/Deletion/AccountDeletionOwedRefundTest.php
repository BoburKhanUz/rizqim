<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\HeldDeletionsSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\Paylov\PaylovPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\AdminOrders\AdminOrdersFixtures;
use Tests\TestCase;

/**
 * L review, D1: real money on its way back to a customer holds the erasure of their account whatever the order's status
 * is, and for as long as it takes: the refund of a delivered order (the whole or a part of it, from RIZQIM's or the store's
 * account or the till's cash), a refund the provider still tries, a refund request nobody decided, a paid order nobody
 * finished, a payment the provider has not confirmed. Once it is written down as given back, it holds no more.
 */
class AccountDeletionOwedRefundTest extends TestCase
{
    use AdminOrdersFixtures;
    use DeletionFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpDeletion();
        config(['services.telegram.bot_token' => '1:test']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    #[TestWith(['click', 'PLATFORM', '20000'])]
    #[TestWith(['click', 'PLATFORM', '50000'])]
    #[TestWith(['click', 'STORE', '20000'])]
    #[TestWith(['cash', 'STORE', '20000'])]
    #[TestWith(['cash', 'STORE', '50000'])]
    public function test_an_approved_refund_of_a_delivered_order_holds_the_erasure_until_it_is_given_back(string $provider, string $owner, string $amount): void
    {
        $customer = $this->smsCustomer();
        $order = $this->delivered($customer, $provider, $owner);
        $request = $this->askDeletion($customer);
        $this->approve($this->ask($order, $amount));

        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertHeld($customer, 'refund_due');
        $this->travel(60)->days(); // past every limit
        $this->assertHeld($customer, 'refund_due');
        $this->assertSame(["/orders/{$order->uuid}"], array_map(fn ($item) => $item->href, app(HeldDeletionsSource::class)->collect(5)['items']));

        $this->adminJson('POST', "/orders/{$order->uuid}/store-own-refund/returned", $this->confirmedSession($this->makeMember()), ['reason' => 'Berildi'])->assertOk();
        $this->assertLetGo();
    }

    public function test_a_refund_owed_after_delivery_refuses_the_request_in_words_that_say_why(): void
    {
        $customer = $this->smsCustomer();
        $this->approve($this->ask($this->delivered($customer, 'click', 'PLATFORM'), '20000'));

        $answer = $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($customer), ['code' => $this->liveCode($customer)])
            ->assertStatus(409)->assertJsonPath('data.reason', 'active_orders');
        $this->assertStringContainsString('qaytarilishi kerak bo\'lgan pul', $answer->json('message'));
    }

    #[TestWith([PaylovPayments::REFUND_REQUESTED])]
    #[TestWith([PaylovPayments::REFUND_RETRYING])]
    public function test_a_refund_paylov_still_tries_holds_it(string $state): void
    {
        $customer = $this->smsCustomer();
        $order = $this->delivered($customer, 'paylov', 'STORE', OrderStatus::REFUNDED);
        $payment = Payment::where('order_id', $order->id)->sole();
        $request = $this->askDeletion($customer);
        $payment->forceFill(['payload' => ['paylov' => ['refund' => ['status' => $state]]]])->save();

        $this->travelTo($request->execute_after->copy()->addDays(60));
        $this->assertHeld($customer, 'refund_due');
        // Paylov gave it back
        $payment->forceFill(['status' => PaymentStatus::REFUNDED])->save();
        $this->assertLetGo();
    }

    public function test_a_refund_request_nobody_decided_holds_it_without_a_limit(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->delivered($customer, 'click', 'PLATFORM');
        $request = $this->askDeletion($customer);
        $asked = $this->ask($order, '20000');

        $this->travelTo($request->execute_after->copy()->addDays(60));
        $this->assertHeld($customer, 'refund_due');
        $this->assertSame(["/orders/{$order->uuid}"], array_map(fn ($item) => $item->href, app(HeldDeletionsSource::class)->collect(5)['items']));

        $this->adminJson('POST', "/refund-requests/{$asked}/reject", $this->confirmedSession($this->makeMember()), ['reason' => 'Asossiz'])->assertOk();
        $this->assertLetGo();
    }

    public function test_a_paid_order_nobody_finished_holds_it_without_a_limit_and_keshbek_does_not(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->delivered($customer, 'click', 'PLATFORM');
        $keshbek = $this->smsCustomer();
        $lost = $this->delivered($keshbek, 'keshbek', 'PLATFORM');
        $request = $this->askDeletion($customer);
        $this->askDeletion($keshbek);
        // Paid after the store closed: still `new`
        DB::table('orders')->whereIn('id', [$order->id, $lost->id])->update(['status' => OrderStatus::NEW->value]);

        $this->travelTo($request->execute_after->copy()->addDays(60));
        $first = $this->runDailyJob()->result;
        // Keshbek goes with the account: its order holds for thirty days, as any unfinished one
        $this->assertSame([1, 1, 0], [$first['postponed'], $first['scheduled'], $first['erased']]);
        $this->assertHeldFor($customer, 'open_order');
        $this->travel(3)->days();
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $this->assertNotNull(User::query()->findOrFail($customer->id)->phone);

        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::DELIVERED->value]);
        $this->assertLetGo();
    }

    public function test_a_payment_paylov_has_not_confirmed_yet_holds_it(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $customer->id, 'payment_method' => 'paylov', 'payment_owner' => 'PLATFORM', 'payment_status' => 'pending']);
        $request = $this->askDeletion($customer);
        $payment = Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'merchant_scope' => Payment::merchantScopeOf($order), 'provider' => 'paylov', 'provider_transaction_id' => 'tx-1',
            'amount' => '50000.00', 'status' => PaymentStatus::PENDING, 'payload' => ['paylov' => ['state' => PaylovPayments::STATE_UNCONFIRMED]]]);

        $this->travelTo($request->execute_after->copy()->addDays(60));
        $this->assertHeld($customer, 'refund_due');
        // Settled for an order that could not take it: money to give back, although the order was never `paid`
        $payment->forceFill(['status' => PaymentStatus::PAID, 'payload' => ['paylov' => ['refund' => ['status' => PaylovPayments::REFUND_REQUESTED]]]])->save();
        $this->assertSame((int) $order->id, AccountDeletion::owedOrder((int) $customer->id)?->id);
        $payment->forceFill(['status' => PaymentStatus::REFUNDED])->save();
        $this->assertLetGo();
    }

    private function delivered(User $customer, string $provider, string $owner, OrderStatus $status = OrderStatus::DELIVERED): Order
    {
        $order = $this->makeOrder(OrderStatus::ON_THE_WAY, ['user_id' => $customer->id, 'payment_method' => $provider, 'payment_owner' => $owner, 'courier_id' => $this->courier->id]);
        if ($provider === 'cash') {
            Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '50000.00', 'status' => PaymentStatus::PENDING]);
        } else {
            $this->paidPayment($order, $provider);
        }
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::DELIVERED, $this->courier);
        if ($status !== OrderStatus::DELIVERED) {
            DB::table('orders')->where('id', $order->id)->update(['status' => $status->value]);
        }

        return $order->refresh();
    }

    private function ask(Order $order, string $amount): int
    {
        return (int) $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)), ['amount' => $amount, 'reason' => 'Somsa kelmadi'])
            ->assertCreated()->json('data.id');
    }

    private function approve(int $id): void
    {
        $this->adminJson('POST', "/refund-requests/{$id}/approve", $this->confirmedSession($this->makeMember()), ['reason' => "To'g'ri"])->assertOk();
    }

    /** The daily job holds the only request there is, and the account reads why */
    private function assertHeld(User $customer, string $reason): void
    {
        $result = $this->runDailyJob()->result;
        $this->assertSame([1, 0, 0], [$result['postponed'], $result['scheduled'], $result['erased']], json_encode($result));
        $this->assertHeldFor($customer, $reason);
    }

    private function assertHeldFor(User $customer, string $reason): void
    {
        $request = AccountDeletionRequest::query()->where('user_id', $customer->id)->sole();
        $this->assertSame(['state' => 'held', 'held_reason' => $reason], AccountDeletion::shown($request));
    }

    /** Nothing holds it any more: a new day, two days ahead, then the erasure */
    private function assertLetGo(): void
    {
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);
        $this->travel(2)->days();
        $this->travel(1)->hours();
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
    }
}
