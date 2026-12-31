<?php

namespace App\Domain\MenuPhoto\Printed;

/**
 * A price as it stands on the paper, in so'm: "25 000", "25.000", "UZS 25000", "25 000 so'm/kg", "25 ming" and "25k" are 25000.
 * A bare "25" is 25 thousand only on a menu that writes all its prices so ($short), which one price alone cannot tell. Two
 * prices, a range and "from 25 000" are not one price, and a bare "2024" may be a year.
 */
final readonly class PrintedPrice
{
    public const MAX = 100_000_000;

    /** So'm: nothing on a menu costs less, so a smaller price lost its thousands */
    private const LEAST = 500;

    /** Whatever kind of apostrophe, or none; "р" is what Russian menus write */
    private const CURRENCY = '(?:so[\'’‘ʻʼ`´′]?m|soum|sum|сум|сўм|сом|uzs|р)';

    /** One whole kilo, however it is written, in small letters */
    private const KILO = '(?:(?:1(?:[.,]0+)? ?)?(?:kg|кг|kilo(?:gramm)?|кило(?:грамм)?)|1 ?000 ?(?:g|gr|gramm|г|гр|грамм))';

    private function __construct(
        /** Tenths and hundredths kept as they stood: 25.5 on a menu in thousands is 25500 */
        private float $number,
        /** Below a thousand and without a word for it */
        public bool $short,
        /** Written in full, so this menu does not leave its thousands out */
        public bool $full,
        /** "/kg" stood behind it */
        public bool $perKilo = false,
        /** 1900 to 2099 with nothing around it */
        public bool $year = false,
    ) {}

    /** Whether the name of a size is no more than a kilo, or nothing at all */
    public static function isKilo(string $size): bool
    {
        return preg_match('/^(?:' . self::KILO . '\.?)?$/u', mb_strtolower($size)) === 1;
    }

    /** null: not one price */
    public static function read(string $text): ?self
    {
        $text = mb_strtolower(trim((string) preg_replace('/[\s\x{A0}\x{2000}-\x{200B}\x{202F}]+/u', ' ', $text)));
        if (preg_match('/^((?:19|20)\d\d)\.?$/', $text, $parts) === 1) {
            return new self((float) $parts[1], false, false, year: true);
        }
        // "т.с." is тысяч сум
        $text = (string) preg_replace('/(?<=\d) ?т\. ?с\.?$/u', ' тыс', $text);
        $text = (string) preg_replace('/^' . self::CURRENCY . '[.:]? ?(?=\d)/u', '', $text);
        // What may follow: "/kg", the currency, "=", ",-", "/-"
        $end = '(?:[ .,=–—-]|\/-)*$/u';
        $text = (string) preg_replace('/ ?\/ ?' . self::KILO . $end, '', $text, count: $kilo);
        $text = (string) preg_replace('/(?: ?' . self::CURRENCY . ')?' . $end, '', $text);

        if (preg_match('/^(\d{1,3}(?:[ .,\'’]\d{3})+)(?:[.,]0{1,2})?$/u', $text, $parts) === 1) {
            return self::full((string) preg_replace('/\D/u', '', $parts[1]), $kilo > 0);
        }
        if (preg_match('/^(\d{4,9})(?:[.,]0{1,2})?$/', $text, $parts) === 1) {
            return self::full($parts[1], $kilo > 0);
        }
        if (preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?( ?(?:ming|k|минг|к|тысяч|тыс\.?|т))?$/u', $text, $parts) !== 1) {
            return null;
        }
        $number = (float) ($parts[1] . '.' . (($parts[2] ?? '') !== '' ? $parts[2] : '0'));

        return isset($parts[3]) ? new self($number * 1000, false, false, $kilo > 0) : new self($number, true, false, $kilo > 0);
    }

    /** The price in so'm; $thousands: this menu leaves the thousands out. null: no price a dish can have */
    public function som(bool $thousands): ?int
    {
        return self::whole($this->short && $thousands ? $this->number * 1000 : $this->number);
    }

    /**
     * What it may stand for; more than one, or a short one, is for a person to choose from. Beside prices in full a short one is
     * either: 25 000 with its thousands left out, or a slip of the pen. Three digits may be meant as they stand (bread for
     * 800), so they come first; 25 so'm is nobody's price.
     *
     * @return list<int>
     */
    public function readings(bool $thousands): array
    {
        $asPrinted = $this->som($thousands);
        if (!$this->isDoubtful($thousands)) {
            return $asPrinted === null ? [] : [$asPrinted];
        }
        $both = [$asPrinted, self::whole($this->number * 1000)];

        return array_values(array_filter($this->number >= 100 ? $both : array_reverse($both), is_int(...)));
    }

    /** Whether its thousands may be missing; $thousands: this menu leaves them out */
    public function isDoubtful(bool $thousands): bool
    {
        $som = $this->som($thousands);

        return ($this->short && !$thousands) || ($som !== null && $som < self::LEAST);
    }

    private static function whole(float $som): ?int
    {
        return $som >= 1 && $som <= self::MAX && abs($som - round($som)) < 0.001 ? (int) round($som) : null;
    }

    private static function full(string $digits, bool $perKilo): self
    {
        return new self((float) $digits, (int) $digits < 1000, true, $perKilo);
    }
}
