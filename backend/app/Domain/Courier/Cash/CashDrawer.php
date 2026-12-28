<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Enums\HandoverDirection;
use App\Support\Money;

/**
 * Phase 7, K2-S3: the till's side of a hand-over (K2-S3T implements it: App\Domain\Courier\Cash\Till). CashDesk calls it once,
 * inside its transaction, with the courier's account locked and the amount allowed, before anything of the
 * hand-over is written: the account first, then the shift (`PosShift::lockForMoney`), only then the first INSERT. The wait
 * for the shift ends after 500 ms (CashAccounts::quickly set lock_timeout) and is answered `busy`: the courier waits, never the
 * till. A refusal of its own (a closed shift, not enough cash, no approval) is thrown and undoes everything.
 */
interface CashDrawer
{
    /**
     * Locks the open shift and writes the movement of its drawer: `in` puts $amount in, `out` takes it out.
     *
     * Not called for a key that was carried out already.
     */
    public function move(HandoverDirection $direction, Money $amount): DrawerMovement;
}
