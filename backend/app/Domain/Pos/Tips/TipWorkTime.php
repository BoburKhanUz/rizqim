<?php

namespace App\Domain\Pos\Tips;

use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Staff\FormerStaff;
use App\Models\Branch;
use App\Models\PosShift;
use App\Models\Store;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P6-22: who worked in a tip pool's period and for how many minutes (the `equal` and `hours` rules), from what the
 * branch already records:
 *
 *  1. the staff's clock-in/out sessions (P6-23 staff_work_sessions; an open one counts until now, one set aside
 *     not at all);
 *  2. the till shifts each cashier opened (open: until now);
 *     what somebody who left the store did not end themselves counts until they left (FormerStaff::until);
 *  3. someone with neither but who served orders (orders.waiter_id) or took payments (payments.received_by) in the
 *     period: from their first to their last such action.
 *
 * Somebody who left and came back with a new account is one person, under the account they have now
 * (FormerStaff::returned).
 *
 * Each person's pieces are clipped to the period and merged (an overlap counted once). The period: the business day
 * (from the branch's day start, in the store's time zone, 24 hours) or the shift (opened → closed, or now).
 *
 * Wave M3, who belongs to a day versus how long they worked in it: the MINUTES come from every session or shift that
 * overlaps the day's window (one across the 05:00 day start gives each day its own part, none lost), but a day's
 * MEMBERS are only those with a session or shift OF that day (its business_date, the day it was opened on) or, with
 * neither, its orders or payments (by business date too): a session from 18:00 to 05:00:40 makes its waiter a member
 * of the 16th only. The `equal`, `role_weights` and `sales` rules share among the members; `hours` among the members
 * and anyone else with at least a minute in the window (TipPoolDistributor::people).
 */
final class TipWorkTime
{
    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function window(Branch $branch, string $date, ?PosShift $shift): array
    {
        if ($shift !== null) {
            return [CarbonImmutable::instance($shift->opened_at), CarbonImmutable::instance($shift->closed_at ?? now())];
        }
        $store = Store::find($branch->store_id);
        [$hour, $minute] = array_map('intval', explode(':', PosSettings::timeOf($branch->getAttribute('business_day_starts_at'))));
        $start = CarbonImmutable::parse($date, StoreTimezone::of($store))->setTime($hour, $minute);

        return [$start->utc(), $start->addDay()->utc()];
    }

    /**
     * @return array<int, int> user id => minutes
     */
    public function minutes(Branch $branch, string $date, ?PosShift $shift): array
    {
        return $this->of($branch, $date, $shift)['minutes'];
    }

    /**
     * The minutes in the period's window and the members of the period (for a shift: everyone with a piece in it), by person.
     *
     * @return array{minutes: array<int, int>, members: list<int>, intervals: array<int, list<array{0: int, 1: int}>>}
     */
    public function of(Branch $branch, string $date, ?PosShift $shift): array
    {
        [$from, $to] = self::window($branch, $date, $shift);
        $members = [];
        $ownDay = fn (mixed $businessDate): bool => $shift !== null || ($businessDate !== null && substr((string) $businessDate, 0, 10) === $date);
        $now = CarbonImmutable::now();
        $intervals = [];
        $leavings = FormerStaff::leavings((int) $branch->store_id, $from);
        $returned = FormerStaff::returned((int) $branch->store_id);
        $person = fn (mixed $userId): int => $returned[(int) $userId] ?? (int) $userId;
        // $own: the end is one the person (or a manager, for them) gave, not `now` nor another's close of their till
        $clip = function (int $userId, mixed $start, mixed $end, bool $own = true) use (&$intervals, $from, $to, $leavings, $person): void {
            [$start, $end] = [CarbonImmutable::parse($start)->getTimestamp(), CarbonImmutable::parse($end)->getTimestamp()];
            $s = max($start, $from->getTimestamp());
            $e = min($own ? $end : FormerStaff::until($leavings, $userId, $start, $end), $to->getTimestamp());
            if ($e > $s) {
                $intervals[$person($userId)][] = [$s, $e];
            }
        };

        if (Schema::hasTable('staff_work_sessions')) {
            // Wave M3: by overlap with the period, not by the session's business date (its clock-in day): a session
            // across the day start (04:00-07:00) counts its hour before 05:00 in that day and the rest in the next,
            // where selecting by date lost the hours after the day start in every pool
            $sessions = DB::table('staff_work_sessions')->where('branch_id', $branch->id)->whereNull('abandoned_at')
                // still open: its own business day only (a forgotten one must not fill every later day until set aside)
                ->where('clock_in_at', '<', $to)->where(fn ($query) => $query->where('clock_out_at', '>', $from)
                    ->orWhere(fn ($query) => $query->whereNull('clock_out_at')->when($shift === null, fn ($query) => $query->whereDate('business_date', $date))))
                ->get(['user_id', 'business_date', 'clock_in_at', 'clock_out_at']);
            foreach ($sessions as $session) {
                $clip((int) $session->user_id, $session->clock_in_at, $session->clock_out_at ?? $now, $session->clock_out_at !== null);
                if ($ownDay($session->business_date)) {
                    $members[$person($session->user_id)] = true;
                }
            }
        }

        // The till shifts the same way (a shift opened at 23:00 and closed at 06:00 gives the next day its last hour)
        $shifts = PosShift::where('branch_id', $branch->id)->whereNotNull('opened_by')
            ->when($shift === null, fn ($query) => $query->where('opened_at', '<', $to)->where(fn ($query) => $query->where('closed_at', '>', $from)
                ->orWhere(fn ($query) => $query->whereNull('closed_at')->whereDate('business_date', $date))))
            ->when($shift !== null, fn ($query) => $query->whereKey($shift->id))
            ->get(['opened_by', 'business_date', 'opened_at', 'closed_at']);
        foreach ($shifts as $row) {
            $clip((int) $row->getAttribute('opened_by'), $row->opened_at, $row->closed_at ?? $now, false);
            if ($ownDay($row->business_date->toDateString())) {
                $members[$person($row->getAttribute('opened_by'))] = true;
            }
        }

        // Neither a session nor a shift of the period: the first to the last order served or payment taken in it, by
        // business date like the sessions and shifts that make a member (an overlap from the day before does not count)
        $activity = [];
        $orders = DB::table('orders')->where('branch_id', $branch->id)->whereNotNull('waiter_id')
            ->when($shift === null, fn ($query) => $query->whereDate('business_date', $date))
            ->when($shift !== null, fn ($query) => $query->where('shift_id', $shift->id))
            ->groupBy('waiter_id')->selectRaw('waiter_id as user_id, min(created_at) as first_at, max(coalesce(closed_at, updated_at)) as last_at')->get();
        $shiftIds = $shift !== null ? [$shift->id] : PosShift::where('branch_id', $branch->id)->whereDate('business_date', $date)->pluck('id')->all();
        $payments = DB::table('payments')->whereIn('shift_id', $shiftIds)->whereNotNull('received_by')
            ->groupBy('received_by')->selectRaw('received_by as user_id, min(paid_at) as first_at, max(paid_at) as last_at')->get();
        foreach ($orders->merge($payments) as $row) {
            $userId = $person($row->user_id);
            if (isset($members[$userId]) || $row->first_at === null) {
                continue;
            }
            $activity[$userId][] = [$row->first_at, $row->last_at ?? $row->first_at];
        }
        foreach ($activity as $userId => $pieces) {
            foreach ($pieces as [$start, $end]) {
                $clip($userId, $start, $end);
            }
            $intervals[$userId] ??= [];
            $members[$userId] = true;
        }

        $minutes = [];
        foreach ($intervals as $userId => $list) {
            $minutes[$userId] = intdiv(self::merged($list), 60);
        }
        ksort($minutes);
        if ($shift !== null) {
            $members += array_fill_keys(array_keys($minutes), true);
        }
        $members = array_keys($members);
        sort($members);

        return ['minutes' => $minutes, 'members' => $members, 'intervals' => $intervals];
    }

    /**
     * Seconds covered by the intervals, overlaps once.
     *
     * @param  list<array{0: int, 1: int}>  $intervals
     */
    private static function merged(array $intervals): int
    {
        usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
        $total = 0;
        $start = null;
        $end = null;
        foreach ($intervals as [$s, $e]) {
            if ($end === null || $s > $end) {
                $total += $end !== null ? $end - $start : 0;
                [$start, $end] = [$s, $e];
            } else {
                $end = max($end, $e);
            }
        }

        return $total + ($end !== null ? $end - $start : 0);
    }
}
