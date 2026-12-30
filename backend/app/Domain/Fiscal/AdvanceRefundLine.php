<?php

namespace App\Domain\Fiscal;

use App\Models\FiscalReceipt;
use App\Models\Store;
use App\Support\Money;
use App\Support\Quantity;
use Closure;

/**
 * The one line of the REFUND receipt of an advance (a booking's deposit, a banquet's payment). With
 * config('fiscal.refused_ways_out') on it is the line the advance was registered with, for the sum given back: its code,
 * its VAT rate, in the tax regime of its own day, as a sale's refund is. Off, or without that receipt: today's line in the
 * store's regime of now.
 */
final readonly class AdvanceRefundLine
{
    private function __construct(
        public FiscalLine $line,
        // For FiscalDocument::$taxRegime; null: the store's of now
        public ?TaxRegime $regime,
    ) {}

    /**
     * @param  Closure(): FiscalLine  $today  the line as the store's settings make it now; asked for only when it is needed
     *
     * @throws FiscalException what $today throws (a missing MXIK)
     */
    public static function of(Store $store, ?string $advanceUuid, Money $amount, Closure $today): self
    {
        $advance = RefusedWaysOut::on() && $advanceUuid !== null
            ? FiscalReceipt::where('store_id', $store->id)->where('uuid', $advanceUuid)->first()
            : null;
        if ($advance === null) {
            return new self($today(), null);
        }

        $regime = TaxRegime::ofStore($advance->tax_regime);
        $rows = $advance->lines ?? [];
        $line = count($rows) === 1 ? FiscalSnapshot::line($rows[0]) : null;
        // Registered before the store's fiscal mode was on: it has no code, and now one must be sent
        if ($line === null || (trim($line->mxikCode) === '' && FiscalSettings::of($store)->enabled())) {
            return new self($today()->atRate($line !== null ? $line->vatRate : $regime->defaultVatRate()), $regime);
        }

        return new self(new FiscalLine(
            name: $line->name,
            mxikCode: $line->mxikCode,
            packageCode: $line->packageCode,
            unit: $line->unit,
            quantity: Quantity::of(1),
            unitPrice: $amount,
            amount: $amount,
            vatRate: $line->vatRate,
            vatAmount: FiscalVat::included($amount, $line->vatRate),
            commissionerTin: $line->commissionerTin,
        ), $regime);
    }
}
