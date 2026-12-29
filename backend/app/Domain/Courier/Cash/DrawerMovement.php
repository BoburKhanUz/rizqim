<?php

namespace App\Domain\Courier\Cash;

/** Phase 7, K2-S3: what a CashDrawer wrote: `courier_cash_handovers.shift_id`, `.cash_movement_id` and the till's branch. */
final class DrawerMovement
{
    public function __construct(
        public readonly int $shiftId,
        public readonly int $cashMovementId,
        public readonly int $branchId,
    ) {}
}
