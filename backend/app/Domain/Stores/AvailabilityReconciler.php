<?php

namespace App\Domain\Stores;

use App\Models\StoreAvailabilityEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan stores:availability-reconcile` (daily; once by hand right after the journal is deployed). The journal
 * never fails the save it records (AvailabilityJournal), so a row can be lost: a failed INSERT, or a change written
 * past the model hooks (a query-builder update, a hand-made fix). Here every store and branch is compared with the
 * newest row of each of its tracks; where they differ, a `system` row puts the journal right from now on. What
 * happened between the lost row and this run is not known and not guessed.
 *
 *  - No row on a track means available (AvailabilityReport reads it so): a row is written only for a store or branch
 *    that is not.
 *  - A store with no status row at all that is pending / under review / rejected has never worked: its row is
 *    `onboarding`, not `system`, so the reconcile never starts the count of a store in moderation.
 *
 * Reads in chunks without locks. Only a store or branch found to differ is read again under a row lock (FOR SHARE,
 * waiting at most LOCK_WAIT_MS): a status change committed between the two reads must not be "corrected" back. That
 * lock holds a writer of that one row for the single INSERT; one that is busy is left to the next run (`skipped`).
 * Console only: no tenant is bound, the rows are written as the login role like every journal row.
 */
final class AvailabilityReconciler
{
    public const CHUNK = 500;

    private const LOCK_WAIT_MS = 500;

    /** @return array{stores: int, branches: int, written: int, skipped: int} */
    public function run(): array
    {
        $done = ['stores' => 0, 'branches' => 0, 'written' => 0, 'skipped' => 0, 'settled' => 0];

        DB::table('stores')->whereNull('deleted_at')->select(['id', 'status', 'is_active', 'is_open'])->chunkById(self::CHUNK, function (Collection $stores) use (&$done) {
            $newest = $this->newest('store_id', $stores->pluck('id')->all(), [StoreAvailabilityEvent::TRACK_STATUS, StoreAvailabilityEvent::TRACK_SWITCH]);
            foreach ($stores as $store) {
                $done['stores']++;
                foreach ([StoreAvailabilityEvent::TRACK_STATUS, StoreAvailabilityEvent::TRACK_SWITCH] as $track) {
                    if ($this->storeCorrection($store, $track, $newest["{$store->id}:{$track}"] ?? null) !== null) {
                        $done[$this->heal('stores', (int) $store->id, $track)]++;
                    }
                }
            }
        });

        DB::table('branches')->select(['id', 'store_id', 'status', 'is_active'])->chunkById(self::CHUNK, function (Collection $branches) use (&$done) {
            $newest = $this->newest('branch_id', $branches->pluck('id')->all(), [StoreAvailabilityEvent::TRACK_BRANCH]);
            foreach ($branches as $branch) {
                $done['branches']++;
                if ($this->branchCorrection($branch, $newest[$branch->id . ':' . StoreAvailabilityEvent::TRACK_BRANCH] ?? null) !== null) {
                    $done[$this->heal('branches', (int) $branch->id, StoreAvailabilityEvent::TRACK_BRANCH)]++;
                }
            }
        });

        // `settled`: right again by the time it was read under the lock (a change in flight); nothing to tell
        unset($done['settled']);

        return $done;
    }

    /**
     * The newest row of each (owner, track), keyed "<id>:<track>".
     *
     * @param  'store_id'|'branch_id'  $column
     * @param  list<int>  $ids
     * @param  list<int>  $tracks
     * @return array<string, object>
     */
    private function newest(string $column, array $ids, array $tracks): array
    {
        return DB::table('store_availability_events')
            ->whereIn($column, $ids)
            ->whereIn('track', $tracks)
            ->when($column === 'store_id', fn ($query) => $query->whereNull('branch_id'))
            ->selectRaw("DISTINCT ON ({$column}, track) {$column} AS owner_id, track, kind")
            ->orderBy($column)->orderBy('track')->orderByDesc('at')->orderByDesc('id')
            ->get()
            ->keyBy(fn (object $row) => "{$row->owner_id}:{$row->track}")
            ->all();
    }

    /**
     * The row that puts a store's track right, or null when the journal already says what the store is.
     *
     * @return array{AvailabilityKind, AvailabilitySource}|null
     */
    private function storeCorrection(object $store, int $track, ?object $newest): ?array
    {
        $unavailable = $track === StoreAvailabilityEvent::TRACK_STATUS
            ? !AvailabilityJournal::storeAvailable($store->status, $store->is_active)
            : !$store->is_open;
        if ($unavailable === ($newest !== null && AvailabilityKind::from($newest->kind)->unavailable())) {
            return null;
        }
        if ($track === StoreAvailabilityEvent::TRACK_SWITCH) {
            return [$unavailable ? AvailabilityKind::CLOSED : AvailabilityKind::OPENED, AvailabilitySource::SYSTEM];
        }
        // No status row and not available: a store in moderation has not started yet
        $source = $newest === null && AvailabilityJournal::onboardingStatus($store->status) ? AvailabilitySource::ONBOARDING : AvailabilitySource::SYSTEM;

        return [$unavailable ? AvailabilityKind::PAUSED : AvailabilityKind::RESUMED, $source];
    }

    /** @return array{AvailabilityKind, AvailabilitySource}|null */
    private function branchCorrection(object $branch, ?object $newest): ?array
    {
        $unavailable = !AvailabilityJournal::branchAvailable($branch->status, $branch->is_active);
        if ($unavailable === ($newest !== null && AvailabilityKind::from($newest->kind)->unavailable())) {
            return null;
        }

        return [$unavailable ? AvailabilityKind::PAUSED : AvailabilityKind::RESUMED, AvailabilitySource::SYSTEM];
    }

    /**
     * The row and its newest journal row read again with the row locked against writers, and the correction written
     * if they still differ.
     *
     * @param  'stores'|'branches'  $table
     * @return 'written'|'skipped'|'settled'
     */
    private function heal(string $table, int $id, int $track): string
    {
        try {
            return DB::transaction(function () use ($table, $id, $track) {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("SET LOCAL lock_timeout = '" . self::LOCK_WAIT_MS . "ms'");
                }
                $row = DB::table($table)->where('id', $id)->sharedLock()->first();
                if ($row === null) {
                    return 'settled';
                }
                $column = $table === 'stores' ? 'store_id' : 'branch_id';
                $newest = $this->newest($column, [$id], [$track])["{$id}:{$track}"] ?? null;
                $correction = $table === 'stores' ? $this->storeCorrection($row, $track, $newest) : $this->branchCorrection($row, $newest);
                if ($correction === null) {
                    return 'settled';
                }
                $written = AvailabilityJournal::record((int) ($table === 'stores' ? $id : $row->store_id), $table === 'stores' ? null : $id, $track, $correction[0], $correction[1], null);

                return $written ? 'written' : 'skipped';
            });
        } catch (QueryException $e) {
            // 55P03: somebody holds the row; anything else is worth knowing about. Either way the next run tries again
            if ($e->getCode() !== '55P03') {
                report($e);
            }

            return 'skipped';
        }
    }
}
