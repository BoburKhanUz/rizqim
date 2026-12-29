<?php

namespace App\Domain\Courier\Cash;

use App\Support\Money;

/** Phase 7, K2-S3: a sum as the people of a store read it: "50 000 so'm", and "50 000,50 so'm" when there are tiyin. */
final class CashText
{
    public static function sum(Money $amount): string
    {
        [$whole, $tiyin] = explode('.', $amount->abs()->toString());

        return ($amount->isNegative() ? '-' : '') . strrev(implode(' ', str_split(strrev($whole), 3))) . ($tiyin !== '00' ? ",{$tiyin}" : '') . " so'm";
    }
}
