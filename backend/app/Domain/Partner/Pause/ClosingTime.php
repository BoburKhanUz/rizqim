<?php

namespace App\Domain\Partner\Pause;

use App\Domain\Marketplace\BranchHours;
use App\Models\Branch;
use App\Models\Store;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8, `until_close`): the end of the working hours a branch is in at a moment, by
 * the rule of BranchHours (its own, else its store's; opening included, closing not, closing before opening is over
 * midnight). The branch's status is not looked at. A pause until closing ends at the closing, as its words say, not at the
 * next opening: from then on the hours themselves keep customers from ordering.
 */
final class ClosingTime
{
    /** A refusal where there is no such moment: round the clock, or not in the hours now. */
    public static function of(Branch $branch, ?Store $store, CarbonImmutable $now): CarbonImmutable|PauseRefusal
    {
        $hours = BranchHours::of($branch, $store);
        if ($hours === null) {
            return PauseRefusal::NO_CLOSING_TIME;
        }
        if (!BranchHours::cover($hours, null, StoreTimezone::of($store), $now)) {
            return PauseRefusal::OUTSIDE_HOURS;
        }

        [$open, $close] = $hours;
        $local = $now->setTimezone(StoreTimezone::of($store));

        return ($close < $open && $local->format('H:i:s') >= $open ? $local->addDay() : $local)->setTimeFromTimeString($close)->utc();
    }
}
