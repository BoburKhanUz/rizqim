<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalPayment;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalSnapshot;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Fiscal\Ofd\OfdReceiptMapper;
use App\Domain\Fiscal\Ofd\OfdRefundLines;
use App\Domain\Fiscal\TaxRegime;
use App\Models\FiscalReceipt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Wave F step A: a stored receipt as the OFD's ReceiptInfo (technical instruction v6.5, 4.2): field names, integer
 * tiyin and thousandths, the sum rule, refunds, and the receipts that cannot be mapped. No database.
 */
class OfdReceiptMapperTest extends TestCase
{
    use OfdCoreFixtures;

    private const UUID = '0b0e7a52-5d0c-4c58-9f0a-1c2d3e4f5a6b';

    /**
     * @param  list<\App\Domain\Fiscal\FiscalLine>  $lines
     * @param  list<FiscalPayment>|null  $payments
     * @return array{0: FiscalReceipt, 1: FiscalDocument}
     */
    private function receipt(array $lines, FiscalReceiptType $type = FiscalReceiptType::SALE, ?array $payments = null, ?FiscalReceipt $original = null): array
    {
        $total = Money::sum(...array_map(fn ($line) => $line->amount, $lines));
        $payments ??= [new FiscalPayment(FiscalPaymentForm::CARD, $total, cardType: 'personal', transactionId: 'PAYME-77')];

        $receipt = (new FiscalReceipt())->forceFill([
            'uuid' => self::UUID,
            'store_id' => 5,
            'type' => $type->value,
            'driver' => 'ofd_marketplace',
            'idempotency_key' => 'ofd:1:sale',
            'total' => $total->toString(),
            'lines' => FiscalSnapshot::lines($lines, TaxRegime::VAT),
            'payments' => FiscalSnapshot::payments($payments),
            'original_receipt_id' => $original !== null ? 99 : null,
        ]);
        $receipt->setRelation('originalReceipt', $original);

        return [$receipt, $receipt->toDocument()];
    }

    private function issuedSale(FiscalReceiptType $type = FiscalReceiptType::SALE, array $attributes = []): FiscalReceipt
    {
        return (new FiscalReceipt())->forceFill($attributes + [
            'uuid' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            'store_id' => 5,
            'type' => $type->value,
            'driver' => 'ofd_marketplace',
            'status' => FiscalReceiptStatus::ISSUED->value,
            'terminal_id' => 'EZ000000000233',
            'receipt_number' => '41',
            'fiscal_sign' => '012345678901',
            'provider_payload' => ['Code' => 0, 'DateTime' => '20261222101500'],
            'issued_at' => '2026-12-22 05:15:00',
        ]);
    }

    private function time(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-22 06:30:15', 'UTC');
    }

    public function test_a_sale_is_mapped_field_by_field_in_integer_tiyin_and_thousandths(): void
    {
        [$receipt, $document] = $this->receipt([
            // 2 × 50 000 with 10 000 of the promo code on it
            $this->ofdLine('90000', "To'y oshi", '2', '50000'),
            // 1.5 kg at 40 000
            $this->ofdLine('60000', 'Somsa', '1.5', '40000', 'kg'),
            // the delivery fee: a service line of the restaurant
            $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat'),
        ]);

        $info = (new OfdReceiptMapper())->map($receipt, $document, 14, $this->time(), '+998 (90) 123-45-67');

        $this->assertSame([
            'ReceiptSeq' => 14,
            'IsRefund' => 0,
            'Items' => [
                [
                    'Name' => "To'y oshi dona", 'SPIC' => '10202001001000001', 'PackageCode' => '1234567', 'OwnerType' => 1,
                    'GoodPrice' => 5000000, 'Price' => 10000000, 'VAT' => 1071428, 'VATPercent' => 12, 'Amount' => 2000,
                    'Discount' => 1000000, 'Other' => 0, 'CommissionInfo' => ['TIN' => '301234567'],
                ],
                [
                    'Name' => 'Somsa kg', 'SPIC' => '10202001001000001', 'PackageCode' => '1234567', 'OwnerType' => 1,
                    'GoodPrice' => 4000000, 'Price' => 6000000, 'VAT' => 642857, 'VATPercent' => 12, 'Amount' => 1500,
                    'Discount' => 0, 'Other' => 0, 'CommissionInfo' => ['TIN' => '301234567'],
                ],
                [
                    'Name' => 'Yetkazib berish xizmat', 'SPIC' => '10202001001000001', 'PackageCode' => '1234567', 'OwnerType' => 2,
                    'GoodPrice' => 1500000, 'Price' => 1500000, 'VAT' => 160714, 'VATPercent' => 12, 'Amount' => 1000,
                    'Discount' => 0, 'Other' => 0, 'CommissionInfo' => ['TIN' => '301234567'],
                ],
            ],
            'ReceivedCash' => 0,
            'ReceivedCard' => 16500000,
            'TotalVAT' => 1874999,
            // UTC+5
            'Time' => '2026-12-22 11:30:15',
            'ReceiptType' => 0,
            'ExtraInfo' => ['PhoneNumber' => '998901234567', 'CardType' => 2, 'PPTID' => 'PAYME-77'],
        ], $info);

        // The sum rule, exactly: what the lines say was paid is the money received
        $paid = array_sum(array_map(fn (array $item) => $item['Price'] - $item['Discount'] - $item['Other'], $info['Items']));
        $this->assertSame($info['ReceivedCash'] + $info['ReceivedCard'], $paid);

        // As signed: integers stay integers, text is not escaped
        $json = OfdReceiptMapper::encode($info);
        $this->assertStringContainsString('"Name":"To\'y oshi dona"', $json);
        $this->assertStringContainsString('"Amount":1500', $json);
        $this->assertStringNotContainsString('.0', $json);
        $this->assertSame(['kind' => 0, 'is_refund' => false, 'cash' => 0, 'card' => 16500000, 'vat' => 1874999], OfdReceiptMapper::totals($info));
    }

    /**
     * Review S4: every example of the specification (4.2.1-4.2.6) carries VAT = floor(Price × rate / (100 + rate)) on
     * the line's Price before discounts, even when the whole line is discounted away. That is the default; the rule
     * the tills use (on what was paid, half up) can be switched on if the OFD turns out to want it.
     */
    public function test_vat_follows_the_specifications_examples_and_the_rule_can_be_switched(): void
    {
        // Price, Discount, VAT as printed in the specification
        foreach ([[23586, 23586, 2527], [143246, 47748, 15347], [750338, 250112, 80393], [899106, 299702, 96332], [599235, 599235, 64203], [902308, 0, 96675]] as [$price, $discount, $vat]) {
            $this->assertSame($vat, OfdReceiptMapper::vat($price, $price - $discount, 12), "Price {$price}");
        }
        $this->assertSame(0, OfdReceiptMapper::vat(1000000, 1000000, 0));

        // 2 × 50 000 with 10 000 off, and a line whose VAT does not divide evenly
        $lines = [$this->ofdLine('90000', "To'y oshi", '2', '50000'), $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat')];
        $vat = function () use ($lines): array {
            [$receipt, $document] = $this->receipt($lines);
            $info = (new OfdReceiptMapper())->map($receipt, $document, 1, $this->time());

            return [array_column($info['Items'], 'VAT'), $info['TotalVAT']];
        };

        // Default: gross, floor. 10 000 000 × 12 / 112 = 1 071 428.57; 1 500 000 × 12 / 112 = 160 714.29
        $this->assertSame(['gross', 'floor'], [config('fiscal.ofd_marketplace.vat_base'), config('fiscal.ofd_marketplace.vat_rounding')]);
        $this->assertSame([[1071428, 160714], 1232142], $vat());

        config(['fiscal.ofd_marketplace.vat_rounding' => 'half_up']);
        $this->assertSame([[1071429, 160714], 1232143], $vat());

        // On what was paid: 9 000 000 × 12 / 112 = 964 285.71
        config(['fiscal.ofd_marketplace.vat_base' => 'net']);
        $this->assertSame([[964286, 160714], 1125000], $vat());
        config(['fiscal.ofd_marketplace.vat_rounding' => 'floor']);
        $this->assertSame([[964285, 160714], 1124999], $vat());

        // Anything else in the settings is the default, never a third rule
        config(['fiscal.ofd_marketplace.vat_base' => 'whatever', 'fiscal.ofd_marketplace.vat_rounding' => 'whatever']);
        $this->assertSame([[1071428, 160714], 1232142], $vat());
    }

    /** Review N5: a marking code the OFD's field cannot hold is left out, and that is said in the log (not the code) */
    public function test_a_marking_code_that_does_not_fit_is_left_out_with_a_warning(): void
    {
        $line = fn (string $code) => new \App\Domain\Fiscal\FiscalLine('Suv', '10202001001000001', '1234567', 'dona', \App\Support\Quantity::of('1'), Money::of('5000'), Money::of('5000'), '12',
            \App\Domain\Fiscal\FiscalVat::included(Money::of('5000'), '12'), '301234567', $code);
        \Illuminate\Support\Facades\Log::spy();

        [$receipt, $document] = $this->receipt([$line('010460043993125621A'), $line(str_repeat('9', 22))]);
        $info = (new OfdReceiptMapper())->map($receipt, $document, 1, $this->time());

        $this->assertSame(['010460043993125621A'], $info['Items'][0]['Labels']);
        $this->assertArrayNotHasKey('Labels', $info['Items'][1]);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'marking code')
            && $context['length'] === 22 && !str_contains(json_encode($context), str_repeat('9', 22)));
    }

    public function test_names_units_commissioners_and_the_buyer(): void
    {
        $mapper = new OfdReceiptMapper();
        $long = str_repeat('Juda uzun nomli taom ', 5);
        [$receipt, $document] = $this->receipt([
            $this->ofdLine('1000', $long),
            // a sole proprietor: PINFL; a numeric unit code goes to Units, not into the name
            $this->ofdLine('2000', 'Choy', unit: '1495086', tin: '41997648931701'),
            // RIZQIM's own line: no CommissionInfo
            $this->ofdLine('3000', 'Xizmat', tin: null, rate: '0'),
            // the unit is already at the end
            $this->ofdLine('4000', 'Non dona'),
        ], payments: [new FiscalPayment(FiscalPaymentForm::CASH, Money::of('10000'))]);

        $info = $mapper->map($receipt, $document, 1, $this->time());

        $this->assertSame(63, mb_strlen($info['Items'][0]['Name']));
        $this->assertSame(mb_substr(trim($long), 0, 63), $info['Items'][0]['Name']);
        $this->assertSame(['Choy', 1495086, ['PINFL' => '41997648931701']], [$info['Items'][1]['Name'], $info['Items'][1]['Units'], $info['Items'][1]['CommissionInfo']]);
        $this->assertArrayNotHasKey('CommissionInfo', $info['Items'][2]);
        $this->assertSame([0, 0], [$info['Items'][2]['VAT'], $info['Items'][2]['VATPercent']]);
        $this->assertSame('Non dona', $info['Items'][3]['Name']);
        // Cash, and no phone: ExtraInfo is left out
        $this->assertSame([1000000, 0], [$info['ReceivedCash'], $info['ReceivedCard']]);
        $this->assertArrayNotHasKey('ExtraInfo', $info);
        $this->assertArrayNotHasKey('RefundInfo', $info);
        $this->assertArrayNotHasKey('AdvanceContractID', $info);

        $this->assertSame('998901234567', OfdReceiptMapper::phone('901234567'));
        $this->assertSame('998901234567', OfdReceiptMapper::phone('+998 90 123 45 67'));
        $this->assertNull(OfdReceiptMapper::phone('+7 900 123 45 67'));
        $this->assertNull(OfdReceiptMapper::phone(null));
    }

    public function test_a_weighed_line_whose_unit_price_does_not_cover_the_amount_is_sent_at_what_was_paid(): void
    {
        // 0.333 kg at 33 333.33: 11 100.00 was charged, the unit price multiplies out to 11 099.99
        [$receipt, $document] = $this->receipt([$this->ofdLine('11100', 'Kabob', '0.333', '33333.33', 'kg')]);

        $item = (new OfdReceiptMapper())->map($receipt, $document, 1, $this->time())['Items'][0];

        $this->assertSame([1110000, 0, 333], [$item['Price'], $item['Discount'], $item['Amount']]);
        $this->assertGreaterThanOrEqual(1110000, intdiv($item['GoodPrice'] * 333, 1000) + 1);
    }

    public function test_a_full_refund_mirrors_the_sale_and_names_it(): void
    {
        $lines = [$this->ofdLine('90000', 'Osh', '2', '50000'), $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat')];
        [$receipt, $document] = $this->receipt(OfdRefundLines::forAmount($lines, Money::of('105000')), FiscalReceiptType::REFUND, original: $this->issuedSale());

        $info = (new OfdReceiptMapper())->map($receipt, $document, 15, $this->time(), '998901234567');

        $this->assertSame([15, 1, 0], [$info['ReceiptSeq'], $info['IsRefund'], $info['ReceiptType']]);
        $this->assertSame(['TerminalID' => 'EZ000000000233', 'ReceiptSeq' => '41', 'DateTime' => '20261222101500', 'FiscalSign' => '012345678901'], $info['RefundInfo']);
        $this->assertSame([[10000000, 1000000], [1500000, 0]], array_map(fn (array $item) => [$item['Price'], $item['Discount']], $info['Items']));
        $this->assertSame(10500000, $info['ReceivedCard']);
        $this->assertSame(['kind' => 0, 'is_refund' => true, 'cash' => 0, 'card' => 10500000, 'vat' => $info['TotalVAT']], OfdReceiptMapper::totals($info));
    }

    public function test_a_partial_refund_keeps_each_line_and_shows_the_rest_as_discount_and_never_exceeds_the_sale(): void
    {
        $sale = [$this->ofdLine('90000', 'Osh', '2', '50000'), $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat'), $this->ofdLine('0.01', 'Sovg\'a', unitPrice: '5000')];

        $first = OfdRefundLines::forAmount($sale, Money::of('35000'));
        $this->assertSame(['30000.00', '5000.00', '0.00'], array_map(fn ($line) => $line->amount->toString(), $first));
        $this->assertSame(['2.000', '50000.00'], [$first[0]->quantity->toString(), $first[0]->unitPrice->toString()]);
        $this->assertTrue($first[0]->vatAmount->equals('3214.29'));

        [$receipt, $document] = $this->receipt($first, FiscalReceiptType::REFUND, original: $this->issuedSale());
        $info = (new OfdReceiptMapper())->map($receipt, $document, 16, $this->time());
        // The line nothing goes back for is left off; the others keep Price and get Discount = Price − refunded share
        $this->assertCount(2, $info['Items']);
        $this->assertSame([[10000000, 7000000], [1500000, 1000000]], array_map(fn (array $item) => [$item['Price'], $item['Discount']], $info['Items']));
        $this->assertSame(3500000, $info['ReceivedCard']);

        // The rest of the sale, after the first refund: exactly what is left on every line
        $second = OfdRefundLines::forAmount($sale, Money::of('70000.01'), [$first]);
        $this->assertSame(['60000.00', '10000.00', '0.01'], array_map(fn ($line) => $line->amount->toString(), $second));

        foreach ([Money::of('0'), Money::of('70000.02')] as $amount) {
            try {
                OfdRefundLines::forAmount($sale, $amount, [$first]);
                $this->fail('a refund of nothing or of more than is left must be refused');
            } catch (\InvalidArgumentException) {
            }
        }
    }

    public function test_shares_add_up_exactly_and_never_exceed_their_weight(): void
    {
        $this->assertSame([34, 33, 33], OfdReceiptMapper::allocate([1, 1, 1], 100));
        $this->assertSame([0, 0], OfdReceiptMapper::allocate([5, 5], 0));
        $this->assertSame([0, 0], OfdReceiptMapper::allocate([0, 0], 7));

        mt_srand(7);
        for ($i = 0; $i < 200; $i++) {
            $weights = array_map(fn () => mt_rand(0, 1_000_000), range(1, mt_rand(1, 8)));
            $target = mt_rand(0, array_sum($weights));
            $shares = OfdReceiptMapper::allocate($weights, $target);
            $this->assertSame(array_sum($weights) > 0 ? $target : 0, array_sum($shares));
            foreach ($shares as $index => $share) {
                $this->assertLessThanOrEqual($weights[$index], $share);
            }
        }
    }

    public function test_advance_and_credit_receipts_carry_their_references(): void
    {
        $mapper = new OfdReceiptMapper();

        [$advance, $document] = $this->receipt([$this->ofdLine('50000', 'Zaklad (bron)', unit: 'xizmat')], FiscalReceiptType::ADVANCE);
        $info = $mapper->map($advance, $document, 3, $this->time());
        $this->assertSame([1, 0, str_replace('-', '', self::UUID)], [$info['ReceiptType'], $info['IsRefund'], $info['AdvanceContractID']]);

        // The refund of an advance: ReceiptType 1, the advance's contract id, RefundInfo without a fiscal sign
        $issuedAdvance = $this->issuedSale(FiscalReceiptType::ADVANCE, ['fiscal_sign' => null, 'provider_payload' => ['Code' => 0]]);
        [$refund, $document] = $this->receipt([$this->ofdLine('50000', 'Zaklad (bron)', unit: 'xizmat')], FiscalReceiptType::REFUND, original: $issuedAdvance);
        $info = $mapper->map($refund, $document, 4, $this->time());
        $this->assertSame([1, 1, 'aaaaaaaabbbb4ccc8dddeeeeeeeeeeee'], [$info['ReceiptType'], $info['IsRefund'], $info['AdvanceContractID']]);
        // No DateTime in an advance answer: the receipt's own time (issued_at), in Tashkent time
        $this->assertSame(['TerminalID' => 'EZ000000000233', 'ReceiptSeq' => '41', 'DateTime' => '20261222101500'], $info['RefundInfo']);

        // The sale that closes an advance: the prepaid part is `Other`, the rest is received now
        [$sale, $document] = $this->receipt(
            [$this->ofdLine('120000', 'Banket', unit: 'xizmat')],
            payments: [new FiscalPayment(FiscalPaymentForm::CASH, Money::of('50000'), prepayment: true), new FiscalPayment(FiscalPaymentForm::CARD, Money::of('70000'))],
            original: $issuedAdvance,
        );
        $info = $mapper->map($sale, $document, 5, $this->time());
        $this->assertSame([0, 'aaaaaaaabbbb4ccc8dddeeeeeeeeeeee', 7000000, 0], [$info['ReceiptType'], $info['AdvanceContractID'], $info['ReceivedCard'], $info['ReceivedCash']]);
        $this->assertSame([12000000, 0, 5000000], [$info['Items'][0]['Price'], $info['Items'][0]['Discount'], $info['Items'][0]['Other']]);

        // A credit receipt names the sale it pays off
        [$credit, $document] = $this->receipt([$this->ofdLine('30000', "Qarz to'lovi (nasiya)", unit: 'xizmat')], FiscalReceiptType::CREDIT, original: $this->issuedSale());
        $info = $mapper->map($credit, $document, 6, $this->time());
        $this->assertSame(2, $info['ReceiptType']);
        $this->assertSame(['TerminalID' => 'EZ000000000233', 'ReceiptSeq' => '41', 'DateTime' => '20261222101500', 'FiscalSign' => '012345678901'], $info['SaleReceiptInfo']);
    }

    public function test_a_receipt_that_cannot_be_a_valid_document_is_refused_for_good(): void
    {
        $mapper = new OfdReceiptMapper();
        $refused = function (array $arguments, string $text) use ($mapper): void {
            try {
                $mapper->map(...$arguments);
                $this->fail("expected a refusal: {$text}");
            } catch (FiscalGatewayException $e) {
                $this->assertFalse($e->retryable);
                $this->assertStringContainsString($text, $e->getMessage());
            }
        };

        [$receipt, $document] = $this->receipt([$this->ofdLine('1000', package: null)]);
        $refused([$receipt, $document, 1, $this->time()], 'qadoq kodi');

        [$receipt, $document] = $this->receipt([$this->ofdLine('1000', mxik: '123')]);
        $refused([$receipt, $document, 1, $this->time()], 'MXIK');

        // A refund whose sale another driver registered (a payment provider's receipt): not ours to refund
        foreach ([['driver' => 'external'], ['status' => FiscalReceiptStatus::PENDING->value], ['receipt_number' => null], ['fiscal_sign' => null]] as $attributes) {
            [$receipt, $document] = $this->receipt([$this->ofdLine('1000')], FiscalReceiptType::REFUND, original: $this->issuedSale(attributes: $attributes));
            $refused([$receipt, $document, 2, $this->time()], 'Asl chek');
        }

        [$receipt, $document] = $this->receipt([$this->ofdLine('1000')], FiscalReceiptType::REFUND);
        $refused([$receipt, $document, 2, $this->time()], 'asl cheki topilmadi');
    }
}
