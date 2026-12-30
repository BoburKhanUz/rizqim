<?php

namespace App\Domain\Fiscal\Gateways;

use Carbon\CarbonImmutable;

/**
 * The provider's answer for a registered receipt. Advance and credit receipts have no fiscal sign and no QR (VM 943,
 * 1-ilova, 7-band); `nonFiscal` marks a receipt that has no legal force (null and sandbox drivers): the printout
 * says "Bu fiskal chek emas".
 */
final readonly class FiscalProviderResponse
{
    /**
     * @param  array<string, mixed>  $payload  the provider's raw answer, kept in fiscal_receipts.provider_payload
     */
    public function __construct(
        public ?string $fiscalSign = null,
        public ?string $receiptNumber = null,
        public ?string $qrUrl = null,
        public ?string $terminalId = null,
        public bool $nonFiscal = false,
        public array $payload = [],
        public ?CarbonImmutable $issuedAt = null,
    ) {}

    /**
     * The same answer as fiscal_receipts can hold it. A registered receipt must be written whatever its provider calls
     * it: a write refused for one long number would be refused at every retry too. A sign, number or terminal over 64
     * characters is cut (a QR link over 1000 is left out: half of one opens nothing) and kept whole in the payload,
     * `uncut`; bytes PostgreSQL does not take are dropped.
     */
    public function storable(): self
    {
        $clean = fn (?string $value): ?string => $value === null ? null : str_replace("\0", '', mb_scrub($value, 'UTF-8'));
        $payload = $this->payload;
        array_walk_recursive($payload, function (mixed &$value) use ($clean) {
            $value = is_string($value) ? $clean($value) : $value;
        });

        $uncut = [];
        $fit = function (string $field, ?string $value, int $max, bool $cut = true) use ($clean, &$uncut): ?string {
            $value = $clean($value);
            if ($value === null || mb_strlen($value) <= $max) {
                return $value;
            }
            $uncut[$field] = $value;

            return $cut ? mb_substr($value, 0, $max) : null;
        };

        return new self(
            fiscalSign: $fit('fiscal_sign', $this->fiscalSign, 64),
            receiptNumber: $fit('receipt_number', $this->receiptNumber, 64),
            qrUrl: $fit('qr_url', $this->qrUrl, 1000, cut: false),
            terminalId: $fit('terminal_id', $this->terminalId, 64),
            nonFiscal: $this->nonFiscal,
            payload: $payload + ($uncut !== [] ? ['uncut' => $uncut] : []),
            issuedAt: $this->issuedAt,
        );
    }
}
