<?php

namespace App\Domain\MenuPhoto\Printed;

/**
 * A price as it stands on the paper, in so'm: "25 000", "25.000", "UZS 25000", "25 000 so'm/kg", "25 ming" and "25k" are 25000.
 * A bare "25" is 25 thousand only on a menu that writes all its prices so ($short), which one price alone cannot tell. Two
 * prices, a range and "from 25 000" are not one price.
 */
final readonly class PrintedPrice
{
    public const MAX = 100_000_000;

    /** Whatever kind of apostrophe, or none; "р" is what Russian menus write */
    private const CURRENCY = '(?:so[\'’‘ʻʼ`´′]?m|soum|sum|сум|сўм|сом|uzs|р)';

    private function __construct(
        /** Tenths and hundredths kept as they stood: 25.5 on a menu in thousands is 25500 */
        private float $number,
        /** Below a thousand and without a word for it */
        public bool $short,
        /** Written in full, so this menu does not leave its thousands out */
        public bool $full,
    ) {}

    /** null: not one price */
    public static function read(string $text): ?self
    {
        $text = mb_strtolower(trim((string) preg_replace('/[\s\x{A0}\x{2000}-\x{200B}\x{202F}]+/u', ' ', $text)));
        // "т.с." is тысяч сум
        $text = (string) preg_replace('/(?<=\d) ?т\. ?с\.?$/u', ' тыс', $text);
        $text = (string) preg_replace('/^' . self::CURRENCY . '[.:]? ?(?=\d)/u', '', $text);
        // What may follow: the currency, "/kg", "=", ",-", "/-"
        $text = (string) preg_replace('/(?: ?' . self::CURRENCY . ')?\.?(?: ?\/ ?(?:1 ?)?(?:kg|кг))?(?:[ .,=–—-]|\/-)*$/u', '', $text);

        if (preg_match('/^(\d{1,3}(?:[ .,\'’]\d{3})+)(?:[.,]0{1,2})?$/u', $text, $parts) === 1) {
            return self::full((string) preg_replace('/\D/u', '', $parts[1]));
        }
        if (preg_match('/^(\d{4,9})(?:[.,]0{1,2})?$/', $text, $parts) === 1) {
            return self::full($parts[1]);
        }
        if (preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?( ?(?:ming|k|минг|к|тысяч|тыс\.?|т))?$/u', $text, $parts) !== 1) {
            return null;
        }
        $number = (float) ($parts[1] . '.' . (($parts[2] ?? '') !== '' ? $parts[2] : '0'));

        return isset($parts[3]) ? new self($number * 1000, false, false) : new self($number, true, false);
    }

    /** The price in so'm; $thousands: this menu leaves the thousands out. null: no price a dish can have */
    public function som(bool $thousands): ?int
    {
        return self::whole($this->short && $thousands ? $this->number * 1000 : $this->number);
    }

    /** The same digits with three zeros more; null: no price a dish can have */
    public function thousandfold(): ?int
    {
        return self::whole($this->number * 1000);
    }

    private static function whole(float $som): ?int
    {
        return $som >= 1 && $som <= self::MAX && abs($som - round($som)) < 0.001 ? (int) round($som) : null;
    }

    private static function full(string $digits): self
    {
        return new self((float) $digits, (int) $digits < 1000, true);
    }
}
