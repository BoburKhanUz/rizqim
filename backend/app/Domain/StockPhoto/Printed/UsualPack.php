<?php

namespace App\Domain\StockPhoto\Printed;

use App\Enums\MenuUnit;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

/**
 * How much a sack or a box holds when the paper does not say it: what it cost against the last price of a kilogram, litre or
 * piece, and only when that comes within 12 % of a size goods are really packed in.
 */
final class UsualPack
{
    private const SIZES = [
        'kg' => [5, 10, 20, 25, 30, 40, 45, 50],
        'l' => [1, 5, 10, 20],
        'piece' => [10, 12, 20, 24, 25, 30, 50, 100, 360],
    ];

    /** The ones met every day: the other likely reading is the nearest of them */
    private const EVERYDAY = ['kg' => [5, 10, 25, 50], 'l' => [1, 5, 10, 20], 'piece' => [10, 12, 24, 30]];

    private const WITHIN = '0.12';

    /**
     * @param  BigDecimal  $paid  for one sack or box
     * @param  BigDecimal  $price  the last one of a base unit
     * @return array{int, int}|null the likeliest size and the next one
     */
    public static function of(BigDecimal $paid, BigDecimal $price, MenuUnit $base): ?array
    {
        if (!$price->isPositive() || !$paid->isPositive()) {
            return null;
        }
        $worked = BigRational::of($paid)->dividedBy($price);
        $away = fn (int $size): BigRational => self::away($worked, BigDecimal::of($size));
        $sizes = self::SIZES[$base->value];
        usort($sizes, fn (int $a, int $b) => $away($a)->compareTo($away($b)));
        $size = $sizes[0];
        if ($away($size)->isGreaterThan(self::WITHIN)) {
            return null;
        }

        $others = array_values(array_filter(self::EVERYDAY[$base->value], fn (int $other) => $other !== $size));
        usort($others, fn (int $a, int $b) => max($a, $size) / min($a, $size) <=> max($b, $size) / min($b, $size));

        return [$size, $others[0]];
    }

    /** Whether so much in one can still be a pack of this size */
    public static function isNear(BigRational $worked, BigDecimal $size): bool
    {
        return self::away($worked, $size)->isLessThanOrEqualTo(self::WITHIN);
    }

    private static function away(BigRational $worked, BigDecimal $size): BigRational
    {
        return $worked->minus($size)->abs()->dividedBy($size);
    }
}
