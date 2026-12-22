<?php

namespace App\Domain\Fiscal\Ofd;

/**
 * The OFD's JSON answer to a signed document (technical instruction v6.5, 6.2.1 and 6.3):
 * {"Code": 0, "Message": "accepted", "TerminalID": "...", "ReceiptSeq": 12, "DateTime": "20220302113650",
 *  "FiscalSign": "012345678901", "QRCodeURL": "..."}; a daily report answers with "ReportDate" instead.
 */
final readonly class OfdAnswer
{
    /**
     * @param  array<string, mixed>  $raw  the whole answer as decoded
     */
    public function __construct(
        public int $code,
        public string $message,
        public ?string $terminalId,
        public ?int $receiptSeq,
        public ?string $dateTime,
        public ?string $fiscalSign,
        public ?string $qrCodeUrl,
        public ?string $reportDate,
        public array $raw,
    ) {}

    /**
     * Null when $raw is not an OFD answer (no integer `Code`).
     *
     * @param  array<array-key, mixed>  $raw
     */
    public static function fromArray(array $raw): ?self
    {
        $code = $raw['Code'] ?? null;
        if (!is_int($code) && !(is_string($code) && preg_match('/^\d{1,9}$/', $code) === 1)) {
            return null;
        }

        // Review N3: the free text may repeat a value of the document (the buyer's phone). It is masked here, once,
        // before anything keeps it: the receipt's error, the journal's copy of the answer, a log line
        if (is_string($raw['Message'] ?? null)) {
            $raw['Message'] = self::maskDigits($raw['Message']);
        }

        $text = fn (string $key): ?string => is_scalar($raw[$key] ?? null) && (string) $raw[$key] !== '' ? (string) $raw[$key] : null;
        $seq = $raw['ReceiptSeq'] ?? null;

        return new self(
            code: (int) $code,
            message: (string) ($text('Message') ?? ''),
            terminalId: $text('TerminalID'),
            receiptSeq: is_int($seq) || (is_string($seq) && preg_match('/^\d{1,18}$/', $seq) === 1) ? (int) $seq : null,
            dateTime: $text('DateTime'),
            fiscalSign: $text('FiscalSign'),
            qrCodeUrl: $text('QRCodeURL'),
            reportDate: $text('ReportDate'),
            raw: array_filter($raw, 'is_string', ARRAY_FILTER_USE_KEY),
        );
    }

    /**
     * Free text of the OFD with every run of 9 to 12 digits masked (a phone number, with or without the country
     * code). Longer runs (an MXIK code, a PINFL) and a VFM number (letters before its digits) stay: they are what the
     * operator needs to read in a refusal.
     */
    public static function maskDigits(string $text): string
    {
        return (string) preg_replace('/(?<![A-Za-z0-9])\d{9,12}(?!\d)/', '•••', $text);
    }

    public function accepted(): bool
    {
        return $this->code === OfdErrorCode::ACCEPTED->value;
    }

    public function retryable(): bool
    {
        return OfdErrorCode::isRetryable($this->code);
    }

    /**
     * "kod 10: chek maydonlaridagi qiymatlarda xato (Items[0].SPIC ...)" — for the receipt's error text.
     */
    public function describe(): string
    {
        $text = "kod {$this->code}: " . OfdErrorCode::describe($this->code);

        return $this->message !== '' ? $text . ' (' . mb_substr($this->message, 0, 500) . ')' : $text;
    }
}
