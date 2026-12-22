<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocumentValidator;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\Ofd\OfdDailyReportSender;
use App\Domain\Fiscal\Ofd\OfdTestReceipts;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Wave F step C2: `ofd:test-receipts` issues the samples the OFD's conclusion asks for (technical instruction 4.2.1 -
 * 4.2.6) on the active VFM and the emulator, with its real rules, accepts every one — the refund of a credit receipt
 * included, which only this command can make (the tills' validator still refuses it).
 */
class OfdTestReceiptsTest extends TestCase
{
    use OfdOpsFixtures;
    use RefreshDatabase;

    private string $out = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdOps();
        $this->out = "{$this->ofdKeyDir}/samples";
    }

    private function samples(): OfdTestReceipts
    {
        return app(OfdTestReceipts::class);
    }

    public function test_the_whole_set_is_accepted_by_the_emulator(): void
    {
        $terminal = $this->installTerminal();

        $results = $this->samples()->run($this->store);

        $this->assertSame(OfdTestReceipts::SAMPLES, array_column($results, 'sample'));
        foreach ($results as $result) {
            $this->assertTrue($result['ok'], "{$result['sample']}: " . ($result['error'] ?? ''));
            $this->assertSame($terminal->terminal_id, $result['terminal_id']);
            $this->assertNotNull($this->emulator->accepted($terminal->terminal_id, (int) $result['receipt_seq']), "{$result['sample']} reached the OFD");
        }
        // One number each, in order, none skipped
        $this->assertSame(range(1, 7), array_column($results, 'receipt_seq'));
        $this->assertSame(7, $terminal->fresh()->last_receipt_seq);

        $by = array_column($results, null, 'sample');
        $request = fn (string $sample) => $by[$sample]['request'];

        // 4.2.1 / 4.2.2: a sale and its refund, with the fiscal sign and a QR link
        $this->assertSame([0, 0, 2_500_000, 0], [$request('sale')['ReceiptType'], $request('sale')['IsRefund'], $request('sale')['ReceivedCard'], $request('sale')['ReceivedCash']]);
        $this->assertSame(self::STORE_TIN, $request('sale')['Items'][0]['CommissionInfo']['TIN']);
        $this->assertSame([self::DISH_MXIK, self::DISH_PACKAGE], [$request('sale')['Items'][0]['SPIC'], $request('sale')['Items'][0]['PackageCode']]);
        $this->assertNotEmpty($by['sale']['fiscal_sign']);
        $this->assertStringStartsWith('http', (string) $by['sale']['qr_url']);
        $this->assertSame([0, 1], [$request('sale_refund')['ReceiptType'], $request('sale_refund')['IsRefund']]);
        $this->assertSame([$terminal->terminal_id, '1', $by['sale']['fiscal_sign']], [$request('sale_refund')['RefundInfo']['TerminalID'], (string) $request('sale_refund')['RefundInfo']['ReceiptSeq'], $request('sale_refund')['RefundInfo']['FiscalSign']]);

        // 4.2.3 / 4.2.4: an advance and its refund
        $this->assertSame([1, 0, 1_000_000], [$request('advance')['ReceiptType'], $request('advance')['IsRefund'], $request('advance')['ReceivedCard']]);
        $this->assertSame([1, 1, '3'], [$request('advance_refund')['ReceiptType'], $request('advance_refund')['IsRefund'], (string) $request('advance_refund')['RefundInfo']['ReceiptSeq']]);

        // 4.2.5: the sale on credit (10 000 now of 30 000) and the credit receipt that pays 5 000 of the rest
        $this->assertSame([0, 1_000_000], [$request('credit_sale')['ReceiptType'], $request('credit_sale')['ReceivedCard'] + $request('credit_sale')['ReceivedCash']]);
        $this->assertSame(3_000_000, array_sum(array_column($request('credit_sale')['Items'], 'Price')));
        $this->assertSame([2, 0, 500_000, '5'], [$request('credit')['ReceiptType'], $request('credit')['IsRefund'], $request('credit')['ReceivedCard'], (string) $request('credit')['SaleReceiptInfo']['ReceiptSeq']]);

        // 4.2.6: the refund of the credit receipt names the credit receipt and keeps the sale it belongs to
        $refund = $request('credit_refund');
        $this->assertSame([2, 1, 500_000], [$refund['ReceiptType'], $refund['IsRefund'], $refund['ReceivedCard']]);
        $this->assertSame([$terminal->terminal_id, '6'], [$refund['RefundInfo']['TerminalID'], (string) $refund['RefundInfo']['ReceiptSeq']]);
        $this->assertSame($request('credit')['SaleReceiptInfo'], $refund['SaleReceiptInfo']);
        $this->assertSame($request('credit')['Items'], $refund['Items']);
        $this->assertSame(0, $by['credit_refund']['answer']['Code']);
    }

    public function test_the_samples_are_ordinary_receipts_except_the_credit_refund_which_only_has_a_journal_row(): void
    {
        $terminal = $this->installTerminal();

        $results = $this->samples()->run($this->store);

        $this->assertSame(6, FiscalReceipt::count());
        $this->assertSame(6, FiscalReceipt::where('status', FiscalReceiptStatus::ISSUED->value)->where('store_id', $this->store->id)->count());
        $journal = OfdMarketplaceReceipt::orderBy('receipt_seq')->get();
        $this->assertSame(7, $journal->count());
        $this->assertSame([OfdMarketplaceReceipt::ACCEPTED], $journal->pluck('status')->unique()->values()->all());
        $last = $journal->last();
        $this->assertSame([7, 2, true, 500_000, $this->store->id], [(int) $last->receipt_seq, (int) $last->kind, (bool) $last->is_refund, (int) $last->card, (int) $last->store_id]);
        $this->assertSame(0, FiscalReceipt::where('uuid', $last->fiscal_receipt_uuid)->count());

        // The samples count in the day's report like any receipt the OFD accepted
        $this->travel(1)->days();
        $report = app(OfdDailyReportSender::class)->run();
        $this->assertSame(['accepted'], array_column($report, 'outcome'));
        $sent = $this->emulator->reportFor($terminal->terminal_id, $report[0]['date']);
        $this->assertSame([7, 2, 1, 1, 1, 1, 1], [$sent['TotalCount'], $sent['PurchaseReceipt']['Sale']['Count'], $sent['PurchaseReceipt']['Refund']['Count'], $sent['AdvanceReceipt']['Sale']['Count'], $sent['AdvanceReceipt']['Refund']['Count'], $sent['CreditReceipt']['Sale']['Count'], $sent['CreditReceipt']['Refund']['Count']]);
    }

    public function test_the_tills_validator_still_refuses_a_refund_of_a_credit_receipt(): void
    {
        $this->installTerminal();
        $results = $this->samples()->run($this->store);
        $credit = FiscalReceipt::where('uuid', $results[5]['receipt_uuid'])->sole();

        $original = $credit->toDocument();

        $document = new \App\Domain\Fiscal\FiscalDocument(
            type: \App\Domain\Fiscal\FiscalReceiptType::REFUND,
            storeId: $this->store->id,
            branchId: null,
            deviceId: null,
            lines: $original->lines,
            payments: $original->payments,
            total: $original->total,
            idempotencyKey: 'pos-credit-refund',
            originalReceiptUuid: $credit->uuid,
        );

        $this->expectException(\App\Domain\Fiscal\FiscalException::class);
        $this->expectExceptionMessage("Faqat sotuv yoki bo'nak chekini qaytarish mumkin.");
        app(FiscalDocumentValidator::class)->validate($document, $this->store, $credit);
    }

    public function test_the_command_prints_the_fiscal_signs_and_qr_links_and_saves_the_files(): void
    {
        $terminal = $this->installTerminal();
        // The master switch may still be off while the conclusion is being obtained
        config(['fiscal.ofd_marketplace.enabled' => false]);

        $this->artisan('ofd:test-receipts', ['--store' => $this->store->id, '--out' => $this->out, '--force' => true])
            ->expectsOutputToContain('Muhit: emulator')
            ->expectsOutputToContain('QQS qoidasi: gross/floor')
            ->expectsOutputToContain('Sotuv cheki (4.2.1): issued')
            ->expectsOutputToContain('Kredit chekini qaytarish (4.2.6)')
            ->expectsOutputToContain('    http')
            ->expectsOutputToContain('15 ta fayl saqlandi')
            ->assertSuccessful();

        $files = array_map('basename', File::files($this->out));
        sort($files);
        $this->assertSame('01-sale.answer.json', $files[0]);
        $this->assertContains('07-credit_refund.request.json', $files);
        $this->assertContains('summary.json', $files);
        $summary = json_decode((string) file_get_contents("{$this->out}/summary.json"), true);
        $this->assertSame(['emulator', 'gross/floor', 7], [$summary['environment'], $summary['vat_rule'], count($summary['receipts'])]);
        $this->assertSame($terminal->terminal_id, $summary['receipts'][0]['terminal_id']);
        $this->assertNotEmpty($summary['receipts'][0]['fiscal_sign']);
        $this->assertSame(0700, fileperms($this->out) & 0777);
        // The signed JSON is what was sent; no key and no certificate in the files
        foreach (File::files($this->out) as $file) {
            $this->assertStringNotContainsString('PRIVATE KEY', $file->getContents());
            $this->assertStringNotContainsString('BEGIN CERTIFICATE', $file->getContents());
        }
    }

    public function test_the_vat_rule_is_the_configured_one_and_is_named(): void
    {
        $this->installTerminal();
        // The emulator checks each line's VAT against the same rule
        config(['fiscal.ofd_marketplace.emulator.strict_vat' => true]);

        $default = $this->samples()->run($this->store);
        $this->assertCount(7, array_filter(array_column($default, 'ok')));
        // 25 000 so'm at 12 %: floor(2 500 000 × 12 / 112)
        $this->assertSame(267_857, $default[0]['request']['Items'][0]['VAT']);
        $this->assertSame('gross/floor', OfdTestReceipts::vatRule());

        config(['fiscal.ofd_marketplace.vat_base' => 'net', 'fiscal.ofd_marketplace.vat_rounding' => 'half_up']);
        $tills = $this->samples()->run($this->store);
        $this->assertCount(7, array_filter(array_column($tills, 'ok')));
        $this->assertSame(267_857, $tills[0]['request']['Items'][0]['VAT']);
        $this->assertSame('net/half_up', OfdTestReceipts::vatRule());
        // 5 000 so'm at 12 %: 53 571.43 tiyin, the same either way; 10 000: 107 142.86 → floor 107 142, half up 107 143
        $this->assertSame([107_142, 107_143], [$default[2]['request']['Items'][0]['VAT'], $tills[2]['request']['Items'][0]['VAT']]);
    }

    public function test_the_sale_line_can_be_given_by_hand(): void
    {
        $this->installTerminal();
        $this->product->forceFill(['mxik_code' => null, 'package_code' => null])->save();

        try {
            $this->samples()->run($this->store);
            $this->fail('expected a refusal: the menu has no dish with a code');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('--mxik', $e->getMessage());
        }

        $results = $this->samples()->run($this->store, ['mxik' => '10202001001000009', 'package' => '55', 'name' => 'Sinov taomi']);
        $this->assertSame(['Sinov taomi dona', '10202001001000009', '55'], [$results[0]['request']['Items'][0]['Name'], $results[0]['request']['Items'][0]['SPIC'], $results[0]['request']['Items'][0]['PackageCode']]);
        $this->assertCount(7, array_filter(array_column($results, 'ok')));
    }

    public function test_the_set_stops_at_the_first_receipt_the_ofd_refuses(): void
    {
        $terminal = $this->installTerminal();
        $this->emulator->rejectMxik(self::DISH_MXIK);

        $this->artisan('ofd:test-receipts', ['--store' => $this->store->id, '--out' => $this->out, '--force' => true])
            ->expectsOutputToContain('Qolgan namunalar chiqarilmadi')
            ->assertFailed();

        $this->assertSame(1, FiscalReceipt::count());
        $this->assertSame(1, $terminal->fresh()->last_receipt_seq);
        $this->assertFileExists("{$this->out}/summary.json");
    }

    public function test_never_in_production_and_never_without_a_terminal_or_a_store(): void
    {
        $run = fn () => $this->artisan('ofd:test-receipts', ['--store' => $this->store->id, '--out' => $this->out, '--force' => true]);
        $run()->expectsOutputToContain('faol VFM')->assertFailed();
        $this->artisan('ofd:test-receipts', ['--out' => $this->out, '--force' => true])->expectsOutputToContain('--store')->assertFailed();

        $terminal = $this->installTerminal();
        $this->switchOn($this->store, null);
        $run()->expectsOutputToContain('STIR')->assertFailed();
        $this->switchOn($this->store);

        $terminal->forceFill(['not_after' => now()->subHour()])->save();
        $run()->expectsOutputToContain('faol VFM')->assertFailed();
        $terminal->forceFill(['not_after' => now()->addYear()])->save();

        // Review S5: everything is in place (a valid active VFM, a store with a TIN) and only the environment says no.
        // A production VFM cannot be the emulator's, so the terminal is relabelled the way a real one would be
        config(['fiscal.ofd_marketplace.environment' => 'production']);
        \App\Models\OfdTerminal::whereKey($terminal->id)->update(['environment' => 'production']);
        $this->assertTrue(app(\App\Domain\Fiscal\Ofd\OfdTerminals::class)->active('production')?->isValidAt());
        $run()->expectsOutputToContain("Sinov cheklari production muhitida chiqarilmaydi")->assertFailed();
        try {
            $this->samples()->run($this->store->fresh());
            $this->fail('the samples ran in the production environment');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('production muhitida chiqarilmaydi', $e->getMessage());
        }

        $this->assertSame(0, FiscalReceipt::count());
        $this->assertSame(0, OfdMarketplaceReceipt::count());
        $this->assertSame(0, (int) $terminal->fresh()->last_receipt_seq);
        $this->assertSame(0, Http::recorded(fn ($request) => str_contains($request->url(), '/emp/v3/receipt'))->count());
        $this->assertDirectoryDoesNotExist($this->out);
    }

    public function test_the_operator_must_confirm_that_the_store_is_a_demo_store(): void
    {
        $terminal = $this->installTerminal();

        $this->artisan('ofd:test-receipts', ['--store' => $this->store->id, '--out' => $this->out])
            ->expectsOutputToContain('--force')->assertFailed();

        $this->assertSame(0, FiscalReceipt::count());
        $this->assertSame(0, (int) $terminal->fresh()->last_receipt_seq);
        $this->assertDirectoryDoesNotExist($this->out);

        // Confirmed: issued, and every row says from the start that it is no fiscal receipt
        $this->artisan('ofd:test-receipts', ['--store' => $this->store->id, '--out' => $this->out, '--force' => true])
            ->expectsOutputToContain('--force')->assertSuccessful();
        $this->assertSame(6, FiscalReceipt::count());
        $this->assertSame(0, FiscalReceipt::where('non_fiscal', false)->count());
    }

    public function test_a_sample_is_no_fiscal_receipt_from_the_moment_it_is_written(): void
    {
        $this->installTerminal();
        // The OFD answers "later" for the first sample: it stays pending
        $this->emulator->fail(11);

        $results = $this->samples()->run($this->store);

        $this->assertSame(['pending'], array_column($results, 'status'));
        $pending = FiscalReceipt::sole();
        $this->assertSame([FiscalReceiptStatus::PENDING, true], [$pending->status, $pending->non_fiscal]);
    }
}
