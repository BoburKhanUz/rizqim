<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use App\Domain\Fiscal\Ofd\OfdReceiptMapper;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * The fields of ReceiptInfo (spec 4.2) and DReportInfo (4.3). Code 6: a field is missing, extra where it must be
 * absent, or of the wrong type; 10: a wrong value; 30: the MXIK code; 101: the receipt type. Unknown fields are ignored.
 * Objects are read as stdClass so that {} and [] stay different.
 */
final class ReceiptRules
{
    public const TIMEZONE = 'Asia/Tashkent';

    /** Spec 4.2.7: the allowed difference between the lines and the money received, tiyin */
    public const SUM_TOLERANCE = 10000;

    private const MAX_SEQ = 999_999_999_999;

    /** @throws OfdEmulatorError */
    public static function decode(string $json): stdClass
    {
        $data = json_decode($json, false, 32, JSON_BIGINT_AS_STRING);
        if (!$data instanceof stdClass) {
            throw new OfdEmulatorError(6, 'the content is not a JSON object');
        }

        return $data;
    }

    /** Presence and types, then the receipt type. */
    public static function structure(stdClass $receipt): void
    {
        foreach (['ReceiptSeq', 'IsRefund', 'ReceiptType', 'ReceivedCash', 'ReceivedCard', 'TotalVAT'] as $field) {
            self::uint($receipt, $field);
        }
        self::string($receipt, 'Time');
        self::string($receipt, 'AdvanceContractID', false);

        $items = $receipt->Items ?? null;
        if (!is_array($items) || $items === []) {
            throw new OfdEmulatorError(6, 'Items must be a non-empty array');
        }
        foreach ($items as $item) {
            if (!$item instanceof stdClass) {
                throw new OfdEmulatorError(6, 'every item must be an object');
            }
            foreach (['Name', 'SPIC', 'PackageCode'] as $field) {
                self::string($item, $field);
            }
            foreach (['OwnerType', 'GoodPrice', 'Price', 'Amount', 'VAT', 'VATPercent'] as $field) {
                self::uint($item, $field);
            }
            foreach (['Units', 'Discount', 'Other', 'Voucher'] as $field) {
                self::uint($item, $field, false);
            }
            self::string($item, 'Barcode', false);
            if (property_exists($item, 'Labels') && (!is_array($item->Labels) || array_filter($item->Labels, fn ($l) => !is_string($l)) !== [])) {
                throw new OfdEmulatorError(6, 'Labels must be an array of strings');
            }
            if ($commission = self::object($item, 'CommissionInfo')) {
                self::string($commission, 'TIN', false);
                self::string($commission, 'PINFL', false);
            }
        }

        foreach (['Location', 'TaxiInfo', 'MerchantInfo', 'PickupPointInfo', 'ConsumerInfo', 'QRPaymentOnSiteInfo'] as $field) {
            self::object($receipt, $field);
        }
        if ($extra = self::object($receipt, 'ExtraInfo')) {
            self::string($extra, 'PhoneNumber');
            foreach (['Other', 'CardNumber', 'PPTID'] as $field) {
                self::string($extra, $field, false);
            }
            self::uint($extra, 'CardType', false);
            self::uint($extra, 'CashedOutFromCard', false);
        }

        $type = $receipt->ReceiptType;
        if ($type > 2) {
            throw new OfdEmulatorError(101, "ReceiptType {$type} is not accepted");
        }

        $refund = self::object($receipt, 'RefundInfo');
        if (($receipt->IsRefund === 1) !== ($refund !== null) && $receipt->IsRefund <= 1) {
            throw new OfdEmulatorError(6, 'RefundInfo belongs to a refund receipt and only to it');
        }
        if ($refund !== null) {
            foreach (['TerminalID', 'ReceiptSeq', 'DateTime'] as $field) {
                self::string($refund, $field);
            }
            self::string($refund, 'FiscalSign', $type === 0);
        }
        $sale = self::object($receipt, 'SaleReceiptInfo');
        if ($type === 2 && $sale === null) {
            throw new OfdEmulatorError(6, 'a credit receipt needs SaleReceiptInfo');
        }
        if ($sale !== null) {
            foreach (['TerminalID', 'ReceiptSeq', 'DateTime', 'FiscalSign'] as $field) {
                self::string($sale, $field);
            }
        }
    }

    /**
     * Lengths and ranges of a receipt that passed structure().
     *
     * @param  list<string>  $unknownMxik  codes the emulator was told to refuse
     */
    public static function values(stdClass $receipt, array $unknownMxik = []): void
    {
        self::check($receipt->ReceiptSeq >= 1 && $receipt->ReceiptSeq <= self::MAX_SEQ, 'ReceiptSeq is out of range');
        self::check($receipt->IsRefund <= 1, 'IsRefund must be 0 or 1');
        if ($receipt->ReceiptType === 1) {
            self::check(($receipt->AdvanceContractID ?? '') !== '', 'an advance receipt needs AdvanceContractID');
        }

        $vat = 0;
        foreach ($receipt->Items as $i => $item) {
            $at = "Items[{$i}].";
            self::check($item->Name !== '' && mb_strlen($item->Name) <= 63, "{$at}Name must be 1-63 characters");
            if (preg_match('/^\d{17}$/D', $item->SPIC) !== 1 || in_array($item->SPIC, $unknownMxik, true)) {
                throw new OfdEmulatorError(30, "{$at}SPIC is not a known MXIK code");
            }
            self::check($item->PackageCode !== '' && strlen($item->PackageCode) <= 20, "{$at}PackageCode must be 1-20 characters");
            self::check(strlen($item->Barcode ?? '') <= 13, "{$at}Barcode is longer than 13");
            $labels = $item->Labels ?? [];
            self::check(count($labels) <= 300 && array_filter($labels, fn ($l) => strlen($l) > 21) === [], "{$at}Labels: at most 300 of 21 characters");
            self::check($item->OwnerType <= 255, "{$at}OwnerType is out of range");
            self::check($item->Amount >= 1, "{$at}Amount must be positive");
            self::check($item->VATPercent <= 100, "{$at}VATPercent is out of range");
            self::check(($item->Discount ?? 0) + ($item->Other ?? 0) <= $item->Price, "{$at}Discount and Other exceed Price");
            self::check($item->VAT <= $item->Price, "{$at}VAT exceeds Price");
            if (config('fiscal.ofd_marketplace.emulator.strict_vat')) {
                // Optional: the line's VAT by the rule the application is configured to send (OfdReceiptMapper::vat)
                $expected = OfdReceiptMapper::vat($item->Price, $item->Price - ($item->Discount ?? 0), $item->VATPercent);
                self::check($item->VAT === $expected, "{$at}VAT must be {$expected} (" . config('fiscal.ofd_marketplace.vat_base', 'gross') . ', ' . config('fiscal.ofd_marketplace.vat_rounding', 'floor') . ')');
            }
            if (isset($item->CommissionInfo)) {
                $tin = $item->CommissionInfo->TIN ?? null;
                $pinfl = $item->CommissionInfo->PINFL ?? null;
                self::check($tin !== null || $pinfl !== null, "{$at}CommissionInfo needs TIN or PINFL");
                self::check($tin === null || preg_match('/^\d{9}$/D', $tin) === 1, "{$at}CommissionInfo.TIN must be 9 digits");
                self::check($pinfl === null || preg_match('/^\d{14}$/D', $pinfl) === 1, "{$at}CommissionInfo.PINFL must be 14 digits");
            }
            $vat += $item->VAT;
        }
        self::check($receipt->TotalVAT === $vat, 'TotalVAT is not the sum of the items\' VAT');

        if (isset($receipt->ExtraInfo)) {
            self::check(preg_match('/^\d{12}$/D', $receipt->ExtraInfo->PhoneNumber) === 1, 'ExtraInfo.PhoneNumber must be 12 digits');
            $card = $receipt->ExtraInfo->CardType ?? 1;
            self::check($card >= 1 && $card <= 3, 'ExtraInfo.CardType must be 1, 2 or 3');
        }
    }

    public static function sum(stdClass $receipt): void
    {
        $lines = array_sum(array_map(fn (stdClass $i) => $i->Price - ($i->Discount ?? 0) - ($i->Other ?? 0), $receipt->Items));
        self::check(
            abs($lines - ($receipt->ReceivedCash + $receipt->ReceivedCard)) <= self::SUM_TOLERANCE,
            'the items do not add up to ReceivedCash + ReceivedCard',
        );
    }

    /** Code 100 for a receipt older than 24 hours; a time clearly in the future is a wrong value. */
    public static function time(string $time): CarbonImmutable
    {
        $moment = self::parse($time, 'Y-m-d H:i:s', 'Time');
        if ($moment->lt(CarbonImmutable::now()->subDay())) {
            throw new OfdEmulatorError(100, 'Time is more than 24 hours old: set the current time, sign and send again');
        }
        self::check($moment->lte(CarbonImmutable::now()->addHour()), 'Time is in the future');

        return $moment;
    }

    public static function report(stdClass $report): void
    {
        self::string($report, 'ReportDate');
        self::uint($report, 'TotalCount');
        foreach (['PurchaseReceipt', 'AdvanceReceipt', 'CreditReceipt'] as $kind) {
            $totals = self::object($report, $kind) ?? throw new OfdEmulatorError(6, "{$kind} is missing");
            foreach (['Sale' => true, 'Refund' => false] as $side => $required) {
                $account = self::object($totals, $side);
                if ($account === null) {
                    if ($required) {
                        throw new OfdEmulatorError(6, "{$kind}.{$side} is missing");
                    }

                    continue;
                }
                foreach (['Count', 'Cash', 'Card', 'VAT'] as $field) {
                    self::uint($account, $field);
                }
            }
        }
        $date = self::parse($report->ReportDate, 'Y-m-d', 'ReportDate');
        self::check($date->startOfDay()->lte(CarbonImmutable::now()), 'ReportDate is in the future');
    }

    private static function parse(string $value, string $format, string $field): CarbonImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone(self::TIMEZONE));
        if ($moment === false || $moment->format($format) !== $value) {
            throw new OfdEmulatorError(10, "{$field} must be in the format {$format}");
        }

        return CarbonImmutable::instance($moment);
    }

    private static function check(bool $holds, string $message): void
    {
        if (!$holds) {
            throw new OfdEmulatorError(10, $message);
        }
    }

    private static function uint(stdClass $object, string $field, bool $required = true): void
    {
        if (!property_exists($object, $field) && !$required) {
            return;
        }
        if (!is_int($object->{$field} ?? null) || $object->{$field} < 0) {
            throw new OfdEmulatorError(6, "{$field} must be a non-negative integer");
        }
    }

    private static function string(stdClass $object, string $field, bool $required = true): void
    {
        if (!property_exists($object, $field) && !$required) {
            return;
        }
        if (!is_string($object->{$field} ?? null)) {
            throw new OfdEmulatorError(6, "{$field} must be a string");
        }
    }

    private static function object(stdClass $object, string $field): ?stdClass
    {
        if (!property_exists($object, $field)) {
            return null;
        }
        if (!$object->{$field} instanceof stdClass) {
            throw new OfdEmulatorError(6, "{$field} must be an object");
        }

        return $object->{$field};
    }
}
