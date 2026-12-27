<?php

namespace Tests\Feature\Partner;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H1 review M2 (docs/PHASE8_PLAN.md 5.6, 6.2): `refund` and `paid_amount` of POST /staff/orders/{uuid}/status:
 * what the preview said of the money, sent back with the cancellation. Money that moved since then (a payment that
 * landed) changes nothing and answers with the new preview. Under concurrency: ExpectStatusConcurrencyTest.
 */
class ExpectRefundTest extends TestCase
{
    use CancelMatrix;
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
    }

    private function change(Order $order, array $body): TestResponse
    {
        return $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", $body);
    }

    /** The request the app sends after it showed the preview. */
    private function decided(Order $order, string $to = 'canceled'): array
    {
        $preview = $this->actingAs($this->manager, 'sanctum')->getJson("/api/v1/staff/orders/{$order->uuid}/cancel-preview?status={$to}")->assertOk()->json('data');

        return ['status' => $to, 'reason' => 'out_of_stock', 'expect_status' => $preview['status'], 'refund' => $preview['refund'], 'paid_amount' => $preview['paid_amount']];
    }

    private function lands(Order $order, string $provider = 'click'): void
    {
        $order->payments()->update(['status' => PaymentStatus::PAID->value, 'provider_transaction_id' => "{$provider}-1"]);
        $order->update(['payment_status' => PaymentStatus::PAID]);
    }

    public function test_a_payment_that_landed_after_the_preview_stops_the_cancellation(): void
    {
        $order = $this->orderWithMoney(OrderStatus::NEW, $this->moneyStates()['click, not paid'], ['order_type' => 'delivery'], 'STORE');
        $decided = $this->decided($order, 'rejected');
        $this->assertSame(['none', '0.00'], [$decided['refund'], $decided['paid_amount']]);
        $this->lands($order);
        $state = fn () => [$order->fresh()->getAttributes(), Payment::where('order_id', $order->id)->get()->map->getAttributes()->all(), $this->variant->fresh()->stock, DB::table('order_status_histories')->count(), DB::table('audit_logs')->count(), DB::table('jobs')->count()];
        $before = $state();

        $refused = $this->change($order, $decided)->assertStatus(409)->json();
        $this->assertSame(PartnerContract::response('orders.status.409.stale_refund'), $refused);
        $this->assertEquals($before, $state());

        // Decided again on what the answer showed
        $preview = $refused['data']['preview'];
        $this->change($order, ['expect_status' => $preview['status'], 'refund' => $preview['refund'], 'paid_amount' => $preview['paid_amount']] + $decided)->assertOk();
        $this->assertSame(OrderStatus::REJECTED, $order->fresh()->status);
        $this->assertTrue($order->payments()->sole()->payload['manual_refund_required']);
    }

    public function test_in_every_state_of_money_the_previews_own_words_are_taken_and_other_ones_are_not(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        foreach ($this->moneyStates() as $name => $money) {
            foreach (['STORE', 'PLATFORM'] as $owner) {
                $order = $this->orderWithMoney(OrderStatus::ACCEPTED, $money, ['order_type' => 'delivery'], $owner);
                $decided = $this->decided($order);
                $other = $decided['refund'] === 'none' ? 'manual' : 'none';
                foreach ([['refund' => $other], ['paid_amount' => bcadd($decided['paid_amount'], '0.01', 2)]] as $wrong) {
                    $refused = $this->change($order, $wrong + $decided)->assertStatus(409);
                    $this->assertSame([$decided['refund'], $decided['paid_amount']], [$refused->json('data.preview.refund'), $refused->json('data.preview.paid_amount')], $name);
                    $this->assertSame(OrderStatus::ACCEPTED, $order->fresh()->status, $name);
                }
                $this->assertSame(200, $this->change($order, $decided)->status(), "{$name}, {$owner}");
                $this->assertSame(200, $this->change($order, $decided)->status(), "{$name}, {$owner}: sent again after a lost answer");
                $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('status', 'canceled')->count());
            }
        }
    }

    public function test_each_field_is_compared_alone_and_an_empty_one_is_not(): void
    {
        $paid = fn () => $this->orderWithMoney(OrderStatus::ACCEPTED, $this->moneyStates()['click, paid'], ['order_type' => 'pickup'], 'PLATFORM');
        $cancel = ['status' => 'canceled', 'reason' => 'other'];
        $this->change($paid(), $cancel + ['refund' => 'none'])->assertStatus(409)->assertJsonPath('data.preview.refund', 'manual');
        $this->change($paid(), $cancel + ['paid_amount' => '0.00'])->assertStatus(409)->assertJsonPath('data.preview.paid_amount', '85000.00');
        foreach ([['refund' => 'manual'], ['paid_amount' => '85000'], ['paid_amount' => '85000.0'], ['refund' => null, 'paid_amount' => ''], []] as $fields) {
            $this->change($paid(), $cancel + $fields)->assertOk();
        }
        foreach ([['refund' => 'cash'], ['refund' => 7], ['paid_amount' => '-1'], ['paid_amount' => '1e3'], ['paid_amount' => '85 000'], ['paid_amount' => ['85000']], ['paid_amount' => 85000], ['paid_amount' => '99999999999999999.00']] as $bad) {
            $this->change($order = $paid(), $cancel + $bad)->assertStatus(422)->assertJsonValidationErrors((string) array_key_first($bad));
            $this->assertSame(OrderStatus::ACCEPTED, $order->fresh()->status);
        }
        // A move that gives no money back has nothing to compare
        $this->change($paid(), ['status' => 'preparing', 'refund' => 'none', 'paid_amount' => '0.00'])->assertOk();
    }

    public function test_the_status_is_told_first_and_a_refusal_before_the_money(): void
    {
        $order = $this->orderWithMoney(OrderStatus::ACCEPTED, $this->moneyStates()['click, paid'], ['order_type' => 'pickup'], 'PLATFORM');
        $wrong = ['status' => 'canceled', 'reason' => 'other', 'refund' => 'none', 'paid_amount' => '0.00'];
        $moved = $this->change($order, $wrong + ['expect_status' => 'new'])->assertStatus(409)->json('data');
        $this->assertSame(PartnerContract::response('orders.status.409.stale')['data'], $moved, 'as without the money');
        // Who may not cancel hears nothing of the money
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $body = (string) $this->actingAs($cashier, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", $wrong)->assertStatus(403)->getContent();
        $this->assertStringNotContainsString('85', $body);
        $done = $this->orderWithMoney(OrderStatus::DELIVERED, $this->moneyStates()['click, paid'], ['order_type' => 'pickup'], 'PLATFORM');
        $this->change($done, $wrong)->assertStatus(422);
        $till = $this->makeOrder(OrderStatus::ACCEPTED, ['channel' => 'pos_hall', 'order_type' => 'dine_in']);
        $this->change($till, $wrong)->assertStatus(422)->assertJsonPath('data.reason', 'pos_order');
    }
}
