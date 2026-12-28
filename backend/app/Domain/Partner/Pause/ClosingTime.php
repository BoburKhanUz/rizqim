<?php

namespace App\Domain\Partner\Pause;

use App\Models\Branch;
use App\Models\Store;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8, `until_close`): the end of the working hours a branch is in at a moment, by
 * the rule of ZoneResolver::isBranchOpen: the store's time zone, opening included, closing not, closing before opening is
 * over midnight. The branch's status is not looked at.
 */
final class ClosingTime
{
    /** A refusal where there is no such moment: round the clock, or not in the hours now. */
    public static function of(Branch $branch, ?Store $store, CarbonImmutable $now): CarbonImmutable|PauseRefusal
    {
        $open = self::time($branch->getAttribute('open_time'));
        $close = self::time($branch->getAttribute('close_time'));
        if ($open === null || $close === null || $open === $close) {
            return PauseRefusal::NO_CLOSING_TIME;
        }

        $local = $now->setTimezone(StoreTimezone::of($store));
        $time = $local->format('H:i:s');
        $overnight = $close < $open;
        if ($overnight ? ($time < $open && $time >= $close) : ($time < $open || $time >= $close)) {
            return PauseRefusal::OUTSIDE_HOURS;
        }

        return ($overnight && $time >= $open ? $local->addDay() : $local)->setTimeFromTimeString($close)->utc();
    }

    private static function time(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : str_pad(substr((string) $value, 0, 8), 8, ':00');
    }
}
