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
     * Do $new say the same sale as $old: line by line, or one line against the run of lines that make up its sum. A line
     * with no sum of its own may belong to the run before it or stand by itself, so every way to read them is tried.
     *
     * @param  list<FiscalLine>  $old
     * @param  list<FiscalLine>  $new
     */
    public static function sameSale(array $old, array $new): bool
    {
        // The pairs of places the lists were read up to together, each looked at once
        $seen = [];
        $open = [[0, 0]];
        while (($at = array_pop($open)) !== null) {
            [$i, $j] = $at;
            if (isset($seen["{$i}:{$j}"])) {
                continue;
            }
            $seen["{$i}:{$j}"] = true;
            if ($i === count($old) && $j === count($new)) {
                return true;
            }
            if ($i === count($old) || $j === count($new)) {
                continue;
            }
            // A combo: one line on one side, its parts (two or more) on the other
            foreach (self::partsOf($old[$i], $new, $j) as $parts) {
                $open[] = [$i + 1, $j + $parts];
            }
            foreach (self::partsOf($new[$j], $old, $i) as $parts) {
                $open[] = [$i + $parts, $j + 1];
            }
            if (self::sameLine($old[$i], $new[$j])) {
                $open[] = [$i + 1, $j + 1];
            }
        }

        return false;
    }

    private static function sameLine(FiscalLine $a, FiscalLine $b): bool
    {
        return $a->amount->equals($b->amount) && $a->unitPrice->equals($b->unitPrice) && $a->quantity->toString() === $b->quantity->toString();
    }

    /**
     * How many of $lines from $from on may make up exactly the sum of $whole: two or more (one line alone is a line whose
     * quantity or price was changed), with or without the lines of no sum after them.
     *
     * @param  list<FiscalLine>  $lines
     * @return list<int>
     */
    private static function partsOf(FiscalLine $whole, array $lines, int $from): array
    {
        $counts = [];
        $sum = Money::zero();
        for ($at = $from; $at < count($lines); $at++) {
            $sum = $sum->plus($lines[$at]->amount);
            if ($sum->isGreaterThan($whole->amount)) {
                break;
            }
            if ($at > $from && $sum->equals($whole->amount)) {
                $counts[] = $at - $from + 1;
            }
        }

        return $counts;
    }
}
