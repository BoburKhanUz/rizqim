<?php

namespace App\Domain\Marketplace;

use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\Store;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Phase 8, H2-F (docs/PHASE8_PLAN.md 6.8, "Ish vaqti"): the one rule of the hours in which a branch takes customers' orders.
 * Its own hours, when both are set, whatever its store's are; without them the store's. The same time twice = round the
 * clock, closing before opening = over midnight, on the clock of the store's time zone. Checkout, its preview and the
 * delivery quote ask it through ZoneResolver::isBranchOpen, the storefront through StoreSchedule, a pickup for later
 * through ScheduledPickup, the owner's screens through BranchService, the quality report through AvailabilityReport. Whether the branch works at all (its status) and
 * whether the whole store is switched off is asked there, not here; the till and the hall do not ask at all.
 */
final class BranchHours
{
    /** @return array{0: string, 1: string}|null [opening, closing] as HH:MM:SS; null: not set (both or neither) */
    public static function window(mixed $open, mixed $close): ?array
    {
        [$open, $close] = [self::time($open), self::time($close)];

        return $open === null || $close === null ? null : [$open, $close];
    }

    /** The branch is in business: a paused one, one closed by hand and one switched off are not. */
    public static function works(Branch $branch): bool
    {
        return ($branch->is_active ?? true) && $branch->status === BranchStatus::ACTIVE;
    }

    /** @return array{0: string, 1: string}|null */
    public static function own(Branch $branch): ?array
    {
        return self::window($branch->getAttribute('open_time'), $branch->getAttribute('close_time'));
    }

    /**
     * The hours the branch (null: the store as a whole) works by; null: round the clock.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function of(?Branch $branch, ?Store $store): ?array
    {
        $hours = ($branch !== null ? self::own($branch) : null) ?? self::ofStore($store);

        return $hours === null || $hours[0] === $hours[1] ? null : $hours;
    }

    /** @return array{0: string, 1: string}|null */
    public static function ofStore(?Store $store): ?array
    {
        return $store === null ? null : self::window($store->getAttribute('open_time'), $store->getAttribute('close_time'));
    }

    /**
     * Opening included, closing not; the hours of a store also include the second of its closing, as they always did
     * (Store::getIsOpenAttribute).
     *
     * @param  array{0: string, 1: string}|null  $own
     * @param  array{0: string, 1: string}|null  $store
     */
    public static function cover(?array $own, ?array $store, string $timezone, CarbonInterface $at): bool
    {
        $hours = $own ?? $store;
        if ($hours === null || $hours[0] === $hours[1]) {
            return true;
        }
        [$open, $close] = $hours;
        $now = CarbonImmutable::instance($at)->setTimezone($timezone)->format('H:i:s');
        $before = $own === null ? $now <= $close : $now < $close;

        return $open < $close ? $now >= $open && $before : $now >= $open || $before;
    }

    /**
     * "09:00–18:00" of a branch that is closed only because of the hour; null for one that is closed for another reason
     * (paused, by hand: the customer is not told of it) or open.
     */
    public static function whenClosed(Branch $branch, ?Store $store, CarbonInterface $at): ?string
    {
        $hours = self::of($branch, $store);
        if ($hours === null || !self::works($branch) || self::cover(self::own($branch), self::ofStore($store), StoreTimezone::of($store), $at)) {
            return null;
        }

        return substr($hours[0], 0, 5) . '–' . substr($hours[1], 0, 5);
    }

    /** When the branch, open now, closes; null round the clock or for one its hours have closed already. */
    public static function closesAt(Branch $branch, ?Store $store, CarbonInterface $at): ?CarbonImmutable
    {
        $hours = self::of($branch, $store);
        if ($hours === null || !self::cover(self::own($branch), self::ofStore($store), StoreTimezone::of($store), $at)) {
            return null;
        }

        return self::next($hours[1], $store, $at);
    }

    /** When the branch, closed now by its hours, opens again; null while they cover the moment. */
    public static function opensAt(Branch $branch, ?Store $store, CarbonInterface $at): ?CarbonImmutable
    {
        $hours = self::of($branch, $store);
        if ($hours === null || self::cover(self::own($branch), self::ofStore($store), StoreTimezone::of($store), $at)) {
            return null;
        }

        return self::next($hours[0], $store, $at);
    }

    /** The first time the store's clock shows $time from $at on. */
    private static function next(string $time, ?Store $store, CarbonInterface $at): CarbonImmutable
    {
        $now = CarbonImmutable::instance($at)->setTimezone(StoreTimezone::of($store))->startOfSecond();
        $next = $now->setTimeFromTimeString($time);

        return ($next->lessThan($now) ? $next->addDay() : $next)->utc();
    }

    private static function time(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : str_pad(substr($value, 0, 8), 8, ':00');
    }
}
