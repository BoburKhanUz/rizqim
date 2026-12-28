<?php

namespace App\Domain\Courier\Cash\Till;

use App\Domain\Courier\Cash\CashDrawer;
use App\Domain\Courier\Cash\DrawerMovement;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Domain\Pos\Shifts\ShiftService;
use App\Models\Device;
use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;

/**
 * Phase 7, K2-S3T (docs/PHASE7_PLAN.md 5.3): the drawer of an open shift, for one hand-over. CashDesk calls it with the
 * courier's account locked and the sum allowed: a sum that is too large is refused before a manager is asked for a PIN, and
 * a key that was carried out already needs neither the shift nor an approval again.
 */
final class ShiftDrawer implements CashDrawer
{
    /**
     * @param  PosShift  $shift  of the staff member's store and branch (the caller checked); read again under its lock
     * @param  Device|null  $device  the till of a PIN session: a manager's approval is bound to it
     */
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly PosShift $shift,
        private readonly int $courierId,
        private readonly User $staff,
        private readonly ?Device $device,
        private readonly ?string $approvalToken,
    ) {}

    public function move(HandoverDirection $direction, Money $amount): DrawerMovement
    {
        $movement = $this->shifts->recordCourier(
            $this->shift,
            $direction === HandoverDirection::IN ? CashMovementType::CASH_IN : CashMovementType::CASH_OUT,
            $amount,
            User::query()->findOrFail($this->courierId),
            $this->staff,
            $this->device,
            $this->approvalToken,
        );
        // Nobody answers for their own cash, with their PIN either (the token stays good: all of this is undone)
        if ($movement->approved_by !== null && (int) $movement->approved_by === $this->courierId) {
            throw new CourierRefusal("O'z pulingizni o'zingiz tasdiqlay olmaysiz.", 422, 'self_receive');
        }

        return new DrawerMovement((int) $movement->shift_id, (int) $movement->id, (int) $movement->branch_id);
    }
}
