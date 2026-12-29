<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Staff\StaffCouriers;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.3): the staff's view of the store's couriers. Contract: K1-S0 (fixtures
 * `dispatch.couriers_live`, `dispatch.shift_end*`); behaviour: K1-S2.
 *
 * Every /dispatch/* route: a staff login of a store with the `courier_app` flag (403 `courier_app_off`) holding the
 * route's permission (403), in the web panel and the Mini App. A branch-bound caller sees their own branch only. A
 * write needs an Idempotency-Key (400 `idempotency_key_required`).
 */
#[Group('Dispatch', "Kuryerlarni boshqarish: jonli ro'yxat, yetkazishlar, muammolar, sozlamalar (Phase 7).")]
class DispatchCourierController extends Controller
{
    use ApiResponse;

    /**
     * Kuryerlar: who is on shift
     *
     * Everyone who may deliver in the caller's store (branch). `online`: on shift in K1; with tracking (K3) also a
     * signal in the last minutes, and then `last_seen_s` and `position` (`lat`, `lng`, `age_s`) are filled.
     * `needs_reassign`: blocked or signed out with a delivery on the way. `over_hours`: the shift is past its
     * most hours (that number) and open only for the orders in hand. `cash_balance` (K2: what the courier owes the
     * store; below zero the store owes them) is there for a holder of courier_cash.manage only. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<' . CourierShapes::LIVE_COURIER . '>}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    public function live(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(app(StaffCouriers::class)->live($user), 'OK');
    }

    /**
     * Smenani yopish: end a courier's shift
     *
     * No body; `end_reason` becomes forced; what was not picked up goes to the next courier or back to the store.
     * Already ended: the same answer. 409 `active_deliveries` while a delivery
     * of the courier is on the way (`deliveries[]`): hand it to somebody else or resolve it first. 404 `not_found`:
     * not a courier of the caller's store. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SHIFT_END . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'active_deliveries', type: CourierShapes::ERROR_DELIVERIES)]
    public function endShift(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $shift = app(StaffCouriers::class)->endShift($user, (int) $id);

        return $this->success(['shift' => [
            'uuid' => (string) $shift->uuid,
            'state' => $shift->state()->value,
            'started_at' => $shift->started_at->toJSON(),
            'ended_at' => $shift->ended_at?->toJSON(),
            'end_reason' => $shift->end_reason?->value,
            'needs_reassign' => $shift->needs_reassign,
            // The courier app's own question: never a staff answer's
            'this_device' => false,
        ]], 'OK');
    }
}
