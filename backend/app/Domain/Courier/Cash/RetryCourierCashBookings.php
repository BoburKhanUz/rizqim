<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Contracts\CourierCashBook;

/**
 * Phase 7, K2 (docs/PHASE7_K2_PLAN.md 2.4): books the cash of the delivered orders whose booking failed inside the move
 * (`deliveries.cash_booking = due`, index deliveries_cash_due_index), each in a transaction of its own with the locks of
 * CourierCashBook. Never `review`: a person decides those. Runs every 10 minutes (routes/console.php, courier:cash-retry).
 *
 * K2-S0: the schedule and this shell; K2-S3 writes the work.
 */
class RetryCourierCashBookings
{
    public function __construct(private readonly CourierCashBook $cash) {}

    /** @return int how many were booked */
    public function run(): int
    {
        if (!$this->cash->active()) {
            return 0;
        }

        // K2-S3
        return 0;
    }
}
