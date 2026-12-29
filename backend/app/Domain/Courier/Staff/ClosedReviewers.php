<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Models\User;
use App\Services\Auth\StaffReview;
use Illuminate\Database\Query\Builder;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md "Play tekshiruvchisi"): the account of the store reviewers is closed by a setting of the server
 * (StaffReview::isClosed()), and no session of it ends then: its tokens only stop working. Nobody else would end its shift, and the
 * key of the shift would let its phone be followed on. Signed out as a blocked account is, by both sweeps: one runs every minute, and
 * the other whether couriers are tracked or not.
 */
class ClosedReviewers
{
    public function __construct(private readonly CourierShifts $shifts, private readonly StaffReview $review) {}

    public function signOut(): void
    {
        $open = CourierShift::query()->open()->where('needs_reassign', false)
            ->whereExists(fn (Builder $marked) => $marked->from('users')->whereColumn('users.id', 'courier_shifts.courier_id')->where('users.is_app_review', true))->get();
        foreach ($open as $shift) {
            $courier = User::query()->find($shift->courier_id);
            if ($courier !== null && $this->review->isClosed($courier)) {
                rescue(fn () => $this->shifts->signOut($shift));
            }
        }
    }
}
