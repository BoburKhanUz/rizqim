<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalPayment;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt;
use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdMarketplaceOrders;
use App\Enums\PaymentStatus;
use App\Events\PaymentPaid;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Models\Payment;
use App\Services\Payment\Fiscal\OnlineFiscalReceiptBuilder;
use App\Services\Payment\Fiscal\OnlineFiscalRecorder;
use App\Support\Money;
use Illuminate\Support\Facades\Log;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Wave F step C1, end to end through the OFD emulator: an online payment into the platform's account of an order
 * routed to the OFD ends as ONE sale receipt RIZQIM signed and sent itself, with the restaurant as komitent, and the
 * payment provider is sent nothing.
 */
class OfdSaleFlowTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    public function test_a_click_payment_ends_as_one_receipt_registered_at_the_ofd_with_the_restaurant_as_komitent(): void
    {
        $order = $this->ofdOrder('click');

        $this->completeClick($order)->assertJsonPath('error', 0)->assertJsonPath('error_note', 'Success');

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $payment = $this->clickPayment();
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(
            [OfdMarketplace::DRIVER, 'sale', FiscalReceiptStatus::ISSUED, "ofd:{$payment->id}:sale", $this->store->id, '100000.00', $this->terminal->terminal_id, '1', true],
            [$receipt->driver, $receipt->type->value, $receipt->status, $receipt->idempotency_key, $receipt->store_id, $receipt->total, $receipt->terminal_id, $receipt->receipt_number, $receipt->non_fiscal],
        );
        $this->assertNotNull($receipt->fiscal_sign);
        // The key registry holds the key (one receipt per store and key, whatever the month)
        $this->assertSame(1, DB::table('fiscal_receipt_keys')->where('store_id', $this->store->id)->where('idempotency_key', "ofd:{$payment->id}:sale")->count());

        // What the OFD registered: one document, number 1, the money as non-cash, the restaurant on the line
        $this->assertSame(1, $this->registeredAtOfd());
        $info = $this->registered(1);
        $this->assertSame([1, 0, 0, 0, 10000000], [$info['ReceiptSeq'], $info['IsRefund'], $info['ReceiptType'], $info['ReceivedCash'], $info['ReceivedCard']]);
        $this->assertCount(1, $info['Items']);
        $this->assertSame(['10202001001000001', '1503985', 10000000, 2000, ['TIN' => '305123456']],
            [$info['Items'][0]['SPIC'], $info['Items'][0]['PackageCode'], $info['Items'][0]['Price'], $info['Items'][0]['Amount'], $info['Items'][0]['CommissionInfo']]);
        $this->assertSame('1946296773', $info['ExtraInfo']['PPTID']);
        $this->assertSame(preg_replace('/\D/', '', (string) $this->customer->phone), $info['ExtraInfo']['PhoneNumber']);

        $row = $this->journal()->sole();
        $this->assertSame([$this->store->id, $receipt->uuid, 1, OfdMarketplaceReceipt::ACCEPTED, 1], [$row->store_id, $row->fiscal_receipt_uuid, (int) $row->receipt_seq, $row->status, (int) $row->sends]);

        // Where the receipt stands, on the payment (the owner's payments list reads it); Click was sent nothing
        $fiscal = $payment->payload['fiscal'];
        $this->assertSame(['ofd_marketplace', 'recorded', [], $receipt->uuid], [$fiscal['provider'], $fiscal['status'], $fiscal['problems'], $fiscal['receipt_uuid']]);
        $this->assertSame(0, $this->clickHttpSent());
        Http::assertSentCount(1);
    }

    public function test_a_payme_payment_is_sent_no_detail_and_ends_as_one_ofd_receipt(): void
    {
        $order = $this->ofdOrder('payme');

        // Payme asks what to put on its receipt: nothing (and nothing is flagged: this is not a blocked receipt)
        $check = $this->payme('CheckPerformTransaction', ['amount' => 10000000, 'account' => ['order_id' => $order->uuid]])->assertJsonPath('result.allow', true);
        $this->assertArrayNotHasKey('detail', $check->json('result'));

        $create = $this->payme('CreateTransaction', ['id' => '61396aaed8b87a4c215ae556', 'time' => now()->getTimestampMs(), 'amount' => 10000000, 'account' => ['order_id' => $order->uuid]])->assertJsonPath('result.state', 1);
        $this->assertArrayNotHasKey('detail', $create->json('result'));
        $this->assertArrayNotHasKey('fiscal', Payment::where('provider_transaction_id', '61396aaed8b87a4c215ae556')->sole()->payload ?? []);

        $payment = $this->payWithPayme($order);

        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([OfdMarketplace::DRIVER, FiscalReceiptStatus::ISSUED, "ofd:{$payment->id}:sale"], [$receipt->driver, $receipt->status, $receipt->idempotency_key]);
        $this->assertSame('61396aaed8b87a4c215ae556', $this->registered(1)['ExtraInfo']['PPTID']);
        $this->assertSame(['ofd_marketplace', 'recorded', []], [$payment->fresh()->payload['fiscal']['provider'], $payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['problems']]);
        $this->assertSame(1, $this->registeredAtOfd());
    }

    public function test_the_route_is_fixed_at_checkout_switching_everything_off_before_the_payment_changes_nothing(): void
    {
        $order = $this->ofdOrder('click');

        // Between checkout and payment: the master switch, the store's switch and its fiscal mode all go off
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $this->store->forceFill(['fiscal_settings' => ['enabled' => false, 'driver' => 'sandbox']])->save();

        $this->completeClick($order)->assertJsonPath('error', 0);

        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([OfdMarketplace::DRIVER, FiscalReceiptStatus::ISSUED], [$receipt->driver, $receipt->status]);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame(0, $this->clickHttpSent());
    }

    public function test_an_order_placed_before_the_switch_keeps_the_provider_path_when_the_switch_goes_on_before_its_payment(): void
    {
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $order = $this->checkout($this->customer, 2, 'click');
        $this->assertSame(MarketplaceFiscalRoute::PAYMENT_PROVIDER, $order->fresh()->fiscal_route);
        config(['fiscal.ofd_marketplace.enabled' => true]);
        Http::fake([
            'api.click.uz/v2/merchant/payment/ofd_data/submit_items' => Http::response(['error_code' => 0, 'error_note' => 'Success']),
            'api.click.uz/v2/merchant/payment/ofd_data/32104/1946296773' => Http::response(['paymentId' => 1946296773, 'qrCodeURL' => 'https://ofd.soliq.uz/epi?t=EZ000000000030&r=123456789&c=20221028171340&s=854971301623']),
        ]);

        $this->completeClick($order)->assertJsonPath('error', 0);
        // Our job, were it ever queued for such an order, does nothing
        IssueOfdMarketplaceReceipt::dispatchSync((int) $this->clickPayment()->id);

        // Click registered it, as before; RIZQIM sent the OFD nothing
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(['external', 'click', 'click:1946296773:sale'], [$receipt->driver, $receipt->provider, $receipt->idempotency_key]);
        $this->assertSame(2, $this->clickHttpSent());
        $this->assertSame(0, $this->registeredAtOfd());
        $this->assertCount(0, $this->journal());
        $this->assertSame(0, (int) $this->terminal->fresh()->last_receipt_seq);
    }

    public function test_a_lost_ofd_answer_is_retried_with_the_same_number_and_never_becomes_a_second_receipt(): void
    {
        $order = $this->ofdOrder('click');
        // The OFD registers the receipt, but its answer never arrives
        $this->emulator->loseNextAnswer();

        $this->completeClick($order)->assertJsonPath('error', 0)->assertJsonPath('error_note', 'Success');

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(FiscalReceiptStatus::PENDING, $receipt->status);
        $row = $this->journal()->sole();
        $this->assertSame([1, OfdMarketplaceReceipt::ALLOCATED, true, 1], [(int) $row->receipt_seq, $row->status, (bool) $row->uncertain, (int) $row->sends]);
        $sent = $row->request_json;
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame('pending', $this->clickPayment()->payload['fiscal']['status']);

        // The existing sweep sends it again: the same number, byte for byte the same document
        $this->sweepAfter(2);

        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, '1'], [$receipt->status, $receipt->receipt_number]);
        $row = $this->journal()->sole();
        $this->assertSame([1, OfdMarketplaceReceipt::ACCEPTED, 2, $sent], [(int) $row->receipt_seq, $row->status, (int) $row->sends, $row->request_json]);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame(1, (int) $this->terminal->fresh()->last_receipt_seq);
        $this->assertSame('recorded', $this->clickPayment()->payload['fiscal']['status']);
    }

    public function test_repeated_payment_events_and_replayed_webhooks_leave_one_receipt(): void
    {
        $order = $this->ofdOrder('click');

        $this->completeClick($order)->assertJsonPath('error', 0);
        // Click repeats its Complete (PaymentPaid is fired again as a replay), the event is delivered twice more, and a
        // job left over in the queue runs once more
        $this->completeClick($order)->assertJsonPath('error', 0);
        $this->completeClick($order)->assertJsonPath('error', 0);
        $payment = $this->clickPayment();
        event(new PaymentPaid($payment));
        event(new PaymentPaid($payment, true));
        IssueOfdMarketplaceReceipt::dispatchSync((int) $payment->id);

        $this->receiptsOf($order)->sole();
        $row = $this->journal()->sole();
        $this->assertSame([1, 1], [(int) $row->receipt_seq, (int) $row->sends]);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame(1, (int) $this->terminal->fresh()->last_receipt_seq);
    }

    public function test_a_receipt_the_provider_reports_for_an_ofd_order_is_never_recorded_beside_ours(): void
    {
        Log::spy();
        $order = $this->ofdOrder('payme');
        $payment = $this->payWithPayme($order);
        $ours = $this->receiptsOf($order)->sole();

        // Payme reports a receipt of its own all the same (RIZQIM sent it no detail)
        $this->payme('SetFiscalData', ['id' => '61396aaed8b87a4c215ae556', 'type' => 'PERFORM', 'fiscal_data' => [
            'receipt_id' => 121, 'status_code' => 0, 'message' => 'accepted', 'terminal_id' => 'EP000000000025',
            'fiscal_sign' => '800031554082', 'qr_code_url' => 'https://ofd.soliq.uz/epi?t=EP000000000025&r=121&c=20220706221021&s=800031554082', 'date' => '20220706221021',
        ]])->assertExactJson(['jsonrpc' => '2.0', 'id' => 7, 'result' => ['success' => true]]);

        // Still one receipt, ours; what Payme said is kept on the payment and the state of our receipt is untouched
        $this->assertSame($ours->uuid, $this->receiptsOf($order)->sole()->uuid);
        $fiscal = $payment->fresh()->payload['fiscal'];
        $this->assertSame(['ofd_marketplace', 'recorded', $ours->uuid, true, 121], [$fiscal['provider'], $fiscal['status'], $fiscal['receipt_uuid'], $fiscal['provider_receipt_reported'], $fiscal['perform_data']['receipt_id']]);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'Payme reported a fiscal receipt for an order whose receipt RIZQIM issues itself'))->once();

        // The recorder itself refuses too, whoever calls it (a Click or Paylov job queued by an older release)
        $recorded = app(OnlineFiscalRecorder::class)->record($order->fresh(), $payment->fresh(), 'click', FiscalReceiptType::SALE, 'click:1:sale', ['qr_code_url' => 'https://ofd.soliq.uz/epi?t=1']);
        $this->assertNull($recorded);
        $this->receiptsOf($order)->sole();
        $this->assertSame(1, $this->registeredAtOfd());
    }

    public function test_an_order_with_a_provider_recorded_receipt_gets_no_ofd_receipt(): void
    {
        Log::spy();
        $order = $this->ofdOrder('click');
        // A sale receipt a provider registered is already on record for the order
        app(FiscalService::class)->recordExternal(new FiscalDocument(
            type: FiscalReceiptType::SALE,
            storeId: (int) $order->store_id,
            branchId: (int) $order->branch_id,
            deviceId: null,
            lines: app(OnlineFiscalReceiptBuilder::class)->recordedLines($order),
            payments: [new FiscalPayment(FiscalPaymentForm::CARD, Money::of($order->total_price), transactionId: '1946296773')],
            total: Money::of($order->total_price),
            idempotencyKey: 'click:1946296773:sale',
            subjectType: 'order',
            subjectId: (int) $order->id,
        ), 'click', ['qr_code_url' => 'https://ofd.soliq.uz/epi?t=EZ000000000030&r=1&c=20221028171340&s=854971301623']);

        $this->completeClick($order)->assertJsonPath('error', 0);

        $this->assertSame('external', $this->receiptsOf($order)->sole()->driver);
        $this->assertCount(0, $this->journal());
        $this->assertSame(0, $this->registeredAtOfd());
        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'OFD marketplace receipt not issued: a payment provider already registered'))->once();
    }

    public function test_the_payment_goes_through_while_the_ofd_is_down_and_the_sweep_registers_the_receipt_later(): void
    {
        $order = $this->ofdOrder('click');
        // "Send later", twice
        $this->emulator->fail(11, 2);

        $this->completeClick($order)->assertJsonPath('error', 0)->assertJsonPath('error_note', 'Success');

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertSame(PaymentStatus::PAID, $this->clickPayment()->status);
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::PENDING, 1], [$receipt->status, $receipt->attempts]);
        $this->assertSame(['pending', []], [$this->clickPayment()->payload['fiscal']['status'], $this->clickPayment()->payload['fiscal']['problems']]);
        $this->assertSame(0, $this->registeredAtOfd());

        $this->sweepAfter(2);
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->receiptsOf($order)->sole()->status);

        $this->sweepAfter(5);
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, '1', 3], [$receipt->status, $receipt->receipt_number, $receipt->attempts]);
        $this->assertSame([1, 3], [(int) $this->journal()->sole()->receipt_seq, (int) $this->journal()->sole()->sends]);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame('recorded', $this->clickPayment()->payload['fiscal']['status']);
    }

    public function test_the_payment_goes_through_when_the_ofd_refuses_the_receipt_and_a_retry_by_hand_reuses_the_number(): void
    {
        $order = $this->ofdOrder('payme');
        // A permanent refusal (field values)
        $this->emulator->fail(10);

        $payment = $this->payWithPayme($order);

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(FiscalReceiptStatus::FAILED, $receipt->status);
        $this->assertSame(['failed', ['ofd_rejected']], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['problems']]);
        $this->assertSame(0, $this->registeredAtOfd());

        // "Qayta yuborish": the same receipt, the same number
        app(FiscalService::class)->retryNow($receipt);

        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, '1'], [$receipt->status, $receipt->receipt_number]);
        $this->assertSame(1, (int) $this->journal()->sole()->receipt_seq);
        $this->assertSame(['recorded', []], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['problems']]);
    }

    public function test_the_payment_goes_through_when_the_certificate_is_rejected_and_the_receipt_waits(): void
    {
        $order = $this->ofdOrder('click');
        // Code 5: the signature / certificate is refused
        $this->emulator->fail(5);

        $this->completeClick($order)->assertJsonPath('error', 0);

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->receiptsOf($order)->sole()->status);
        $this->assertNotNull($this->terminal->fresh()->signature_rejected_at);

        $this->sweepAfter(2);
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->receiptsOf($order)->sole()->status);
        $this->assertNull($this->terminal->fresh()->signature_rejected_at);
        $this->assertSame(1, $this->registeredAtOfd());
    }

    public function test_the_payment_goes_through_with_no_active_certificate_and_the_receipt_goes_out_on_the_next_one(): void
    {
        $order = $this->ofdOrder('click');
        OfdTerminal::whereKey($this->terminal->id)->update(['status' => OfdTerminal::RETIRED]);

        $this->completeClick($order)->assertJsonPath('error', 0);

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->receiptsOf($order)->sole()->status);
        $this->assertCount(0, $this->journal());

        $this->terminal = $this->installTerminal();
        $this->sweepAfter(2);

        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, $this->terminal->terminal_id, '1'], [$receipt->status, $receipt->terminal_id, $receipt->receipt_number]);
    }

    public function test_a_receipt_that_cannot_be_built_is_flagged_for_the_owner_and_the_payment_goes_through(): void
    {
        $order = $this->ofdOrder('click');
        $this->product->forceFill(['mxik_code' => null])->save();

        $this->completeClick($order)->assertJsonPath('error', 0);

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertCount(0, $this->receiptsOf($order));
        $this->assertSame(['ofd_marketplace', 'blocked', ['mxik_missing']], [$this->clickPayment()->payload['fiscal']['provider'], $this->clickPayment()->payload['fiscal']['status'], $this->clickPayment()->payload['fiscal']['problems']]);
        Http::assertNothingSent();
        $rows = $this->as($this->owner, 'GET', '/api/v1/owner/payments?fiscal_status=blocked')->assertOk()->json('data.data');
        $this->assertSame([['status' => 'blocked', 'problems' => ['mxik_missing']]], array_column($rows, 'fiscal'));
    }

    public function test_a_failure_while_queueing_or_writing_the_receipt_never_reaches_the_payment(): void
    {
        Log::spy();
        $order = $this->ofdOrder('click');
        $payme = $this->ofdOrder('payme');
        $this->mock(OfdMarketplaceOrders::class, fn ($mock) => $mock->shouldReceive('issueSale')->andThrow(new \RuntimeException('the queue is down')));

        $this->completeClick($order)->assertJsonPath('error', 0)->assertJsonPath('error_note', 'Success');
        $this->payWithPayme($payme);

        $this->assertSame([PaymentStatus::PAID, PaymentStatus::PAID], [$order->fresh()->payment_status, $payme->fresh()->payment_status]);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'OFD marketplace sale receipt could not be queued'))->twice();
    }
}
