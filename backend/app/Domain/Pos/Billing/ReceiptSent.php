<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Models\FiscalReceipt;

/**
 * What came of ReceiptRebuild::send: the receipt as it is now.
 */
final readonly class ReceiptSent
{
    /**
     * @param  FiscalException|null  $kept  why it went with the lines it had, not with those of today
     * @param  bool  $busy  another request is sending it right now: this one did nothing
     */
    public function __construct(
        public FiscalReceipt $receipt,
        public ?FiscalException $kept = null,
        public bool $busy = false,
    ) {}

    /**
     * Why it is not registered, with what must be put right first when the new lines could not be made; null: it is, or
     * nothing is known.
     */
    public function error(): ?string
    {
        if ($this->receipt->status === FiscalReceiptStatus::ISSUED) {
            return null;
        }

        return implode(' ', array_filter([$this->receipt->error, $this->kept?->getMessage()])) ?: null;
    }

    /**
     * The answer's message of a retry (the panel's and the admin's).
     */
    public function message(): string
    {
        return match (true) {
            $this->receipt->status === FiscalReceiptStatus::ISSUED => "Chek ro'yxatdan o'tdi.",
            $this->busy => FiscalException::busy()->getMessage(),
            default => "Chek hali ro'yxatdan o'tmadi: " . ($this->error() ?? 'provayder javob bermadi.'),
        };
    }
}
