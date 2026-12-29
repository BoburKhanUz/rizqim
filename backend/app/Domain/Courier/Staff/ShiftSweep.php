<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Features\Features;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.1): the shifts nobody ends. One open for 16 hours ends by itself (`max`), what
 * was not accepted goes on to somebody else; one with an order accepted or on the way gets no new offer any more, the store is told
 * once, and it ends with the last of those orders (CourierShifts::overHours()), or in the next run at the latest. A `needs_reassign` shift with nothing accepted or on the way any more ends as signed out. One whose phone has no session
 * left (its tokens ran out while it lay switched off, or an end of the session that could not end the shift) is signed out
 * as CourierSignOut does.
 *
 * Only stores with the courier app: with the flag off the orders stay where they are (courier:reconcile closes the rest).
 */
class ShiftSweep
{
    public function __construct(private readonly CourierShifts $shifts, private readonly ClosedReviewers $reviewers) {}

    /** @return int the shifts that ended */
    public function run(): int
    {
        $ended = 0;
        rescue(fn () => $this->reviewers->signOut());
        CourierShift::query()->open()
            ->where(fn ($query) => $query->where('needs_reassign', true)->orWhere('started_at', '<=', now()->subHours((int) config('courier.shift.max_hours')))
                ->orWhere(fn ($gone) => $gone->signedOut()))
            ->chunkById(200, function ($shifts) use (&$ended) {
                foreach ($shifts as $shift) {
                    $ended += rescue(fn () => $this->end($shift), false) ? 1 : 0;
                }
            });

        return $ended;
    }

    private function end(CourierShift $shift): bool
    {
        if (!Features::enabledFor(Features::COURIER_APP, (int) $shift->store_id)) {
            return false;
        }
        if ($shift->needs_reassign) {
            DB::transaction(fn () => $this->shifts->settle((int) $shift->courier_id, (int) $shift->store_id));
        } elseif ($shift->device_id !== null && CourierShift::query()->whereKey($shift->id)->signedOut()->exists()) {
            $this->shifts->signOut($shift, $shift->device_id, keepAccepted: true);
        } else {
            try {
                $this->shifts->end($shift, CourierShiftEndReason::MAX);
            } catch (CourierRefusal) {
                // An order accepted or on the way: never ended under it, and none is taken from the courier
                $this->shifts->overHours($shift);

                return false;
            }
        }

        return !$shift->refresh()->isOpen();
    }
}
