<?php

namespace App\Domain\Fiscal;

use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * A receipt made on another device, as a person wrote it down (FiscalService::recordManual). `terminal` and `number`
 * are compared without outer spaces and in capitals.
 */
final readonly class ManualReceiptMark
{
    public string $terminal;

    public string $number;

    public CarbonImmutable $issuedAt;

    /**
     * @param  Money  $amount  the sum on the paper receipt: must equal ours
     * @param  DateTimeInterface|null  $notBefore  when the sale's first payment was taken (a refund's: when it was made)
     * @param  int|null  $markedBy  who marked it at the till or in the panel
     * @param  int|null  $approvedBy  whose PIN allowed it
     * @param  int|null  $adminId  the RIZQIM admin who marked it
     * @param  bool  $mayBeRegisteredConfirmed  the person was told that the provider may hold our own receipt too, and went on
     */
    public function __construct(
        string $terminal,
        string $number,
        DateTimeInterface $issuedAt,
        public Money $amount,
        public string $reason,
        public ?string $sign = null,
        public ?string $photoPath = null,
        public ?DateTimeInterface $notBefore = null,
        public ?int $markedBy = null,
        public ?int $approvedBy = null,
        public ?int $adminId = null,
        public bool $mayBeRegisteredConfirmed = false,
    ) {
        $this->terminal = self::normalise($terminal);
        $this->number = self::normalise($number);
        $this->issuedAt = CarbonImmutable::instance($issuedAt)->utc();
    }

    public static function normalise(string $value): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
