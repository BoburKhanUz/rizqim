<?php

namespace App\Domain\MenuPhoto\Printed;

/**
 * A price as it stands on the paper, in so'm: "25 000", "25.000", "25000 so'm", "25 ming" and "25k" are 25000. A bare "25"
 * is 25 thousand only on a menu that writes all its prices so (short()), which one price alone cannot tell.
 */
final readonly class PrintedPrice
{
    public const MAX = 100_000_000;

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
        $text = (string) preg_replace('/\s*(?:so[\'’‘ʻʼ`]?m|сум|сўм|uzs)?[ .,\-–—]*$/u', '', $text);

        if (preg_match('/^(\d{1,3}(?:[ .,\'’]\d{3})+)(?:[.,]0{1,2})?$/u', $text, $parts) === 1) {
            return self::full((string) preg_replace('/\D/u', '', $parts[1]));
        }
        if (preg_match('/^(\d{4,9})(?:[.,]0{1,2})?$/', $text, $parts) === 1) {
            return self::full($parts[1]);
        }
        if (preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?( ?(?:ming|k|минг|к|тыс|т))?$/u', $text, $parts) !== 1) {
            return null;
        }
        $number = (float) ($parts[1] . '.' . (($parts[2] ?? '') !== '' ? $parts[2] : '0'));

        return isset($parts[3]) ? new self($number * 1000, false, false) : new self($number, true, false);
    }

    /** The price in so'm; $thousands: this menu leaves the thousands out. null: no price a dish can have */
    public function som(bool $thousands): ?int
    {
        $som = $this->short && $thousands ? $this->number * 1000 : $this->number;

        return $som >= 1 && $som <= self::MAX && abs($som - round($som)) < 0.001 ? (int) round($som) : null;
    }

    private static function full(string $digits): self
    {
        return new self((float) $digits, (int) $digits < 1000, true);
    }
}
