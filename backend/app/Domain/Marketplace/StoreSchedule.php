<?php

namespace App\Domain\Marketplace;

use App\Models\Store;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A store's "open now", computed at read time from the raw schedule a document keeps, so a cached card is never open or
 * closed by the clock of its build: it turns at the minute without a write. Open: the store is not switched off (is_open)
 * and one of its working branches is in its hours (BranchHours: its own, else the store's). A write of a branch (its
 * hours, its status, a pause) moves the store's revision and the directory's, and with them every document that keeps this.
 *
 * `branches`: the working branches' own hours by id (WorkingBranches); null on a store loaded without them: then the
 * store's own hours alone decide.
 */
final class StoreSchedule
{
    /**
     * The raw schedule of a loaded store, as the documents keep it.
     *
     * @return array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}
     */
    public static function of(Store $store): array
    {
        return [
            'flag' => (bool) $store->getRawOriginal('is_open'),
            'hours' => BranchHours::window($store->getRawOriginal('open_time'), $store->getRawOriginal('close_time')),
            'tz' => StoreTimezone::of($store),
            'branches' => WorkingBranches::of($store),
        ];
    }

    /**
     * @param  array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}  $schedule
     */
    public static function isOpen(array $schedule, ?CarbonInterface $at = null): bool
    {
        if ($schedule['branches'] === null) {
            return $schedule['flag'] && self::isStoreHour($schedule, $at);
        }
        foreach (array_keys($schedule['branches']) as $id) {
            if (self::isBranchOpen($schedule, $id, $at)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this branch of the store would take an order (one that does not work is not in `branches`).
     *
     * @param  array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}  $schedule
     */
    public static function isBranchOpen(array $schedule, int $branchId, ?CarbonInterface $at = null): bool
    {
        return $schedule['flag']
            && array_key_exists($branchId, $schedule['branches'] ?? [])
            && BranchHours::cover($schedule['branches'][$branchId], $schedule['hours'], $schedule['tz'], $at ?? now());
    }

    /**
     * The store's own hours at the moment, whatever its branches do.
     *
     * @param  array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}  $schedule
     */
    public static function isStoreHour(array $schedule, ?CarbonInterface $at = null): bool
    {
        return BranchHours::cover(null, $schedule['hours'], $schedule['tz'], $at ?? now());
    }

    /**
     * "09:00" on the store's clock: when the first of its branches opens again, within a day (the hours are the same every
     * day). Null while it is open, and when nobody can say: switched off, or no branch works.
     *
     * @param  array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}  $schedule
     */
    public static function opensAt(array $schedule, ?CarbonInterface $at = null): ?string
    {
        $at ??= now();
        if (!$schedule['flag'] || self::isOpen($schedule, $at)) {
            return null;
        }
        $now = CarbonImmutable::instance($at)->setTimezone($schedule['tz'])->format('H:i:s');
        $ahead = [];
        foreach ($schedule['branches'] ?? [null] as $own) {
            $open = ($own ?? $schedule['hours'])[0] ?? null;
            if ($open !== null) {
                $ahead[($open > $now ? '0' : '1') . $open] = substr($open, 0, 5); // still today, else tomorrow
            }
        }
        ksort($ahead, SORT_STRING);

        return $ahead === [] ? null : reset($ahead);
    }
}
