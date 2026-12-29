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
use App\Services\Order\OrderStatusService;
use App\Services\Payment\StoreOwnRefund;
use App\Services\Push\OrderPushMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $refund = $this->approve($order, '20000');

        $this->assertCount($before + 1, $this->chat(self::CUSTOMER_CHAT));
        $this->assertSame("💸 Buyurtmangiz bo'yicha pul qaytariladi\n🆔 ID: #{$order->short_code}\n💰 Summa: 20 000 UZS", $this->lastIn(self::CUSTOMER_CHAT)['text']);
        $this->assertSame("#{$order->short_code} buyurtmangiz bo'yicha 20 000 UZS qaytariladi.", app(OrderPushMessages::class)->forRefundApproved($order, $refund)->body);
        $this->assertSame('20000.00', $this->inTheirList($order)['refund_amount']);
        $this->assertSame(['telegram_customer_refund_approved'], NotificationLog::where('order_id', $order->id)->pluck('type')->all());
        $feed = $this->getJson('/api/v1/notifications')->assertOk()->json('data.items.0');
        $this->assertSame("Buyurtmangiz #{$order->short_code} bo'yicha pul qaytarish tasdiqlandi.", $feed['message']);

        $this->approve($order->fresh(), '5000');
        $this->assertSame('25000.00', $this->inTheirList($order)['refund_amount']);
    }

    public function test_a_part_goes_to_the_keshbek_balance_or_from_the_restaurants_account(): void
    {
        $this->approve($this->order('keshbek', status: OrderStatus::DELIVERED), '20000');
        $this->assertStringContainsString("👛 Mablag' keshbek balansingizga qaytarildi.", $this->lastIn(self::CUSTOMER_CHAT)['text']);

        $this->approve($this->order('click', 'STORE', OrderStatus::DELIVERED), '20000');
        $this->assertStringContainsString('🏪 ' . StoreOwnRefund::LABEL . '.', $this->lastIn(self::CUSTOMER_CHAT)['text']);
    }

    public function test_a_part_of_an_order_paid_in_cash_is_told_and_shown_too(): void
    {
        $order = $this->order('cash', status: OrderStatus::DELIVERED);
        $this->approve($order, '20000');
        $this->assertStringContainsString('💰 Summa: 20 000 UZS', $this->lastIn(self::CUSTOMER_CHAT)['text']);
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
