<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalIssueResult;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\FiscalSettings;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdMarketplaceGateway;
use App\Domain\Fiscal\Ofd\OfdRefundLines;
use App\Enums\OrderStatus;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\Feature\FiscalFixtures;
use Tests\TestCase;

/**
 * Wave F step A: the fiscal driver `ofd_marketplace` end to end through FiscalService::issueWith, against a fake OFD
 * with canned answers (technical instruction v6.5, 6.2.1 and 6.4): the number is taken once and sent again on every
 * retry, every error code is handled as the design's table says, and nothing a failing OFD does ever throws at the
 * caller (a payment, a refund): the receipt stays pending and is retried.
 */
class OfdMarketplaceGatewayTest extends TestCase
{
    use RefreshDatabase;
    use FiscalFixtures;
    use OfdCoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFiscal();
        $this->setUpOfd();
    }

    private function service(): FiscalService
    {
        return app(FiscalService::class);
    }

    /**
     * A sale of a paid marketplace order: two lines, paid by card through a provider.
     *
     * @param  list<\App\Domain\Fiscal\FiscalLine>|null  $lines
     */
    private function sale(?array $lines = null, ?string $key = null, ?\DateTimeInterface $soldAt = null, ?int $orderId = null): FiscalDocument
    {
        $lines ??= [$this->ofdLine('90000', 'Osh', '2', '50000'), $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat')];
        $total = Money::sum(...array_map(fn ($line) => $line->amount, $lines));
        $base = $this->document(lines: $lines, payments: [$this->card($total->toString(), 'PAYME-77')], key: $key ?? 'ofd:' . bin2hex(random_bytes(4)) . ':sale', subjectId: $orderId ?? 1);

        return new FiscalDocument($base->type, $base->storeId, $base->branchId, null, $base->lines, $base->payments, $base->total, $base->idempotencyKey, null, 'order', $base->subjectId, $soldAt);
    }

    private function issue(FiscalDocument $document): FiscalIssueResult
    {
        return $this->service()->issueWith($document, OfdMarketplace::DRIVER);
    }

    /** The next scheduled attempt of a pending receipt */
    private function retry(string $uuid): FiscalReceipt
    {
        $this->travel(2)->hours();
        $this->service()->sweep();

        return $this->receipt($uuid);
    }

    private function journal(string $uuid): \Illuminate\Support\Collection
    {
        return OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $uuid)->orderBy('id')->get();
    }

    public function test_a_sale_is_numbered_signed_sent_and_stored_from_the_answer(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd();
        $this->customer->forceFill(['phone' => '+998901234567'])->save();
        $order = $this->makeOrder(OrderStatus::NEW, ['total_price' => 105000]);
        $this->travelTo('2026-12-15 06:30:15');

        $result = $this->issue($this->sale(orderId: (int) $order->id));

        $this->assertTrue($result->isIssued());
        $receipt = $this->receipt($result->receiptUuid);
        $this->assertSame('ofd_marketplace', $receipt->driver);
        $this->assertSame(['EZ000000000233', '1'], [$receipt->terminal_id, $receipt->receipt_number]);
        $this->assertMatchesRegularExpression('/^\d{12}$/', (string) $receipt->fiscal_sign);
        // The specification's http:// link is shown to customers as https://
        $this->assertSame('https://ofd.soliq.uz/epi?t=EZ000000000233&r=1&c=20261215113015&s=1', $receipt->qr_url);
        $this->assertSame('2026-12-15 06:30:15', $receipt->issued_at->toDateTimeString());
        $this->assertSame(['accepted', 0, 1], [$receipt->provider_payload['Message'], $receipt->provider_payload['Code'], $receipt->provider_payload['ReceiptSeq']]);
        // Not a production VFM: no legal force, never shown to a customer as a fiscal receipt
        $this->assertTrue($receipt->non_fiscal);

        // What went over the wire (fakeOfd verified the signature and that no certificate is inside)
        $this->assertCount(1, $this->ofdRequests);
        $sent = $this->ofdRequests[0];
        $this->assertSame([$this->ofdReceiptUrl(), 'application/octet-stream'], [$sent['url'], $sent['content_type']]);
        $this->assertSame([1, 0, 0, 0, 10500000, '2026-12-15 11:30:15'], [$sent['json']['ReceiptSeq'], $sent['json']['IsRefund'], $sent['json']['ReceiptType'], $sent['json']['ReceivedCash'], $sent['json']['ReceivedCard'], $sent['json']['Time']]);
        $this->assertSame(['PhoneNumber' => '998901234567', 'CardType' => 2, 'PPTID' => 'PAYME-77'], $sent['json']['ExtraInfo']);
        $this->assertSame(['TIN' => '301234567'], $sent['json']['Items'][0]['CommissionInfo']);

        // The journal: one row, the JSON as signed, the totals the daily report adds up
        $rows = $this->journal($receipt->uuid);
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame([(int) $this->store->id, 'EZ000000000233', 1, 'accepted', 0, false, 0, 10500000, $sent['json']['TotalVAT'], 1, false],
            [$row->store_id, $row->terminal_id, $row->receipt_seq, $row->status, $row->kind, $row->is_refund, $row->cash, $row->card, $row->vat, $row->sends, $row->uncertain]);
        $this->assertSame($sent['raw'], $row->request_json);
        $this->assertSame('2026-12-15 06:30:15', $row->receipt_time->toDateTimeString());
        $this->assertArrayNotHasKey('request_json', $row->toArray(), 'the signed document (it holds a phone) is not serialised');

        // The next receipt takes the next number; the same key is the same receipt, never a second number
        $second = $this->issue($this->sale());
        $this->assertSame('2', $this->receipt($second->receiptUuid)->receipt_number);
        $again = $this->issue($this->sale(key: $receipt->idempotency_key));
        $this->assertSame($receipt->uuid, $again->receiptUuid);
        $this->assertSame(2, OfdTerminal::first()->last_receipt_seq);
        $this->assertCount(2, $this->ofdRequests);
    }

    public function test_only_a_production_vfm_makes_a_fiscal_receipt(): void
    {
        $this->setUpOfd('production');
        $this->ofdTerminal(environment: 'production');
        $this->fakeOfd();

        $receipt = $this->receipt($this->issue($this->sale())->receiptUuid);

        $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->status);
        $this->assertFalse($receipt->non_fiscal);
    }

    public function test_issue_with_takes_the_named_driver_and_issue_stays_as_it_was(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd();

        // issue(): the store's own driver, exactly as before
        $own = $this->receipt($this->service()->issue($this->document())->receiptUuid);
        $this->assertSame('sandbox', $own->driver);
        $this->assertSame([], $this->ofdRequests);

        try {
            $this->service()->issueWith($this->sale(), 'no-such-driver');
            $this->fail('an unknown driver must be refused');
        } catch (\InvalidArgumentException) {
        }
        $this->assertSame(1, FiscalReceipt::count());

        // The document rules are the same ones (a refund needs its sale)
        try {
            $this->service()->issueWith($this->document(FiscalReceiptType::REFUND), OfdMarketplace::DRIVER);
            $this->fail('the validator applies to issueWith too');
        } catch (\App\Domain\Fiscal\FiscalException) {
        }

        // A store cannot route its own (POS) receipts through the platform's certificate
        $this->assertNotContains('ofd_marketplace', array_keys((array) config('fiscal.drivers')));
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'ofd_marketplace']])->save();
        $this->assertSame('sandbox', FiscalSettings::of($this->store->fresh())->driver());
        try {
            FiscalSettings::validatedUpdate(['fiscal_settings' => ['driver' => 'ofd_marketplace']], $this->store);
            $this->fail('an owner must not be able to choose the platform driver');
        } catch (ValidationException) {
        }
    }

    public function test_no_answer_keeps_the_receipt_pending_and_the_retry_sends_the_same_number_and_bytes(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([new ConnectionException('cURL error 28: Operation timed out'), ['__status' => 502]]);

        // The caller (a payment being confirmed) gets a result, never an exception
        $result = $this->issue($this->sale());
        $this->assertSame('pending', $result->status);
        $this->assertStringContainsString("OFD bilan bog'lanib bo'lmadi", (string) $result->error);
        $row = $this->journal($result->receiptUuid)[0];
        $this->assertSame(['allocated', 1, 1, true], [$row->status, $row->receipt_seq, $row->sends, $row->uncertain]);

        // HTTP 502: still no answer
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->retry($result->receiptUuid)->status);

        $receipt = $this->retry($result->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->status);
        $this->assertSame('1', $receipt->receipt_number);
        $this->assertSame(3, $receipt->attempts);
        $this->assertCount(3, $this->ofdRequests);
        $this->assertSame([$this->ofdRequests[0]['raw']], array_values(array_unique(array_column($this->ofdRequests, 'raw'))), 'every retry sent the same JSON');
        $rows = $this->journal($receipt->uuid);
        $this->assertCount(1, $rows);
        $this->assertSame(['accepted', 3, false], [$rows[0]->status, $rows[0]->sends, $rows[0]->uncertain]);
        $this->assertSame(1, OfdTerminal::first()->last_receipt_seq);
    }

    public function test_a_refusal_after_an_unanswered_send_says_the_receipt_may_be_registered_and_takes_no_second_number(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([new ConnectionException('timed out'), ['Code' => 10, 'Message' => 'ReceiptSeq already exists']]);

        $result = $this->issue($this->sale());
        $receipt = $this->retry($result->receiptUuid);

        $this->assertSame(FiscalReceiptStatus::FAILED, $receipt->status);
        $this->assertStringContainsString("OFD'da ro'yxatdan o'tgan bo'lishi mumkin", (string) $receipt->error);
        $this->assertStringContainsString('kod 10', (string) $receipt->error);
        $this->assertStringContainsString('ReceiptSeq already exists', (string) $receipt->error);
        $rows = $this->journal($receipt->uuid);
        // The refusal is an answer: the hint is in the text, the row itself is no longer waiting for one
        $this->assertSame([['rejected', 1, false]], $rows->map(fn ($row) => [$row->status, $row->receipt_seq, $row->uncertain])->all());

        // "Qayta yuborish": the same number and the same bytes again (the OFD may answer with the original now)
        $receipt = $this->service()->retryNow($receipt);
        $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->status);
        $this->assertSame('1', $receipt->receipt_number);
        $this->assertCount(1, $this->journal($receipt->uuid));
        $this->assertSame($this->ofdRequests[0]['raw'], $this->ofdRequests[2]['raw']);
        $this->assertSame(1, OfdTerminal::first()->last_receipt_seq);
    }

    public function test_send_later_codes_are_retried_with_the_same_number(): void
    {
        $this->ofdTerminal();
        // 1 I/O, 4 service, 11 later, 20/21 payment-system link, and a code the document does not know
        $this->fakeOfd([1, 4, 11, 20, 21, 77]);

        $result = $this->issue($this->sale());
        $this->assertSame('pending', $result->status);
        $this->assertStringContainsString('kod 1', (string) $result->error);
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(FiscalReceiptStatus::PENDING, $this->retry($result->receiptUuid)->status);
        }

        $receipt = $this->retry($result->receiptUuid);
        $this->assertSame([FiscalReceiptStatus::ISSUED, '1'], [$receipt->status, $receipt->receipt_number]);
        $this->assertSame([1], array_values(array_unique(array_map(fn (array $sent) => $sent['json']['ReceiptSeq'], $this->ofdRequests))));
        // The acceptance ended the doubt the unknown code (77: no answer about the number) had left
        $this->assertFalse($this->journal($receipt->uuid)[0]->uncertain);
    }

    public function test_a_refused_signature_is_retried_and_remembered_on_the_terminal_until_a_receipt_is_accepted(): void
    {
        $terminal = $this->ofdTerminal();
        $this->fakeOfd([5]);

        $result = $this->issue($this->sale());

        $this->assertSame('pending', $result->status);
        $this->assertStringContainsString('kod 5', (string) $result->error);
        $this->assertNotNull($terminal->fresh()->signature_rejected_at);

        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->retry($result->receiptUuid)->status);
        $this->assertNull($terminal->fresh()->signature_rejected_at);
    }

    public function test_permanent_codes_fail_the_receipt_with_the_ofd_text_and_a_manual_retry_reuses_the_number(): void
    {
        $this->ofdTerminal();
        foreach ([2, 3, 6, 10, 12, 30, 101] as $index => $code) {
            $this->fakeOfd([['Code' => $code, 'Message' => "detail {$code}"]]);

            $result = $this->issue($this->sale());

            $this->assertSame('failed', $result->status, "code {$code}");
            $this->assertStringContainsString("kod {$code}", (string) $result->error);
            $this->assertStringContainsString("detail {$code}", (string) $result->error);
            $this->assertStringNotContainsString("bo'lishi mumkin", (string) $result->error);
            $row = $this->journal($result->receiptUuid)[0];
            $this->assertSame(['rejected', $index + 1, $code], [$row->status, $row->receipt_seq, $row->response['Code']]);

            // The owner fixed the cause: "Qayta yuborish" sends the same receipt under the same number
            $receipt = $this->service()->retryNow($this->receipt($result->receiptUuid));
            $this->assertSame([FiscalReceiptStatus::ISSUED, (string) ($index + 1)], [$receipt->status, $receipt->receipt_number]);
            $this->assertCount(1, $this->journal($receipt->uuid));
        }
        $this->assertSame(7, OfdTerminal::first()->last_receipt_seq);
    }

    public function test_code_100_is_answered_with_a_new_time_and_the_same_number_at_once(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([100]);
        $this->travelTo('2026-12-15 06:30:15');

        $receipt = $this->receipt($this->issue($this->sale(soldAt: now()->subHours(10)))->receiptUuid);

        $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->status);
        $this->assertSame(1, $receipt->attempts);
        $this->assertSame([[1, '2026-12-15 01:30:15'], [1, '2026-12-15 11:30:15']], array_map(fn (array $sent) => [$sent['json']['ReceiptSeq'], $sent['json']['Time']], $this->ofdRequests));
        $row = $this->journal($receipt->uuid)[0];
        $this->assertSame(['accepted', 2, $this->ofdRequests[1]['raw']], [$row->status, $row->sends, $row->request_json]);

        // Twice in a row: not a loop, the receipt waits for its next attempt
        $this->fakeOfd([100, 100]);
        $result = $this->issue($this->sale());
        $this->assertSame('pending', $result->status);
        $this->assertCount(4, $this->ofdRequests);
    }

    public function test_a_time_the_ofd_would_refuse_is_replaced_before_sending(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([11]);
        $this->travelTo('2026-12-15 06:30:15');

        // An offline sale receipted two days later
        $old = $this->issue($this->sale(soldAt: now()->subDays(2)));
        $this->assertSame('2026-12-15 11:30:15', $this->ofdRequests[0]['json']['Time']);

        // Still unsent a day later: the retry re-times and re-signs, with the same number
        $this->travel(26)->hours();
        $this->service()->sweep();
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->receipt($old->receiptUuid)->status);
        $this->assertSame([1, '2026-12-16 13:30:15'], [$this->ofdRequests[1]['json']['ReceiptSeq'], $this->ofdRequests[1]['json']['Time']]);
    }

    public function test_an_answer_for_another_receipt_is_not_taken_as_this_ones(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([['ReceiptSeq' => 999], ['TerminalID' => 'ZZ000000000001']]);

        $result = $this->issue($this->sale());
        $this->assertSame('pending', $result->status);
        $this->assertNull($this->receipt($result->receiptUuid)->fiscal_sign);
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->retry($result->receiptUuid)->status);

        $this->assertSame([FiscalReceiptStatus::ISSUED, '1'], [$this->retry($result->receiptUuid)->status, $this->receipt($result->receiptUuid)->receipt_number]);
    }

    public function test_without_a_usable_terminal_the_receipt_waits_and_nothing_is_sent(): void
    {
        $this->fakeOfd();

        // No VFM at all
        $result = $this->issue($this->sale());
        $this->assertSame('pending', $result->status);
        $this->assertStringContainsString("faol VFM", (string) $result->error);
        $this->assertSame(0, OfdMarketplaceReceipt::count());

        // An expired certificate
        $terminal = $this->ofdTerminal();
        $terminal->forceFill(['not_after' => now()->subDay()])->save();
        $this->assertStringContainsString('muddati tugagan', (string) $this->retry($result->receiptUuid)->error);

        // The key file is gone (a wrong mount): not the receipt's fault either
        $terminal->forceFill(['not_after' => now()->addYear()])->save();
        rename("{$this->ofdKeyDir}/{$terminal->key_name}.key", "{$this->ofdKeyDir}/moved.key.bak");
        $receipt = $this->retry($result->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::PENDING, $receipt->status);
        $this->assertStringContainsString('kaliti fayli topilmadi', (string) $receipt->error);
        $this->assertSame([], $this->ofdRequests);

        rename("{$this->ofdKeyDir}/moved.key.bak", "{$this->ofdKeyDir}/{$terminal->key_name}.key");
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->retry($result->receiptUuid)->status);
        $this->assertCount(1, $this->ofdRequests);
    }

    public function test_a_receipt_numbered_on_a_retired_terminal_takes_a_new_number_on_the_active_one(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([11]);
        $result = $this->issue($this->sale());
        $accepted = $this->issue($this->sale());
        $this->assertSame(['pending', 'issued'], [$result->status, $accepted->status]);

        $this->ofdTerminal('EZ000000000002');
        $receipt = $this->retry($result->receiptUuid);

        $this->assertSame([FiscalReceiptStatus::ISSUED, 'EZ000000000002', '1'], [$receipt->status, $receipt->terminal_id, $receipt->receipt_number]);
        $this->assertSame([['EZ000000000001', 1, 'replaced'], ['EZ000000000002', 1, 'accepted']],
            $this->journal($receipt->uuid)->map(fn ($row) => [$row->terminal_id, $row->receipt_seq, $row->status])->all());
        // The receipt accepted on the old VFM stays what it was
        $this->assertSame(['EZ000000000001', '2'], [$this->receipt($accepted->receiptUuid)->terminal_id, $this->receipt($accepted->receiptUuid)->receipt_number]);
    }

    public function test_a_receipt_the_ofd_took_before_the_worker_died_is_not_sent_again(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([11]);
        $result = $this->issue($this->sale());

        // The answer of a later attempt reached the journal, the receipt row was never written (the worker died)
        $row = $this->journal($result->receiptUuid)[0];
        $row->forceFill(['status' => 'accepted', 'response' => ['Code' => 0, 'Message' => 'accepted', 'TerminalID' => 'EZ000000000233', 'ReceiptSeq' => 1, 'DateTime' => '20261215113015', 'FiscalSign' => '000000000042', 'QRCodeURL' => 'https://ofd.soliq.uz/epi?t=1']])->save();

        $receipt = $this->retry($result->receiptUuid);

        $this->assertSame([FiscalReceiptStatus::ISSUED, '000000000042', '1', 'https://ofd.soliq.uz/epi?t=1'], [$receipt->status, $receipt->fiscal_sign, $receipt->receipt_number, $receipt->qr_url]);
        $this->assertCount(1, $this->ofdRequests);

        // The journal answers for its own store only
        $gateway = app(OfdMarketplaceGateway::class);
        $this->assertNotNull($gateway->status($receipt, $this->store));
        $foreign = (clone $receipt)->forceFill(['store_id' => $this->foreignStore->id]);
        $this->assertNull($gateway->status($foreign, $this->foreignStore));
    }

    public function test_refunds_name_the_sale_and_a_sale_of_another_driver_is_not_refunded_here(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd();
        $this->travelTo('2026-12-15 06:30:15');
        $lines = [$this->ofdLine('90000', 'Osh', '2', '50000'), $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat')];
        $sale = $this->receipt($this->issue($this->sale($lines))->receiptUuid);

        $refund = function (string $amount, array $earlier = [], ?FiscalReceipt $of = null) use ($lines, $sale): FiscalIssueResult {
            $of ??= $sale;
            $refundLines = OfdRefundLines::forAmount($lines, Money::of($amount), $earlier);

            return $this->service()->issueWith($this->document(FiscalReceiptType::REFUND, $refundLines, [$this->card($amount, 'PAYME-77')], key: "ofd:{$of->uuid}:refund:" . Money::of($amount)->toTiyin(), original: $of->uuid), OfdMarketplace::DRIVER);
        };

        $this->travel(1)->hours();
        $partial = $this->receipt($refund('35000')->receiptUuid);
        $this->assertSame([FiscalReceiptStatus::ISSUED, '2'], [$partial->status, $partial->receipt_number]);
        $sent = $this->ofdRequests[1]['json'];
        $this->assertSame([2, 1, 0, 3500000], [$sent['ReceiptSeq'], $sent['IsRefund'], $sent['ReceiptType'], $sent['ReceivedCard']]);
        $this->assertSame(['TerminalID' => 'EZ000000000233', 'ReceiptSeq' => '1', 'DateTime' => '20261215113015', 'FiscalSign' => $sale->fiscal_sign], $sent['RefundInfo']);
        $this->assertSame([[10000000, 7000000], [1500000, 1000000]], array_map(fn (array $item) => [$item['Price'], $item['Discount']], $sent['Items']));
        $row = $this->journal($partial->uuid)[0];
        $this->assertSame([true, 0, 3500000], [$row->is_refund, $row->kind, $row->card]);

        // The rest: together the refunds are the sale, line by line
        $rest = $this->receipt($refund('70000', [$partial->toDocument()->lines])->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::ISSUED, $rest->status);
        $this->assertSame([6000000, 1000000], array_map(fn (array $item) => $item['Price'] - $item['Discount'], $this->ofdRequests[2]['json']['Items']));

        // A sale the store's own driver registered (or a payment provider's): its refund is refused, nothing is sent
        $own = $this->receipt($this->service()->issue($this->document(lines: $lines))->receiptUuid);
        $foreign = $refund('1000', of: $own);
        $this->assertSame('failed', $foreign->status);
        $this->assertStringContainsString("OFD marketpleys orqali ro'yxatdan o'tmagan", (string) $foreign->error);
        $this->assertCount(3, $this->ofdRequests);
        $this->assertSame(3, OfdTerminal::first()->last_receipt_seq, 'a receipt that cannot be mapped takes no number');
    }

    public function test_a_receipt_that_cannot_be_mapped_fails_without_a_number_or_a_send(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd();

        $result = $this->issue($this->sale([$this->ofdLine('5000', package: null)]));

        $this->assertSame('failed', $result->status);
        $this->assertStringContainsString('qadoq kodi', (string) $result->error);
        $this->assertSame([0, 0], [OfdMarketplaceReceipt::count(), OfdTerminal::first()->last_receipt_seq]);
        $this->assertSame([], $this->ofdRequests);
    }

    /**
     * The owner's "Qayta yuborish" is a tenant request: with row-level security on, its transactions run as the tenant
     * role of that store. Taking a number (the platform's terminal row) and writing the journal must work there, and
     * the journal shows a store nothing of another one.
     */
    public function test_inside_a_tenant_request_the_gateway_works_and_sees_only_its_own_stores_journal(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([30]);
        $tenant = app(TenantContext::class);
        $failed = $this->issue($this->sale());
        $this->assertSame('failed', $failed->status);

        $receipt = $tenant->runAs((int) $this->store->id, fn () => $this->service()->retryNow($this->receipt($failed->receiptUuid)));
        $this->assertSame([FiscalReceiptStatus::ISSUED, '1'], [$receipt->status, $receipt->receipt_number]);

        $second = $tenant->runAs((int) $this->store->id, fn () => $this->issue($this->sale()));
        $this->assertSame(['issued', '2'], [$second->status, $this->receipt($second->receiptUuid)->receipt_number]);

        $this->assertSame(2, $tenant->runAs((int) $this->store->id, fn () => OfdMarketplaceReceipt::count()));
        $this->assertSame(0, $tenant->runAs((int) $this->foreignStore->id, fn () => OfdMarketplaceReceipt::count()));
        $this->assertNull($tenant->runAs((int) $this->foreignStore->id, fn () => app(OfdMarketplaceGateway::class)->status($receipt, $this->store)));
        $this->assertSame(2, OfdMarketplaceReceipt::count());
    }

    /** A refund of $amount of $sale (a sale of the default two lines) */
    private function refundOf(FiscalReceipt $sale, string $amount): FiscalIssueResult
    {
        $lines = [$this->ofdLine('90000', 'Osh', '2', '50000'), $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat')];

        return $this->service()->issueWith($this->document(FiscalReceiptType::REFUND, OfdRefundLines::forAmount($lines, Money::of($amount)), [$this->card($amount, 'PAYME-77')],
            key: "ofd:{$sale->uuid}:refund:" . Money::of($amount)->toTiyin(), original: $sale->uuid), OfdMarketplace::DRIVER);
    }

    /**
     * Review S1: the journal says "the OFD may hold this number" from the moment the request leaves, not only once the
     * send has failed: a worker killed while it waits for the answer leaves exactly this state behind.
     */
    public function test_the_row_is_uncertain_while_the_request_is_on_the_wire_and_a_killed_worker_retries_the_same_bytes(): void
    {
        $this->ofdTerminal();
        $this->customer->forceFill(['phone' => '+998901234567'])->save();
        $order = $this->makeOrder(OrderStatus::NEW, ['total_price' => 105000]);
        $onTheWire = [];
        $this->fakeOfd([function () use (&$onTheWire) {
            $row = OfdMarketplaceReceipt::sole();
            $onTheWire = [$row->status, $row->sends, $row->uncertain];

            return 11;
        }]);

        $result = $this->issue($this->sale(orderId: (int) $order->id));

        $this->assertSame(['allocated', 1, true], $onTheWire);
        // "Send later" is an answer: this send is known not to have registered anything
        $this->assertFalse($this->journal($result->receiptUuid)[0]->uncertain);

        // The worker dies during the next send: what it leaves is the row as it was on the wire
        $this->journal($result->receiptUuid)[0]->forceFill(['sends' => 2, 'uncertain' => true])->save();
        // Whatever changed meanwhile (the buyer's phone here), the retry repeats the document the OFD may hold
        $this->customer->forceFill(['phone' => '+998907654321'])->save();
        $receipt = $this->retry($result->receiptUuid);

        $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->status);
        $this->assertSame($this->ofdRequests[0]['raw'], $this->ofdRequests[1]['raw']);
        $this->assertSame('998901234567', $this->ofdRequests[1]['json']['ExtraInfo']['PhoneNumber']);
        $this->assertSame(['accepted', 3, false], [$this->journal($receipt->uuid)[0]->status, $this->journal($receipt->uuid)[0]->sends, $this->journal($receipt->uuid)[0]->uncertain]);
    }

    /**
     * Review N2: a request that certainly never left (no address, a refused connection, a broken CA file) does not
     * make the number uncertain; a timeout does.
     */
    public function test_a_request_that_never_left_does_not_make_the_number_uncertain(): void
    {
        $this->ofdTerminal();
        $refused = fn (int $errno) => new ConnectionException("cURL error {$errno}", 0, new \GuzzleHttp\Exception\ConnectException("cURL error {$errno}", new \GuzzleHttp\Psr7\Request('POST', 'https://ofd.test'), null, ['errno' => $errno]));
        // 7 connection refused, 6 host not resolved, 77 CA file unreadable; 28 is a timeout: the request may be there
        $this->fakeOfd([$refused(7), $refused(6), $refused(77), $refused(28)]);

        $result = $this->issue($this->sale());
        $this->assertSame('pending', $result->status);
        $this->assertFalse($this->journal($result->receiptUuid)[0]->uncertain);
        foreach ([false, false, true] as $uncertain) {
            $this->assertSame(FiscalReceiptStatus::PENDING, $this->retry($result->receiptUuid)->status);
            $this->assertSame($uncertain, $this->journal($result->receiptUuid)[0]->uncertain);
        }
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->retry($result->receiptUuid)->status);

        // No address at all: nothing is sent, nothing is counted as a send
        config(['fiscal.ofd_marketplace.base_url' => null, 'fiscal.ofd_marketplace.default_base_urls.emulator' => null]);
        $unsent = $this->issue($this->sale());
        $this->assertSame('pending', $unsent->status);
        $this->assertSame([0, false], [$this->journal($unsent->receiptUuid)[0]->sends, $this->journal($unsent->receiptUuid)[0]->uncertain]);
    }

    /**
     * Review S2: an unanswered receipt that grew older than a day is sent again as it was (only that can bring the
     * first answer back), never with a new time before the OFD was asked. Re-review N1: nor after it: the OFD's code
     * 100 for a number it may hold fails the receipt for the team's check (OfdGatewayOverlapTest); a new time is only
     * given to a number the OFD cannot hold (test_code_100_is_answered_with_a_new_time_and_the_same_number_at_once).
     */
    public function test_a_stale_unanswered_receipt_is_sent_again_as_it_was_and_never_given_a_new_time(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([new ConnectionException('timed out'), 100]);
        $this->travelTo('2026-12-15 06:30:15');

        $result = $this->issue($this->sale());
        $this->travel(26)->hours();
        $this->service()->sweep();

        $receipt = $this->receipt($result->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::FAILED, $receipt->status);
        $this->assertSame(['2026-12-15 11:30:15', '2026-12-15 11:30:15'], array_map(fn (array $sent) => $sent['json']['Time'], $this->ofdRequests));
        $this->assertSame($this->ofdRequests[0]['raw'], $this->ofdRequests[1]['raw']);
        $this->assertSame([1, 1], array_map(fn (array $sent) => $sent['json']['ReceiptSeq'], $this->ofdRequests));
    }

    /**
     * Review S3: a receipt whose send on the old VFM got no answer is finished on that VFM (it may be registered there
     * already): a second number on the new VFM could make two fiscal receipts of one sale.
     */
    public function test_an_unanswered_receipt_is_finished_on_its_retired_terminal_and_never_given_a_second_number(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([new ConnectionException('timed out'), new ConnectionException('timed out')]);
        $first = $this->issue($this->sale());
        $second = $this->issue($this->sale());

        $new = $this->ofdTerminal('EZ000000000002');
        // Only the first receipt's next attempt (a sweep would take both)
        $this->service()->attempt((int) $this->receipt($first->receiptUuid)->id, force: true);
        $receipt = $this->receipt($first->receiptUuid);

        $this->assertSame([FiscalReceiptStatus::ISSUED, 'EZ000000000001', '1'], [$receipt->status, $receipt->terminal_id, $receipt->receipt_number]);
        $this->assertSame(['EZ000000000001', $this->ofdRequests[0]['raw']], [$this->ofdRequests[2]['terminal'], $this->ofdRequests[2]['raw']]);
        $this->assertSame([['EZ000000000001', 1, 'accepted']], $this->journal($receipt->uuid)->map(fn ($row) => [$row->terminal_id, $row->receipt_seq, $row->status])->all());

        // The old certificate ran out before the second one was answered: nothing more can be sent with it, and a new
        // number is not taken either. The receipt fails with a text that sends the team to the OFD
        OfdTerminal::where('terminal_id', 'EZ000000000001')->update(['not_after' => now()->subMinute()]);
        $this->service()->attempt((int) $this->receipt($second->receiptUuid)->id, force: true);
        $stuck = $this->receipt($second->receiptUuid);

        $this->assertSame(FiscalReceiptStatus::FAILED, $stuck->status);
        $this->assertStringContainsString("OFD'da ro'yxatdan o'tgan bo'lishi mumkin", (string) $stuck->error);
        $this->assertStringContainsString('EZ000000000001', (string) $stuck->error);
        $this->assertCount(3, $this->ofdRequests);
        $this->assertSame([['EZ000000000001', 2, 'allocated', true]], $this->journal($stuck->uuid)->map(fn ($row) => [$row->terminal_id, $row->receipt_seq, $row->status, $row->uncertain])->all());
        $this->assertSame(0, $new->fresh()->last_receipt_seq);
    }

    /**
     * Step D review B1: a number whose send once got no usable answer stays "may be registered" after the OFD refuses
     * a later send for good (journal column may_be_registered, cleared only by an acceptance). Such a row is sent
     * again byte for byte (never mapped afresh) and never replaced by a number on another VFM.
     *
     * @return array<string, array{0: list<array<string, mixed>|int|\Throwable>, 1: bool}>
     */
    public static function doubtfulThenRefused(): array
    {
        return [
            'no answer, then refused' => [[new ConnectionException('timed out'), 10], false],
            'an "accepted" that is not this receipt\'s, then refused' => [[['FiscalSign' => ''], 10], false],
            'no answer, then code 100 (no new time under a number the OFD may hold)' => [[new ConnectionException('timed out'), 100], false],
            'no answer on a VFM retired since, then refused there' => [[new ConnectionException('timed out'), 10], true],
        ];
    }

    /**
     * @param  list<array<string, mixed>|int|\Throwable>  $answers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('doubtfulThenRefused')]
    public function test_a_number_refused_after_a_doubtful_send_stays_may_be_registered(array $answers, bool $rotate): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd($answers);
        $result = $this->issue($this->sale());
        $this->assertSame('pending', $result->status);
        $this->assertSame(['allocated', true], [$this->journal($result->receiptUuid)[0]->status, $this->journal($result->receiptUuid)[0]->uncertain]);
        $new = $rotate ? $this->ofdTerminal('EZ000000000002') : null;

        $this->service()->attempt((int) $this->receipt($result->receiptUuid)->id, force: true);

        $failed = $this->receipt($result->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::FAILED, $failed->status);
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin", (string) $failed->error);
        $row = $this->journal($failed->uuid)->sole();
        $this->assertSame(['EZ000000000001', 1, 'rejected', false, true], [$row->terminal_id, $row->receipt_seq, $row->status, $row->uncertain, $row->may_be_registered]);
        $stored = $row->request_json;
        $sent = count($this->ofdRequests);

        // "Qayta yuborish" a day later (the row would be re-timed if it were mapped again): the stored bytes
        $this->travel(30)->hours();
        $this->fakeOfd([10]);
        $failed = $this->service()->retryNow($failed);
        $this->assertSame(FiscalReceiptStatus::FAILED, $failed->status);
        $this->assertSame([$stored, 'EZ000000000001'], [$this->ofdRequests[$sent]['raw'], $this->ofdRequests[$sent]['terminal']]);
        $sent++;

        // And (in every case now) after a rotation: still the same number on its own VFM, never a second number
        $new ??= $this->ofdTerminal('EZ000000000002');
        $this->fakeOfd([10]);
        $again = $this->service()->retryNow($failed);
        $this->assertSame(FiscalReceiptStatus::FAILED, $again->status);
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin", (string) $again->error);
        $this->assertCount($sent + 1, $this->ofdRequests);
        $this->assertSame([$stored, 'EZ000000000001'], [$this->ofdRequests[$sent]['raw'], $this->ofdRequests[$sent]['terminal']]);
        $row = $this->journal($failed->uuid)->sole();
        $this->assertSame(['rejected', true, $stored], [$row->status, $row->may_be_registered, $row->request_json]);
        $this->assertSame(0, $new->fresh()->last_receipt_seq);

        // An acceptance of this very number is what ends the doubt
        $this->fakeOfd();
        $issued = $this->service()->retryNow($again);
        $this->assertSame([FiscalReceiptStatus::ISSUED, 'EZ000000000001', '1'], [$issued->status, $issued->terminal_id, $issued->receipt_number]);
        $row = $this->journal($failed->uuid)->sole();
        $this->assertSame(['accepted', false, false], [$row->status, $row->uncertain, $row->may_be_registered]);
        $this->assertSame(0, $new->fresh()->last_receipt_seq);
    }

    public function test_a_doubtful_number_whose_certificate_ran_out_is_never_replaced(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([new ConnectionException('timed out'), 10]);
        $result = $this->issue($this->sale());
        $this->service()->attempt((int) $this->receipt($result->receiptUuid)->id, force: true);
        $new = $this->ofdTerminal('EZ000000000002');
        OfdTerminal::where('terminal_id', 'EZ000000000001')->update(['not_after' => now()->subMinute()]);

        $failed = $this->service()->retryNow($this->receipt($result->receiptUuid));

        $this->assertSame(FiscalReceiptStatus::FAILED, $failed->status);
        $this->assertStringContainsString("OFD'da ro'yxatdan o'tgan bo'lishi mumkin", (string) $failed->error);
        $this->assertCount(2, $this->ofdRequests);
        $this->assertSame([['EZ000000000001', 1, 'rejected', true]], $this->journal($failed->uuid)->map(fn ($row) => [$row->terminal_id, $row->receipt_seq, $row->status, $row->may_be_registered])->all());
        $this->assertSame(0, $new->fresh()->last_receipt_seq);
    }

    /** A refusal with no doubtful send before it leaves nothing behind: the row may be mapped afresh and replaced */
    public function test_a_plain_refusal_is_not_may_be_registered(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([10]);
        $result = $this->issue($this->sale());

        $row = $this->journal($result->receiptUuid)->sole();
        $this->assertSame(['rejected', false, false], [$row->status, $row->uncertain, $row->may_be_registered]);
        $this->assertStringNotContainsString("ro'yxatdan o'tgan bo'lishi mumkin", (string) $this->receipt($result->receiptUuid)->error);
    }

    /** Step D review N3: the OFD's free text may repeat the buyer's phone; it is masked before anything keeps it */
    public function test_a_phone_number_in_the_ofds_message_is_masked_before_it_is_stored_or_logged(): void
    {
        Log::spy();
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([['Code' => 10, 'Message' => 'ExtraInfo.PhoneNumber 998901234567 (901234567) invalid; Items[0].SPIC 10202001001000001; EZ000000000001; +998 90 123 45 67 / 12345678'], ['Code' => 5, 'Message' => 'bad signature for 998901234567']]);

        $result = $this->issue($this->sale());

        $receipt = $this->receipt($result->receiptUuid);
        $row = $this->journal($result->receiptUuid)->sole();
        foreach ([(string) $receipt->error, (string) $row->response['Message'], json_encode($row->response)] as $kept) {
            $this->assertStringNotContainsString('998901234567', $kept);
            $this->assertStringNotContainsString('901234567', $kept);
        }
        // What the operator needs stays readable: the field, the MXIK code (17 digits), the VFM, short numbers
        $this->assertStringContainsString('ExtraInfo.PhoneNumber ••• (•••) invalid; Items[0].SPIC 10202001001000001; EZ000000000001', (string) $receipt->error);
        $this->assertStringContainsString('12345678', (string) $receipt->error);
        $this->assertSame('kod 10', mb_substr(\App\Domain\Fiscal\Ofd\OfdAnswer::fromArray(['Code' => 10, 'Message' => 'x'])->describe(), 0, 6));

        // A log line that quotes the message (the signature refusal) is masked too
        $this->issue($this->sale());
        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'signature was refused') && $context['message'] === 'bad signature for •••')->once();
    }

    /** Review S5: a production VFM alone does not make a receipt fiscal: the link must be the tax service's */
    public function test_a_production_receipt_whose_link_is_not_the_tax_services_is_not_fiscal(): void
    {
        $this->setUpOfd('production');
        $this->ofdTerminal(environment: 'production');
        $this->fakeOfd([['QRCodeURL' => 'https://ofd.example/epi?t=1'], ['QRCodeURL' => '']]);

        foreach ([1, 2] as $ignored) {
            $receipt = $this->receipt($this->issue($this->sale())->receiptUuid);
            $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->status);
            $this->assertTrue($receipt->non_fiscal);
        }
    }

    /**
     * Review S5, for the tests of the later steps: a production flow answered by the emulator needs a certificate of
     * the stand-in authority (the emulator's own is refused as a production VFM) and the emulator's link host among
     * the tax hosts; without the latter the receipt is registered but not fiscal.
     */
    public function test_the_emulator_can_stand_in_for_the_production_ofd_only_with_a_stand_in_certificate(): void
    {
        $this->setUpOfd('production');
        $pki = \Tests\Support\OfdTestPki::standIn();
        $pki->fakeHttp();
        $issued = $pki->issue();
        file_put_contents("{$this->ofdKeyDir}/stand-in.key", $issued['key']);
        chmod("{$this->ofdKeyDir}/stand-in.key", 0600);
        $terminals = app(\App\Domain\Fiscal\Ofd\OfdTerminals::class);
        $terminals->install($issued['certificate'], 'production', 'stand-in');
        $terminals->activate($issued['terminal_id']);

        $plain = $this->receipt($this->issue($this->sale())->receiptUuid);
        $this->assertSame([FiscalReceiptStatus::ISSUED, true], [$plain->status, $plain->non_fiscal], (string) $plain->error);

        config(['fiscal.ofd_marketplace.qr_https_hosts' => ['ofd.soliq.uz', 'fiscal-sandbox.invalid']]);
        $fiscal = $this->receipt($this->issue($this->sale())->receiptUuid);
        $this->assertSame([FiscalReceiptStatus::ISSUED, false, $issued['terminal_id'], '2'], [$fiscal->status, $fiscal->non_fiscal, $fiscal->terminal_id, $fiscal->receipt_number], (string) $fiscal->error);
    }

    /**
     * Review S6: "not found" (code 12) for a refund is usually the OFD not having finished the sale yet: it is tried
     * again (within the usual attempts); for a sale it stays a refusal.
     */
    public function test_not_found_is_retried_for_a_refund(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd();
        $sale = $this->receipt($this->issue($this->sale())->receiptUuid);

        $this->fakeOfd([['Code' => 12, 'Message' => 'receipt not found']]);
        $refund = $this->refundOf($sale, '35000');

        $this->assertSame('pending', $refund->status);
        $this->assertStringContainsString('kod 12', (string) $refund->error);
        $this->assertSame(['allocated', false], [$this->journal($refund->receiptUuid)[0]->status, $this->journal($refund->receiptUuid)[0]->uncertain]);
        $this->assertSame([FiscalReceiptStatus::ISSUED, '2'], [$this->retry($refund->receiptUuid)->status, $this->receipt($refund->receiptUuid)->receipt_number]);

        $this->assertTrue(\App\Domain\Fiscal\Ofd\OfdErrorCode::isRetryableFor(12, true));
        $this->assertFalse(\App\Domain\Fiscal\Ofd\OfdErrorCode::isRetryableFor(12, false));
        $this->assertFalse(\App\Domain\Fiscal\Ofd\OfdErrorCode::isRetryableFor(10, true));
    }

    /**
     * Review S7: a database error while the journal is written carries the signed document (the buyer's phone) in its
     * bindings: it must not reach the error reporter or the receipt's error text.
     */
    public function test_a_journal_write_error_never_carries_the_document_to_the_error_reporter(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd();
        $this->customer->forceFill(['phone' => '+998901234567'])->save();
        $order = $this->makeOrder(OrderStatus::NEW, ['total_price' => 105000]);
        \Illuminate\Support\Facades\Exceptions::fake();

        $fail = true;
        OfdMarketplaceReceipt::saving(function (OfdMarketplaceReceipt $row) use (&$fail) {
            if ($fail) {
                throw new \Illuminate\Database\QueryException('pgsql', 'insert into "ofd_marketplace_receipts" ("request_json") values (?)', [$row->request_json], new \PDOException('SQLSTATE[53300]: too many connections'));
            }
        });

        try {
            $result = $this->issue($this->sale(orderId: (int) $order->id));

            $this->assertSame('pending', $result->status);
            $this->assertStringContainsString('jurnal', (string) $result->error);
            $this->assertStringNotContainsString('998901234567', (string) $result->error);
            $this->assertStringNotContainsString('insert into', (string) $result->error);
            \Illuminate\Support\Facades\Exceptions::assertNothingReported();
            $this->assertSame([], $this->ofdRequests);
        } finally {
            $fail = false;
        }

        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->retry($result->receiptUuid)->status);
    }

    /** Review N3: "accepted" without a fiscal sign is not an acceptance of a sale */
    public function test_an_accepted_sale_without_a_fiscal_sign_is_not_taken_as_registered(): void
    {
        $this->ofdTerminal();
        $this->fakeOfd([['FiscalSign' => '']]);

        $result = $this->issue($this->sale());

        $this->assertSame('pending', $result->status);
        $this->assertSame(['allocated', true], [$this->journal($result->receiptUuid)[0]->status, $this->journal($result->receiptUuid)[0]->uncertain]);
        $receipt = $this->retry($result->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->status);
        $this->assertMatchesRegularExpression('/^\d{12}$/', (string) $receipt->fiscal_sign);
        $this->assertSame($this->ofdRequests[0]['raw'], $this->ofdRequests[1]['raw']);
    }

    /** Review N1: one receipt has at most one open number */
    public function test_a_receipt_cannot_hold_two_open_numbers(): void
    {
        $terminal = $this->ofdTerminal();
        $receipt = (new FiscalReceipt())->forceFill(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => (int) $this->store->id]);
        $row = fn (int $seq) => ['request_json' => '{}', 'receipt_time' => now()];
        $terminals = app(\App\Domain\Fiscal\Ofd\OfdTerminals::class);
        $terminals->allocate($terminal, $receipt, $row);

        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => $terminals->allocate($terminal, $receipt, $row));
            $this->fail('a second open number for the same receipt must be refused');
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
        }
        // The number the refused row would have taken was not used up
        $this->assertSame(1, $terminal->fresh()->last_receipt_seq);
    }

    public function test_the_receipt_link_is_upgraded_only_for_the_tax_hosts(): void
    {
        $this->assertSame('https://ofd.soliq.uz/epi?t=EZ1&r=2', OfdMarketplaceGateway::qrUrl('http://ofd.soliq.uz/epi?t=EZ1&r=2'));
        $this->assertSame('https://ofd.soliq.uz/x', OfdMarketplaceGateway::qrUrl('https://ofd.soliq.uz/x'));
        $this->assertSame('http://ofd.soliq.uz.evil.example/x', OfdMarketplaceGateway::qrUrl('http://ofd.soliq.uz.evil.example/x'));
        $this->assertSame('https://fiscal-sandbox.invalid/check?t=1', OfdMarketplaceGateway::qrUrl('https://fiscal-sandbox.invalid/check?t=1'));
        $this->assertNull(OfdMarketplaceGateway::qrUrl(''));
        $this->assertNull(OfdMarketplaceGateway::qrUrl(null));
    }
}
