<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceRefund;
use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Enums\PaymentStatus;
use App\Jobs\SubmitClickFiscalData;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Wave F step C1: who is asked for the receipt follows the order's stored route and nothing else. With the master
 * switch off (or for an order of the provider route, or one from before the column) Click and Payme get exactly what
 * they got before this wave and nothing of RIZQIM's own is queued; for an order of the OFD route the providers get
 * nothing and RIZQIM's job is queued instead.
 */
class OfdRouteProviderPathsTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    private function providerOrder(string $method): Order
    {
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $order = $this->checkout($this->customer, 2, $method);
        $this->assertSame(MarketplaceFiscalRoute::PAYMENT_PROVIDER, $order->fresh()->fiscal_route);

        return $order;
    }

    public function test_with_the_switch_off_click_gets_its_items_job_and_nothing_of_ours_is_queued(): void
    {
        $order = $this->providerOrder('click');
        Queue::fake();

        $this->completeClick($order)->assertExactJson([
            'click_trans_id' => '1946296773', 'merchant_trans_id' => $order->uuid, 'merchant_confirm_id' => $order->id, 'error' => 0, 'error_note' => 'Success',
        ]);

        Queue::assertPushed(SubmitClickFiscalData::class, fn (SubmitClickFiscalData $job) => $job->paymentId === $this->clickPayment()->id);
        Queue::assertPushed(SubmitClickFiscalData::class, 1);
        Queue::assertNotPushed(IssueOfdMarketplaceReceipt::class);
        $this->assertArrayNotHasKey('fiscal', $this->clickPayment()->payload ?? []);
        Http::assertNothingSent();
    }

    public function test_an_order_of_the_provider_route_and_one_from_before_the_column_keep_clicks_path_with_the_switch_on(): void
    {
        $routed = $this->providerOrder('click');
        $legacy = $this->providerOrder('click');
        DB::table('orders')->where('id', $legacy->id)->update(['fiscal_route' => null]);
        config(['fiscal.ofd_marketplace.enabled' => true]);
        Queue::fake();

        $this->completeClick($routed, '1946296773')->assertJsonPath('error', 0);
        $this->completeClick($legacy, '1946296774')->assertJsonPath('error', 0);

        Queue::assertPushed(SubmitClickFiscalData::class, 2);
        Queue::assertNotPushed(IssueOfdMarketplaceReceipt::class);
    }

    public function test_for_an_order_of_the_ofd_route_click_is_sent_nothing_and_our_job_is_queued(): void
    {
        $order = $this->ofdOrder('click');
        Queue::fake();

        $this->completeClick($order)->assertExactJson([
            'click_trans_id' => '1946296773', 'merchant_trans_id' => $order->uuid, 'merchant_confirm_id' => $order->id, 'error' => 0, 'error_note' => 'Success',
        ]);

        Queue::assertNotPushed(SubmitClickFiscalData::class);
        Queue::assertPushed(IssueOfdMarketplaceReceipt::class, fn (IssueOfdMarketplaceReceipt $job) => $job->paymentId === $this->clickPayment()->id);
        Queue::assertPushed(IssueOfdMarketplaceReceipt::class, 1);
        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);

        // A Click job left in the queue by an older release does nothing for this order
        Http::fake(['api.click.uz/*' => Http::response(['error_code' => 0])]);
        app()->call([new SubmitClickFiscalData($this->clickPayment()->id), 'handle']);
        $this->assertSame(0, $this->clickHttpSent());
    }

    public function test_paymes_answers_for_a_provider_route_order_are_what_they_were(): void
    {
        // The platform's cashbox: no detail (Payme cannot name the restaurant), as before this wave
        $platform = $this->providerOrder('payme');
        // The store's own cashbox: the detail with the store's lines, as before
        $this->store->forceFill([
            'payment_account_type' => 'own_account',
            'payment_settings' => array_merge($this->store->payment_settings, ['payme' => ['enabled' => true, 'merchant_id' => 'own-cashbox', 'secret_key' => 'store_payme_key']]),
        ])->save();
        config(['fiscal.ofd_marketplace.enabled' => true]);
        $own = $this->checkout($this->customer, 3, 'payme');
        $this->assertSame(['STORE', 'payment_provider'], [$own->payment_owner, $own->fresh()->fiscal_route]);
        Queue::fake();

        $check = $this->payme('CheckPerformTransaction', ['amount' => 10000000, 'account' => ['order_id' => $platform->uuid]])->assertJsonPath('result.allow', true);
        $this->assertArrayNotHasKey('detail', $check->json('result'));

        $detail = $this->postJson('/api/v1/payments/payme/webhook', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'CheckPerformTransaction', 'params' => ['amount' => 15000000, 'account' => ['order_id' => $own->uuid]]],
            ['Authorization' => 'Basic ' . base64_encode('Paycom:store_payme_key')])->json('result.detail');
        $this->assertSame(['receipt_type' => 0, 'items' => [[
            'title' => 'Cheeseburger (Regular)', 'price' => 5000000, 'count' => 3, 'code' => '10202001001000001', 'vat_percent' => 12, 'package_code' => '1503985',
        ]]], $detail);

        $this->payWithPayme($platform);
        Queue::assertNotPushed(IssueOfdMarketplaceReceipt::class);
        $this->payme('CancelTransaction', ['id' => '61396aaed8b87a4c215ae556', 'reason' => 5])->assertJsonPath('result.state', -2);
        Queue::assertNotPushed(IssueOfdMarketplaceRefund::class);
    }

    public function test_for_an_order_of_the_ofd_route_payme_queues_our_sale_and_refund_jobs(): void
    {
        $order = $this->ofdOrder('payme');
        Queue::fake();

        $payment = $this->payWithPayme($order);
        Queue::assertPushed(IssueOfdMarketplaceReceipt::class, fn (IssueOfdMarketplaceReceipt $job) => $job->paymentId === $payment->id);

        $this->payme('CancelTransaction', ['id' => '61396aaed8b87a4c215ae556', 'reason' => 5])->assertJsonPath('result.state', -2);
        Queue::assertPushed(IssueOfdMarketplaceRefund::class, fn (IssueOfdMarketplaceRefund $job) => $job->orderId === $order->id);
        Queue::assertPushed(IssueOfdMarketplaceRefund::class, 1);
    }
}
