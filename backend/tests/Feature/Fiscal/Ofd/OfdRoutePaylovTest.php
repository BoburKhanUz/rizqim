<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceRefund;
use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Enums\PaymentStatus;
use App\Jobs\RefundPaylovFiscalReceipt;
use App\Jobs\RegisterPaylovFiscalReceipt;
use App\Models\Payment;
use App\Services\Payment\Fiscal\OnlineFiscalRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\OnlineFiscal\OnlineFiscalFixtures;
use Tests\Feature\Paylov\PaylovFixtures;
use Tests\TestCase;

/**
 * Wave F step C1: Paylov's receipt jobs follow the order's stored route. An order of the OFD route gets none of them
 * (neither the sale's nor the refund's) and RIZQIM's own jobs instead; any other order gets exactly what it got before.
 */
class OfdRoutePaylovTest extends TestCase
{
    use OnlineFiscalFixtures;
    use PaylovFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOnlineFiscal();
        $this->store->forceFill(['payment_settings' => ['paylov' => ['enabled' => true]]])->save();
        $this->setUpPaylov();
    }

    public function test_an_order_of_the_ofd_route_gets_no_paylov_receipt_jobs_and_ours_instead(): void
    {
        $order = $this->makeFiscalOrder('paylov', ['fiscal_route' => MarketplaceFiscalRoute::OFD_MARKETPLACE]);
        Queue::fake([RegisterPaylovFiscalReceipt::class, RefundPaylovFiscalReceipt::class, IssueOfdMarketplaceReceipt::class, IssueOfdMarketplaceRefund::class]);
        $txn = (string) Str::uuid();

        $this->perform($order, $txn)->assertExactJson(self::answer());

        $payment = Payment::where('provider', 'paylov')->where('provider_transaction_id', $txn)->sole();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        Queue::assertNotPushed(RegisterPaylovFiscalReceipt::class);
        Queue::assertPushed(IssueOfdMarketplaceReceipt::class, fn (IssueOfdMarketplaceReceipt $job) => $job->paymentId === $payment->id);

        // A register job queued before the deploy (the payment is paid, nothing recorded yet) runs now: it asks Paylov
        // for nothing and writes no state of Paylov's on the payment
        app()->call([new RegisterPaylovFiscalReceipt((int) $payment->id), 'handle']);
        $this->assertSame([], $this->sentTo('/merchant/fiscalization/register/'));
        $this->assertSame([], $this->issuer->recorded);
        $this->assertArrayNotHasKey('fiscal', $payment->fresh()->payload ?? []);

        // Even a payment whose state says Paylov recorded a receipt (it cannot for this route) queues no Paylov refund job
        app(OnlineFiscalRecorder::class)->mark($payment, ['provider' => 'paylov', 'status' => OnlineFiscalRecorder::STATUS_RECORDED, 'receipt_id' => 1]);
        $this->paylovStatus = 'cancel';
        $this->cancelWebhook($order, $txn)->assertOk();
        $this->paylovStatus = 'payed';

        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        Queue::assertNotPushed(RefundPaylovFiscalReceipt::class);
        Queue::assertPushed(IssueOfdMarketplaceRefund::class, fn (IssueOfdMarketplaceRefund $job) => $job->orderId === $order->id);

        // Jobs an older release left in the queue do nothing for this order
        app()->call([new RegisterPaylovFiscalReceipt((int) $payment->id), 'handle']);
        app()->call([new RefundPaylovFiscalReceipt((int) $payment->id), 'handle']);
        $this->assertSame([], $this->sentTo('/merchant/fiscalization/register/'));
        $this->assertSame([], $this->sentTo('/merchant/fiscalization/refund/'));
        $this->assertSame([], $this->issuer->recorded);
    }

    public function test_any_other_order_gets_paylovs_receipt_jobs_as_before(): void
    {
        config(['fiscal.ofd_marketplace.enabled' => true]);
        foreach ([MarketplaceFiscalRoute::PAYMENT_PROVIDER, null] as $route) {
            $order = $this->makeFiscalOrder('paylov', ['fiscal_route' => $route]);
            Queue::fake([RegisterPaylovFiscalReceipt::class, RefundPaylovFiscalReceipt::class, IssueOfdMarketplaceReceipt::class, IssueOfdMarketplaceRefund::class]);
            $txn = (string) Str::uuid();

            $this->perform($order, $txn)->assertExactJson(self::answer());

            $payment = Payment::where('provider', 'paylov')->where('provider_transaction_id', $txn)->sole();
            Queue::assertPushed(RegisterPaylovFiscalReceipt::class, fn (RegisterPaylovFiscalReceipt $job) => $job->paymentId === $payment->id);
            Queue::assertNotPushed(IssueOfdMarketplaceReceipt::class);

            app(OnlineFiscalRecorder::class)->mark($payment, ['provider' => 'paylov', 'status' => OnlineFiscalRecorder::STATUS_RECORDED, 'receipt_id' => 1]);
            $this->paylovStatus = 'cancel';
            $this->cancelWebhook($order, $txn)->assertOk();
            $this->paylovStatus = 'payed';

            $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
            Queue::assertPushed(RefundPaylovFiscalReceipt::class, fn (RefundPaylovFiscalReceipt $job) => $job->paymentId === $payment->id);
            Queue::assertNotPushed(IssueOfdMarketplaceRefund::class);
        }
    }
}
