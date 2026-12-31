<?php

namespace App\Domain\MenuPhoto\Printed;

/**
 * A price with a zero too many or too few against the others under the same heading: tea for 50 000 among 5 000, 12 000 and
 * 15 000. Needs three others. A dear dish is no mistake (a kabob for 190 000 a kilo among 28 000–62 000), so the price must
 * also land among the others once the zero is put right.
 */
final class PriceZeros
{
    private const OTHERS = 3;

    private const FAR = 2.5;

    /**
     * What the price at $index was likely meant to be; null: it looks right.
     *
     * @param  list<int>  $prices  every price under one heading
     */
    public static function likely(array $prices, int $index): ?int
    {
        $price = $prices[$index];
        unset($prices[$index]);
        if (count($prices) < self::OTHERS) {
            return null;
        }
        $least = min($prices);
        $most = max($prices);

        if ($price > self::FAR * $most && $price % 10 === 0 && $price / 10 >= $least && $price / 10 <= $most) {
            return intdiv($price, 10);
        }
        if ($price < $least / self::FAR && $price * 10 >= $least && $price * 10 <= $most) {
            return $price * 10;
        }

        return null;
    }
}
