<?php

namespace App\Domain\Stores;

use App\Models\Branch;
use App\Models\Store;
use App\Models\StoreAvailabilityEvent;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;

/**
 * Plan step 5 / 4.8: `closed_minutes` of GET /owner/reports/quality, from the availability journal
 * (store_availability_events): the time the restaurant was unavailable DURING ITS WORKING HOURS in a period.
 *
 *  - Unavailable = the owner's switch is off (track 1) or the store is not (active and is_active) (track 2:
 *    suspension, debt lock, moderation); with a branch, also while that branch is paused (track 3). Without a branch
 *    the branches' own pauses are not counted. Overlapping reasons count once.
 *  - Working hours = the store's open_time / close_time in its time zone, by the rule of StoreSchedule (none or equal
 *    = round the clock, close before open = overnight); with a branch that has both hours of its own, the time BOTH
 *    schedules allow (a branch takes orders only while the store and the branch are open). The hours of TODAY are
 *    used for the whole period: their history is not kept.
 *  - Clipped to now, and to where the journal knows the store from: the store's oldest row (written when the journal
 *    was deployed or the store created), never further back than the retention (StoreAvailabilityEvent::KEEP_MONTHS).
 *    A period that ends before that has no answer (null); one that starts before it is counted from there and says so
 *    (`from`).
 *  - A store that has never worked (its oldest status row is `onboarding`: created in moderation, or pending / under
 *    review / rejected when the journal was deployed) is known from its first `resumed` row: moderation is not
 *    downtime. Until then it has no answer at all (null).
 *  - `by`: the same minutes split by who caused them. `platform`: any moment the store's status was not available
 *    (admin, debt lock, system; the state found when the journal started) or a RIZQIM team member had switched it
 *    off; `owner`: the rest (the owner's switch, the branch's pause). Where both hold at once the minute is the
 *    platform's: the restaurant could not have worked then whatever its switch said. owner + platform = total.
 */
final class AvailabilityReport
{
    /**
     * @param  CarbonImmutable  $first  first day of the period, in the store's time zone
     * @param  CarbonImmutable  $last  last day of the period
     * @return array{minutes: int|null, from: string|null, by: array{owner: int, platform: int}|null}
     */
    public function closedMinutes(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last, ?CarbonImmutable $now = null): array
    {
        $timezone = StoreTimezone::of($store);
        $now = ($now ?? CarbonImmutable::now())->utc();
        $rangeStart = CarbonImmutable::parse($first->toDateString() . ' 00:00:00', $timezone)->utc();
        $end = CarbonImmutable::parse($last->addDay()->toDateString() . ' 00:00:00', $timezone)->utc();
        $end = $end->greaterThan($now) ? $now : $end;

        $known = $this->knownFrom($store, $now);
        if ($known === null || $end->lessThanOrEqualTo($known)) {
            return ['minutes' => null, 'from' => null, 'by' => null];
        }
        $start = $rangeStart->greaterThan($known) ? $rangeStart : $known;
        $from = $rangeStart->lessThan($known) ? $known->setTimezone($timezone)->toDateString() : null;
        if ($end->lessThanOrEqualTo($start)) {
            // The whole period is in the future
            return ['minutes' => 0, 'from' => $from, 'by' => ['owner' => 0, 'platform' => 0]];
        }

        $seconds = ['owner' => 0, 'platform' => 0];
        $windows = $this->windows($store, $branchId, $start, $end, $timezone);
        foreach ($this->segments((int) $store->id, $branchId, $start, $end) as [$a, $b, $who]) {
            foreach ($windows as [$open, $close]) {
                if ($close <= $a) {
                    continue;
                }
                if ($open >= $b) {
                    break;
                }
                $seconds[$who] += min($b, $close) - max($a, $open);
            }
        }

        $total = intdiv($seconds['owner'] + $seconds['platform'], 60);
        $owner = min($total, intdiv($seconds['owner'], 60));

        return ['minutes' => $total, 'from' => $from, 'by' => ['owner' => $owner, 'platform' => $total - $owner]];
    }

    /** Where the journal knows the store from (see the class comment); null: from nowhere yet */
    private function knownFrom(Store $store, CarbonImmutable $now): ?CarbonImmutable
    {
        $status = fn () => StoreAvailabilityEvent::query()->where('store_id', $store->id)->where('track', StoreAvailabilityEvent::TRACK_STATUS)->whereNull('branch_id')->orderBy('at')->orderBy('id');
        if ($status()->first(['id', 'source'])?->source === AvailabilitySource::ONBOARDING) {
            // Never available before its first `resumed` (a pause is written only on leaving the available state)
            $known = $status()->where('kind', AvailabilityKind::RESUMED->value)->first(['id', 'at'])?->at;
            $known = $known !== null ? CarbonImmutable::instance($known)->utc() : null;
        } else {
            $oldest = StoreAvailabilityEvent::query()->where('store_id', $store->id)->min('at');
            // No row at all: the store was created after the journal without its first row (the journal never fails a
            // save): everything since its creation would have been journaled
            $known = $oldest !== null ? CarbonImmutable::parse((string) $oldest, 'UTC') : ($store->created_at !== null ? CarbonImmutable::instance($store->created_at)->utc() : null);
        }
        if ($known === null) {
            return null;
        }
        $horizon = $now->subMonthsNoOverflow(StoreAvailabilityEvent::KEEP_MONTHS);

        return $known->lessThan($horizon) ? $horizon : $known;
    }

    /**
     * The unavailable stretches of [start, end), in order, not overlapping: [from, to, 'owner' | 'platform'] in Unix
     * seconds. Each track's state at `start` is its newest row before it (none: available).
     *
     * @return list<array{int, int, 'owner'|'platform'}>
     */
    private function segments(int $storeId, ?int $branchId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $tracks = [StoreAvailabilityEvent::TRACK_SWITCH, StoreAvailabilityEvent::TRACK_STATUS];
        if ($branchId !== null) {
            $tracks[] = StoreAvailabilityEvent::TRACK_BRANCH;
        }
        $of = fn (int $track) => StoreAvailabilityEvent::query()
            ->where('store_id', $storeId)
            ->where('track', $track)
            ->when($track === StoreAvailabilityEvent::TRACK_BRANCH, fn ($query) => $query->where('branch_id', $branchId), fn ($query) => $query->whereNull('branch_id'));
        $startAt = $start->format('Y-m-d H:i:s');

        // null: available; else who the stretch is charged to
        $state = [];
        foreach ($tracks as $track) {
            $before = $of($track)->where('at', '<', $startAt)->orderByDesc('at')->orderByDesc('id')->first(['track', 'kind', 'source']);
            $state[$track] = $before !== null ? $this->blame($before) : null;
        }
        $events = StoreAvailabilityEvent::query()
            ->where('store_id', $storeId)
            ->whereIn('track', $tracks)
            ->where(fn ($query) => $query->whereNull('branch_id')->when($branchId !== null, fn ($inner) => $inner->orWhere('branch_id', $branchId)))
            ->where('at', '>=', $startAt)
            ->where('at', '<', $end->format('Y-m-d H:i:s'))
            ->orderBy('at')->orderBy('id')
            ->get(['track', 'branch_id', 'kind', 'source', 'at']);

        $segments = [];
        $cursor = $start->getTimestamp();
        $close = function (int $until) use (&$segments, &$cursor, &$state): void {
            $who = in_array('platform', $state, true) ? 'platform' : (in_array('owner', $state, true) ? 'owner' : null);
            if ($who !== null && $until > $cursor) {
                $last = count($segments) - 1;
                if ($last >= 0 && $segments[$last][1] === $cursor && $segments[$last][2] === $who) {
                    $segments[$last][1] = $until;
                } else {
                    $segments[] = [$cursor, $until, $who];
                }
            }
            $cursor = max($cursor, $until);
        };
        foreach ($events as $event) {
            // A branch row sits on the branch track only; a store row never on it
            if (($event->track === StoreAvailabilityEvent::TRACK_BRANCH) !== ($event->branch_id !== null)) {
                continue;
            }
            $close($event->at->getTimestamp());
            $state[$event->track] = $this->blame($event);
        }
        $close($end->getTimestamp());

        return $segments;
    }

    /** null: the row makes its track available; else whose time the stretch it starts is */
    private function blame(StoreAvailabilityEvent $event): ?string
    {
        if (!$event->kind->unavailable()) {
            return null;
        }

        return match ($event->source) {
            AvailabilitySource::OWNER => 'owner',
            // Never counted: the period starts at the first `resumed` after it (knownFrom)
            AvailabilitySource::ONBOARDING => null,
            // The state found at the start, or healed by the reconcile / flipped with nobody signed in: the switch and a
            // branch's pause are the restaurant's own, the status is not
            AvailabilitySource::BASELINE, AvailabilitySource::SYSTEM => $event->track === StoreAvailabilityEvent::TRACK_STATUS ? 'platform' : 'owner',
            default => 'platform',
        };
    }

    /**
     * The working windows that touch [start, end), in order, not overlapping: [open, close) in Unix seconds. With a
     * branch that has hours of its own: the time inside both the store's hours and the branch's.
     *
     * @return list<array{int, int}>
     */
    private function windows(Store $store, ?int $branchId, CarbonImmutable $start, CarbonImmutable $end, string $timezone): array
    {
        $windows = $this->daily(self::time($store->getRawOriginal('open_time')), self::time($store->getRawOriginal('close_time')), $start, $end, $timezone);
        if ($branchId === null) {
            return $windows;
        }
        // Branch reads without the store scope would be the same row: the id comes from the caller's own branch filter
        $branch = Branch::query()->where('store_id', $store->id)->whereKey($branchId)->first(['id', 'open_time', 'close_time']);
        $branchOpen = self::time($branch?->open_time);
        $branchClose = self::time($branch?->close_time);
        if ($branchOpen === null || $branchClose === null) {
            return $windows;
        }
        $own = $this->daily($branchOpen, $branchClose, $start, $end, $timezone);

        $both = [];
        for ($i = 0, $j = 0; $i < count($windows) && $j < count($own);) {
            $a = max($windows[$i][0], $own[$j][0]);
            $b = min($windows[$i][1], $own[$j][1]);
            if ($b > $a) {
                $both[] = [$a, $b];
            }
            // The one that ends first cannot meet anything later
            $windows[$i][1] <= $own[$j][1] ? $i++ : $j++;
        }

        return $both;
    }

    /**
     * One schedule's windows that touch [start, end): none or equal hours = the whole stretch, close before open =
     * overnight (StoreSchedule's rule).
     *
     * @return list<array{int, int}>
     */
    private function daily(?string $open, ?string $close, CarbonImmutable $start, CarbonImmutable $end, string $timezone): array
    {
        if ($open === null || $close === null || $open === $close) {
            return [[$start->getTimestamp(), $end->getTimestamp()]];
        }

        $windows = [];
        $day = $start->setTimezone($timezone)->startOfDay()->subDay();
        $lastDay = $end->setTimezone($timezone)->startOfDay();
        for (; $day->lessThanOrEqualTo($lastDay); $day = $day->addDay()) {
            $from = CarbonImmutable::parse($day->toDateString() . ' ' . $open, $timezone);
            // Overnight hours close on the next day
            $to = CarbonImmutable::parse(($close > $open ? $day : $day->addDay())->toDateString() . ' ' . $close, $timezone);
            $a = max($from->getTimestamp(), $start->getTimestamp());
            $b = min($to->getTimestamp(), $end->getTimestamp());
            if ($b > $a) {
                $windows[] = [$a, $b];
            }
        }

        return $windows;
    }

    private static function time(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = (string) $value;

        return strlen($value) === 5 ? $value . ':00' : substr($value, 0, 8);
    }
}
