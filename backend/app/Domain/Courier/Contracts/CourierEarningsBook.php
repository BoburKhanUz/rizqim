<?php

namespace App\Domain\Courier\Contracts;

use App\Domain\Courier\Models\Delivery;
use App\Models\Order;

/**
 * Phase 7, wave K2 (docs/PHASE7_PLAN.md 5.5, docs/PHASE7_K2_PLAN.md 2.4): what a courier earns with a delivery. K2-S0 wrote this and
 * the call; K2-S4 implements it (App\Domain\Courier\Earnings) and changes one bind line of CourierServiceProvider. Until then
 * NullEarningsBook is bound: no delivery has an earning.
 */
interface CourierEarningsBook
{
    /**
     * Writes the earning of a delivery that has just been handed over (one `courier_earnings` row, by the pay rule frozen on the
     * row at the pickup) and returns its amount, a decimal string; null: this delivery earns nothing. NEVER throws: its own
     * savepoint; what fails is reported and returns null, the delivery goes on, and courier:cash-retry writes it later
     * (RetryCourierEarnings).
     *
     * Called from CourierDeliveryTracker::deliver() only, in the transaction of the move, after CourierCashBook::delivered(), with
     * the courier's open shift (if they have one) locked: `courier_shift_id` is a key into it. The caller writes the amount to
     * `deliveries.earning_amount` and adds it to `courier_shifts.earnings`.
     */
    public function delivered(Order $order, Delivery $delivery): ?string;
}
