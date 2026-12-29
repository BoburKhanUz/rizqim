<?php

namespace App\Domain\Staff;

use App\Domain\Pos\Shifts\BusinessDay;
use App\Domain\Pos\StaffPay\WorkTime;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\StaffDeparture;
use App\Models\Store;
use App\Models\User;
use App\Services\Auth\SmsSessionProof;
use App\Services\Auth\StaffPhoneLoginService;
use App\Support\StoreTimezone;

/**
 * Those who left a store, so that what they worked for until then is still counted and paid: their users row says nothing
 * of the job any more (User::retireFromStore), or it says another store's, which is none of this store's business. The row
 * is written wherever the job ends (User's `updated` hook); it goes with an erased account no record of work names
 * (App\Domain\Account\Deletion\AccountEraser), otherwise the name stays with the pay.
 *
 * And those whose role was changed at the store (`changed_to`): each day is paid by the role of that day (the owner's
 * decision of 29.12.2026). They have not left: only the jobs of workers() and people() know of it.
 *
 * @phpstan-import-type Job from StoreWorker
 */
final class FormerStaff
{
    /** A role held for less than this between two changes was a mistake: the work in it is the next role's (jobs()) */
    private const MISTAKE_SECONDS = 3600;

    /** The person's job at a store has just ended: called from User's `updated` hook, with the row's old values still there. */
    public static function remember(User $user): void
    {
        if (!$user->wasChanged(['store_id', 'role'])) {
            return;
        }
        $storeId = $user->getOriginal('store_id');
        $role = $user->getOriginal('role');
        $role = $role instanceof UserRole ? $role : UserRole::tryFrom((string) $role);
        if ($storeId === null || $role === null || !in_array($role, UserRole::assignableStaffRoles(), true)) {
            return;
        }
        $changedTo = (int) $user->store_id === (int) $storeId && $user->role->isStoreStaff() ? $user->role : null;
        if ($changedTo === $role) {
            return;
        }
        StaffDeparture::create(['store_id' => (int) $storeId, 'user_id' => $user->id, 'role' => $role, 'name' => (string) $user->getOriginal('name'), 'left_at' => now(), 'changed_to' => $changedTo]);
        if ($changedTo !== null) {
            return;
        }
        // They cannot press "Ketdim" any more: nothing is counted for them after this moment
        app(WorkTime::class)->leftStore($user, (int) $storeId);
    }

    /**
     * When people left the store, those moments after $from only: person => moments, the earliest first (until()).
     *
     * @return array<int, list<int>>
     */
    public static function leavings(int $storeId, \DateTimeInterface|string $from): array
    {
        $leavings = [];
        foreach (StaffDeparture::query()->where('store_id', $storeId)->whereNull('changed_to')->where('left_at', '>=', $from)->orderBy('left_at')->get(['user_id', 'left_at']) as $row) {
            $leavings[$row->user_id][] = $row->left_at->getTimestamp();
        }

        return $leavings;
    }

    /**
     * The end of a piece of work nobody ended themselves (a session still open, a till shift somebody else closed): when
     * the person left the store in the middle of it, that moment.
     *
     * @param  array<int, list<int>>  $leavings
     */
    public static function until(array $leavings, int $userId, int $start, int $end): int
    {
        foreach ($leavings[$userId] ?? [] as $left) {
            if ($left >= $start) {
                return min($left, $end);
            }
        }

        return $end;
    }

    /**
     * The people among $ids who work or worked at the store, by id. Anybody else is left out, and of one who works at
     * another store now only what this store knew is read.
     *
     * @param  iterable<int>  $ids
     * @param  Branch|null  $branch  the day somebody left is this branch's business day: one taken off the staff at 01:00 worked the day before
     * @return array<int, StoreWorker>
     */
    public static function workers(int $storeId, iterable $ids, ?Branch $branch = null): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $current = User::query()->where('store_id', $storeId)->whereIn('id', $ids)
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles()))->get(['id', 'name', 'role'])->keyBy('id');
        $left = StaffDeparture::query()->where('store_id', $storeId)->whereIn('user_id', $ids)->orderBy('left_at')->orderBy('id')->get()->groupBy('user_id');
        $timezone = $left->isEmpty() ? null : StoreTimezone::of(Store::withTrashed()->find($storeId));
        $day = fn (StaffDeparture $job): string => $branch !== null ? BusinessDay::of($branch, $job->left_at) : $job->left_at->copy()->setTimezone($timezone)->toDateString();

        $workers = [];
        foreach ($ids->sort() as $id) {
            $user = $current->get($id);
            $jobs = $left->get($id);
            if ($user === null && $jobs === null) {
                continue;
            }
            $workers[$id] = new StoreWorker($id, (string) ($user->name ?? $jobs?->last()?->name), $user?->role, $jobs === null ? [] : self::jobs(array_values($jobs->all()), $day));
        }

        return $workers;
    }

    /**
     * The jobs of one account that ended. A role given by mistake and taken back, or replaced, within the hour is no job:
     * the one before it goes on until the next (or until they left).
     *
     * @param  list<StaffDeparture>  $rows  the oldest first
     * @param  \Closure(StaffDeparture): string  $day
     * @return list<Job>
     */
    private static function jobs(array $rows, \Closure $day): array
    {
        $jobs = [];
        $given = null;
        foreach ($rows as $row) {
            $job = ['until' => $day($row), 'at' => $row->left_at->getTimestamp(), 'changed' => $row->changed_to !== null, 'role' => $row->role, 'account' => $row->user_id, 'from' => null];
            $before = array_key_last($jobs);
            if ($given !== null && $job['at'] - $given < self::MISTAKE_SECONDS) {
                if (!$job['changed']) {
                    $jobs[$before] = ['role' => $jobs[$before]['role']] + $job;
                }
            } else {
                $jobs[] = $job;
            }
            $given = $job['changed'] ? $job['at'] : null;
        }

        return $jobs;
    }

    /**
     * Everybody with a job that ended at the store, as people(): their days are not all of one role.
     *
     * @return array<int, StoreWorker>
     */
    public static function withHistory(int $storeId, Branch $branch): array
    {
        return self::people($storeId, StaffDeparture::query()->where('store_id', $storeId)->distinct()->pluck('user_id')->all(), $branch);
    }

    /**
     * As workers(), one entry per person: somebody who left and came back with a new account (returned()) is found by
     * either and stands once, under the account they have now, with the jobs of both.
     *
     * @param  iterable<int>  $ids
     * @return array<int, StoreWorker> by the person's id: returned()[$id] ?? $id
     */
    public static function people(int $storeId, iterable $ids, ?Branch $branch = null): array
    {
        $returned = self::returned($storeId);
        $accounts = [];
        foreach ($ids as $id) {
            $person = $returned[(int) $id] ?? (int) $id;
            $accounts[$person] ??= [$person];
        }
        foreach ($returned as $id => $person) {
            if (isset($accounts[$person])) {
                $accounts[$person][] = $id;
            }
        }
        $workers = self::workers($storeId, array_merge(...array_values($accounts)), $branch);
        $several = array_merge(...array_values(array_filter($accounts, fn (array $own) => count($own) > 1)));
        $timezone = $several === [] ? null : StoreTimezone::of(Store::withTrashed()->find($storeId));
        $made = $several === [] ? [] : User::query()->whereIn('id', $several)->get(['id', 'created_at'])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->created_at === null ? null : ($branch !== null ? BusinessDay::of($branch, $user->created_at) : $user->created_at->copy()->setTimezone($timezone)->toDateString())])->all();

        $people = [];
        foreach ($accounts as $person => $own) {
            $worker = $workers[$person] ?? null;
            if ($worker === null || count($own) === 1) {
                if ($worker !== null) {
                    $people[$person] = $worker;
                }

                continue;
            }
            $past = [];
            foreach ($own as $id) {
                foreach ($workers[$id]->past as $index => $job) {
                    $past[] = ['from' => $index === 0 ? $made[$id] ?? null : null] + $job;
                }
            }
            usort($past, fn (array $a, array $b) => [$a['at'], $a['account']] <=> [$b['at'], $b['account']]);
            $people[$person] = new StoreWorker($person, $worker->name, $worker->current, $past, $worker->past === [] ? $made[$person] ?? null : null, $own);
        }
        ksort($people);

        return $people;
    }

    /**
     * Those who left the store and came back with another account: the account of then => the one they have now (or, when
     * they have left again, had last). The invite makes a new users row, for the old one has no store any more.
     *
     * Only accounts of this store's own staff, present or past, are compared, and only by what the person themselves
     * proved: the same Telegram account, which signed in to both, or, where Telegram does not say that they are two, the
     * same number confirmed on both by a code sent to it. Never by a name, nor by a number somebody wrote for them. An
     * erased account has neither left and is nobody's. Two people on the staff at once are never one.
     *
     * @return array<int, int>
     */
    public static function returned(int $storeId): array
    {
        $left = StaffDeparture::query()->where('store_id', $storeId)->whereNull('changed_to')->orderBy('left_at')->orderBy('id')->pluck('id', 'user_id')->all();
        if ($left === []) {
            return [];
        }
        $roles = array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles());
        $accounts = User::query()->whereNull('erased_at')
            ->where(fn ($query) => $query->whereIn('id', array_keys($left))->orWhere(fn ($query) => $query->where('store_id', $storeId)->whereIn('role', $roles)))
            ->orderBy('id')->get(['id', 'store_id', 'role', 'telegram_id', 'phone', 'phone_verified_at', 'phone_verified_via', 'phone_sms_proof']);
        $here = fn (User $user): bool => (int) $user->store_id === $storeId && in_array($user->role->value, $roles, true);
        $telegram = fn (User $user): ?string => $user->hasTelegram() ? (string) $user->telegram_id : null;
        $groups = $accounts->groupBy(fn (User $user) => $telegram($user) ?? 'account:' . $user->id)->map(fn ($own) => $own->all())->values()->all();
        $proof = app(SmsSessionProof::class);
        $byNumber = [];
        foreach ($groups as $index => $group) {
            foreach ($group as $user) {
                if ($proof->holderKnows($user)) {
                    $byNumber[(string) StaffPhoneLoginService::loginPhone($user)][$index] = true;
                }
            }
        }
        foreach ($byNumber as $indexes) {
            $indexes = array_keys($indexes);
            $all = array_merge(...array_map(fn (int $index) => $groups[$index] ?? [], $indexes));
            if (count($indexes) > 1 && count(array_filter($all, $here)) <= 1 && count(array_unique(array_filter(array_map($telegram, $all)))) <= 1) {
                foreach ($indexes as $index) {
                    $groups[$index] = [];
                }
                $groups[$indexes[0]] = $all;
            }
        }

        $returned = [];
        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }
            usort($group, fn (User $a, User $b) => [$here($b), $left[$b->id] ?? 0, $b->id] <=> [$here($a), $left[$a->id] ?? 0, $a->id]);
            foreach (array_slice($group, 1) as $user) {
                $returned[$user->id] = $group[0]->id;
            }
        }

        return $returned;
    }

    /** Somebody who left the store and is not back, or null. */
    public static function find(int $storeId, int $userId): ?StoreWorker
    {
        $worker = self::workers($storeId, [$userId])[$userId] ?? null;

        return $worker !== null && $worker->current === null ? $worker : null;
    }
}
