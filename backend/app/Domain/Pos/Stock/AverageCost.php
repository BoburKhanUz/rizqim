<?php

namespace App\Domain\Pos\Stock;

use App\Enums\StockMovementKind;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * A2 (ombor daftari, design 1): THE moving-average math of the stock ledger. Pure: no database, no clock, no float.
 *
 * A branch holds a quantity Q of an ingredient (base unit, 6 decimals, MAY BE NEGATIVE) at an average cost A (so'm
 * per base unit, 4 decimals; null: never priced). Each event gives the next pair:
 *
 *   in: q > 0 bought for the amount a (p = a / q)
 *       Q > 0 and A known ............ Q + q, (Q x A + a) / (Q + q)
 *       Q <= 0 or A unknown .......... Q + q, p   (the receipt covers what was oversold; what is left is worth p)
 *   in without an amount (opening balance, a gift)
 *                                      Q + q, A; without one the fallback (the journal price); without that, null
 *   sale, batch_open: x .............. Q - x, A
 *   return: x ........................ Q + x, A
 *   a receipt line voided: -q, -a .... Q - q, (Q x A - a) / (Q - q) when Q - q > 0 and the result > 0; otherwise A
 *
 * Only `in` changes the average. Units sold while Q <= 0 keep the cost they were written with: nothing is costed
 * backwards. The arithmetic is exact (fractions); the average is rounded ONCE per event, half-up, to 4 decimals, and
 * the next event starts from that stored figure, so replaying the ledger row by row (stock:rebuild) reproduces it.
 */
final class AverageCost
{
    public const QUANTITY_SCALE = 6;

    public const COST_SCALE = 4;

    /** What one base unit cost in a receipt line: amount / quantity, 4 decimals half-up. */
    public static function unitPrice(string $amount, string $quantity): string
    {
        $quantity = BigDecimal::of($quantity);
        if (!$quantity->isPositive()) {
            throw new InvalidArgumentException('A unit price needs a quantity above zero.');
        }

        return BigRational::of($amount)->dividedBy($quantity)->toScale(self::COST_SCALE, RoundingMode::HalfUp)->__toString();
    }

    /**
     * Stock-in of $received (> 0) for $amount (null: no price was paid or known).
     *
     * @return array{quantity: string, average: string|null}
     */
    public static function in(string $quantity, ?string $average, string $received, ?string $amount, ?string $fallbackPrice = null): array
    {
        $before = BigDecimal::of($quantity);
        $received = BigDecimal::of($received);
        if (!$received->isPositive()) {
            throw new InvalidArgumentException('A stock-in needs a quantity above zero.');
        }
        $after = $before->plus($received);

        if ($amount === null) {
            return self::state($after, $average ?? $fallbackPrice);
        }
        $paid = BigDecimal::of($amount);
        if ($paid->isNegative()) {
            throw new InvalidArgumentException('A stock-in cannot be paid a negative amount.');
        }
        if ($before->isPositive() && $average !== null) {
            return self::state($after, $before->toBigRational()->multipliedBy($average)->plus($paid)->dividedBy($after));
        }

        return self::state($after, $paid->toBigRational()->dividedBy($received));
    }

    /**
     * $taken (> 0) leaves the store room: a sold line, a qozon.
     *
     * @return array{quantity: string, average: string|null}
     */
    public static function out(string $quantity, ?string $average, string $taken): array
    {
        return self::state(BigDecimal::of($quantity)->minus($taken), $average);
    }

    /**
     * $returned (> 0) comes back: a posted line voided before it reached the kitchen.
     *
     * @return array{quantity: string, average: string|null}
     */
    public static function back(string $quantity, ?string $average, string $returned): array
    {
        return self::state(BigDecimal::of($quantity)->plus($returned), $average);
    }

    /**
     * A posted stock-in line is taken back: $received and $amount are what that line brought (both positive; amount
     * null: it had no price, so it never touched the average).
     *
     * @return array{quantity: string, average: string|null}
     */
    public static function voidIn(string $quantity, ?string $average, string $received, ?string $amount): array
    {
        $before = BigDecimal::of($quantity);
        $after = $before->minus($received);
        if ($amount === null || $average === null || !$after->isPositive()) {
            return self::state($after, $average);
        }
        $left = $before->toBigRational()->multipliedBy($average)->minus($amount)->dividedBy($after);

        return self::state($after, $left->isPositive() ? $left : $average);
    }

    /**
     * A ledger row as it is stored (signed quantity, signed amount) applied to the balance before it: what
     * StockLedger::post() and stock:rebuild both call, so the two can never disagree. `priced`: whether the row is
     * one that set the average (stock_movements.avg_cost_after is written for it).
     *
     * For an `in` row without an amount, $unitCost is the fallback price (the journal price adopted as the average
     * when there was none).
     *
     * @return array{quantity: string, average: string|null, priced: bool}
     */
    public static function apply(StockMovementKind $kind, string $quantity, ?string $average, string $signedQuantity, ?string $signedAmount = null, ?string $unitCost = null): array
    {
        $moved = BigDecimal::of($signedQuantity);
        if ($kind !== StockMovementKind::IN) {
            return self::state(BigDecimal::of($quantity)->plus($moved), $average) + ['priced' => false];
        }

        $next = $moved->isNegative()
            ? self::voidIn($quantity, $average, $moved->negated()->__toString(), $signedAmount === null ? null : BigDecimal::of($signedAmount)->negated()->__toString())
            : self::in($quantity, $average, $moved->__toString(), $signedAmount, $signedAmount === null ? $unitCost : null);

        return $next + ['priced' => $next['average'] !== null && ($signedAmount !== null || $next['average'] !== self::cost($average))];
    }

    /** "12.500000" */
    public static function quantity(BigDecimal|BigRational|string $value): string
    {
        return ($value instanceof BigRational ? $value : BigDecimal::of($value)->toBigRational())->toScale(self::QUANTITY_SCALE, RoundingMode::HalfUp)->__toString();
    }

    /** "95000.0000"; null stays null */
    public static function cost(BigDecimal|BigRational|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return ($value instanceof BigRational ? $value : BigDecimal::of($value)->toBigRational())->toScale(self::COST_SCALE, RoundingMode::HalfUp)->__toString();
    }

    /**
     * @return array{quantity: string, average: string|null}
     */
    private static function state(BigDecimal $quantity, BigDecimal|BigRational|string|null $average): array
    {
        return ['quantity' => self::quantity($quantity), 'average' => self::cost($average)];
    }
}
