<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceRefund;
use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Services\Admin\Orders\RefundRequestService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Wave F step C1 (review): the guards of RIZQIM's own receipts one by one, each with data the ordinary flows never
 * produce — a second paid payment, a share above the sale, a route changed by hand, a payment that is not a sale, a
 * refund whose transaction is rolled back. Each of them alone must keep "one sale, one receipt; never more given back
 * on receipts than was sold".
 */
class OfdOrderGuardsTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    private const TRX = '61396aaed8b87a4c215ae556';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function paymentOf(Order $order, array $attributes): Payment
    {
        return Payment::create($attributes + [
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'provider' => 'payme',
            'provider_transaction_id' => 'second-' . bin2hex(random_bytes(4)),
            'amount' => $order->total_price,
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
        ]);
    }

    public function test_the_refund_receipts_never_exceed_the_sale_whatever_the_shares_say(): void
    {
        $order = $this->ofdOrder('click');
        $this->completeClick($order)->assertJsonPath('error', 0);
        $sale = $this->receiptsOf($order, 'sale')->sole();
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);
        $service = app(RefundRequestService::class);
        $request = $service->approve($service->request($order->refresh(), $this->platformMember('Asker'), '60000', 'Qisman'), $this->platformMember('Approver'), null)['request'];
        $this->assertSame(['60000.00'], $this->receiptsOf($order, 'refund')->pluck('total')->all());

        // A share on the payment above what it was paid with (data no approval writes): 150 000 of a 100 000 sale
        $execution = $request->fresh()->execution;
        $this->assertSame((int) $this->clickPayment()->id, (int) $execution['allocations'][0]['payment_id']);
        $execution['allocations'][0]['amount'] = '150000.00';
        OrderRefundRequest::whereKey($request->id)->update(['execution' => json_encode($execution)]);

        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);

        // Only the rest of the sale is receipted: 60 000 + 40 000, keyed by the sale's own total
        $refunds = $this->receiptsOf($order, 'refund');
        $this->assertSame(['60000.00', '40000.00'], $refunds->pluck('total')->all());
        $this->assertSame("ofd:{$sale->uuid}:refund:10000000", $refunds->last()->idempotency_key);
        $this->assertTrue($refunds->every(fn ($refund) => $refund->status === FiscalReceiptStatus::ISSUED));
        $this->assertTrue(Money::sum(...$refunds->pluck('total')->all())->equals($sale->total));
        $this->assertSame(3, $this->registeredAtOfd());
    }

    public function test_a_second_paid_payment_of_the_same_order_gets_no_second_sale_receipt(): void
    {
        Log::spy();
        $order = $this->ofdOrder('click');
        $this->completeClick($order)->assertJsonPath('error', 0);
        $first = $this->receiptsOf($order, 'sale')->sole();

        // The order is paid a second time (another provider's transaction landed too): the sale is on a receipt already
        $second = $this->paymentOf($order, []);
        IssueOfdMarketplaceReceipt::dispatchSync((int) $second->id);

        $this->assertSame($first->uuid, $this->receiptsOf($order)->sole()->uuid);
        $this->assertCount(1, $this->journal());
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame(1, (int) $this->terminal->fresh()->last_receipt_seq);
        $this->assertArrayNotHasKey('fiscal', $second->fresh()->payload ?? []);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'OFD marketplace receipt not issued: the order already has a sale receipt for another payment'))->once();
    }

    public function test_while_the_sale_is_not_registered_nothing_of_a_refund_is_written_or_flagged(): void
    {
        foreach ([[1, FiscalReceiptStatus::PENDING, self::TRX], [10, FiscalReceiptStatus::FAILED, '71396aaed8b87a4c215ae557']] as [$code, $status, $transaction]) {
            $order = $this->ofdOrder('payme');
            $this->emulator->fail($code);
            $payment = $this->payWithPayme($order, $transaction);
            $this->assertSame($status, $this->receiptsOf($order, 'sale')->sole()->status);
            Log::spy();

            $this->payme('CancelTransaction', ['id' => $transaction, 'reason' => 5])->assertJsonPath('result.state', -2);
            IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);

            // No refund receipt, no attempt at one: the payment carries no refund state and nothing was refused
            $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
            $this->assertCount(0, $this->receiptsOf($order, 'refund'));
            $this->assertArrayNotHasKey('refund_status', $payment->fresh()->payload['fiscal']);
            Log::shouldNotHaveReceived('error');
        }
        $this->assertSame(0, $this->registeredAtOfd());
    }

    public function test_an_order_that_is_not_of_the_ofd_route_gets_no_refund_receipt_even_with_a_receipt_of_ours_on_it(): void
    {
        $order = $this->ofdOrder('payme');
        $payment = $this->payWithPayme($order);
        $this->receiptsOf($order, 'sale')->sole();
        // The stored route says the provider issues this order's receipts (changed by hand; never by the application)
        DB::table('orders')->where('id', $order->id)->update(['fiscal_route' => MarketplaceFiscalRoute::PAYMENT_PROVIDER]);
        DB::table('payments')->where('id', $payment->id)->update(['status' => PaymentStatus::REFUNDED->value, 'cancelled_at' => now()]);

        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);

        $this->assertCount(0, $this->receiptsOf($order, 'refund'));
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertCount(1, $this->journal());
    }

    public function test_a_replay_never_marks_a_payment_blocked_once_its_receipt_is_written(): void
    {
        $order = $this->ofdOrder('click');
        $this->completeClick($order)->assertJsonPath('error', 0);
        $payment = $this->clickPayment();
        $receipt = $this->receiptsOf($order, 'sale')->sole();
        $this->assertSame(['recorded', $receipt->uuid], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['receipt_uuid']]);

        // The dish loses its code afterwards; the payment's job comes again (a replay, the reconciliation)
        $this->product->forceFill(['mxik_code' => null])->save();
        IssueOfdMarketplaceReceipt::dispatchSync((int) $payment->id);

        $fiscal = $payment->fresh()->payload['fiscal'];
        $this->assertSame(['recorded', [], $receipt->uuid], [$fiscal['status'], $fiscal['problems'] ?? [], $fiscal['receipt_uuid']]);
        $this->assertSame($receipt->uuid, $this->receiptsOf($order)->sole()->uuid);
        $this->assertSame(1, $this->registeredAtOfd());
    }

    public function test_an_order_deleted_after_it_was_paid_still_gets_its_sale_and_refund_receipts(): void
    {
        $order = $this->ofdOrder('payme');
        $real = \Illuminate\Support\Facades\Bus::getFacadeRoot();
        \Illuminate\Support\Facades\Bus::fake([IssueOfdMarketplaceReceipt::class, IssueOfdMarketplaceRefund::class]);
        $payment = $this->payWithPayme($order, self::TRX);
        // The order is soft-deleted before the queue reaches its jobs: it was paid all the same
        Order::whereKey($order->id)->delete();
        $this->assertTrue(Order::withTrashed()->findOrFail($order->id)->trashed());
        \Illuminate\Support\Facades\Bus::swap($real);

        IssueOfdMarketplaceReceipt::dispatchSync((int) $payment->id);
        $sale = $this->receiptsOf($order, 'sale')->sole();
        $this->assertSame(FiscalReceiptStatus::ISSUED, $sale->status);

        Payment::whereKey($payment->id)->update(['status' => PaymentStatus::REFUNDED->value]);
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        $refund = $this->receiptsOf($order, 'refund')->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, $sale->id, $sale->total], [$refund->status, $refund->original_receipt_id, $refund->total]);
        $this->assertSame(2, $this->registeredAtOfd());
    }

    public function test_the_route_of_a_placed_order_cannot_be_changed_by_saving_the_model(): void
    {
        Log::spy();
        $ofd = $this->ofdOrder('click');
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $provider = $this->checkout($this->customer, 1, 'click');
        config(['fiscal.ofd_marketplace.enabled' => true]);
        $this->assertSame(MarketplaceFiscalRoute::PAYMENT_PROVIDER, $provider->fresh()->fiscal_route);

        // Mass assignment with whatever a request carries, a fill + save, a forceFill: the route stays; the rest is saved
        $ofd->fresh()->update(['fiscal_route' => MarketplaceFiscalRoute::PAYMENT_PROVIDER, 'promo_note' => 'bir']);
        $provider->fresh()->update(['fiscal_route' => MarketplaceFiscalRoute::OFD_MARKETPLACE, 'promo_note' => 'ikki']);
        $model = $provider->fresh();
        $model->fill(['fiscal_route' => MarketplaceFiscalRoute::OFD_MARKETPLACE])->save();
        $provider->fresh()->forceFill(['fiscal_route' => null, 'promo_note' => 'uch'])->save();

        $this->assertSame([MarketplaceFiscalRoute::OFD_MARKETPLACE, 'bir'], [$ofd->fresh()->fiscal_route, $ofd->fresh()->promo_note]);
        $this->assertSame([MarketplaceFiscalRoute::PAYMENT_PROVIDER, 'uch'], [$provider->fresh()->fiscal_route, $provider->fresh()->promo_note]);
        // The instance that was saved reads the kept route too
        $this->assertSame(MarketplaceFiscalRoute::PAYMENT_PROVIDER, $model->fiscal_route);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_contains($message, 'orders.fiscal_route'))->times(4);

        // And the order still gets exactly its own route's receipt
        $this->completeClick($ofd)->assertJsonPath('error', 0);
        $this->assertSame(1, $this->registeredAtOfd());
    }

    public function test_a_keshbek_payment_and_a_payment_that_was_never_paid_are_not_sales(): void
    {
        $order = $this->ofdOrder('click');
        $keshbek = $this->paymentOf($order, ['provider' => 'keshbek', 'provider_transaction_id' => null]);
        $cash = $this->paymentOf($order, ['provider' => 'cash', 'provider_transaction_id' => null]);
        // Statuses that are not a sale, even with a payment time left on the row
        $unpaid = collect([PaymentStatus::PENDING, PaymentStatus::FAILED, PaymentStatus::CANCELLED, PaymentStatus::EXPIRED])
            ->map(fn (PaymentStatus $status) => $this->paymentOf($order, ['status' => $status]));

        foreach ([$keshbek, $cash, ...$unpaid] as $payment) {
            IssueOfdMarketplaceReceipt::dispatchSync((int) $payment->id);
            $this->assertArrayNotHasKey('fiscal', $payment->fresh()->payload ?? []);
        }

        $this->assertCount(0, $this->receiptsOf($order));
        $this->assertCount(0, $this->journal());
        $this->assertSame(0, $this->registeredAtOfd());
        $this->assertSame(0, (int) $this->terminal->fresh()->last_receipt_seq);
    }

    public function test_a_refund_whose_transaction_is_rolled_back_queues_nothing_and_a_committed_one_queues_once(): void
    {
        $order = $this->ofdOrder('click');
        $this->completeClick($order)->assertJsonPath('error', 0);
        $payment = $this->clickPayment();
        Bus::fake([IssueOfdMarketplaceRefund::class]);

        try {
            DB::transaction(function () use ($payment) {
                $payment->update(['status' => PaymentStatus::REFUNDED, 'cancelled_at' => now()]);

                throw new \RuntimeException('the refund failed after the payment row was written');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        Bus::assertNotDispatched(IssueOfdMarketplaceRefund::class);

        DB::transaction(function () use ($payment) {
            $payment->fresh()->update(['status' => PaymentStatus::REFUNDED, 'cancelled_at' => now()]);
            // Not before the commit
            Bus::assertNotDispatched(IssueOfdMarketplaceRefund::class);
        });

        Bus::assertDispatchedTimes(IssueOfdMarketplaceRefund::class, 1);
        Bus::assertDispatched(IssueOfdMarketplaceRefund::class, fn (IssueOfdMarketplaceRefund $job) => $job->orderId === (int) $order->id);
    }
}
