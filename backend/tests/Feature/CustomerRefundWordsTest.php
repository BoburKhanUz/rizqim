<?php

namespace Tests\Feature;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Models\User;
use App\Services\Admin\Orders\RefundRequestService;
use App\Services\Admin\Orders\StoreOwnRefundReturned;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\StoreOwnRefund;
use App\Services\Push\OrderPushMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** L road 1, finding 7: a customer whose paid order is closed, or given back in part, hears about their money. */
class CustomerRefundWordsTest extends TestCase
{
    use RefreshDatabase;
    use OrderChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChats();
    }

    private function order(string $method, string $owner = 'PLATFORM', OrderStatus $status = OrderStatus::PREPARING, bool $paid = true): Order
    {
        $order = $this->makeOrder($status, ['payment_method' => $method, 'payment_owner' => $owner, 'payment_status' => $paid ? 'paid' : 'pending']);
        if ($paid || $method !== 'cash') {
            Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'merchant_scope' => Payment::merchantScopeOf($order), 'provider' => $method,
                'amount' => '50000.00', 'status' => $paid ? PaymentStatus::PAID : PaymentStatus::PENDING, 'paid_at' => $paid ? now() : null]);
        }

        return $order->fresh();
    }

    private function close(Order $order, OrderStatus $to = OrderStatus::CANCELED): string
    {
        app(OrderStatusService::class)->transition($order, $to, $this->manager, ['cancel_reason' => CancelReason::OUT_OF_STOCK]);

        return $this->lastIn(self::CUSTOMER_CHAT)['text'];
    }

    private function push(Order $order): string
    {
        return app(OrderPushMessages::class)->forCustomer($order->fresh())->body;
    }

    private function approve(Order $order, string $amount): OrderRefundRequest
    {
        [$asker, $approver] = [User::factory()->create(['platform_role' => PlatformRole::SUPERADMIN]), User::factory()->create(['platform_role' => PlatformRole::SUPERADMIN])];
        $service = app(RefundRequestService::class);
        $request = $service->request($order, $asker, $amount, 'Bitta taom yetmadi');
        $service->approve($request, $approver, 'Tasdiq');
        $this->assertTrue($service->approve($request->fresh(), $approver, 'Tasdiq')['replayed']);

        return $request->fresh();
    }

    /** @return array<string, mixed> the order in "Buyurtmalarim" */
    private function inTheirList(Order $order): array
    {
        $this->app['auth']->forgetGuards();

        return collect($this->actingAs($this->customer->fresh(), 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data.orders') ?? $this->getJson('/api/v1/orders')->json('data'))
            ->firstWhere('uuid', $order->uuid);
    }

    public function test_a_paid_order_the_store_cancels_or_rejects_says_the_money_comes_back(): void
    {
        $canceled = $this->order('click');
        $this->assertStringContainsString("💸 To'lovingiz qaytariladi.", $this->close($canceled));
        $this->assertSame("#{$canceled->short_code} buyurtmangiz bekor qilindi. To'lovingiz qaytariladi.", $this->push($canceled));

        $rejected = $this->order('payme', status: OrderStatus::NEW);
        $this->assertStringContainsString("💸 To'lovingiz qaytariladi.", $this->close($rejected, OrderStatus::REJECTED));
        $this->assertStringContainsString("To'lovingiz qaytariladi.", $this->push($rejected));

        $keshbek = $this->order('keshbek');
        $this->assertStringContainsString("Mablag' keshbek balansingizga qaytarildi.", $this->close($keshbek));
        $this->assertStringContainsString('keshbek balansingizga qaytarildi.', $this->push($keshbek));
    }

    public function test_the_restaurants_own_account_is_named_and_an_unpaid_order_says_nothing_of_money(): void
    {
        $own = $this->order('click', 'STORE');
        $text = $this->close($own);
        $this->assertStringContainsString('🏪 ' . StoreOwnRefund::LABEL . '.', $text);
        $this->assertStringNotContainsString("To'lovingiz", $text);
        $this->assertStringContainsString(StoreOwnRefund::LABEL, $this->push($own));

        foreach ([$this->order('cash', paid: false), $this->order('click', paid: false)] as $unpaid) {
            $this->assertDoesNotMatchRegularExpression("/pul|to'lov|qaytar/iu", $this->close($unpaid));
            $this->assertSame("#{$unpaid->short_code} buyurtmangiz bekor qilindi.", $this->push($unpaid));
        }
    }

    public function test_an_approved_part_is_told_once_in_telegram_the_feed_and_the_order(): void
    {
        $order = $this->order('click', status: OrderStatus::DELIVERED);
        $this->assertNull($this->inTheirList($order)['refund_amount']);
        $before = count($this->chat(self::CUSTOMER_CHAT));

        $this->approve($order, '20000');

        $this->assertCount($before + 1, $this->chat(self::CUSTOMER_CHAT));
        $this->assertSame("💸 Pul qaytarish tasdiqlandi\nBuyurtma #{$order->short_code}\n\n20 000 so'mni RIZQIM to'lagan usulingizga qaytaradi.", $this->lastIn(self::CUSTOMER_CHAT)['text']);
        $this->assertSame('20000.00', $this->inTheirList($order)['refund_amount']);
        $this->assertSame(['refund_promised'], NotificationLog::where('order_id', $order->id)->where('user_id', $this->customer->id)->pluck('type')->all());
        $feed = $this->getJson('/api/v1/notifications')->assertOk()->json('data.items.0');
        $this->assertStringStartsWith("Buyurtma #{$order->short_code}: pulingiz qaytariladi.", $feed['message']);

        $this->approve($order->fresh(), '5000');
        $this->assertSame('25000.00', $this->inTheirList($order)['refund_amount']);
    }

    public function test_a_part_goes_to_the_keshbek_balance_or_from_the_restaurants_account(): void
    {
        $this->approve($this->order('keshbek', status: OrderStatus::DELIVERED), '20000');
        $this->assertStringContainsString("20 000 so'm keshbek balansingizga qaytarildi.", $this->lastIn(self::CUSTOMER_CHAT)['text']);

        $this->approve($this->order('click', 'STORE', OrderStatus::DELIVERED), '20000');
        $this->assertStringContainsString("ni ovqatxona o'z to'lov hisobidan qaytaradi.", $this->lastIn(self::CUSTOMER_CHAT)['text']);
    }

    public function test_a_part_of_an_order_paid_in_cash_is_told_and_shown_too(): void
    {
        $order = $this->order('cash', status: OrderStatus::DELIVERED);
        $this->approve($order, '20000');
        $this->assertStringContainsString("20 000 so'mni ovqatxona naqd qaytaradi", $this->lastIn(self::CUSTOMER_CHAT)['text']);
        $this->assertSame('20000.00', $this->inTheirList($order)['refund_amount']);
    }

    /** The whole of a delivered order becomes `refunded`, and that is told already: not twice. */
    public function test_the_whole_of_a_delivered_order_is_told_once(): void
    {
        $order = $this->order('click', status: OrderStatus::DELIVERED);
        $before = count($this->chat(self::CUSTOMER_CHAT));
        $this->approve($order, '50000');
        $this->assertCount($before + 1, $this->chat(self::CUSTOMER_CHAT));
        $this->assertSame(OrderStatus::REFUNDED, $order->fresh()->status);
        $this->assertSame('Pul qaytariladi', app(OrderPushMessages::class)->forCustomer($order->fresh())->title);
        $this->assertNull($this->inTheirList($order)['refund_amount']);
    }

    /** L review, D5 and D6: every refund leaves one row in the feed, and it says "returned" only of money that is back */
    #[TestWith(['click', '50000', 'refund_promised', 'pulingiz qaytariladi'])]
    #[TestWith(['cash', '50000', 'refund_promised', 'pulingiz qaytariladi'])]
    #[TestWith(['keshbek', '50000', 'refund_to_balance', 'pul keshbek balansingizga qaytarildi'])]
    #[TestWith(['keshbek', '20000', 'refund_to_balance', 'pul keshbek balansingizga qaytarildi'])]
    public function test_a_refund_after_delivery_leaves_one_true_row_in_the_feed(string $method, string $amount, string $type, string $said): void
    {
        foreach ([true, false] as $telegram) {
            if (!$telegram) {
                $this->customer->forceFill(['telegram_id' => null])->save(); // the app alone: the feed is the same
            }
            $order = $this->order($method, status: OrderStatus::DELIVERED);
            $this->approve($order, $amount);
            $this->assertSame([$type], NotificationLog::where('order_id', $order->id)->where('user_id', $this->customer->id)->pluck('type')->all());
            $this->inTheirList($order);
            $this->assertStringContainsString($said, $this->getJson('/api/v1/notifications')->assertOk()->json('data.items.0.message'));
        }
    }

    /** L review, D6: the store is not told that RIZQIM will give back what is on the customer's balance already */
    public function test_the_store_hears_that_a_keshbek_part_is_back_already(): void
    {
        foreach (['20000', '50000'] as $amount) {
            $this->approve($this->order('keshbek', status: OrderStatus::DELIVERED), $amount);
            $told = collect($this->chat(self::MANAGER_CHAT))->pluck('text')->filter(fn ($text) => str_contains((string) $text, 'keshbek balansiga qaytarildi'))->last();
            $this->assertStringContainsString(number_format((int) $amount, 0, '', ' ') . " so'm mijozning keshbek balansiga qaytarildi, sizdan hech narsa kerak emas.", (string) $told);
            $this->assertStringNotContainsString('RIZQIM qaytaradi', (string) $told);
        }
    }

    /** L review, D8: cash is fetched from the store: the number to say and the store's phone, for a whole refund as for a part */
    public function test_a_whole_cash_refund_tells_the_customer_what_to_say_and_whom_to_call(): void
    {
        $this->store->forceFill(['phone' => '+998712000000'])->save();
        $order = $this->order('cash', status: OrderStatus::DELIVERED);
        $this->approve($order, '50000');
        $text = $this->lastIn(self::CUSTOMER_CHAT)['text'];
        $this->assertStringContainsString('Pulni ovqatxona naqd qaytaradi: buyurtma raqamini ayting.', $text);
        $this->assertStringContainsString('712000000', $text);
    }

    /** L review, D7: "Buyurtmalarim" says what is still to come and what is back, whoever gave it and however it was recorded */
    #[TestWith(['click', 'PLATFORM', '20000'])]
    #[TestWith(['click', 'PLATFORM', '50000'])]
    #[TestWith(['click', 'STORE', '20000'])]
    #[TestWith(['cash', 'STORE', '50000'])]
    public function test_their_order_says_what_is_still_to_come_and_what_was_given_back(string $method, string $owner, string $amount): void
    {
        $order = $this->order($method, $owner, OrderStatus::DELIVERED);
        $this->assertSame([null, null], $this->sums($order));
        $this->approve($order, $amount);
        $this->assertSame(["{$amount}.00", '0.00'], $this->sums($order));

        app(StoreOwnRefundReturned::class)->mark($order->fresh(), User::factory()->create(['platform_role' => PlatformRole::SUPERADMIN]));
        $this->assertSame(['0.00', "{$amount}.00"], $this->sums($order));
        if ($amount === '20000') {
            // A later part is on its way again, the first stays given back
            $this->approve($order->fresh(), '5000');
            $this->assertSame(['5000.00', '20000.00'], $this->sums($order));
        }
    }

    public function test_the_sums_of_a_closed_order_and_of_money_that_went_back_by_itself(): void
    {
        $keshbek = $this->order('keshbek', status: OrderStatus::DELIVERED);
        $this->approve($keshbek, '20000');
        $this->assertSame(['0.00', '20000.00'], $this->sums($keshbek));

        $closed = $this->order('click');
        $this->close($closed);
        $this->assertSame(['50000.00', '0.00'], $this->sums($closed));
        app(StoreOwnRefundReturned::class)->mark($closed->fresh(), User::factory()->create(['platform_role' => PlatformRole::SUPERADMIN]));
        $this->assertSame(['0.00', '50000.00'], $this->sums($closed));
        // The words of a message about it too, although no provider confirmed anything
        $this->assertStringContainsString("To'lovingiz qaytarildi.", $this->push($closed));
    }

    /** @return array{0: string|null, 1: string|null} */
    private function sums(Order $order): array
    {
        $listed = $this->inTheirList($order);

        return [$listed['refund_due'], $listed['refund_returned']];
    }

    /** L review, D11: rows an earlier version wrote */
    public function test_an_old_row_of_an_approved_refund_keeps_its_words(): void
    {
        $order = $this->order('click', status: OrderStatus::DELIVERED);
        NotificationLog::create(['user_id' => $this->customer->id, 'order_id' => $order->id, 'type' => 'telegram_customer_refund_approved', 'status' => 'sent', 'sent_at' => now()]);
        $this->inTheirList($order);
        $this->assertStringContainsString('pulingiz qaytariladi', $this->getJson('/api/v1/notifications')->assertOk()->json('data.items.0.message'));
    }

    public function test_an_approval_rolled_back_tells_nobody(): void
    {
        $order = $this->order('click', status: OrderStatus::DELIVERED);
        $before = count($this->chat(self::CUSTOMER_CHAT));
        try {
            DB::transaction(function () use ($order) {
                $this->approve($order, '20000');
                throw new \DomainException('undone');
            });
        } catch (\DomainException) {
        }
        $this->assertCount($before, $this->chat(self::CUSTOMER_CHAT));
    }
}
