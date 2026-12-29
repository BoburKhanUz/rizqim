<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Domain\Partner\Pause\BranchPauses;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\User;
use App\Services\Order\StaffOrderScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 5.3): what a person changes about their own alarms. A change that would leave an open
 * branch with nobody to hear it (AlertAudience::listeners), where the person hears it now, is refused whole. One lock
 * per store around the look and the write: two people who switch off at the same moment cannot both be "not the last".
 *
 * A guard of the moment of the change only: a phone uninstalled, a person blocked or a permission taken away later is
 * the escalation's to notice (AlertEngine).
 */
class AlertPreferences
{
    public function __construct(
        private readonly AlertAudience $audience,
        private readonly StaffOrderScope $scope,
        private readonly BranchPauses $pauses,
    ) {}

    /**
     * @return array{subscriptions: list<array{branch_id: int|null, mode: string|null}>, away_until: CarbonInterface|null}
     */
    public function of(User $user): array
    {
        $rows = $this->rows($user);
        $away = $rows->firstWhere('branch_id', null)?->away_until;

        return [
            // A row that holds only "not at work" is no change of the subscriptions
            'subscriptions' => $rows->filter(fn (OrderAlertSubscription $row) => $row->mode !== null)
                ->sortBy(fn (OrderAlertSubscription $row) => $row->branch_id ?? 0)
                ->map(fn (OrderAlertSubscription $row) => ['branch_id' => $row->branch_id, 'mode' => $row->mode?->value])
                ->values()->all(),
            'away_until' => $away !== null && $away->isFuture() ? $away : null,
        ];
    }

    /**
     * The whole list: what it leaves out goes back to the default of the role.
     *
     * @param  list<array{branch_id: int|null, mode: string|null}>  $wanted
     *
     * @throws LastListenerException
     * @throws ValidationException a branch that is not one of the person's
     */
    public function replace(User $user, array $wanted): void
    {
        $known = $this->branches($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $errors = [];
        foreach ($wanted as $index => $row) {
            if ($row['branch_id'] !== null && !in_array((int) $row['branch_id'], $known, true)) {
                $errors["subscriptions.{$index}.branch_id"] = 'Bunday filial topilmadi.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->guarded($user, function () use ($user, $wanted) {
            $modes = [];
            foreach ($wanted as $row) {
                $modes[$row['branch_id'] ?? 0] = $row['mode'];
            }
            $modes = array_filter($modes, fn (?string $mode) => $mode !== null);
            foreach ($this->rows($user) as $row) {
                $mode = $modes[$row->branch_id ?? 0] ?? null;
                unset($modes[$row->branch_id ?? 0]);
                $keep = $mode !== null || ($row->branch_id === null && $row->away_until !== null);
                $keep ? $row->update(['mode' => $mode]) : $row->delete();
            }
            foreach ($modes as $branchId => $mode) {
                OrderAlertSubscription::query()->create(['store_id' => $user->store_id, 'user_id' => $user->id, 'branch_id' => $branchId ?: null, 'mode' => $mode]);
            }
        });
    }

    /**
     * @throws LastListenerException
     */
    public function away(User $user, ?CarbonInterface $until): void
    {
        $this->guarded($user, function () use ($user, $until) {
            $row = $this->rows($user)->firstWhere('branch_id', null);
            if ($row === null && $until !== null) {
                OrderAlertSubscription::query()->create(['store_id' => $user->store_id, 'user_id' => $user->id, 'away_until' => $until]);
            } elseif ($row !== null) {
                $until === null && $row->mode === null ? $row->delete() : $row->update(['away_until' => $until]);
            }
        });
    }

    /**
     * @param  callable(): void  $change
     */
    private function guarded(User $user, callable $change): void
    {
        DB::transaction(function () use ($user, $change) {
            if (DB::getDriverName() === 'pgsql') {
                DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['order-alert-listeners:' . $user->store_id]);
            }
            $storeId = (int) $user->store_id;
            $branches = $this->branches($user);
            // A paused branch opens by itself: somebody must be there to hear it then
            $paused = $this->pauses->open($branches->filter(fn (Branch $branch) => $branch->status !== BranchStatus::ACTIVE)->map(fn (Branch $branch) => (int) $branch->id)->values()->all());
            // Where the person hears the alarm now: only there can they be the last one
            $heard = $branches->filter(fn (Branch $branch) => ($branch->status === BranchStatus::ACTIVE || isset($paused[(int) $branch->id]))
                && in_array((int) $user->id, $this->audience->listeners($storeId, (int) $branch->id), true));

            $change();

            $silent = $heard->filter(fn (Branch $branch) => $this->audience->listeners($storeId, (int) $branch->id) === [])->values();
            if ($silent->isNotEmpty()) {
                throw new LastListenerException($silent); // takes the change back
            }
        });
    }

    /**
     * @return Collection<int, OrderAlertSubscription>
     */
    private function rows(User $user): Collection
    {
        // Rows left from an earlier store are not looked at
        return OrderAlertSubscription::query()->where('store_id', $user->store_id)->where('user_id', $user->id)->orderBy('id')->get()->toBase();
    }

    /**
     * The branches the person works in.
     *
     * @return Collection<int, Branch>
     */
    private function branches(User $user): Collection
    {
        $ids = $this->scope->branchIds($user);

        return Branch::query()->where('store_id', $user->store_id)->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))->orderBy('id')->get()->toBase();
    }
}
