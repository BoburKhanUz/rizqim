<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\Emulator\OfdEmulator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Support\OfdTestPki;
use Tests\TestCase;

abstract class EmulatorTestCase extends TestCase
{
    protected OfdTestPki $pki;

    protected OfdEmulator $emulator;

    protected function setUp(): void
    {
        parent::setUp();
        // Nothing of these tests may reach a real address: what the emulator's fake does not answer fails the test
        Http::preventStrayRequests();
        $this->pki = OfdTestPki::make();
        $this->emulator = app(OfdEmulator::class);
    }

    protected function ofdTime(string $modify = '-1 minute'): string
    {
        return CarbonImmutable::now('Asia/Tashkent')->modify($modify)->format('Y-m-d H:i:s');
    }

    /**
     * A sale of two lines: 30 000.00 so'm food and 10 000.00 delivery.
     *
     * @param  array<string, mixed>  $overrides  top-level fields; null removes one
     * @return array<string, mixed>
     */
    protected function receipt(int $seq = 1, array $overrides = []): array
    {
        $receipt = array_merge([
            'ReceiptSeq' => $seq,
            'IsRefund' => 0,
            'ReceiptType' => 0,
            'Time' => $this->ofdTime(),
            'ReceivedCash' => 0,
            'ReceivedCard' => 4_000_000,
            'TotalVAT' => 428_571,
            'Items' => [$this->item(3_000_000, 321_428), $this->item(1_000_000, 107_143, ['Name' => 'Yetkazib berish'])],
            'ExtraInfo' => ['PhoneNumber' => '998901234567', 'CardType' => 2, 'PPTID' => 'tx-1'],
        ], $overrides);

        return array_filter($receipt, fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function item(int $price, int $vat, array $overrides = []): array
    {
        return array_filter(array_merge([
            'Name' => 'Osh (porsiya)',
            'SPIC' => '10202001001000000',
            'PackageCode' => '1495342',
            'OwnerType' => 1,
            'GoodPrice' => $price,
            'Price' => $price,
            'Amount' => 1000,
            'VAT' => $vat,
            'VATPercent' => 12,
            'CommissionInfo' => ['TIN' => '123456789'],
        ], $overrides), fn ($value) => $value !== null);
    }

    /**
     * One-line receipt of $sum tiyin without VAT.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function simple(int $seq, int $sum, array $overrides = []): array
    {
        return $this->receipt($seq, $overrides + [
            'ReceivedCard' => $sum,
            'TotalVAT' => 0,
            'Items' => [$this->item($sum, 0, ['VATPercent' => 0])],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int|string>
     */
    protected function send(array $data): array
    {
        return $this->emulator->receipt($this->pki->sign($data));
    }

    /**
     * @param  array<string, int|string>  $answer  an accepted receipt's answer
     * @return array<string, string>
     */
    protected function reference(array $answer, string $time = ''): array
    {
        return [
            'TerminalID' => (string) $answer['TerminalID'],
            'ReceiptSeq' => (string) $answer['ReceiptSeq'],
            'DateTime' => (string) ($answer['DateTime'] ?? str_replace(['-', ':', ' '], '', $time)),
            'FiscalSign' => (string) $answer['FiscalSign'],
        ];
    }
}
