<?php

namespace App\Domain\Fiscal;

use App\Support\Money;

/**
 * What may be put right on a refused receipt: MXIK, package code, unit, name, VAT, and a combo written as its parts
 * (or the other way round) with the same sum. What was sold never changes: every line keeps its quantity, unit price
 * and sum, in the same order.
 */
final class ReceiptContent
{
    /**
     * Do $new say the same sale as $old: line by line, or one line against the run of lines that make up its sum.
     *
     * @param  list<FiscalLine>  $old
     * @param  list<FiscalLine>  $new
     */
    public static function sameSale(array $old, array $new): bool
    {
        $i = $j = 0;
        while ($i < count($old) && $j < count($new)) {
            if (self::sameLine($old[$i], $new[$j])) {
                $i++;
                $j++;

                continue;
            }
            // A combo: one line on one side, its parts (two or more) on the other
            $parts = self::partsOf($old[$i], $new, $j);
            if ($parts > 0) {
                $i++;
                $j += $parts;

                continue;
            }
            $parts = self::partsOf($new[$j], $old, $i);
            if ($parts === 0) {
                return false;
            }
            $i += $parts;
            $j++;
        }

        return $i === count($old) && $j === count($new);
    }

    private static function sameLine(FiscalLine $a, FiscalLine $b): bool
    {
        return $a->amount->equals($b->amount) && $a->unitPrice->equals($b->unitPrice) && $a->quantity->toString() === $b->quantity->toString();
    }

    /**
     * How many of $lines from $from on make up exactly the sum of $whole (a part without a sum of its own goes with
     * them); 0 when they do not, or one line alone does (that is a line whose quantity or price was changed).
     *
     * @param  list<FiscalLine>  $lines
     */
    private static function partsOf(FiscalLine $whole, array $lines, int $from): int
    {
        $sum = Money::zero();
        for ($at = $from; $at < count($lines); $at++) {
            $sum = $sum->plus($lines[$at]->amount);
            if ($sum->isGreaterThan($whole->amount)) {
                return 0;
            }
            if ($sum->equals($whole->amount) && !(isset($lines[$at + 1]) && $lines[$at + 1]->amount->isZero())) {
                return $at > $from ? $at - $from + 1 : 0;
            }
        }

        return 0;
    }
}
