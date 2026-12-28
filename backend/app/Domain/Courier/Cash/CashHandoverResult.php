<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Models\CourierCashHandover;
use App\Support\Money;

/** Phase 7, K2-S3: a hand-over that is on the books. */
final class CashHandoverResult
{
    /**
     * @param  Money  $balance  the balance right after this hand-over
     * @param  Money  $held  the food in the courier's hands now
     * @param  bool  $replayed  the key was carried out before: nothing was written now, and nobody is to be told again
     */
    public function __construct(
        public readonly CourierCashHandover $handover,
        public readonly Money $balance,
        public readonly Money $held,
        public readonly bool $replayed = false,
    ) {}
}
