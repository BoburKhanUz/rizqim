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
    /** "1 500" of grams is one number; "20 400 гр" is "20 %" and 400 */
    private const NUMBER = '(?:(?<!\d )[1-9] \d{3}(?= ?(?:гр|gr|г|g|мл|ml))|\d{1,4}(?:[.,]\d{1,3})?)';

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
        /** What it is measured in there */
        public PrintedUnit $unit,
        /** It was printed as a multiplication with the count: "2 x 25 кг" */
        public bool $counted = false,
        /** The name has two of them: a bottle and a box, or two weights */
        public bool $doubtful = false,
    ) {}

    /** The size somewhere in a text, a name above all */
    public static function read(string $text): ?self
    {
        $number = self::NUMBER;
        $unit = '(' . self::UNIT . ')\.?(?!\p{L})';
        $before = '(?<![\p{L}\p{N}.,])';
        // "12 x 1 л" and "1 л x 12": so many of so much
        if (preg_match('/' . $before . '(\d{1,3}) ?' . self::TIMES . " ?({$number}) ?{$unit}/ui", $text, $parts) === 1) {
            return self::found($parts[2], $parts[3], (int) $parts[1], $parts[0]);
        }
        if (preg_match('/' . $before . "({$number}) ?{$unit} ?" . self::TIMES . ' ?(\d{1,3})(?![\d.,])/ui', $text, $parts) === 1) {
            return self::found($parts[1], $parts[2], (int) $parts[3], $parts[0]);
        }
        $count = (int) preg_match_all('/' . $before . "({$number}) ?{$unit}/ui", $text, $found, PREG_SET_ORDER);
        if ($count === 0) {
            return null;
        }
        $last = self::found($found[$count - 1][1], $found[$count - 1][2], 1, $found[$count - 1][0]);
        $first = $count === 1 || $last === null ? null : self::found($found[$count - 2][1], $found[$count - 2][2], 1, $found[$count - 2][0]);
        if ($first === null || $last === null || ($first->base === $last->base && $first->each->isEqualTo($last->each))) {
            return $last;
        }
        // "1,5 л 12 шт": the bottle, or the box of them
        [$measure, $pieces] = $first->base === MenuUnit::PIECE ? [$last, $first] : [$first, $last];

        return $measure->base !== MenuUnit::PIECE && $pieces->base === MenuUnit::PIECE && $pieces->each->getScale() === 0
            ? new self($measure->each->multipliedBy($pieces->each), $measure->base, $pieces->each->toInt(), self::between($text, $first->text, $last->text), $measure->unit, doubtful: true)
            : new self($last->each, $last->base, 1, $last->text, $last->unit, doubtful: true);
    }

    /** "25" and "кг" */
    public static function made(QuantityWord $number, QuantityWord $unit, int $times, bool $counted): ?self
    {
        if ($number->number === null || $unit->unit?->base === null || !$number->number->isPositive() || $times < 1) {
            return null;
        }

        return new self($number->number->multipliedBy($unit->unit->factor)->multipliedBy($times), $unit->unit->base, $times,
            ($times === 1 ? '' : "{$times} × ") . ($number->text === '' ? QuantityWord::number($number->number)->text : $number->text) . ' ' . rtrim($unit->text, '.'), $unit->unit, $counted);
    }

    /** "25" of "2 x 25", with a unit nowhere: of what the ingredient is kept in, for want of a word */
    public static function bare(QuantityWord $number, MenuUnit $base, int $times, bool $counted): ?self
    {
        $unit = PrintedUnit::ofBase($base);

        return self::made($number, new QuantityWord($unit->isPiece() ? QuantityWord::PIECE : QuantityWord::MEASURE, $unit->text, null, $unit), $times, $counted);
    }

    /** The name without the size it ends with: "Рис лазер, 25 кг" is "Рис лазер" */
    public static function cut(string $name): string
    {
        $size = self::read($name);
        $rest = $size === null ? $name : (string) preg_replace('/^[\s.,;:()\/–—-]+|[\s.,;:()\/–—-]+$/u', '', str_replace($size->text, '', $name));

        return $rest === '' ? $name : $rest;
    }

    /** From where the one begins to where the other ends */
    private static function between(string $text, string $first, string $last): string
    {
        $from = (string) strstr($text, $first);

        return substr($from, 0, (int) strrpos($from, $last) + strlen($last));
    }

    private static function found(string $number, string $unit, int $times, string $text): ?self
    {
        $printed = PrintedUnit::read($unit);
        if ($printed === null || $printed->base === null) {
            return null;
        }
        $each = BigDecimal::of(strtr($number, [' ' => '', ',' => '.']))->multipliedBy($printed->factor)->multipliedBy($times);

        return $each->isPositive() ? new self($each, $printed->base, $times, trim($text), $printed) : null;
    }
}
