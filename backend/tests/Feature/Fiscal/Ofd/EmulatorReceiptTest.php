<?php

namespace Tests\Feature\Fiscal\Ofd;

use PHPUnit\Framework\Attributes\DataProvider;

/** ReceiptInfo: answers, codes 6, 10, 12, 30, 100, 101, faults, repeats, refunds and the sum rule. */
class EmulatorReceiptTest extends EmulatorTestCase
{
    public function test_an_accepted_sale_answers_in_the_specs_shape(): void
    {
        $time = $this->ofdTime();
        $answer = $this->send($this->receipt(7, ['Time' => $time]));

        $this->assertSame(['Code', 'Message', 'TerminalID', 'ReceiptSeq', 'DateTime', 'FiscalSign', 'QRCodeURL'], array_keys($answer));
        $this->assertSame(7, $answer['ReceiptSeq']);
        $this->assertSame(str_replace(['-', ':', ' '], '', $time), $answer['DateTime']);
        $this->assertMatchesRegularExpression('/^\d{12}$/', (string) $answer['FiscalSign']);
        $this->assertStringStartsWith('https://fiscal-sandbox.invalid/check?t=', (string) $answer['QRCodeURL']);
        $this->assertStringContainsString('&s=' . $answer['FiscalSign'], (string) $answer['QRCodeURL']);
    }

    public function test_a_repeat_gets_the_first_answer_and_other_content_under_the_number_code_10(): void
    {
        $receipt = $this->receipt(1, ['Time' => $this->ofdTime('-23 hours')]);
        $first = $this->send($receipt);

        // Signed again (another signature, same content), even after the 24 hours have passed
        $this->travel(2)->hours();
        $this->assertSame($first, $this->send($receipt));

        $other = $this->send($this->receipt(1, ['ExtraInfo' => null]));
        $this->assertSame(10, $other['Code']);
    }

    /** @return iterable<string, array{int, array<string, mixed>}> */
    public static function badReceipts(): iterable
    {
        yield 'no ReceiptSeq' => [6, ['ReceiptSeq' => null]];
        yield 'ReceiptSeq as text' => [6, ['ReceiptSeq' => '1']];
        yield 'float money' => [6, ['ReceivedCard' => 4000000.5]];
        yield 'negative money' => [6, ['ReceivedCash' => -1]];
        yield 'no Time' => [6, ['Time' => null]];
        yield 'no Items' => [6, ['Items' => null]];
        yield 'empty Items' => [6, ['Items' => []]];
        yield 'item is not an object' => [6, ['Items' => [1]]];
        yield 'sale with RefundInfo' => [6, ['RefundInfo' => ['TerminalID' => 'x', 'ReceiptSeq' => '1', 'DateTime' => '', 'FiscalSign' => '']]];
        yield 'refund without RefundInfo' => [6, ['IsRefund' => 1]];
        yield 'credit without SaleReceiptInfo' => [6, ['ReceiptType' => 2]];
        yield 'ExtraInfo without phone' => [6, ['ExtraInfo' => ['CardType' => 2]]];
        yield 'ReceiptSeq zero' => [10, ['ReceiptSeq' => 0]];
        yield 'ReceiptSeq too big' => [10, ['ReceiptSeq' => 1_000_000_000_000]];
        yield 'IsRefund 2' => [10, ['IsRefund' => 2]];
        yield 'advance without contract id' => [10, ['ReceiptType' => 1]];
        yield 'wrong TotalVAT' => [10, ['TotalVAT' => 1]];
        yield 'bad Time format' => [10, ['Time' => '22.12.2026 10:00']];
        yield 'short phone' => [10, ['ExtraInfo' => ['PhoneNumber' => '99890']]];
        yield 'unknown type' => [101, ['ReceiptType' => 3]];
    }

    /** @param  array<string, mixed>  $overrides */
    #[DataProvider('badReceipts')]
    public function test_a_bad_receipt_is_refused(int $code, array $overrides): void
    {
        $answer = $this->send($this->receipt(1, $overrides));

        $this->assertSame($code, $answer['Code'], (string) $answer['Message']);
        $this->assertNull($this->emulator->accepted($this->pki->signer()['terminal_id'], 1));
    }

    /** @return iterable<string, array{int, array<string, mixed>}> */
    public static function badItems(): iterable
    {
        yield 'no PackageCode' => [6, ['PackageCode' => null]];
        yield 'no OwnerType' => [6, ['OwnerType' => null]];
        yield 'no GoodPrice' => [6, ['GoodPrice' => null]];
        yield 'TIN as number' => [6, ['CommissionInfo' => ['TIN' => 123456789]]];
        yield 'long name' => [10, ['Name' => str_repeat('ш', 64)]];
        yield 'zero Amount' => [10, ['Amount' => 0]];
        yield 'discount above price' => [10, ['Discount' => 3_000_001]];
        yield 'long barcode' => [10, ['Barcode' => str_repeat('1', 14)]];
        yield 'long label' => [10, ['Labels' => [str_repeat('1', 22)]]];
        yield 'short TIN' => [10, ['CommissionInfo' => ['TIN' => '12345']]];
        yield 'short PINFL' => [10, ['CommissionInfo' => ['PINFL' => '12345']]];
        yield 'short SPIC' => [30, ['SPIC' => '123']];
    }

    /** @param  array<string, mixed>  $overrides */
    #[DataProvider('badItems')]
    public function test_a_bad_item_is_refused(int $code, array $overrides): void
    {
        $receipt = $this->receipt();
        $receipt['Items'][0] = $this->item(3_000_000, 321_428, $overrides);

        $answer = $this->send($receipt);

        $this->assertSame($code, $answer['Code'], (string) $answer['Message']);
    }

    public function test_content_that_is_not_a_json_object_gets_code_6(): void
    {
        foreach (['not json', '[1,2]', '"text"'] as $content) {
            $this->assertSame(6, $this->emulator->receipt($this->pki->sign($content))['Code']);
        }
    }

    public function test_an_mxik_code_the_emulator_does_not_know_gets_code_30(): void
    {
        $this->emulator->rejectMxik('10202001001000000');

        $this->assertSame(30, $this->send($this->receipt())['Code']);
    }

    public function test_a_time_older_than_24_hours_gets_code_100_and_the_same_number_works_with_a_new_time(): void
    {
        $this->assertSame(100, $this->send($this->receipt(1, ['Time' => $this->ofdTime('-24 hours -1 minute')]))['Code']);
        $this->assertSame(10, $this->send($this->receipt(1, ['Time' => $this->ofdTime('+2 hours')]))['Code']);
        $this->assertSame(0, $this->send($this->receipt(1))['Code']);
    }

    public function test_faults_answer_the_next_documents_and_accept_nothing(): void
    {
        foreach ([1, 4, 11] as $code) {
            $this->emulator->fail($code, 2);
            $receipt = $this->receipt($code);
            $this->assertSame($code, $this->send($receipt)['Code']);
            $this->assertSame($code, $this->send($receipt)['Code']);
            $this->assertSame(0, $this->send($receipt)['Code']);
        }
    }

    /** @return iterable<string, array{int, int}> */
    public static function sums(): iterable
    {
        yield 'exact' => [0, 0];
        yield '100 sum more received' => [10000, 0];
        yield '100 sum less received' => [-10000, 0];
        yield 'one tiyin over' => [10001, 10];
        yield 'one tiyin under' => [-10001, 10];
    }

    #[DataProvider('sums')]
    public function test_the_sum_rule(int $difference, int $code): void
    {
        $receipt = $this->simple(1, 500_000);
        // Price - Discount - Other = 500 000, partly in cash
        $receipt['Items'][0] = $this->item(800_000, 0, ['VATPercent' => 0, 'Discount' => 200_000, 'Other' => 100_000]);
        $receipt['ReceivedCash'] = 100_000;
        $receipt['ReceivedCard'] = 400_000 + $difference;

        $this->assertSame($code, $this->send($receipt)['Code']);
    }

    public function test_refunds_are_checked_against_the_accepted_sale(): void
    {
        $sale = $this->send($this->simple(1, 1_000_000));
        $refund = fn (int $seq, int $sum, array $reference) => $this->send($this->simple($seq, $sum, ['IsRefund' => 1, 'RefundInfo' => $reference]));
        $reference = $this->reference($sale);

        $this->assertSame(12, $refund(2, 100, ['ReceiptSeq' => '99'] + $reference)['Code']);
        $this->assertSame(12, $refund(2, 100, ['TerminalID' => 'EM000000000000'] + $reference)['Code']);
        $this->assertSame(10, $refund(2, 100, ['FiscalSign' => '000000000000'] + $reference)['Code']);
        $this->assertSame(10, $refund(2, 100, ['DateTime' => '20200101000000'] + $reference)['Code']);

        $first = $refund(2, 600_000, $reference);
        $this->assertSame(0, $first['Code'], (string) $first['Message']);
        // Never more than the sale in total; a refund itself cannot be refunded
        $this->assertSame(10, $refund(3, 400_001, $reference)['Code']);
        $this->assertSame(10, $refund(3, 100, $this->reference($first))['Code']);
        $this->assertSame(0, $refund(3, 400_000, $reference)['Code']);
    }

    public function test_a_refused_or_repeated_refund_does_not_use_up_the_sale(): void
    {
        $sale = $this->send($this->simple(1, 1_000_000));
        $refund = $this->simple(2, 600_000, ['IsRefund' => 1, 'RefundInfo' => $this->reference($sale)]);
        $this->send($refund);
        $this->send($refund);

        $this->assertSame(600_000, $this->emulator->accepted((string) $sale['TerminalID'], 1)['refunded'] ?? null);
    }

    public function test_advance_and_credit_receipts(): void
    {
        $time = $this->ofdTime();
        $advance = $this->send($this->simple(1, 500_000, ['ReceiptType' => 1, 'AdvanceContractID' => 'contract-1', 'Time' => $time]));
        $this->assertSame([0, ''], [$advance['Code'], $advance['FiscalSign']]);
        $this->assertArrayNotHasKey('DateTime', $advance);

        $info = $this->reference($advance, $time);
        unset($info['FiscalSign']);
        $refund = $this->send($this->simple(2, 500_000, ['ReceiptType' => 1, 'IsRefund' => 1, 'AdvanceContractID' => 'contract-1', 'RefundInfo' => $info]));
        $this->assertSame(0, $refund['Code'], (string) $refund['Message']);

        $sale = $this->send($this->simple(3, 900_000));
        $credit = $this->send($this->simple(4, 300_000, ['ReceiptType' => 2, 'SaleReceiptInfo' => $this->reference($sale)]));
        $this->assertSame([0, ''], [$credit['Code'], $credit['FiscalSign']]);
        $unknown = $this->send($this->simple(5, 300_000, ['ReceiptType' => 2, 'SaleReceiptInfo' => ['ReceiptSeq' => '77'] + $this->reference($sale)]));
        $this->assertSame(12, $unknown['Code']);
    }

    /**
     * Review S4: with the strict switch on, every line's VAT must be what the configured rule gives (by default the
     * specification's: floor of Price × rate / (100 + rate) on the Price before discounts).
     */
    public function test_the_strict_vat_check_follows_the_configured_rule(): void
    {
        // 3 000 000 with 1 000 000 off at 12 %: gross 321 428.57, net 214 285.71
        $receipt = fn (int $seq, int $vat) => $this->receipt($seq, [
            'ReceivedCard' => 2_000_000, 'TotalVAT' => $vat, 'Items' => [$this->item(3_000_000, $vat, ['Discount' => 1_000_000])],
        ]);

        // Off (the default): only the total is checked
        $this->assertFalse((bool) config('fiscal.ofd_marketplace.emulator.strict_vat'));
        $this->assertSame(0, $this->send($receipt(1, 214_286))['Code']);

        config(['fiscal.ofd_marketplace.emulator.strict_vat' => true]);
        $refused = $this->send($receipt(2, 214_286));
        $this->assertSame(10, $refused['Code']);
        $this->assertStringContainsString('Items[0].VAT', (string) $refused['Message']);
        $this->assertStringContainsString('321428', (string) $refused['Message']);
        $this->assertSame(10, $this->send($receipt(2, 321_429))['Code']);
        $this->assertSame(0, $this->send($receipt(2, 321_428))['Code']);

        config(['fiscal.ofd_marketplace.vat_base' => 'net', 'fiscal.ofd_marketplace.vat_rounding' => 'half_up']);
        $this->assertSame(10, $this->send($receipt(3, 321_428))['Code']);
        $this->assertSame(0, $this->send($receipt(3, 214_286))['Code']);
    }

    /** The document's own sale example (4.2.1), with a current Time. */
    public function test_the_specs_sale_example_is_accepted(): void
    {
        $answer = $this->send([
            'ReceiptSeq' => 14, 'IsRefund' => 0, 'ReceiptType' => 0, 'Time' => $this->ofdTime(),
            'ReceivedCash' => 0, 'ReceivedCard' => 0, 'TotalVAT' => 2527, 'AdvanceContractID' => 'cfb8121f350a46fd9046797edaa797ba',
            'Items' => [[
                'Name' => str_repeat('A', 43), 'Barcode' => '4910510714261', 'Labels' => ['163421669813535993417'],
                'SPIC' => '25673905740500811', 'Units' => 161109698, 'PackageCode' => '63204831988716932430', 'OwnerType' => 1,
                'GoodPrice' => 11793, 'Price' => 23586, 'VAT' => 2527, 'VATPercent' => 12, 'Amount' => 2000,
                'Discount' => 23586, 'Other' => 0, 'Voucher' => 0, 'CommissionInfo' => ['PINFL' => '41997648931701'],
            ]],
            'Location' => ['Latitude' => 41.32, 'Longitude' => 69.25],
        ]);

        $this->assertSame(0, $answer['Code'], (string) $answer['Message']);
    }

    public function test_the_daily_report(): void
    {
        $account = ['Count' => 2, 'Cash' => 0, 'Card' => 100, 'VAT' => 10];
        $report = [
            'ReportDate' => now('Asia/Tashkent')->subDay()->format('Y-m-d'),
            'TotalCount' => 2,
            'PurchaseReceipt' => ['Sale' => $account, 'Refund' => $account],
            'AdvanceReceipt' => ['Sale' => $account],
            'CreditReceipt' => ['Sale' => $account],
        ];
        $terminal = $this->pki->signer()['terminal_id'];
        $send = fn (array $data) => $this->emulator->dailyReport($this->pki->sign($data));

        $this->assertSame(
            ['Code' => 0, 'Message' => 'accepted', 'TerminalID' => $terminal, 'ReportDate' => $report['ReportDate']],
            $send($report),
        );
        $this->assertSame($report, $this->emulator->reportFor($terminal, $report['ReportDate']));

        $this->assertSame(6, $send(['TotalCount' => '2'] + $report)['Code']);
        $this->assertSame(6, $send(['CreditReceipt' => ['Refund' => $account]] + $report)['Code']);
        $this->assertSame(10, $send(['ReportDate' => '2026-13-01'] + $report)['Code']);
        $this->assertSame(10, $send(['ReportDate' => now('Asia/Tashkent')->addDays(2)->format('Y-m-d')] + $report)['Code']);
        $this->assertSame(2, $this->emulator->dailyReport('junk')['Code']);

        $this->emulator->fail(4);
        $this->assertSame(4, $send($report)['Code']);
    }
}
