<?php

namespace Tests\Feature\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\CancelUnpaidOnlineOrdersJob;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Audit au4 F2: the customer of an unpaid online order gets its checkout link again (POST /orders/{uuid}/payment-link)
 * until the order is cancelled as unpaid; never for a paid, cancelled or expired order, nor for somebody else's.
 */
class OrderPaymentLinkTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        config(['orders.unpaid_online_ttl_minutes' => 30]);
    }

    private function link(Order $order, ?\App\Models\User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/payment-link");
    }

    public function test_the_customer_gets_the_same_link_again_while_the_order_waits_for_payment(): void
    {
        $placed = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', [
            'store_id' => $this->store->id, 'type' => 'pickup', 'branch_id' => $this->branch->id, 'payment_method' => 'click',
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]],
        ])->assertCreated();
        $url = $placed->json('data.payment_url');
        $this->assertNotEmpty($url);
        $order = Order::where('uuid', $placed->json('data.order_uuid'))->firstOrFail();
        $this->assertSame($order->created_at->addMinutes(30)->toIso8601String(), $placed->json('data.payment_expires_at'));

        $payments = Payment::where('order_id', $order->id)->count();
        $first = $this->link($order)->assertOk()->assertJsonPath('data.payment_url', $url)->assertJsonPath('data.payment_method', 'click');
        $this->assertSame($order->created_at->addMinutes(30)->toIso8601String(), $first->json('data.expires_at'));
        // Asked twice: the same answer, nothing new written
        $this->link($order)->assertOk()->assertJsonPath('data.payment_url', $url);
        $this->assertSame($payments, Payment::where('order_id', $order->id)->count());
        $this->assertSame(OrderStatus::NEW, $order->fresh()->status);
    }

    public function test_only_the_orders_customer_gets_the_link(): void
    {
        $order = $this->checkout($this->customer, 1, 'click');

        $this->link($order, $this->makeCustomer())->assertStatus(404);
        $this->link($order, $this->owner)->assertStatus(404);
        $this->postJson('/api/v1/orders/not-a-uuid/payment-link')->assertStatus(404);
    }

    public function test_a_paid_cancelled_or_cash_order_has_no_link(): void
    {
        $paid = $this->checkout($this->customer, 1, 'click');
        $paid->update(['payment_status' => PaymentStatus::PAID->value]);
        $this->link($paid)->assertStatus(422)->assertJsonPath('data.reason', 'already_paid');

        $cash = $this->checkout($this->customer, 1, 'cash');
        $this->link($cash)->assertStatus(422)->assertJsonPath('data.reason', 'not_online_payment');

        $accepted = $this->checkout($this->customer, 1, 'click');
        $accepted->update(['status' => OrderStatus::CANCELED->value]);
        $this->link($accepted)->assertStatus(422)->assertJsonPath('data.reason', 'order_closed');
    }

    public function test_past_the_ttl_the_link_is_refused_and_the_job_cancels_the_order(): void
    {
        $order = $this->checkout($this->customer, 1, 'click');
        $order->forceFill(['created_at' => now()->subMinutes(31)])->saveQuietly();

        // Not cancelled yet (the job runs every minute), but the time to pay is over
        $this->link($order)->assertStatus(422)->assertJsonPath('data.reason', 'payment_expired');

        dispatch_sync(new CancelUnpaidOnlineOrdersJob);
        $this->assertSame(OrderStatus::CANCELED, $order->fresh()->status);
        $this->link($order->fresh())->assertStatus(422)->assertJsonPath('data.reason', 'order_closed');
    }

    public function test_a_provider_the_store_switched_off_gives_no_link(): void
    {
        $order = $this->checkout($this->customer, 1, 'click');
        $settings = $this->store->payment_settings;
        $settings['click'] = ['enabled' => false];
        $this->store->forceFill(['payment_settings' => $settings])->save();

        $this->link($order)->assertStatus(422)->assertJsonPath('data.reason', 'payment_unavailable');
    }

    /**
     * Money review: an order placed to the store's OWN account (payment_owner STORE) whose store no longer collects
     * its own payments got a link with the platform's ids, which the webhook then refuses (the order is the store's).
     */
    public function test_a_store_owned_order_gets_no_platform_link_once_the_store_stopped_collecting(): void
    {
        config(['services.click.service_id' => 'click-service', 'services.click.merchant_id' => 'click-merchant']);
        $this->store->forceFill(['payment_account_type' => 'own_account', 'payment_settings' => ['click' => ['enabled' => true, 'service_id' => '70001', 'merchant_id' => '80001', 'secret_key' => 'own-click-key']]])->save();
        $order = $this->checkout($this->customer, 1, 'click');
        $this->assertSame('STORE', $order->refresh()->payment_owner);
        $this->assertStringContainsString('service_id=70001', (string) $this->link($order)->assertOk()->json('data.payment_url'));

        // The store's own account is taken off (back to the platform's): the order is still the store's
        $this->store->forceFill(['payment_account_type' => 'platform', 'payment_settings' => []])->save();
        $this->link($order->fresh())->assertStatus(422)->assertJsonPath('data.reason', 'payment_unavailable');

        // A platform-owned order placed now still gets the platform's link
        $platform = $this->checkout($this->customer, 1, 'click');
        $this->assertSame('PLATFORM', $platform->refresh()->payment_owner);
        $this->assertStringContainsString('service_id=click-service', (string) $this->link($platform)->assertOk()->json('data.payment_url'));
    }
}
