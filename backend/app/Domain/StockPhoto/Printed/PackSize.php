<?php

namespace App\Domain\StockPhoto\Printed;

use App\Enums\MenuUnit;
use Brick\Math\BigDecimal;

/**
 * How much one sack, bottle or box holds, where the paper says so: "25 кг", "0,8 kg", "500 гр", "5 л", "30 шт", "12 x 1 л",
 * also at the end of a name ("Рис лазер, 25 кг").
 */
final readonly class PackSize
{
    private const NUMBER = '\d{1,4}(?:[.,]\d{1,3})?';

    private const UNIT = 'килограмм|kilogramm|кило|kilo|кг|kg|грамм|gramm|гр|gr|г|g|литров|литра|литр|litr|лт|lt|л|l|мл|ml|штук|шт|dona|дона|ta|та';

    private const TIMES = '[xх×*]';

    private function __construct(
        /** In base units */
        public BigDecimal $each,
        public MenuUnit $base,
        /** "12 x 1 л": how many stand in one; 1 when it says no such thing */
        public int $times,
        /** As it stands on the paper */
        public string $text,
        /** It was printed as a multiplication with the count: "2 x 25 кг" */
        public bool $counted = false,
    ) {}

    public static function read(string $text): ?self
    {
        $number = self::NUMBER;
        $unit = '(' . self::UNIT . ')\.?(?!\p{L})';
        $before = '(?<![\p{L}\p{N}.,])';
        // "12 x 1 л" and "1 л x 12": so many of so much
        if (preg_match('/' . $before . '(\d{1,3}) ?' . self::TIMES . " ?({$number}) ?{$unit}/ui", $text, $parts) === 1) {
            return self::of($parts[2], $parts[3], $parts[1], $parts[0]);
        }
        if (preg_match('/' . $before . "({$number}) ?{$unit} ?" . self::TIMES . ' ?(\d{1,3})(?![\d.,])/ui', $text, $parts) === 1) {
            return self::of($parts[1], $parts[2], $parts[3], $parts[0]);
        }
        if (preg_match_all('/' . $before . "({$number}) ?{$unit}/ui", $text, $found, PREG_SET_ORDER) > 0) {
            $last = $found[count($found) - 1];

            return self::of($last[1], $last[2], '1', $last[0]);
        }

        return null;
    }

    /** What stands behind a count: "x 25 кг" of "2 x 25 кг", or "x 25" when the unit stands in a column of its own */
    public static function times(string $rest, string $unit): ?self
    {
        if (preg_match('/^' . self::TIMES . ' ?(' . self::NUMBER . ')(.*)$/ui', $rest, $parts) !== 1) {
            return null;
        }
        $size = self::read($parts[1] . ' ' . trim($parts[2])) ?? self::read($parts[1] . ' ' . $unit);

        return $size === null ? null : new self($size->each, $size->base, $size->times, $size->text, true);
    }

    /** The name without the size it ends with: "Рис лазер, 25 кг" is "Рис лазер" */
    public static function cut(string $name): string
    {
        $size = self::read($name);
        $rest = $size === null ? $name : (string) preg_replace('/^[\s.,;:()\/–—-]+|[\s.,;:()\/–—-]+$/u', '', str_replace($size->text, '', $name));

        return $rest === '' ? $name : $rest;
    }

    private static function of(string $number, string $unit, string $times, string $text): ?self
    {
        $printed = PrintedUnit::read($unit);
        if ($printed === null || $printed->base === null) {
            return null;
        }
        $each = BigDecimal::of(str_replace(',', '.', $number))->multipliedBy($printed->factor)->multipliedBy($times);

        return $each->isPositive() ? new self($each, $printed->base, (int) $times, trim($text)) : null;
    }
}
