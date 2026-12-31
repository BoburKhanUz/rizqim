<?php

namespace App\Domain\StockPhoto\Printed;

use App\Enums\MenuUnit;
use App\Enums\StockPackUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How much came, as a paper says it: the text of the count together with that of its unit, of its pack and of the name.
 *
 * The rule, and there is no other: a number counts as understood only when the whole of the count's and the unit's text was.
 * Sums, products, halves and "2 kg 500 gr" are; whatever is left over (`understood` is false) puts a mark on the row, and a
 * text with more numbers than we can place gives none at all, so that it is asked.
 */
final readonly class PrintedQuantity
{
    private function __construct(
        /** How many of `unit`, or of `size` when it is one of a multiplication; null: nothing there, or nothing we can offer */
        public ?BigDecimal $number,
        /** What is counted: a measure, pieces, sacks; null: not said */
        public ?PrintedUnit $unit = null,
        /** How much one of them holds */
        public ?PackSize $size = null,
        public bool $understood = true,
        /** The other likely number, or, with a pack, how much one of them holds then */
        public ?BigDecimal $other = null,
        public ?BigDecimal $otherEach = null,
        /** Nothing stands there */
        public bool $blank = false,
        /** Less than nothing: goods that went back */
        public bool $negative = false,
        public bool $zero = false,
        /** The same digits read the other way: "1.500" is 1500 too, "2 500" is 2.5 too */
        public ?BigDecimal $regrouped = null,
        /** The number as it is written, when that is one number */
        public string $digits = '',
        /** "1 kg 200", whose grams may be the column's word */
        private bool $compound = false,
        /** "мешок", in a column of its own beside a number of kilograms */
        public ?StockPackUnit $beside = null,
    ) {}

    /**
     * @param  MenuUnit  $base  what a size without a unit is measured in ("2 x 25")
     */
    public static function of(string $count, string $unit, string $pack, string $name, MenuUnit $base): self
    {
        [$beside, $inUnit, $clear] = self::column($unit, null);
        [$onPack, $inPack, $clearPack] = self::column($pack, $base);
        $read = self::count($count, $beside, $base);

        // The word beside the number says more than the one in the column; "2 ta" and "2 dona" say no more than 2
        $said = $read->unit;
        $agree = $said === null || $beside === null || $said->isSame($beside);
        if ($said === null || ($beside !== null && $beside->pack !== null && $said->isPiece())) {
            [$agree, $said] = [true, $beside ?? $said];
        } elseif ($beside !== null && !$agree) {
            $agree = ($said->pack !== null && $beside->isPiece()) || ($read->compound && $said->base === $beside->base && $beside->factor->isLessThan($said->factor));
        }
        if ($read->size?->counted === true && $said?->isMeasure() === true) {
            // "2 x 25 кг" beside "кг"
            $agree = $said->isSame($read->size->unit);
            $said = null;
        }
        $said ??= $onPack;

        $size = null;
        foreach ([$read->size, $inPack, $inUnit, PackSize::read($name)] as $one) {
            $size = match (true) {
                $size === null => $one,
                $one !== null && !$size->doubtful && $size->differs($one) => $size->or($one->each), // 25 kg in the name, 50 in the column
                default => $size,
            };
        }
        if ($size !== null && !$size->counted && $size->times > 1 && ($said === null || $said->isPiece() || $said->pack === StockPackUnit::BOTTLE)) {
            $size = $size->bottle(); // "Кола 0,5л х12", and 24 of "шт": bottles, or boxes
        }
        // A measure needs no size; of anything else it is half of the answer
        $sizes = $said?->isMeasure() === true || ($clearPack && $size?->doubtful !== true);

        return new self($read->number, $said, $size, $read->understood && $clear && $agree && $sizes, $read->other, $read->otherEach, $read->blank, $read->negative, $read->zero, $read->regrouped, $read->digits,
            beside: $said?->isMeasure() === true && $inPack === null ? $onPack?->pack : null);
    }

    // --- The column of the unit, or of the pack -----------------------------------------------------------------------

    /**
     * "кг", "мешок", "меш (25 кг)", "25 кг", "кор 12 x 1 л".
     *
     * @param  MenuUnit|null  $base  a number alone is so much of it
     * @return array{PrintedUnit|null, PackSize|null, bool} what is counted, how much one of them holds, whether that was all
     */
    private static function column(string $text, ?MenuUnit $base): array
    {
        $words = self::joined(QuantityWord::all($text));
        $signs = self::signs($words);
        $pack = self::first($words, 'k') ?? self::first($words, 'p');
        if ($signs === '') {
            return [null, null, true];
        }
        if (preg_match('/^(?:[mpk]|pk)$/', $signs) === 1) {
            return [$pack ?? $words[0]->unit, null, true];
        }
        if (preg_match('/^[pk]?[xo]?(n[mp]|nxn[mp]|n[mp]xn)o?(?:\/?[pk])?$/', $signs, $found, PREG_OFFSET_CAPTURE) === 1 && preg_match('/^[pk].*[pk]$/', $found[1][0]) !== 1) {
            [$inside, $at] = $found[1];
            $size = self::size(array_slice($words, $at, strlen($inside)));
            $outside = [...array_slice($words, 0, $at), ...array_slice($words, $at + strlen($inside))];
            if ($size !== null) {
                return [self::first($outside, 'k') ?? self::first($outside, 'p'), $size, true];
            }
        }
        if ($signs === 'n' && $base !== null) {
            return [null, PackSize::bare($words[0], $base, 1, false), false];
        }

        // Something else is there too; without a digit it is no size, and says nothing about one
        $digits = array_filter($words, fn (QuantityWord $word) => $word->hasDigits()) !== [];

        return [in_array($words[0]->kind, ['m', 'p', 'k'], true) ? $words[0]->unit : null, PackSize::read($text), $base !== null && !$digits];
    }

    /**
     * @param  list<QuantityWord>  $words  n[mp], nxn[mp] or n[mp]xn
     */
    private static function size(array $words): ?PackSize
    {
        $times = match (self::signs($words)) {
            'nxnm', 'nxnp' => array_splice($words, 0, 2)[0]->number,
            'nmxn', 'npxn' => array_splice($words, 2, 2)[1]->number,
            default => BigDecimal::one(),
        };

        return $times === null || !self::isWhole($times) ? null : PackSize::made($words[0], $words[1], $times->toInt(), false);
    }

    // --- The count ----------------------------------------------------------------------------------------------------

    private static function count(string $text, ?PrintedUnit $beside, MenuUnit $base): self
    {
        $words = self::joined(QuantityWord::all($text), $beside);
        if (preg_match('/^[mpk]n$/', self::signs($words)) === 1) {
            $words = array_reverse($words); // "kg 8"
        }
        $signs = self::signs($words);
        if (preg_match('/^-*$/', $signs) === 1) {
            return new self(null, blank: true);
        }
        if (preg_match('/^-n/', $signs) === 1) {
            return new self(null, self::first($words, 'mpk'), understood: false, negative: true);
        }
        $read = null;
        if (preg_match('/^([^=]+)=(n[mpk]?)$/', $signs, $sides) === 1) {
            $read = self::result(self::worked(array_slice($words, 0, strlen($sides[1])), $beside, $base), array_slice($words, strlen($sides[1]) + 1));
        }
        $read ??= self::worked($words, $beside, $base) ?? self::left($words);
        if ($read->number !== null && !$read->number->isPositive()) {
            return new self(null, $read->unit, understood: $read->understood, negative: $read->number->isNegative(), zero: $read->number->isZero());
        }

        return $read;
    }

    /**
     * What is one word in several: "10-кг", "2 с половиной", "2 kg yarim", "2 kg 500 gr", "2 ta qop", "2 qop po 25 kg".
     *
     * @param  list<QuantityWord>  $words
     * @return list<QuantityWord>
     */
    private static function joined(array $words, ?PrintedUnit $beside = null): array
    {
        $half = BigDecimal::of('0.5');
        foreach ([
            '/n-(?=[mpkh])/' => fn (array $two) => [$two[0]],
            '/na?h/' => fn (array $some) => self::isWhole($some[0]->number) ? [QuantityWord::number($half->plus($some[0]->number))] : null,
            '/nma?h/' => fn (array $some) => self::isWhole($some[0]->number) ? [QuantityWord::number($half->plus($some[0]->number)), $some[1]] : null,
            '/^h(?=[mpk]?$)/' => fn () => [QuantityWord::number($half)],
            '/nmnm|nmn(?=$|[x+=-])/' => fn (array $some) => self::compound($some, $beside),
            '/(?<=n)pk/' => fn (array $two) => [$two[1]],
            '/(?<=[nmpk])o(?=n)/' => fn () => [new QuantityWord('x', '')],
            '/(?<=n[pk])n[mp]o$/' => fn (array $some) => [new QuantityWord('x', ''), $some[0], $some[1]],
        ] as $pattern => $with) {
            while (preg_match($pattern, self::signs($words), $found, PREG_OFFSET_CAPTURE) === 1) {
                [$some, $at] = $found[0];
                $one = $with(array_slice($words, $at, strlen($some)));
                if ($one === null) {
                    break;
                }
                array_splice($words, $at, strlen($some), $one);
            }
        }

        return $words;
    }

    /**
     * "2 kg 500 gr"; "2 kg 500", which three digits say, or the grams in the column.
     *
     * @param  list<QuantityWord>  $words
     * @return list<QuantityWord>|null
     */
    private static function compound(array $words, ?PrintedUnit $beside): ?array
    {
        [$first, $of, $second] = $words;
        [$a, $b, $large] = [$first->number, $second->number, $of->unit];
        if ($a === null || $b === null || $large === null || !self::isWhole($a) || $large->factor->isLessThan(1)) {
            return null;
        }
        $small = isset($words[3]) ? $words[3]->unit : ($beside !== null && $beside->base === $large->base && $beside->factor->isLessThan($large->factor) ? $beside : null);
        if ($small === null && preg_match('/^\d{3}$/', $second->text) === 1) {
            $small = $large->thousandth();
        }
        if ($small === null || $small->base !== $large->base || PackSize::grams($second->text, $b, $small)[1] !== null || $b->multipliedBy($small->factor)->isGreaterThanOrEqualTo($large->factor)) {
            return null;
        }

        return [new QuantityWord('n', '', QuantityWord::together($a, $large, $b, $small)), $of];
    }

    /**
     * A number, a sum or a multiplication, and nothing else.
     *
     * @param  list<QuantityWord>  $words
     */
    private static function worked(array $words, ?PrintedUnit $beside, MenuUnit $base): ?self
    {
        $signs = self::signs($words);
        if (preg_match('/^n[mpk]?$/', $signs) === 1) {
            return new self($words[0]->number, $words[1]->unit ?? null, regrouped: self::regrouped($words[0]), digits: $words[0]->text, compound: $words[0]->text === '');
        }
        if (preg_match('/^n[mpk]?(?:[+-]n[mpk]?)+$/', $signs) === 1) {
            return self::sum($words);
        }
        if (preg_match('/^n[mpk]?(?:xn[mpk]?){1,2}$/', $signs) === 1) {
            return self::product($words, $beside, $base);
        }
        // "2 qop 50 kg", "50 kg 2 qop": of each, or of all
        if (preg_match('/^(?:n[pk]nm|nmn[pk]|nknp)$/', $signs) === 1) {
            [$count, $size] = str_starts_with($signs, 'nm') ? [array_slice($words, 2), $words] : [$words, array_slice($words, 2)];
            $holds = PackSize::made($size[0], $size[1], 1, true);
            if ($holds !== null && $count[0]->number?->isPositive() === true) {
                return new self($count[0]->number, $count[1]->unit, $holds, understood: false,
                    other: $count[0]->number->isEqualTo(1) ? null : $count[0]->number, otherEach: $holds->each->dividedBy($count[0]->number, 6, RoundingMode::HalfUp));
            }
        }

        return null;
    }

    /**
     * "10+5" are two weighings, or two deliveries; "50-1,5" is less the tare. A person sees the first number too.
     *
     * @param  list<QuantityWord>  $words
     */
    private static function sum(array $words): ?self
    {
        $terms = [];
        foreach ($words as $word) {
            if ($word->number !== null) {
                $terms[] = [$word->number, null];
            } elseif ($word->unit !== null) {
                $terms[count($terms) - 1][1] = $word->unit;
            } else {
                $signs[] = $word->kind;
            }
        }
        $units = array_values(array_filter(array_column($terms, 1)));
        $unit = $units[0] ?? null;
        $total = $terms[0][0];
        foreach ($signs ?? [] as $i => $sign) {
            [$number, $of] = $terms[$i + 1];
            if ($of !== null && $unit !== null && !$of->isSame($unit)) {
                if ($of->base === null || $of->base !== $unit->base || count($units) !== count($terms)) {
                    return null;
                }
                $number = QuantityWord::together(BigDecimal::zero(), $unit, $number, $of);
            }
            // "10-12" is from and to
            if ($sign === '-' && $number->isGreaterThanOrEqualTo($total)) {
                return null;
            }
            $total = $sign === '-' ? $total->minus($number) : $total->plus($number);
        }

        return new self($total, $unit, understood: false, other: $terms[0][0]);
    }

    /**
     * "2 x 25 кг", "25 кг x 2", "2 меш x 25", "2 x 12 x 1 л".
     *
     * @param  list<QuantityWord>  $words
     */
    private static function product(array $words, ?PrintedUnit $beside, MenuUnit $base): ?self
    {
        $factors = [];
        foreach ($words as $word) {
            if ($word->number !== null) {
                $factors[] = [$word, null];
            } elseif ($word->unit !== null) {
                $factors[count($factors) - 1][1] = $word;
            }
        }
        $kinds = array_map(fn (array $factor) => $factor[1]->kind ?? '', $factors);
        $measured = array_keys($kinds, 'm', true);
        $last = count($factors) - 1;
        $at = match (true) {
            count($measured) > 1 => null,
            $measured !== [] => $measured[0],
            $kinds[$last] === 'p' => $last,
            $kinds[0] === 'p' && $beside?->isMeasure() !== true => 0,
            default => $last,
        };
        // How much one holds stands at one of the ends; of three, the one in the middle says how many are in a box
        if ($at === null || ($at !== 0 && $at !== $last) || ($last === 2 && $kinds[1] !== '')) {
            return null;
        }
        [$size, $unit] = $factors[$at];
        [$count, $pack] = $factors[$last - $at];
        $times = $last === 2 ? $factors[1][0]->number : BigDecimal::one();
        if ($times === null || !self::isWhole($times) || $unit?->kind === 'k') {
            return null;
        }
        $of = $unit->unit ?? ($beside?->base === null ? null : $beside);
        $holds = $of === null ? PackSize::bare($size, $base, $times->toInt(), true) : PackSize::made($size, $unit ?? new QuantityWord('m', $of->text, null, $of), $times->toInt(), true);

        return $holds === null || $count->number?->isPositive() !== true ? null : new self($count->number, $pack?->unit, $holds, understood: $of !== null);
    }

    /**
     * "25+24,5 = 49,5": the paper has worked it out itself.
     *
     * @param  list<QuantityWord>  $result
     */
    private static function result(?self $worked, array $result): ?self
    {
        $said = $result[0]->number;
        if ($worked?->number === null || $said === null) {
            return null;
        }
        $unit = $result[1]->unit ?? null;
        $of = $worked->size === null ? $worked->unit : $worked->size->unit;
        if ($unit !== null && $of !== null && !$unit->isSame($of)) {
            return null;
        }
        $total = $worked->size === null ? $worked->number : $worked->number->multipliedBy($worked->size->each)->dividedBy($worked->size->unit->factor, 6, RoundingMode::HalfUp);

        return $total->isEqualTo($said)
            ? new self($worked->number, $worked->unit ?? ($worked->size === null ? $unit : null), $worked->size, $worked->size === null || $worked->understood || $unit !== null)
            : new self($said, $unit ?? $of, understood: false, other: $total);
    }

    /**
     * Something is left over: the number, when there is only one.
     *
     * @param  list<QuantityWord>  $words
     */
    private static function left(array $words): self
    {
        $numbers = array_values(array_filter($words, fn (QuantityWord $word) => $word->number !== null || $word->hasDigits()));

        return new self(count($numbers) === 1 ? $numbers[0]->number : null, self::first($words, 'mpk'), understood: false);
    }

    /** The same thing counted, another number */
    public function isLike(self $other): bool
    {
        return ($this->unit === null ? $other->unit === null : $other->unit !== null && $this->unit->isSame($other->unit))
            && ($this->size === null ? $other->size === null : $other->size !== null && $this->size->base === $other->size->base && $this->size->each->isEqualTo($other->size->each));
    }

    // --- Shared -------------------------------------------------------------------------------------------------------

    /** "1.500" may be fifteen hundred, "2 500" two and a half kilograms */
    private static function regrouped(QuantityWord $word): ?BigDecimal
    {
        return match (preg_match('/^[1-9]\d{0,2}([ .,])\d{3}$/', $word->text, $parts) === 1 ? $parts[1] : null) {
            null => null,
            ' ' => $word->number?->dividedBy(1000, 3, RoundingMode::Unnecessary),
            default => $word->number?->multipliedBy(1000),
        };
    }

    /**
     * @param  list<QuantityWord>  $words
     */
    private static function signs(array $words): string
    {
        return implode('', array_map(fn (QuantityWord $word) => $word->kind, $words));
    }

    /**
     * @param  list<QuantityWord>  $words
     */
    private static function first(array $words, string $kinds): ?PrintedUnit
    {
        foreach ($words as $word) {
            if ($word->unit !== null && str_contains($kinds, $word->kind)) {
                return $word->unit;
            }
        }

        return null;
    }

    private static function isWhole(?BigDecimal $number): bool
    {
        return $number !== null && $number->isEqualTo($number->toScale(0, RoundingMode::Down));
    }
}
