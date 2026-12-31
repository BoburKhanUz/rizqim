<?php

namespace App\Domain\StockPhoto\Printed;

use App\Enums\MenuUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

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

    /** What may stand between two numbers, or before one, and leave the size as it is; any other sign says "about" */
    private const PLAIN_SIGNS = '\\p{L}\\p{N}\\s.,()%*×';

    private const QUIET_SIGNS = self::PLAIN_SIGNS . ':;\\/\\[\\]"\'’‘ʻʼ`´«»“”„_|–—−-';

    /** "до 1,5 кг", "1,5 кг gacha" */
    private const ABOUT = 'до|от|около|ок\.?|примерно|прим\.|приблизительно|порядка|свыше|более|менее|больше|меньше|taxminan|тахминан|kamida|камида';

    private const ABOUT_AFTER = 'gacha|гача|dan ortiq|дан ортиқ|atrofida|атрофида|и более|и выше|примерно|около|taxminan|тахминан|[+~≈±]';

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
        /** It may be another one: a bottle and a box, or two weights */
        public bool $doubtful = false,
        /** The other one, in the same base units */
        public ?BigDecimal $other = null,
        /** Of one bottle that stands in a box of so many ("0,5 л х12"): how many */
        public ?int $boxed = null,
        /** "1,4-1,6 кг", "до 1,5 кг": about so much, and so nobody knows how much came; `each` is the most */
        public bool $range = false,
    ) {}

    /** The size somewhere in a text, a name above all */
    public static function read(string $text): ?self
    {
        $number = self::NUMBER;
        $unit = '(' . self::UNIT . ')\.?(?!\p{L})';
        $before = '(?<![\p{L}\p{N}.,])';
        // "1,4-1,6 кг", "200/300 г", "0,8~1 кг", whatever the sign; "Кола-2 - 1 л" is none
        $between = '(\.{2,3}|до|[^' . self::PLAIN_SIGNS . ']+)';
        if (preg_match('/' . $before . "(\\d{1,4}(?:[.,]\\d{1,3})?) ?(?:{$unit})? ?{$between} ?({$number}) ?{$unit}/ui", $text, $parts) === 1) {
            $rises = BigDecimal::of(strtr($parts[1], [',' => '.']))->isLessThan(strtr($parts[4], [' ' => '', ',' => '.']));
            $alike = $parts[2] === '' || PrintedUnit::read($parts[2])?->base === PrintedUnit::read($parts[5])?->base; // "5 л / 4,6 кг" are two sizes
            if ($alike && ($rises || preg_match('/^[-–—−]$/u', $parts[3]) !== 1)) {
                return self::about($parts[4], $parts[5], $parts[0]);
            }
        }
        // "до 1,5 кг", "~1 кг", "1,5 кг gacha"
        $many = '(?:\d{1,3} ?' . self::TIMES . ' ?)?';
        if (preg_match('/(?:(?<![\p{L}\p{N}])(?:' . self::ABOUT . ')|[^' . self::QUIET_SIGNS . "]) ?{$many}({$number}) ?{$unit}/ui", $text, $parts) === 1
            || preg_match('/' . $before . "({$number}) ?{$unit} ?(?:" . self::ABOUT_AFTER . ')(?!\p{L})/ui', $text, $parts) === 1) {
            return self::about($parts[1], $parts[2], $parts[0]);
        }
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
        if ($first === null || ($first->base === $last->base && $first->each->isEqualTo($last->each))) {
            return $last;
        }
        // "1,5 л 12 шт": the bottle, or the box of them
        [$measure, $pieces] = $first->base === MenuUnit::PIECE ? [$last, $first] : [$first, $last];

        return $measure->base !== MenuUnit::PIECE && $pieces->base === MenuUnit::PIECE && $pieces->each->getScale() === 0
            ? new self($measure->each->multipliedBy($pieces->each), $measure->base, $pieces->each->toInt(), self::between($text, $first->text, $last->text), $measure->unit, doubtful: true)
            : $last->or($first->base === $last->base ? $first->each : null);
    }

    /** "25" and "кг" */
    public static function made(QuantityWord $number, QuantityWord $unit, int $times, bool $counted): ?self
    {
        if ($number->number === null || $unit->unit?->base === null || !$number->number->isPositive() || $times < 1) {
            return null;
        }

        [$one, $slip] = self::grams($number->text, $number->number, $unit->unit);

        return new self($one->multipliedBy($unit->unit->factor)->multipliedBy($times), $unit->unit->base, $times,
            ($times === 1 ? '' : "{$times} × ") . ($number->text === '' ? QuantityWord::number($number->number)->text : $number->text) . ' ' . rtrim($unit->text, '.'), $unit->unit, $counted,
            $slip !== null, $slip?->multipliedBy($unit->unit->factor)->multipliedBy($times));
    }

    /** This size, when the paper gives another one too */
    public function or(?BigDecimal $other): self
    {
        return new self($this->each, $this->base, $this->times, $this->text, $this->unit, $this->counted, true, $other, $this->boxed);
    }

    /** One bottle of the box this is */
    public function bottle(): self
    {
        $one = $this->each->dividedBy($this->times, 6, RoundingMode::HalfUp);
        $text = QuantityWord::number($one->dividedBy($this->unit->factor, 6, RoundingMode::HalfUp))->text;

        return new self($one, $this->base, 1, $text . ' ' . rtrim($this->unit->text, '.'), $this->unit, false, true, $this->each, $this->times);
    }

    /** The other size contradicts this one: 50 kg, and not the one bottle of this very box */
    public function differs(self $other): bool
    {
        return !$this->range && !$other->range && $this->base === $other->base && !$other->each->isEqualTo($this->each) && !$other->each->multipliedBy($this->times)->isEqualTo($this->each);
    }

    /**
     * Grams and millilitres are whole: "1.500 гр" is fifteen hundred, or one and a half with the noughts of a scale, and
     * "0,5 гр" is half a kilogram, or a pinch.
     *
     * @return array{BigDecimal, BigDecimal|null} the likelier number, the other one
     */
    public static function grams(string $text, BigDecimal $number, PrintedUnit $unit): array
    {
        if (!$unit->isSmall() || !$number->isPositive() || (!$number->isLessThan(1) && preg_match('/^\d{1,3}[.,]\d{3}$/', $text) !== 1)) {
            return [$number, null];
        }
        $thousandfold = $number->multipliedBy(1000);

        // Nobody brings a gram and a half; 500,250 grams a scale does say
        return $number->isLessThan(100) ? [$thousandfold, $number] : [$number, $thousandfold];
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

    /** Nobody knows how much: the most it may be, and not to be counted with */
    private static function about(string $number, string $unit, string $text): ?self
    {
        $most = self::found($number, $unit, 1, $text);

        return $most === null ? null : new self($most->each, $most->base, 1, $most->text, $most->unit, range: true);
    }

    private static function found(string $number, string $unit, int $times, string $text): ?self
    {
        $printed = PrintedUnit::read($unit);
        if ($printed === null || $printed->base === null) {
            return null;
        }
        [$one, $slip] = self::grams($number, BigDecimal::of(strtr($number, [' ' => '', ',' => '.'])), $printed);
        $each = $one->multipliedBy($printed->factor)->multipliedBy($times);

        return $each->isPositive() ? new self($each, $printed->base, $times, trim($text), $printed, doubtful: $slip !== null, other: $slip?->multipliedBy($printed->factor)->multipliedBy($times)) : null;
    }
}
