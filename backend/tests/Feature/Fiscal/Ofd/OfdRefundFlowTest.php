<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceRefund;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdMarketplaceOrders;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Services\Admin\Orders\AdminOrderException;
use App\Services\Admin\Orders\RefundRequestService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Wave F step C1, end to end through the OFD emulator: money given back of an order RIZQIM receipted itself ends as
 * refund receipts that add up to exactly what went back — the whole payment (a provider's cancel) or parts of it
 * (approved refund requests), cumulative, never twice, never more than the sale — and a refund never waits for or
 * fails with the OFD.
 */
class OfdRefundFlowTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    private const TRX = '61396aaed8b87a4c215ae556';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    private function cancelPayme(int $reason = 5): \Illuminate\Testing\TestResponse
    {
        return $this->payme('CancelTransaction', ['id' => self::TRX, 'reason' => $reason]);
    }

    /**
     * A finished (cancelled) order whose money is still with the platform: what a refund request may be asked for.
     */
    private function finish(Order $order): Order
    {
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);

        return $order->refresh();
    }

    private function approveRefund(Order $order, string $amount, ?string $kind = null): OrderRefundRequest
    {
        static $sequence = 0;
        $sequence++;
        $service = app(RefundRequestService::class);
        $request = $service->request($order, $this->platformMember("Asker{$sequence}"), $amount, 'Qisman qaytarish', $kind);

        return $service->approve($request, $this->platformMember("Approver{$sequence}"), null)['request'];
    }

    /**
     * @return \Illuminate\Support\Collection<int, FiscalReceipt>
     */
    private function refundsOf(Order $order): \Illuminate\Support\Collection
    {
        return $this->receiptsOf($order, 'refund');
    }

    public function test_a_provider_cancel_of_the_whole_payment_ends_as_one_refund_receipt_naming_the_sale(): void
    {
        $order = $this->ofdOrder('payme');
        $payment = $this->payWithPayme($order);
        $sale = $this->receiptsOf($order, 'sale')->sole();

        $this->cancelPayme()->assertJsonPath('result.state', -2);

        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $refund = $this->refundsOf($order)->sole();
        $this->assertSame(
            [OfdMarketplace::DRIVER, FiscalReceiptStatus::ISSUED, '100000.00', "ofd:{$sale->uuid}:refund:10000000", $sale->id, $this->store->id, '2'],
            [$refund->driver, $refund->status, $refund->total, $refund->idempotency_key, $refund->original_receipt_id, $refund->store_id, $refund->receipt_number],
        );
        $this->assertSame(1, DB::table('fiscal_receipt_keys')->where('store_id', $this->store->id)->where('idempotency_key', "ofd:{$sale->uuid}:refund:10000000")->count());

        // What the OFD registered: a refund of the sale's number and fiscal sign, for the whole amount
        $info = $this->registered(2);
        $this->assertSame([2, 1, 0, 10000000, 0], [$info['ReceiptSeq'], $info['IsRefund'], $info['ReceiptType'], $info['ReceivedCard'], $info['ReceivedCash']]);
        $this->assertSame([$this->terminal->terminal_id, '1', $sale->fiscal_sign], [$info['RefundInfo']['TerminalID'], (string) $info['RefundInfo']['ReceiptSeq'], $info['RefundInfo']['FiscalSign']]);
        $this->assertSame(['TIN' => '305123456'], $info['Items'][0]['CommissionInfo']);
        $fiscal = $payment->fresh()->payload['fiscal'];
        $this->assertSame(['recorded', $sale->uuid, 'recorded', $refund->uuid], [$fiscal['status'], $fiscal['receipt_uuid'], $fiscal['refund_status'], $fiscal['refund_receipt_uuid']]);

        // Payme repeats its cancel, and the trigger fires again (twice): nothing is refunded twice
        $this->cancelPayme()->assertJsonPath('result.state', -2);
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        $this->assertCount(1, $this->refundsOf($order));
        $this->assertSame(2, $this->registeredAtOfd());
        $this->assertSame(2, (int) $this->terminal->fresh()->last_receipt_seq);
    }

    /**
     * PHASE8 8.3: 100 000 of food + 12 000 of delivery, delivered; what goes back for the fee is on the delivery's line of
     * the refund receipt, what goes back for the food on the dish's.
     */
    public function test_a_refund_of_the_delivery_fee_is_on_the_delivery_line(): void
    {
        $settings = $this->store->fiscal_settings;
        $settings['charges']['delivery'] = ['mxik' => '10112006002000000', 'package_code' => '1541880', 'unit' => 'xizmat'];
        $this->store->forceFill(['fiscal_settings' => $settings, 'payment_settings' => ['delivery_fee' => 12000] + $this->store->payment_settings])->save();
        $order = function (string $transaction): Order {
            $order = $this->checkout($this->customer, 2, 'click', 'delivery');
            $this->completeClick($order, $transaction)->assertJsonPath('error', 0);
            DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::DELIVERED->value]);
            $this->assertSame(['100000.00', '12000.00'], $this->lines($this->receiptsOf($order, 'sale')->sole()));

            return $order->refresh();
        };

        $first = $order('1946296773');
        $this->approveRefund($first, '12000', 'delivery_fee');
        $this->assertSame([['0.00', '12000.00']], $this->refundsOf($first)->map(fn (FiscalReceipt $receipt) => $this->lines($receipt))->all());
        $info = $this->registered(2);
        $this->assertSame([1, 1200000, '10112006002000000'], [count($info['Items']), $info['ReceivedCard'], $info['Items'][0]['SPIC']]);
        $this->approveRefund($first, '50000', 'goods');
        $this->approveRefund($first, '50000');
        $this->assertSame([['0.00', '12000.00'], ['50000.00', '0.00'], ['50000.00', '0.00']], $this->refundsOf($first)->map(fn (FiscalReceipt $receipt) => $this->lines($receipt))->all());

        // The food's share, a request made before the kinds (spread over both lines, as then), then everything left
        $second = $order('1946296774');
        $this->approveRefund($second, '40000');
        $old = app(RefundRequestService::class)->request($second, $this->platformMember('EskiA'), '14400', 'Eski');
        $old->forceFill(['kind' => null])->save();
        app(RefundRequestService::class)->approve($old, $this->platformMember('EskiB'), null);
        $this->approveRefund($second, '57600');
        $this->assertSame([['40000.00', '0.00'], ['12000.00', '2400.00'], ['48000.00', '9600.00']], $this->refundsOf($second)->map(fn (FiscalReceipt $receipt) => $this->lines($receipt))->all());
    }

    /** @return list<string> the amount of each line */
    private function lines(FiscalReceipt $receipt): array
    {
        return array_map(fn (\App\Domain\Fiscal\FiscalLine $line) => $line->amount->toString(), $receipt->toDocument()->lines);
    }

    public function test_partial_refunds_are_cumulative_and_add_up_to_exactly_the_sale(): void
    {
        $order = $this->ofdOrder('click');
        $this->completeClick($order)->assertJsonPath('error', 0);
        $sale = $this->receiptsOf($order, 'sale')->sole();
        $order = $this->finish($order);

        // 30 000, then 20 000.50: one refund receipt each, keyed by what was given back so far
        $this->approveRefund($order, '30000');
        $first = $this->refundsOf($order)->sole();
        $this->assertSame(['30000.00', "ofd:{$sale->uuid}:refund:3000000", FiscalReceiptStatus::ISSUED], [$first->total, $first->idempotency_key, $first->status]);

        $second = $this->approveRefund($order, '20000.50');
        $this->assertSame(['30000.00', '20000.50'], $this->refundsOf($order)->pluck('total')->all());
        $this->assertSame("ofd:{$sale->uuid}:refund:5000050", $this->refundsOf($order)->last()->idempotency_key);

        // The same approval again (a double click, a retried request), and the trigger again: nothing new
        app(RefundRequestService::class)->approve($second, \App\Models\User::findOrFail($second->decided_by), null);
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        $this->assertCount(2, $this->refundsOf($order));

        // More than is left is refused where refunds are decided; no receipt appears for it
        try {
            $this->approveRefund($order, '60000');
            $this->fail('a refund above what is left was accepted');
        } catch (AdminOrderException $e) {
            $this->assertSame('amount_exceeds_refundable', $e->reason);
        }
        $this->assertCount(2, $this->refundsOf($order));

        // The rest
        $this->approveRefund($order, '49999.50');
        $refunds = $this->refundsOf($order);
        $this->assertSame(['30000.00', '20000.50', '49999.50'], $refunds->pluck('total')->all());
        $this->assertSame("ofd:{$sale->uuid}:refund:10000000", $refunds->last()->idempotency_key);
        $this->assertTrue($refunds->every(fn (FiscalReceipt $refund) => $refund->status === FiscalReceiptStatus::ISSUED && $refund->original_receipt_id === $sale->id));
        $this->assertTrue(Money::sum(...$refunds->pluck('total')->all())->equals($sale->total));

        // The OFD holds the sale and three refunds; each refund's lines add up to its money
        $this->assertSame(4, $this->registeredAtOfd());
        foreach ([2 => 3000000, 3 => 2000050, 4 => 4999950] as $seq => $tiyin) {
            $info = $this->registered($seq);
            $this->assertSame([1, $tiyin], [$info['IsRefund'], $info['ReceivedCard']]);
            $this->assertSame($tiyin, array_sum(array_map(fn (array $item) => $item['Price'] - ($item['Discount'] ?? 0) - ($item['Other'] ?? 0), $info['Items'])));
        }

        // Nothing is left: every later trigger is a no-op
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        $this->assertCount(3, $this->refundsOf($order));
        $this->assertSame(4, (int) $this->terminal->fresh()->last_receipt_seq);
    }

    public function test_a_provider_cancel_after_a_partial_refund_receipts_only_the_rest(): void
    {
        $order = $this->ofdOrder('payme');
        $payment = $this->payWithPayme($order);
        $sale = $this->receiptsOf($order, 'sale')->sole();
        $order = $this->finish($order);
        $this->approveRefund($order, '30000');

        // Payme then gives the whole payment back
        $this->cancelPayme()->assertJsonPath('result.state', -2);

        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $refunds = $this->refundsOf($order);
        $this->assertSame(['30000.00', '70000.00'], $refunds->pluck('total')->all());
        $this->assertSame(["ofd:{$sale->uuid}:refund:3000000", "ofd:{$sale->uuid}:refund:10000000"], $refunds->pluck('idempotency_key')->all());
        $this->assertSame(3, $this->registeredAtOfd());
    }

    public function test_a_refund_waits_for_its_sale_to_be_registered_and_follows_it(): void
    {
        $order = $this->ofdOrder('payme');
        // The OFD is down when the payment lands
        $this->emulator->fail(1);
        $payment = $this->payWithPayme($order);
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->receiptsOf($order, 'sale')->sole()->status);

        // The money goes back before the sale receipt exists at the OFD: the refund itself is not held up
        $this->cancelPayme()->assertJsonPath('result.state', -2);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $this->assertCount(0, $this->refundsOf($order));
        $this->assertSame(0, $this->registeredAtOfd());

        // The sweep registers the sale; its refund follows by itself
        $this->sweepAfter(2);

        $sale = $this->receiptsOf($order, 'sale')->sole();
        $refund = $this->refundsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, FiscalReceiptStatus::ISSUED, '100000.00'], [$sale->status, $refund->status, $refund->total]);
        $this->assertSame(['1', '2'], [$sale->receipt_number, $refund->receipt_number]);
        $this->assertSame(2, $this->registeredAtOfd());
    }

    public function test_a_refund_goes_through_while_the_ofd_is_down_and_its_receipt_is_registered_later(): void
    {
        $order = $this->ofdOrder('payme');
        $payment = $this->payWithPayme($order);
        $this->emulator->fail(4);

        $this->cancelPayme()->assertJsonPath('result.state', -2);

        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->refundsOf($order)->sole()->status);
        $this->assertSame('pending', $payment->fresh()->payload['fiscal']['refund_status']);

        // Triggers that come meanwhile find the pending receipt: never a second one
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        $this->assertCount(1, $this->refundsOf($order));

        $this->sweepAfter(2);
        $this->assertSame([FiscalReceiptStatus::ISSUED, '2'], [$this->refundsOf($order)->sole()->status, $this->refundsOf($order)->sole()->receipt_number]);
        $this->assertSame('recorded', $payment->fresh()->payload['fiscal']['refund_status']);
        $this->assertSame(2, $this->registeredAtOfd());
    }

    public function test_a_refused_refund_receipt_is_never_replaced_by_a_second_one_for_the_same_money(): void
    {
        $order = $this->ofdOrder('click');
        $this->completeClick($order);
        $order = $this->finish($order);
        $this->emulator->fail(10);

        $this->approveRefund($order, '30000');
        $failed = $this->refundsOf($order)->sole();
        $this->assertSame(FiscalReceiptStatus::FAILED, $failed->status);
        $this->assertSame('failed', $this->clickPayment()->payload['fiscal']['refund_status']);

        // A later part is receipted for its own amount only: the failed one still stands for its 30 000
        $this->approveRefund($order, '10000');
        $this->assertSame(['30000.00', '10000.00'], $this->refundsOf($order)->pluck('total')->all());

        // The team sends the failed one again: the money on refund receipts is exactly what went back
        app(FiscalService::class)->retryNow($failed);
        $refunds = $this->refundsOf($order);
        $this->assertTrue($refunds->every(fn (FiscalReceipt $refund) => $refund->status === FiscalReceiptStatus::ISSUED));
        $this->assertSame('40000.00', Money::sum(...$refunds->pluck('total')->all())->toString());
    }

    public function test_no_refund_receipt_for_a_sale_the_ofd_never_registered(): void
    {
        $order = $this->ofdOrder('payme');
        $this->emulator->fail(10);
        $this->payWithPayme($order);
        $this->assertSame(FiscalReceiptStatus::FAILED, $this->receiptsOf($order, 'sale')->sole()->status);

        $this->cancelPayme()->assertJsonPath('result.state', -2);

        $this->assertCount(0, $this->refundsOf($order));
        $this->assertSame(0, $this->registeredAtOfd());
    }

    public function test_a_failure_while_queueing_or_writing_the_refund_receipt_never_reaches_the_refund(): void
    {
        $order = $this->ofdOrder('payme');
        $payment = $this->payWithPayme($order);
        $click = $this->ofdOrder('click');
        $this->completeClick($click);
        $click = $this->finish($click);
        Log::spy();
        $this->mock(OfdMarketplaceOrders::class, fn ($mock) => $mock->shouldReceive('issueRefunds')->andThrow(new \RuntimeException('the database is away')));

        $this->cancelPayme()->assertJsonPath('result.state', -2);
        $approved = $this->approveRefund($click, '25000');

        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $this->assertSame(OrderRefundRequest::APPROVED, $approved->status);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'OFD marketplace refund receipt could not be queued'))->twice();
    }

    public function test_an_order_of_the_provider_route_keeps_the_providers_refund_path(): void
    {
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $order = $this->checkout($this->customer, 2, 'payme');
        config(['fiscal.ofd_marketplace.enabled' => true]);
        $payment = $this->payWithPayme($order);
        // Our jobs, were they ever queued for such an order, do nothing
        \App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt::dispatchSync((int) $payment->id);

        $this->cancelPayme()->assertJsonPath('result.state', -2);
        IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);

        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $this->assertCount(0, $this->receiptsOf($order));
        $this->assertSame(0, $this->registeredAtOfd());
        $this->assertCount(0, $this->journal());
        $this->assertSame(0, Payment::whereKey($payment->id)->whereNotNull('payload->fiscal->refund_status')->count());
    }
}
