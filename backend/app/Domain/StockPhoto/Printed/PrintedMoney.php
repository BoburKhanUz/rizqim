<?php

namespace App\Domain\StockPhoto\Printed;

use Brick\Math\BigDecimal;

/**
 * Money as it stands on a paper, in so'm: "1 530 000", "1.530.000", "1,530,000.00", "102 000,50 сум", "25000=", "25 000/-",
 * "760 ming", "760 т", "1,5 mln". A bare "760" may leave its thousands out, which one number alone cannot tell (`short`).
 */
final readonly class PrintedMoney
{
    /** decimal(14,2) of a receipt */
    public const MAX = '999999999999.99';

    private const THOUSAND = 'ming|минг|тысяч[аи]?|тыс|тис|т|t|k|к';

    private const MILLION = 'million|миллион(?:а|ов)?|mln|млн';

    /** Whatever kind of apostrophe, or none */
    private const CURRENCY = 'so[\'’‘ʻʼ`´′]?m|soum|sum|сум|сўм|сом|uzs';

    private function __construct(
        public BigDecimal $number,
        /** Below a thousand and without a word for it: "760" */
        public bool $short,
        /** Without a word for thousands: only then can the paper have left them out */
        public bool $bare,
    ) {}

    /** null: not one sum of money */
    public static function read(string $text): ?self
    {
        $text = mb_strtolower(trim((string) preg_replace('/[\s\x{A0}\x{2000}-\x{200B}\x{202F}]+/u', ' ', $text)));
        // "т.с." is тысяч сум
        $text = (string) preg_replace('/(?<=\d) ?т\. ?с\.?$/u', ' тыс', $text);
        $text = (string) preg_replace('/^(?:' . self::CURRENCY . ')[.:]? ?(?=\d)/u', '', $text);
        // What may follow, in either order: "/kg" and the currency; then "=", ",-", "/-"
        $end = '(?:[ .,=–—-]|\/-)*$/u';
        foreach ([1, 2] as $_) {
            $text = (string) preg_replace('/ ?\/ ?(?:1 ?)?(?:kg|кг|kilo(?:gramm)?|кило(?:грамм)?|l|л|litr|литр|dona|ta|шт|bog\p{L}*|пуч\p{L}*)' . $end, '', $text);
            $text = (string) preg_replace('/(?: ?(?:' . self::CURRENCY . '))?' . $end, '', $text);
        }

        if (preg_match('/^(\d{1,3}(?:[.,]\d{1,3})?|\d{1,6}|\d{1,3} \d{3}) ?(' . self::THOUSAND . ')\.?$/u', $text, $parts) === 1) {
            return self::of(BigDecimal::of(strtr($parts[1], [',' => '.', ' ' => '']))->multipliedBy(1000), false);
        }
        if (preg_match('/^(\d{1,4}(?:[.,]\d{1,3})?) ?(?:' . self::MILLION . ')\.?$/u', $text, $parts) === 1) {
            return self::of(BigDecimal::of(str_replace(',', '.', $parts[1]))->multipliedBy(1_000_000), false);
        }
        // Thousands parted by one and the same sign, tiyin behind another one
        if (preg_match('/^(\d{1,3})(?:([ .,\'’])\d{3})(?:\2\d{3})*(?:[.,]\d{1,2})?$/u', $text) === 1) {
            preg_match('/^(.*?)(?:[.,](\d{1,2}))?$/u', $text, $parts);

            return self::of(BigDecimal::of(preg_replace('/\D/u', '', $parts[1]) . (isset($parts[2]) ? '.' . $parts[2] : '')), true);
        }
        if (preg_match('/^(\d{1,12})(?:[.,](\d{1,2}))?$/', $text, $parts) === 1) {
            return self::of(BigDecimal::of($parts[1] . (isset($parts[2]) ? '.' . $parts[2] : '')), true);
        }

        return null;
    }

    /** In so'm; $thousands: this paper leaves the thousands of its money out */
    public function som(bool $thousands): BigDecimal
    {
        return $this->bare && $thousands ? $this->number->multipliedBy(1000) : $this->number;
    }

    private static function of(BigDecimal $number, bool $bare): ?self
    {
        return $number->isPositive() && $number->isLessThanOrEqualTo(self::MAX) ? new self($number, $bare && $number->isLessThan(1000), $bare) : null;
    }
}
