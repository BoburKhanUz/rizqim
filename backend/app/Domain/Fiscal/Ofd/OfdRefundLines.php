<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalVat;
use App\Support\Money;

/**
 * The lines of a refund receipt for an amount (design 2.5): the sale's lines, position by position, each with the
 * part of the amount that falls on it. A line keeps its quantity and unit price, so OfdReceiptMapper sends its full
 * `Price` with `Discount = Price − refunded share`. The full amount gives the sale's own lines back.
 *
 * The amount is spread in proportion to what is still left on each line after the earlier refunds (largest remainder),
 * so several partial refunds never take more from a line than the buyer paid for it. Lines stay in the sale's order
 * and count, a line nothing falls on with amount 0 (the mapper leaves it off the refund receipt).
 *
 * Money given back for the delivery fee alone goes on the delivery's line, money for the food on the others ($for); what
 * does not fit there (everything given back at once, or an earlier refund that did not say what it was for) and the rest
 * are spread as above.
 */
final class OfdRefundLines
{
    /**
     * @param  list<FiscalLine>  $saleLines
     * @param  list<list<FiscalLine>>  $earlierRefunds  the lines of the refund receipts already issued for the sale,
     *                                                   each as this method returned them
     * @param  int|null  $deliveryLine  the index of the delivery's line; null: none, everything is spread
     * @param  array{goods?: Money, delivery_fee?: Money}  $for  how much of $refund is known to be for what
     * @return list<FiscalLine>
     *
     * @throws \InvalidArgumentException when $refund is not positive or more than what is left of the sale
     */
    public static function forAmount(array $saleLines, Money $refund, array $earlierRefunds = [], ?int $deliveryLine = null, array $for = []): array
    {
        $left = array_map(fn (FiscalLine $line) => $line->amount->toTiyin(), $saleLines);
        foreach ($earlierRefunds as $lines) {
            foreach ($lines as $index => $line) {
                if (isset($left[$index])) {
                    $left[$index] = max(0, $left[$index] - $line->amount->toTiyin());
                }
            }
        }

        $target = $refund->toTiyin();
        if ($target <= 0 || $target > array_sum($left)) {
            throw new \InvalidArgumentException('The refund amount must be positive and at most what is left of the sale.');
        }

        $shares = array_map(fn () => 0, $left);
        $put = function (int $tiyin, callable $on) use (&$shares, &$left, &$target): void {
            $room = array_map(fn (int $amount, int $index) => $on($index) ? $amount : 0, $left, array_keys($left));
            foreach (OfdReceiptMapper::allocate($room, min($tiyin, $target, array_sum($room))) as $index => $share) {
                $shares[$index] += $share;
                $left[$index] -= $share;
                $target -= $share;
            }
        };
        if ($deliveryLine !== null) {
            $put(($for['delivery_fee'] ?? Money::zero())->toTiyin(), fn (int $index) => $index === $deliveryLine);
            $put(($for['goods'] ?? Money::zero())->toTiyin(), fn (int $index) => $index !== $deliveryLine);
        }
        $put($target, fn () => true);

        return array_map(function (FiscalLine $line, int $share) {
            $amount = Money::fromTiyin($share);

            return new FiscalLine(
                name: $line->name,
                mxikCode: $line->mxikCode,
                packageCode: $line->packageCode,
                unit: $line->unit,
                quantity: $line->quantity,
                unitPrice: $line->unitPrice,
                amount: $amount,
                vatRate: $line->vatRate,
                vatAmount: FiscalVat::included($amount, $line->vatRate),
                commissionerTin: $line->commissionerTin,
                markingCode: $line->markingCode,
            );
        }, $saleLines, $shares);
    }
}
