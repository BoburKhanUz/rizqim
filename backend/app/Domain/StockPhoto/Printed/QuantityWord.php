<?php

namespace App\Domain\StockPhoto\Printed;

use App\Domain\PhotoImport\NameKey;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** One word, number or sign of the text of a quantity ("2 qop x 25 kg"): what PrintedQuantity makes sentences of. */
final readonly class QuantityWord
{
    public const NUMBER = 'n';

    /** Kilograms, grams, litres */
    public const MEASURE = 'm';

    public const PIECE = 'p';

    /** A sack, a box, a bunch */
    public const PACK = 'k';

    public const HALF = 'h';

    /** "с" of "с половиной" */
    public const AND = 'a';

    /** "по", "dan", "-lik": so much in each */
    public const OF = 'o';

    public const TIMES = 'x';

    /** Whatever we have no word for, a number of no kind we know included */
    public const UNKNOWN = '?';

    private const WORDS = [
        'yarim' => self::HALF, 'yarimta' => self::HALF, 'pol' => self::HALF, 'polovina' => self::HALF, 'polovinoy' => self::HALF, 'polovinu' => self::HALF,
        's' => self::AND, 'i' => self::AND, 'va' => self::AND,
        'po' => self::OF, 'dan' => self::OF, 'lik' => self::OF, 'li' => self::OF,
        'x' => self::TIMES,
    ];

    private const SIGNS = ['×' => self::TIMES, '*' => self::TIMES, '–' => '-', '—' => '-', '−' => '-', '-' => '-', '+' => '+', '=' => '=', '/' => '/'];

    private const PARTS = ['½' => '1/2', '¼' => '1/4', '¾' => '3/4', '⅓' => '1/3', '⅔' => '2/3'];

    /** The parts goods are counted in; "5/12" and "1/25" are something else */
    private const FRACTIONS = ['1/2' => '0.5', '1/3' => '0.333333', '1/4' => '0.25', '2/3' => '0.666667', '3/4' => '0.75'];

    public function __construct(
        public string $kind,
        /** As it stands on the paper */
        public string $text,
        public ?BigDecimal $number = null,
        public ?PrintedUnit $unit = null,
    ) {}

    public static function number(BigDecimal $number): self
    {
        $plain = $number->strippedOfTrailingZeros();

        return new self(self::NUMBER, str_replace('.', ',', (string) ($plain->getScale() < 0 ? $plain->toScale(0) : $plain)), $number);
    }

    /**
     * @return list<self>
     */
    public static function all(string $text): array
    {
        $text = trim((string) preg_replace('/[\s\x{A0}\x{2000}-\x{200B}\x{202F}]+/u', ' ', $text));
        $found = preg_match_all('~(?<part>(?:(?<whole>\d{1,3}) ?)?(?<sign>[½¼¾⅓⅔]))'
            . '|(?<fraction>(?:(?<of>\d{1,3}) )?(?<over>\d{1,2} ?/ ?\d{1,2})(?!\d))'
            . '|(?<number>(?:[1-9]\d{0,2}(?: \d{3})+|\d{1,7})(?:[.,]\d{1,6})?)(?!\d)'
            // A comma, a full stop, a bracket say nothing, but before a digit they do, and at the very beginning
            . '|(?<nothing>[.,;:](?!\d)|\)|(?<!^)\()'
            . '|(?<word>\p{L}[\p{L}\'’‘ʻʼ`´]*\.?)|(?<rest>\d+|\S)~u', $text, $parts, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $words = [];
        foreach ($found === false ? [] : $parts as $part) {
            $all = (string) $part[0];
            array_push($words, ...match (true) {
                $part['part'] !== null => self::fraction($all, $part['whole'], self::PARTS[(string) $part['sign']]),
                $part['fraction'] !== null => self::fraction($all, $part['of'], str_replace(' ', '', (string) $part['over'])),
                $part['number'] !== null => [new self(self::NUMBER, $all, BigDecimal::of(strtr($all, [' ' => '', ',' => '.'])))],
                $part['nothing'] !== null => [],
                $part['word'] !== null => self::word($all),
                default => [new self(self::SIGNS[$all] ?? self::UNKNOWN, $all)],
            });
        }

        return $words;
    }

    /**
     * @return list<self>
     */
    private static function fraction(string $text, ?string $whole, string $part): array
    {
        return [isset(self::FRACTIONS[$part]) ? new self(self::NUMBER, $text, BigDecimal::of(self::FRACTIONS[$part])->plus($whole ?? '0')) : new self(self::UNKNOWN, $text)];
    }

    /**
     * @return list<self>
     */
    private static function word(string $text): array
    {
        $key = NameKey::of($text);
        if (isset(self::WORDS[$key])) {
            return [new self(self::WORDS[$key], $text)];
        }
        if ($key === 'poltora' || $key === 'poltori') {
            return [new self(self::NUMBER, $text, BigDecimal::of('1.5'))];
        }
        $unit = PrintedUnit::read($text);
        if ($unit !== null) {
            return [self::unit($text, $unit)];
        }
        // "полкило", "25 kilolik", "30 donadan"
        if (preg_match('/^(?:(pol)(.+)|(.+?)(?:lik|li|dan))$/', $key, $parts) === 1) {
            $unit = PrintedUnit::read($parts[3] ?? $parts[2]);
            if ($unit?->base !== null) {
                return $parts[1] !== '' ? [new self(self::HALF, 'пол'), self::unit(mb_substr($text, 3), $unit)] : [self::unit($text, $unit), new self(self::OF, '')];
            }
        }

        return [new self(self::UNKNOWN, $text)];
    }

    private static function unit(string $text, PrintedUnit $unit): self
    {
        return new self($unit->isMeasure() ? self::MEASURE : ($unit->isPiece() ? self::PIECE : self::PACK), $text, null, $unit);
    }

    /** Two of them, the second in units of its own ("2 kg", "500 gr"), in the first's */
    public static function together(BigDecimal $first, PrintedUnit $of, BigDecimal $second, PrintedUnit $unit): BigDecimal
    {
        return $first->plus($second->multipliedBy($unit->factor)->dividedBy($of->factor, 6, RoundingMode::HalfUp));
    }

    public function hasDigits(): bool
    {
        return preg_match('/\d/', $this->text) === 1;
    }
}
