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
 */
final class OfdRefundLines
{
    /**
     * @param  list<FiscalLine>  $saleLines
     * @param  list<list<FiscalLine>>  $earlierRefunds  the lines of the refund receipts already issued for the sale,
     *                                                   each as this method returned them
     * @return list<FiscalLine>
     *
     * @throws \InvalidArgumentException when $refund is not positive or more than what is left of the sale
     */
    public static function forAmount(array $saleLines, Money $refund, array $earlierRefunds = []): array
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

        $shares = OfdReceiptMapper::allocate($left, $target);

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
