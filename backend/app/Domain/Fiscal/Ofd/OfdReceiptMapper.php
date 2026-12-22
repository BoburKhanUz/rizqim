<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Models\FiscalReceipt;
use App\Services\Payment\Fiscal\PaymeReceiptDetail;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * A stored receipt as the OFD's `ReceiptInfo` object (technical instruction v6.5, 4.2). A stricter sibling of
 * ClickFiscalItems (Click passes the same item shape through to the OFD).
 *
 * Money is integer tiyin, quantities integer thousandths (1 piece = 1000, 1.5 kg = 1500): never a float. Per line:
 * `Price` is the position total before discounts (unit price × quantity), `Discount` what was taken off it, so
 * `Price − Discount − Other` is what the buyer paid for the line and the lines add up exactly to
 * `ReceivedCash + ReceivedCard` (the OFD allows 100 so'm of difference; RIZQIM sends none). `CommissionInfo` (the
 * restaurant's TIN or PINFL as komitent) is per line: a line without a commissioner is RIZQIM's own sale.
 *
 * Sale: ReceiptType 0, IsRefund 0. Refund: a new receipt with `RefundInfo` naming the refunded one. Advance (1) and
 * credit (2) receipts are mapped for the OFD's conclusion test set; marketplace orders issue sales and refunds only.
 *
 * A receipt that cannot be a valid ReceiptInfo (no package code, a refund whose sale was not registered here) throws
 * a FiscalGatewayException that is not retryable, with an Uzbek text.
 */
class OfdReceiptMapper
{
    /**
     * `Name` is string(63): counted in characters here (the emulator does the same). Whether the OFD counts characters
     * or UTF-8 bytes is an open question for the OFD (a Cyrillic name of 63 characters is 126 bytes).
     */
    public const NAME_LENGTH = 63;

    /** One marking code in `Labels` */
    public const LABEL_LENGTH = 21;

    public const VAT_BASE_GROSS = 'gross';

    public const VAT_BASE_NET = 'net';

    public const VAT_ROUNDING_FLOOR = 'floor';

    public const VAT_ROUNDING_HALF_UP = 'half_up';

    public const TIME_FORMAT = 'Y-m-d H:i:s';

    /** RefundInfo.DateTime, SaleReceiptInfo.DateTime and the answer's DateTime */
    public const STAMP_FORMAT = 'YmdHis';

    public const RECEIPT_TYPE_SALE = 0;

    public const RECEIPT_TYPE_ADVANCE = 1;

    public const RECEIPT_TYPE_CREDIT = 2;

    public const OWNER_TYPE_PRODUCT = 1;

    public const OWNER_TYPE_SERVICE = 2;

    /** ExtraInfo.CardType: 1 corporate, 2 personal, 3 social */
    public const CARD_TYPE_PERSONAL = 2;

    /**
     * @param  \DateTimeInterface  $time  the receipt's `Time` (any zone: written in Tashkent time)
     * @param  string|null  $buyerPhone  12 digits (998901234567); without it `ExtraInfo` is left out
     * @return array<string, mixed> ReceiptInfo
     *
     * @throws FiscalGatewayException (not retryable) when the receipt cannot be mapped
     */
    public function map(FiscalReceipt $receipt, FiscalDocument $document, int $receiptSeq, \DateTimeInterface $time, ?string $buyerPhone = null): array
    {
        $original = $receipt->original_receipt_id !== null ? $receipt->originalReceipt : null;
        $isRefund = $document->type === FiscalReceiptType::REFUND;
        if ($isRefund && $original === null) {
            throw FiscalGatewayException::rejected("Qaytarish chekining asl cheki topilmadi.");
        }

        $receiptType = match ($document->type) {
            FiscalReceiptType::SALE => self::RECEIPT_TYPE_SALE,
            FiscalReceiptType::ADVANCE => self::RECEIPT_TYPE_ADVANCE,
            FiscalReceiptType::CREDIT => self::RECEIPT_TYPE_CREDIT,
            FiscalReceiptType::REFUND => $original?->type === FiscalReceiptType::ADVANCE ? self::RECEIPT_TYPE_ADVANCE : self::RECEIPT_TYPE_SALE,
        };

        [$cash, $card, $deferred, $transactionId] = $this->money($document);

        // A refund lists only the lines money goes back for
        $lines = array_values(array_filter($document->lines, fn (FiscalLine $line) => !$isRefund || $line->amount->isPositive()));
        if ($lines === []) {
            throw FiscalGatewayException::rejected("Chekda qator yo'q.");
        }
        $others = self::allocate(array_map(fn (FiscalLine $line) => $line->amount->toTiyin(), $lines), $deferred);
        $items = [];
        foreach ($lines as $index => $line) {
            $items[] = $this->item($line, $others[$index]);
        }

        $paid = array_sum(array_map(fn (array $item) => $item['Price'] - $item['Discount'] - $item['Other'], $items));
        if ($paid !== $cash + $card) {
            throw FiscalGatewayException::rejected("Chek qatorlari summasi ({$paid} tiyin) olingan pulga (" . ($cash + $card) . ' tiyin) teng emas.');
        }

        $info = [
            'ReceiptSeq' => $receiptSeq,
            'IsRefund' => $isRefund ? 1 : 0,
            'Items' => $items,
            'ReceivedCash' => $cash,
            'ReceivedCard' => $card,
            'TotalVAT' => array_sum(array_column($items, 'VAT')),
            'Time' => CarbonImmutable::instance($time)->setTimezone(OfdMarketplace::timezone())->format(self::TIME_FORMAT),
            'ReceiptType' => $receiptType,
        ];

        // An advance, its refund and the sale that closes it share one contract id: the advance receipt's uuid
        $advance = match (true) {
            $document->type === FiscalReceiptType::ADVANCE => $receipt,
            $original?->type === FiscalReceiptType::ADVANCE => $original,
            default => null,
        };
        if ($advance !== null) {
            $info['AdvanceContractID'] = str_replace('-', '', (string) $advance->uuid);
        }

        if ($isRefund) {
            $info['RefundInfo'] = $this->reference($original, withSign: $receiptType === self::RECEIPT_TYPE_SALE);
        }

        $extra = $this->extraInfo($buyerPhone, $card, $transactionId);
        if ($extra !== null) {
            $info['ExtraInfo'] = $extra;
        }

        if ($document->type === FiscalReceiptType::CREDIT) {
            if ($original === null) {
                throw FiscalGatewayException::rejected("Kredit chekining sotuv cheki topilmadi.");
            }
            $info['SaleReceiptInfo'] = $this->reference($original, withSign: true);
        }

        return $info;
    }

    /**
     * The JSON exactly as it is signed: integers stay integers, text is not escaped.
     *
     * @param  array<string, mixed>  $info
     */
    public static function encode(array $info): string
    {
        return json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * The journal columns of a ReceiptInfo (what the daily report adds up).
     *
     * @param  array<string, mixed>  $info
     * @return array{kind: int, is_refund: bool, cash: int, card: int, vat: int}
     */
    public static function totals(array $info): array
    {
        return [
            'kind' => (int) $info['ReceiptType'],
            'is_refund' => (int) $info['IsRefund'] === 1,
            'cash' => (int) $info['ReceivedCash'],
            'card' => (int) $info['ReceivedCard'],
            'vat' => (int) $info['TotalVAT'],
        ];
    }

    /**
     * `TerminalID`, `ReceiptSeq`, `DateTime` (and `FiscalSign`) of a receipt this driver registered: what RefundInfo
     * and SaleReceiptInfo name.
     *
     * @return array{TerminalID: string, ReceiptSeq: string, DateTime: string, FiscalSign?: string}
     */
    public function reference(FiscalReceipt $original, bool $withSign): array
    {
        if ($original->driver !== OfdMarketplace::DRIVER || $original->status !== FiscalReceiptStatus::ISSUED
            || blank($original->terminal_id) || blank($original->receipt_number)) {
            throw FiscalGatewayException::rejected("Asl chek OFD marketpleys orqali ro'yxatdan o'tmagan: uni bu yo'l bilan qaytarib bo'lmaydi.");
        }

        $stamp = $original->provider_payload['DateTime'] ?? null;
        if (!is_string($stamp) || preg_match('/^\d{14}$/', $stamp) !== 1) {
            // Advance and credit answers carry no DateTime: the receipt's own time (issued_at holds it for this driver)
            $stamp = $original->issued_at?->copy()->setTimezone(OfdMarketplace::timezone())->format(self::STAMP_FORMAT);
        }
        if ($stamp === null) {
            throw FiscalGatewayException::rejected("Asl chekning vaqti saqlanmagan.");
        }

        $reference = [
            'TerminalID' => (string) $original->terminal_id,
            'ReceiptSeq' => (string) $original->receipt_number,
            'DateTime' => $stamp,
        ];
        if ($withSign) {
            if (blank($original->fiscal_sign)) {
                throw FiscalGatewayException::rejected("Asl chekning fiskal belgisi yo'q.");
            }
            $reference['FiscalSign'] = (string) $original->fiscal_sign;
        }

        return $reference;
    }

    /**
     * A line's `VAT` in tiyin: the VAT contained in the base, base × rate / (100 + rate).
     *
     * The specification does not state the rule, but all six of its examples (4.2.1-4.2.6) are the floor of that on
     * `Price`, the line total BEFORE discounts, also where `Discount` equals `Price`. That is the default
     * (config fiscal.ofd_marketplace.vat_base = gross, vat_rounding = floor). The tills' own rule (FiscalVat: on what
     * was paid, half up) is vat_base = net, vat_rounding = half_up: to be switched on if the OFD refuses the default
     * (an open question for the OFD). Anything else in the settings counts as the default.
     *
     * @param  int  $gross  `Price`
     * @param  int  $net  `Price − Discount`: what the line cost after discounts
     * @param  int  $percent  `VATPercent`
     */
    public static function vat(int $gross, int $net, int $percent): int
    {
        if ($percent <= 0) {
            return 0;
        }
        $base = config('fiscal.ofd_marketplace.vat_base') === self::VAT_BASE_NET ? $net : $gross;
        $rounding = config('fiscal.ofd_marketplace.vat_rounding') === self::VAT_ROUNDING_HALF_UP ? RoundingMode::HalfUp : RoundingMode::Down;

        return BigInteger::of(max(0, $base))->multipliedBy($percent)->toBigDecimal()->dividedBy(100 + $percent, 0, $rounding)->toInt();
    }

    /**
     * "+998 (90) 123-45-67", "901234567" → "998901234567"; null when it is not an Uzbek mobile number.
     */
    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';
        if (strlen($digits) === 9) {
            $digits = '998' . $digits;
        }

        return preg_match('/^998\d{9}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * Splits $target over the weights in proportion (largest remainder, ties to the earlier line): the shares add up
     * exactly and no share exceeds its weight while $target is at most the sum of the weights.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function allocate(array $weights, int $target): array
    {
        $total = array_sum(array_map(fn (int $weight) => max(0, $weight), $weights));
        if ($weights === [] || $total <= 0 || $target <= 0) {
            return array_map(fn () => 0, $weights);
        }

        $shares = [];
        $remainders = [];
        foreach ($weights as $index => $weight) {
            $exact = BigInteger::of($target)->multipliedBy(max(0, $weight));
            $shares[$index] = $exact->quotient($total)->toInt();
            $remainders[$index] = $exact->remainder($total)->toInt();
        }
        $left = $target - array_sum($shares);
        $order = array_keys($remainders);
        usort($order, fn (int $a, int $b) => [$remainders[$b], $a] <=> [$remainders[$a], $b]);
        foreach (array_slice($order, 0, max(0, $left)) as $index) {
            $shares[$index]++;
        }

        return $shares;
    }

    /**
     * Cash and non-cash money received now, the part not received now (an advance offset, a sale on credit), and the
     * payment provider's transaction id.
     *
     * @return array{0: int, 1: int, 2: int, 3: string|null}
     */
    private function money(FiscalDocument $document): array
    {
        $cash = $card = $deferred = 0;
        $transactionId = null;
        foreach ($document->payments as $payment) {
            $amount = $payment->amount->toTiyin();
            if ($payment->prepayment || $payment->credit) {
                $deferred += $amount;
            } elseif ($payment->form === FiscalPaymentForm::CASH) {
                $cash += $amount;
            } else {
                $card += $amount;
                $transactionId ??= filled($payment->transactionId) ? (string) $payment->transactionId : null;
            }
        }

        return [$cash, $card, $deferred, $transactionId];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(FiscalLine $line, int $other): array
    {
        $label = trim($line->name);
        if (preg_match('/^\d{17}$/', $line->mxikCode) !== 1) {
            throw FiscalGatewayException::rejected("\"{$label}\": MXIK kodi 17 ta raqam bo'lishi kerak.");
        }
        $package = trim((string) $line->packageCode);
        if ($package === '' || strlen($package) > 20) {
            throw FiscalGatewayException::rejected("\"{$label}\": qadoq kodi ko'rsatilmagan (OFD cheki uchun majburiy).");
        }

        $thousandths = $line->quantity->toBigDecimal()->multipliedBy(1000)->toScale(0, RoundingMode::HalfUp)->toInt();
        if ($thousandths <= 0) {
            throw FiscalGatewayException::rejected("\"{$label}\": miqdor noldan katta bo'lishi kerak.");
        }

        $net = $line->amount->toTiyin();
        $goodPrice = $line->unitPrice->toTiyin();
        $gross = $line->quantity->toBigDecimal()->multipliedBy($goodPrice)->toScale(0, RoundingMode::HalfUp)->toInt();
        if ($gross < $net) {
            // The unit price does not cover what was paid (a rounded weighed price): the line is sent at what was paid
            $gross = $net;
            $goodPrice = intdiv($net * 1000 + $thousandths - 1, $thousandths);
        }

        $percent = (int) round((float) $line->vatRate);

        $item = ['Name' => $this->name($line)];
        if ($line->markingCode !== null && $line->markingCode !== '') {
            if (mb_strlen($line->markingCode) <= self::LABEL_LENGTH) {
                $item['Labels'] = [$line->markingCode];
            } else {
                // Labels is string(21): a longer code would fail the whole receipt (code 10). Neither the code nor
                // the line's name goes into the log
                Log::warning('OFD marketplace: a marking code longer than the Labels field was left out of the receipt', [
                    'mxik' => $line->mxikCode, 'length' => mb_strlen($line->markingCode), 'max' => self::LABEL_LENGTH,
                ]);
            }
        }
        $item['SPIC'] = $line->mxikCode;
        if (($units = PaymeReceiptDetail::unitCode($line->unit)) !== null) {
            $item['Units'] = $units;
        }
        $item += [
            'PackageCode' => $package,
            'OwnerType' => $this->isService($line) ? self::OWNER_TYPE_SERVICE : self::OWNER_TYPE_PRODUCT,
            'GoodPrice' => $goodPrice,
            'Price' => $gross,
            'VAT' => self::vat($gross, $net, $percent),
            'VATPercent' => $percent,
            'Amount' => $thousandths,
            'Discount' => $gross - $net,
            'Other' => $other,
        ];

        $commissioner = $line->commissionerTin;
        if ($commissioner !== null && $commissioner !== '') {
            if (preg_match('/^(\d{9}|\d{14})$/', $commissioner) !== 1) {
                throw FiscalGatewayException::rejected("\"{$label}\": komitent STIRi 9 (yoki JShShIR 14) ta raqam bo'lishi kerak.");
            }
            $item['CommissionInfo'] = strlen($commissioner) === 14 ? ['PINFL' => $commissioner] : ['TIN' => $commissioner];
        }

        return $item;
    }

    /**
     * string(63) "with the unit at the end": the unit label is appended when the whole still fits.
     */
    private function name(FiscalLine $line): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $line->name));
        $unit = trim($line->unit);
        if ($unit !== '' && PaymeReceiptDetail::unitCode($unit) === null
            && !str_ends_with(mb_strtolower($name), ' ' . mb_strtolower($unit))
            && mb_strlen("{$name} {$unit}") <= self::NAME_LENGTH) {
            return "{$name} {$unit}";
        }

        return mb_substr($name, 0, self::NAME_LENGTH);
    }

    private function isService(FiscalLine $line): bool
    {
        $units = array_map(fn ($unit) => mb_strtolower((string) $unit), (array) config('fiscal.ofd_marketplace.service_units', []));

        return in_array(mb_strtolower(trim($line->unit)), $units, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extraInfo(?string $buyerPhone, int $card, ?string $transactionId): ?array
    {
        $phone = self::phone($buyerPhone);
        if ($phone === null) {
            return null;
        }

        $extra = ['PhoneNumber' => $phone];
        if ($card > 0) {
            $extra['CardType'] = self::CARD_TYPE_PERSONAL;
            if ($transactionId !== null) {
                $extra['PPTID'] = $transactionId;
            }
        }

        return $extra;
    }
}
