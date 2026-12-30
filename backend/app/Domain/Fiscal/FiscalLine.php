<?php

namespace App\Domain\Fiscal;

use App\Support\Money;
use App\Support\Quantity;

/**
 * One receipt line. Every line carries its MXIK code, unit and VAT rate: a dish, a service (room fee, service charge,
 * cooking service, kazan rent) or a deposit alike. `amount` is the line total after its share of discounts.
 */
final readonly class FiscalLine
{
    public function __construct(
        public string $name,
        public string $mxikCode,
        public ?string $packageCode,
        public string $unit,
        public Quantity $quantity,
        public Money $unitPrice,
        public Money $amount,
        public string $vatRate,
        public Money $vatAmount,
        public ?string $commissionerTin = null,
        public ?string $markingCode = null,
        // The menu product the codes come from (where to put a wrong one right); never sent, never stored
        public ?int $productId = null,
    ) {}

    /**
     * The same line at another VAT rate.
     */
    public function atRate(string $rate): self
    {
        return new self($this->name, $this->mxikCode, $this->packageCode, $this->unit, $this->quantity, $this->unitPrice, $this->amount,
            $rate, FiscalVat::included($this->amount, $rate), $this->commissionerTin, $this->markingCode, $this->productId);
    }
}
