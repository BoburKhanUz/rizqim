<?php

namespace App\Domain\Partner\Pause;

use App\Domain\Partner\Enums\BranchPauseEndReason;
use App\Domain\Partner\Enums\BranchPauseReason;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Models\BranchPause;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8, H2 (docs/PHASE8_PLAN.md 6.2, 6.8): the pauses of a store's branches: how every answer shows them, what starts
 * one and what ends it.
 *
 * The branch says `temporarily_closed` while its pause is open. Two rules hold whatever happens meanwhile:
 *  - the branch and the pause's row change in one transaction, under the branch's row lock (taken first by everybody):
 *    a process that dies leaves both as they were, and branches:end-pauses finds them a minute later;
 *  - only the end of an open pause of a branch that still says `temporarily_closed` opens it. A status set by a person
 *    ends the pause (statusChanged) and stands.
 * The branch is saved through Eloquent: the availability journal and the marketplace's revisions listen there.
 */
class BranchPauses
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The open pauses of these branches. One whose time is over is still open until branches:end-pauses has put the
     * status back (a minute at most): the branch is closed until then, and the answer says so.
     *
     * @param  array<int, int>  $branchIds
     * @return array<int, BranchPause> by branch id
     */
    public function open(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        return BranchPause::query()->open()->whereIn('branch_id', $branchIds)->get()->keyBy('branch_id')->all();
    }

    /**
     * @return array{until: string}|null PartnerShapes::PAUSE
     */
    public static function shown(?BranchPause $pause): ?array
    {
        return $pause !== null ? ['until' => PartnerTime::iso($pause->until)] : null;
    }

    /**
     * Pauses the branch for so many minutes from now, or (null) until its working hours end. Paused already: the new
     * moment and length take the place of the old ones; who began it and when stay.
     *
     * @return array{Branch, BranchPause}|PauseRefusal|null null: no such branch in the store (any more)
     */
    public function start(int $storeId, int $branchId, User $by, ?int $minutes): array|PauseRefusal|null
    {
        return DB::transaction(function () use ($storeId, $branchId, $by, $minutes) {
            $branch = self::lock($storeId, $branchId);
            if ($branch === null) {
                return null;
            }
            $now = CarbonImmutable::now()->startOfSecond();
            $pause = $this->openPause($branch);
            if ($pause !== null && $branch->status !== BranchStatus::TEMPORARILY_CLOSED) {
                // Changed by something that told nobody (SQL by hand): that pause is over
                $this->close($pause, $branch, BranchPauseEndReason::STATUS_CHANGED, null);
                $pause = null;
            }
            if ($pause === null && ($branch->status !== BranchStatus::ACTIVE || !($branch->getAttribute('is_active') ?? true))) {
                return PauseRefusal::BRANCH_NOT_OPEN;
            }
            $until = $minutes !== null ? $now->addMinutes($minutes) : ClosingTime::of($branch, $branch->store, $now);
            if ($until instanceof PauseRefusal) {
                return $until;
            }

            $was = $pause !== null ? ['status' => $branch->status->value, 'until' => PartnerTime::iso($pause->until), 'reason' => $pause->reason->value] : ['status' => $branch->status->value];
            $reason = $minutes !== null ? BranchPauseReason::MINUTES : BranchPauseReason::UNTIL_CLOSE;
            if ($pause !== null) {
                $pause->update(['until' => $until, 'reason' => $reason]);
            } else {
                // Before the row is there: statusChanged() finds no pause to end
                $branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
                $pause = BranchPause::create([
                    'store_id' => $storeId, 'branch_id' => $branchId, 'started_at' => $now, 'until' => $until, 'reason' => $reason,
                    'created_by' => $by->id, 'previous_status' => BranchStatus::ACTIVE,
                ]);
            }
            $this->audit->record('branch.paused', $branch, $was, ['status' => $branch->status->value, 'until' => PartnerTime::iso($until), 'reason' => $reason->value], [], ['branch_id' => $branchId]);

            return [$branch, $pause];
        });
    }

    /**
     * Ends the branch's pause now and opens the branch. Not paused: nothing changes.
     *
     * @return Branch|null as it is now; null: no such branch in the store
     */
    public function resume(int $storeId, int $branchId, User $by): ?Branch
    {
        return DB::transaction(function () use ($storeId, $branchId, $by) {
            $branch = self::lock($storeId, $branchId);
            $pause = $branch !== null ? $this->openPause($branch) : null;
            if ($branch !== null && $pause !== null) {
                $this->end($pause, $branch, BranchPauseEndReason::RESUMED, $by);
            }

            return $branch;
        });
    }

    /**
     * branches:end-pauses for one pause: read again under the branch's lock, as it may have been made longer, ended or
     * deleted since the command listed it.
     *
     * @return bool whether it was this call that ended the pause
     */
    public function expire(BranchPause $listed): bool
    {
        return DB::transaction(function () use ($listed) {
            if (DB::getDriverName() === 'pgsql') {
                // A branch that somebody holds is the next minute's: it must not keep the others closed
                DB::statement("SET LOCAL lock_timeout = '2s'");
            }
            $branch = self::lock($listed->store_id, $listed->branch_id);
            $pause = $branch !== null ? $this->openPause($branch) : null;
            if ($branch === null || $pause === null || $pause->until->isFuture()) {
                return false;
            }
            $this->end($pause, $branch, BranchPauseEndReason::EXPIRED, null);

            return true;
        });
    }

    /**
     * Branch::updated: somebody set another status; BranchService::update: or chose `temporarily_closed` while the branch
     * said so because of its pause. An open pause is over then and the status stands. Whatever writes the status here has
     * either ended its pause already or not begun it yet, so it finds none.
     */
    public function statusChanged(Branch $branch): void
    {
        $pause = $this->openPause($branch);
        if ($pause !== null) {
            $by = Auth::user();
            $this->close($pause, $branch, BranchPauseEndReason::STATUS_CHANGED, $by instanceof User ? $by : null);
        }
    }

    private function end(BranchPause $pause, Branch $branch, BranchPauseEndReason $reason, ?User $by): void
    {
        if ($branch->status !== BranchStatus::TEMPORARILY_CLOSED) {
            $this->close($pause, $branch, BranchPauseEndReason::STATUS_CHANGED, $by);

            return;
        }
        // The row first: statusChanged() finds no pause to end
        $this->close($pause, $branch, $reason, $by, $pause->previous_status);
        $branch->update(['status' => $pause->previous_status]);
    }

    private function close(BranchPause $pause, Branch $branch, BranchPauseEndReason $reason, ?User $by, ?BranchStatus $status = null): void
    {
        $now = CarbonImmutable::now()->startOfSecond();
        // A server clock that was set back must not keep the branch closed
        $pause->update(['ended_at' => $pause->started_at->greaterThan($now) ? $pause->started_at : $now, 'ended_by' => $by?->id, 'end_reason' => $reason]);
        $this->audit->record('branch.pause_ended', $branch, [], [
            'status' => ($status ?? $branch->status)->value, 'until' => PartnerTime::iso($pause->until), 'end_reason' => $reason->value,
        ], [], ['branch_id' => (int) $branch->id]);
    }

    /**
     * The branch's row lock, in the caller's transaction; also what a branch's alarm settings are changed under
     * (AlertSettings), so that they are not written for a branch being deleted.
     *
     * @return Branch|null null: no such branch in the store (any more)
     */
    public static function lock(int $storeId, int $branchId): ?Branch
    {
        // Orders and payments that only name the branch (FOR KEY SHARE) go on meanwhile
        return Branch::query()->where('store_id', $storeId)->whereKey($branchId)
            ->lock(DB::getDriverName() === 'pgsql' ? 'for no key update' : true)->first();
    }

    private function openPause(Branch $branch): ?BranchPause
    {
        return BranchPause::query()->open()->where('store_id', $branch->store_id)->where('branch_id', $branch->id)->first();
    }
}
