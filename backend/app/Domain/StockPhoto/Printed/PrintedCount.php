<?php

namespace App\Domain\StockPhoto\Printed;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How many of something came, as it stands on a paper: "15", "20,5", "1 000", "½", "1/2". What stands behind the number is
 * kept (`rest`): "8 kg", "2 x 25 кг". A comma with three digits behind it is a weight ("1,500 кг" is one and a half).
 */
final readonly class PrintedCount
{
    private const HALVES = ['½' => '0.5', '¼' => '0.25', '¾' => '0.75'];

    private function __construct(
        public BigDecimal $number,
        public string $rest,
    ) {}

    /** null: no number, or nothing of it */
    public static function read(string $text): ?self
    {
        $text = trim((string) preg_replace('/[\s\x{A0}\x{2000}-\x{200B}\x{202F}]+/u', ' ', $text));
        if (preg_match('/^(?:(\d{1,3}) ?)?([½¼¾])(.*)$/u', $text, $parts) === 1) {
            return new self(BigDecimal::of(self::HALVES[$parts[2]])->plus($parts[1] === '' ? '0' : $parts[1]), trim($parts[3]));
        }
        if (preg_match('/^(?:(\d{1,3}) )?(\d{1,2})\/(\d{1,2})(?!\d)(.*)$/u', $text, $parts) === 1 && (int) $parts[3] > (int) $parts[2] && (int) $parts[2] > 0) {
            $part = BigDecimal::of($parts[2])->dividedBy($parts[3], 6, RoundingMode::HalfUp);

            return new self($part->plus($parts[1] === '' ? '0' : $parts[1]), trim($parts[4]));
        }
        if (preg_match('/^(\d{1,3}(?: \d{3})+|\d{1,7})(?:[.,](\d{1,6}))?(?!\d)(.*)$/u', $text, $parts) !== 1) {
            return null;
        }
        $number = BigDecimal::of(str_replace(' ', '', $parts[1]) . ($parts[2] === '' ? '' : '.' . $parts[2]));

        return $number->isPositive() ? new self($number, trim($parts[3])) : null;
    }
}
