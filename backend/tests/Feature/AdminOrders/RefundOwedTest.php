<?php

namespace Tests\Feature\AdminOrders;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Admin\Attention\AttentionCollector;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\StoreOwnRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * L wave: the money of a paid order that was rejected or cancelled, until somebody recorded that it went back: once, by a
 * member with a step-up, on the store's account and on RIZQIM's; then nothing of it holds the customer's account.
 */
class RefundOwedTest extends TestCase
{
    use AdminOrdersFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        config(['services.telegram.bot_token' => '1:test']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $this->customer = $this->makeCustomer();
        $this->customer->forceFill(['telegram_id' => '555001'])->save();
    }

    #[TestWith(['STORE', 'Belgilandi: ovqatxona pulni mijozga qaytardi.', 'Ovqatxona pulingizni qaytardi'])]
    #[TestWith(['PLATFORM', 'Belgilandi: RIZQIM pulni mijozga qaytardi.', 'RIZQIM pulingizni qaytardi'])]
    public function test_the_account_is_let_go_once_the_money_was_returned(string $owner, string $said, string $heard): void
    {
        $order = $this->rejected($owner);
        $this->assertSame((int) $order->id, AccountDeletion::owedOrder((int) $this->customer->id)?->id);

        $asked = $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)), ['amount' => '50000', 'reason' => 'Rad etilgan'])->assertCreated()->json('data');
        $member = $this->makeMember();
        $boss = $this->confirmedSession($member);
        $this->adminJson('POST', "/refund-requests/{$asked['id']}/approve", $boss, ['reason' => 'Kabinetda qaytarildi'])->assertOk();
        // Promised is not returned: still held
        $this->assertNotNull(AccountDeletion::owedOrder((int) $this->customer->id));

        $this->mark($order, $boss)->assertOk()->assertJsonPath('message', $said)->assertJsonPath('data.actions.can_mark_store_refunded', false)
            ->assertJsonPath('data.payments.0.refund_due', '0.00')->assertJsonPath('data.payments.0.refunded_manually.amount', '50000.00');
        $this->assertNull(AccountDeletion::owedOrder((int) $this->customer->id));
        $this->assertStringContainsString($heard, $this->lastTo('555001'));

        // Never twice: a second mark changes nothing, the money cannot be asked for again
        $payment = Payment::where('order_id', $order->id)->sole();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame('50000.00', $payment->payload[StoreOwnRefund::MANUAL_AMOUNT]);
        $count = count(Http::recorded());
        $this->mark($order, $boss)->assertOk();
        $this->assertSame($payment->payload, $payment->fresh()->payload);
        $this->assertCount($count, Http::recorded());
        $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $boss, ['amount' => '50000', 'reason' => 'Yana'])->assertStatus(422);

        $audit = AuditLog::where('action', 'admin.orders.store_own_refund.returned')->orderBy('id')->firstOrFail();
        $this->assertSame([(int) $member->id, '50000.00', false], [(int) $audit->user_id, $audit->payload_json['amount'], $audit->payload_json['replayed']]);
    }

    public function test_a_part_returned_does_not_let_the_account_go(): void
    {
        $order = $this->rejected('PLATFORM');
        Payment::where('order_id', $order->id)->sole()->update(['amount' => '30000']);
        $second = $this->paidPayment($order, 'click', '20000.00');
        $boss = $this->confirmedSession($this->makeMember());
        $this->mark($order, $boss)->assertOk();

        // The second payment came after the rejection and nobody decided or returned it
        $this->assertFalse(StoreOwnRefund::returned($second->fresh()));
        $this->assertNotNull(AccountDeletion::owedOrder((int) $this->customer->id));
    }

    public function test_the_mark_of_rizqims_money_needs_a_step_up_and_the_permission(): void
    {
        $order = $this->rejected('PLATFORM');
        $this->mark($order, $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)))->assertForbidden();
        $this->mark($order, $this->signIn($this->makeMember()))->assertForbidden();
        $this->assertNull(Payment::where('order_id', $order->id)->sole()->payload[StoreOwnRefund::MANUAL_BY] ?? null);
    }

    #[TestWith(['click', 'PLATFORM', 'Pulni RIZQIM qaytaradi'])]
    #[TestWith(['click', 'STORE', "Pulni ovqatxona o'z hisobidan qaytaradi"])]
    #[TestWith(['cash', 'PLATFORM', 'Pulni ovqatxona naqd qaytaradi'])]
    public function test_a_rejected_paid_order_is_work_for_today_until_the_money_is_back(string $provider, string $owner, string $who): void
    {
        $member = $this->makeMember();
        $this->assertNull($this->owedToday($member));
        $order = $this->rejected($owner, $provider);
        // Nothing to give back: rejected before it was paid
        $unpaid = $this->makeOrder(OrderStatus::NEW, ['user_id' => $this->customer->id, 'payment_method' => 'click', 'payment_owner' => $owner]);
        app(OrderStatusService::class)->transition($unpaid, OrderStatus::REJECTED, $this->manager, ['cancel_reason' => CancelReason::cases()[0]]);
        $this->travel(3)->days();

        $group = $this->owedToday($member);
        $this->assertSame([1, 'critical'], [$group['count'], $group['severity']]);
        $this->assertSame("/orders/{$order->uuid}", $group['items'][0]['href']);
        $this->assertStringContainsString("50 000 so'm", $group['items'][0]['subtitle']);
        $this->assertStringContainsString($who, $group['items'][0]['subtitle']);

        // Asking and approving does not give the money back: the mark does
        $boss = $this->confirmedSession($member);
        $this->mark($order, $boss)->assertOk();
        $this->assertNull($this->owedToday($member));
    }

    public function test_the_providers_own_cancel_takes_it_off_the_list(): void
    {
        $member = $this->makeMember();
        $order = $this->rejected('PLATFORM');
        $this->assertNotNull($this->owedToday($member));
        Payment::where('order_id', $order->id)->sole()->update(['status' => PaymentStatus::REFUNDED]);
        $order->update(['payment_status' => PaymentStatus::REFUNDED->value]);
        $this->assertNull($this->owedToday($member));
    }

    /** L review, D2: a delivered order keeps its status when a part goes back, and the whole of it makes it `refunded` */
    #[TestWith(['click', 'PLATFORM', '20000', 'Pulni RIZQIM qaytaradi'])]
    #[TestWith(['click', 'PLATFORM', '50000', 'Pulni RIZQIM qaytaradi'])]
    #[TestWith(['click', 'STORE', '20000', "Pulni ovqatxona o'z hisobidan qaytaradi"])]
    #[TestWith(['cash', 'PLATFORM', '20000', 'Pulni ovqatxona naqd qaytaradi'])]
    #[TestWith(['cash', 'PLATFORM', '50000', 'Pulni ovqatxona naqd qaytaradi'])]
    public function test_a_refund_approved_after_delivery_is_work_for_today_with_the_sum_still_owed(string $provider, string $owner, string $amount, string $who): void
    {
        $member = $this->makeMember();
        $order = $this->makeOrder(OrderStatus::ON_THE_WAY, ['user_id' => $this->customer->id, 'payment_method' => $provider, 'payment_owner' => $owner, 'courier_id' => $this->courier->id]);
        $this->paidPayment($order, $provider);
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::DELIVERED, $this->courier);
        $this->travel(5)->days();
        $asked = $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)), ['amount' => $amount, 'reason' => 'Somsa kelmadi'])->assertCreated()->json('data');
        $this->assertNull($this->owedToday($member)); // asked for, not decided
        $boss = $this->confirmedSession($member);
        $this->adminJson('POST', "/refund-requests/{$asked['id']}/approve", $boss, ['reason' => "To'g'ri"])->assertOk();
        $approved = now();
        $this->travel(10)->days();

        $group = $this->owedToday($member);
        $this->assertSame([1, "/orders/{$order->uuid}"], [$group['count'] ?? 0, $group['items'][0]['href'] ?? null]);
        $this->assertStringContainsString(number_format((int) $amount, 0, '', ' ') . " so'm", $group['items'][0]['subtitle']);
        $this->assertStringContainsString($who, $group['items'][0]['subtitle']);
        // Since the approval, not since the order
        $this->assertTrue($approved->isSameDay(\Illuminate\Support\Carbon::parse($group['items'][0]['since'])));

        $this->mark($order, $this->confirmedSession($member))->assertOk();
        $this->assertNull($this->owedToday($member));
    }

    /** Paylov's cancel failed for good after delivery: a part of it was approved, all of the payment is flagged */
    public function test_a_payment_paylov_could_not_give_back_after_delivery_is_work_for_today(): void
    {
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $this->customer->id, 'payment_method' => 'paylov', 'payment_owner' => 'STORE']);
        $this->paidPayment($order, 'paylov', '50000.00', ['manual_refund_required' => true, 'manual_refund_reason' => 'paylov_cancel_failed', 'manual_refund_flagged_at' => now()->toIso8601String()]);
        $this->assertSame(1, $this->owedToday($this->makeMember())['count'] ?? 0);
    }

    /** @return array<string, mixed>|null */
    private function owedToday(User $member): ?array
    {
        return collect(app(AttentionCollector::class)->collect($member, 5))->firstWhere('kind', 'refund_owed');
    }

    private function rejected(string $owner, string $provider = 'click'): Order
    {
        $order = $this->makeOrder(OrderStatus::NEW, ['user_id' => $this->customer->id, 'payment_method' => $provider, 'payment_owner' => $owner]);
        $this->paidPayment($order, $provider, (string) $order->total_price);

        return app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::REJECTED, $this->manager, ['cancel_reason' => CancelReason::cases()[0]])->order;
    }

    private function mark(Order $order, string $token): \Illuminate\Testing\TestResponse
    {
        return $this->adminJson('POST', "/orders/{$order->uuid}/store-own-refund/returned", $token, ['reason' => 'Kabinetda tekshirildi']);
    }

    private function lastTo(string $chat): string
    {
        return (string) collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())->filter(fn ($data) => (string) ($data['chat_id'] ?? '') === $chat)->pluck('text')->last();
    }
}
