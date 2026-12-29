<?php

namespace App\Domain\Staff;

use App\Enums\UserRole;
use App\Models\StaffDeparture;
use App\Models\Store;
use App\Models\User;
use App\Support\StoreTimezone;

/**
 * Those who left a store, so that what they worked for until then is still counted and paid: their users row says nothing
 * of the job any more (User::retireFromStore), or it says another store's, which is none of this store's business. The row
 * is written wherever the job ends (User's `updated` hook); it goes with an erased account no record of work names
 * (App\Domain\Account\Deletion\AccountEraser), otherwise the name stays with the pay.
 */
final class FormerStaff
{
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
        if ((int) $user->store_id === (int) $storeId && $user->role->isStoreStaff()) {
            return;
        }
        StaffDeparture::create(['store_id' => (int) $storeId, 'user_id' => $user->id, 'role' => $role, 'name' => (string) $user->getOriginal('name'), 'left_at' => now()]);
    }

    /**
     * The people among $ids who work or worked at the store, by id. Anybody else is left out, and of one who works at
     * another store now only what this store knew is read.
     *
     * @param  iterable<int>  $ids
     * @return array<int, StoreWorker>
     */
    public static function workers(int $storeId, iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $current = User::query()->where('store_id', $storeId)->whereIn('id', $ids)
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles()))->get(['id', 'name', 'role'])->keyBy('id');
        $left = StaffDeparture::query()->where('store_id', $storeId)->whereIn('user_id', $ids)->orderBy('left_at')->orderBy('id')->get()->groupBy('user_id');
        $timezone = $left->isEmpty() ? null : StoreTimezone::of(Store::withTrashed()->find($storeId));

        $workers = [];
        foreach ($ids->sort() as $id) {
            $user = $current->get($id);
            $jobs = $left->get($id);
            if ($user === null && $jobs === null) {
                continue;
            }
            $workers[$id] = new StoreWorker($id, (string) ($user->name ?? $jobs?->last()?->name), $user?->role, $jobs === null ? [] : array_values($jobs
                ->map(fn (StaffDeparture $job) => ['until' => $job->left_at->copy()->setTimezone($timezone)->toDateString(), 'role' => $job->role])->all()));
        }

        return $workers;
    }

    /** Somebody who left the store and is not back, or null. */
    public static function find(int $storeId, int $userId): ?StoreWorker
    {
        $worker = self::workers($storeId, [$userId])[$userId] ?? null;

        return $worker !== null && $worker->current === null ? $worker : null;
    }
}
