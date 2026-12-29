<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Enums\Permission;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Auth\StaffReview;
use App\Services\Order\OrderStatusService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.1, 7.3): the store's couriers as the staff see them, and the end of a shift by them.
 */
class StaffCouriers
{
    public function __construct(
        private readonly CourierShifts $shifts,
        private readonly OrderStatusService $orders,
        private readonly PermissionService $permissions,
        private readonly AuditLogger $audit,
        private readonly CourierSignals $signals,
        private readonly StaffReview $review,
    ) {}

    /**
     * Everyone who may deliver, and whoever has an open shift although they may not any more (blocked with an order on
     * the way: `needs_reassign`). Not the closed account of the store reviewers: nobody can sign in to it. On shift first.
     *
     * @return list<array<string, mixed>>
     */
    public function live(User $staff): array
    {
        $storeId = (int) $staff->store_id;
        $open = $this->shifts($staff)->open()->get()->keyBy('courier_id');
        $people = $this->orders->assignableStaff($storeId, $staff)->get(['id', 'name', 'role', 'store_id', 'phone', 'phone_verified_at', 'is_app_review'])
            ->reject(fn (User $courier) => $this->review->isClosed($courier))
            ->concat(User::query()->whereKey($open->keys()->all())->get(['id', 'name']))->unique('id');
        $active = Delivery::query()->where('store_id', $storeId)->whereIn('courier_id', $people->pluck('id')->all())->active()
            ->groupBy('courier_id')->selectRaw('courier_id, count(*) as total')->pluck('total', 'courier_id');

        // K2: whose cash it is to know
        $cash = app(CourierCashBook::class);
        $balances = $cash->active() && $this->permissions->allows($staff, Permission::COURIER_CASH_MANAGE)
            ? $cash->balances($storeId, array_values($people->map(fn (User $courier) => (int) $courier->id)->all())) : null;

        // K3: null: the store is not tracked, or nothing can be asked now; on shift is then all that is known
        $onShift = array_values(array_map('intval', $open->keys()->all()));
        $state = $onShift !== [] ? $this->signals->read($storeId, $onShift) : null;
        $withOrder = $state !== null ? CourierSignals::withOrder($storeId, $onShift) : [];

        return array_values($people->map(function (User $courier) use ($open, $active, $balances, $state, $withOrder) {
            $shift = $open->get($courier->id);
            $needsReassign = (bool) $shift?->needs_reassign;
            $record = $shift !== null ? $state?->of((int) $courier->id, (int) $shift->id) : null;
            $online = $state === null || CourierSignals::online($record, $withOrder[(int) $courier->id] ?? null, $state);

            return [
                'courier' => ['id' => (int) $courier->id, 'name' => (string) $courier->name],
                'on_shift' => $shift !== null,
                // Signed out, nothing comes from the phone
                'online' => $shift !== null && !$needsReassign && $online,
                'needs_reassign' => $needsReassign,
                'active_deliveries' => (int) ($active[$courier->id] ?? 0),
                'last_seen_s' => CourierSignals::silence($record),
                'position' => $record?->point !== null && !$record->mock && $online
                    ? ['lat' => $record->point->lat, 'lng' => $record->point->lng, 'age_s' => $record->point->ageSeconds((int) now()->getTimestamp())] : null,
            ] + ($record?->mock === true ? ['mock_location' => true] : []) + ($balances !== null ? ['cash_balance' => $balances[$courier->id] ?? '0.00'] : []);
        })->sortBy([['on_shift', 'desc'], ['courier.name', 'asc'], ['courier.id', 'asc']])->all());
    }

    /**
     * The courier's open shift ends (`forced`); without one their last is answered as it is.
     *
     * @throws CourierRefusal
     */
    public function endShift(User $staff, int $courierId): CourierShift
    {
        $shift = $this->shifts($staff)->where('courier_id', $courierId)->orderByRaw('ended_at IS NULL DESC')->orderByDesc('id')->first()
            ?? throw new CourierRefusal('Kuryer topilmadi.', 404, 'not_found');
        if (!$shift->isOpen()) {
            return $shift;
        }

        try {
            $ended = $this->shifts->end($shift, CourierShiftEndReason::FORCED, $staff);
        } catch (CourierRefusal $e) {
            throw $e->reason !== 'active_deliveries' ? $e
                : new CourierRefusal("Kuryerda yo'ldagi buyurtma bor: avval uni boshqa kuryerga bering yoki hal qiling.", 409, 'active_deliveries', $e->data);
        }
        if ($ended->end_reason === CourierShiftEndReason::FORCED) {
            $this->audit->record('courier.shift_ended', $ended, [], [], ['courier_id' => $courierId, 'shift_uuid' => $ended->uuid], ['actor' => $staff]);
        }

        return $ended;
    }

    /**
     * The shifts of the caller's store; for a branch-bound caller those of their branch and of couriers without one.
     *
     * @return Builder<CourierShift>
     */
    private function shifts(User $staff): Builder
    {
        $branch = $this->permissions->actingBranchId($staff);

        return CourierShift::query()->where('store_id', (int) $staff->store_id)
            ->when($branch !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own->where('branch_id', $branch)->orWhereNull('branch_id')));
    }
}
