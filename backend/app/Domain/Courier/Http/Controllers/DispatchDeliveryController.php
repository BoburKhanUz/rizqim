<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\FailureDecision;
use App\Domain\Courier\Enums\ReturnResult;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\DispatchDeliveriesRequest;
use App\Domain\Courier\Http\Requests\DispatchOverrideConfirmRequest;
use App\Domain\Courier\Http\Requests\DispatchPickupRequest;
use App\Domain\Courier\Http\Requests\DispatchReassignRequest;
use App\Domain\Courier\Http\Requests\DispatchReleaseRequest;
use App\Domain\Courier\Http\Requests\DispatchResolveFailureRequest;
use App\Domain\Courier\Http\Requests\DispatchReturnedRequest;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Staff\PageCursor;
use App\Domain\Courier\Staff\StaffDeliveries;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Enums\CancelReason;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.3, 5.2): what the staff do with a delivery. Contract: K1-S0 (fixtures
 * `dispatch.deliveries`, `dispatch.reassign*`, `dispatch.pickup*`, `dispatch.release*`,
 * `dispatch.resolve_failure*`, `dispatch.override_confirm*`, `dispatch.returned*`); behaviour: K1-S2.
 *
 * The list is the staff's delivery: the courier's Delivery plus `courier` (null when released) and `last_contact_s`
 * (K3: seconds since the phone was last heard of; null: not known); staff always read the customer and the address. Every write answers `{uuid, state, version}`
 * only (its Idempotency-Key answer is stored for a day: nothing of the customer in it): the page reads the list again.
 *
 * Every write may send the `version` the page showed: when the delivery has moved since, 409 `version_conflict` with the
 * current `version` and `state`, and nothing is done. Without it the write applies to the delivery as it is now.
 *
 * Another store's delivery, or another branch's for a branch-bound caller: 404 `not_found`. Every change is audited.
 */
#[Group('Dispatch', "Kuryerlarni boshqarish: jonli ro'yxat, yetkazishlar, muammolar, sozlamalar (Phase 7).")]
class DispatchDeliveryController extends Controller
{
    use ApiResponse;

    /**
     * Yetkazishlar: the store's deliveries
     *
     * Left without `state`: every delivery that is not final (released ones included: they wait for a courier).
     * `held=1`: those whose goods a courier still holds (final ones too: cancelled, or `delivered` with another food of the
     * order still out). `order_uuid`: the delivery of that order, final or not (at most
     * one; an empty list when it has none, or the order is another store's or branch's). `handover` while a hand-over on the way is not confirmed: the
     * former courier, who holds the food (`role` from); of a final delivery, whoever still holds food if it is not its courier. Newest first, 50 a page. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::STAFF_DELIVERIES . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    public function index(DispatchDeliveriesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $page = app(StaffDeliveries::class)->page(
            $user,
            $request->filled('state') ? DeliveryState::from((string) $request->input('state')) : null,
            $request->filled('branch_id') ? $request->integer('branch_id') : null,
            $request->boolean('held'),
            PageCursor::read($request->input('cursor')),
            $request->filled('order_uuid') ? (string) $request->input('order_uuid') : null,
        );
        $presenter = app(DeliveryPresenter::class);
        // Whose phone matters: a courier who has the delivery now
        $current = $page['deliveries']->filter(fn (Delivery $delivery) => $delivery->courier_id !== null && $delivery->isActive());
        $contacts = app(CourierSignals::class)->lastContacts((int) $user->store_id, array_values($current->map(fn (Delivery $delivery) => (int) $delivery->courier_id)->unique()->all()));

        return $this->success([
            'deliveries' => $page['deliveries']->map(fn (Delivery $delivery) => $presenter->shape($delivery, true, true, $presenter->heldBy($delivery)) + [
                'courier' => $delivery->courier !== null ? ['id' => (int) $delivery->courier->id, 'name' => (string) $delivery->courier->name] : null,
                'last_contact_s' => $delivery->isActive() ? $contacts[(int) $delivery->courier_id] ?? null : null,
            ])->values(),
            'next_cursor' => $page['next_cursor'],
        ], 'OK');
    }

    /**
     * Boshqa kuryerga berish: reassign
     *
     * Hands the delivery to `courier_id`. Before the pickup it is a new offer (or assignment) to them; on the way
     * (picked up, at the customer, failed) it is a hand-over: `flags.handover_pending` until the new courier confirms.
     * Once the staff have said what became of the food (`returned`: received or lost), the next food is taken from the store,
     * by the same courier too: `picked_up` with `flags.handover_pending` and no `handover`, and the limit is asked at that pickup.
     * 422 `courier_unavailable`: not assignable staff of the store or branch, blocked, at the store's max_active, or
     * a courier who declined this order. 409 `final_state`, `version_conflict`. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DISPATCH_RESULT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'final_state, version_conflict', type: CourierShapes::ERROR_DISPATCH)]
    public function reassign(DispatchReassignRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->moved(app(StaffDeliveries::class)->reassign($user, $uuid, $request->integer('courier_id'), $request->seenVersion()));
    }

    /**
     * Olib ketdi: mark picked up for the courier
     *
     * The order goes on the way as if the courier had pressed it. 409 `invalid_state`: nobody has it, or it left already. 409 `not_ready`: the store asks for a finished
     * kitchen first. 409 `cash_limit` (K2): the courier pays `due` in first (`courier_id`; `assign_first` is true only on an
     * order route that would have chosen the courier itself). `override_limit: true` passes it and needs
     * courier_cash.manage (403 without); while the server keeps no courier's cash there is no limit and it is ignored.
     * 409 `busy`: the courier's account is in use, try again. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DISPATCH_RESULT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'not_ready, cash_limit, busy, invalid_state, version_conflict', type: CourierShapes::ERROR_DISPATCH)]
    public function pickup(DispatchPickupRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->moved(app(StaffDeliveries::class)->pickup($user, $uuid, $request->seenVersion(), $request->boolean('override_limit')));
    }

    /**
     * Kuryerni bo'shatish: release
     *
     * Takes the order off its courier before the pickup; it waits for a new one (`released`). 409 `already_picked_up`:
     * reassign instead. 409 `final_state`. Released already: the same answer. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DISPATCH_RESULT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'already_picked_up, final_state, version_conflict', type: CourierShapes::ERROR_DISPATCH)]
    public function release(DispatchReleaseRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->moved(app(StaffDeliveries::class)->release($user, $uuid, $request->seenVersion()));
    }

    /**
     * Yetkazib bo'lmadi: decide about a failed delivery
     *
     * `decision` retry: the courier goes again (back to picked_up); needs orders.assign_courier. cancel: the order
     * is cancelled with `cancel_reason` (left out: the one that matches the fail reason) and the food comes back
     * (`flags.return_pending`); needs orders.cancel. The route lets a holder of either in; the decision's own
     * permission is checked next (403 without). 409 `not_failed`. 409 `already_returned` for retry once the food is
     * back at the store (`times.returned_at`): the order is on its way and cannot go back to waiting for a pickup, so
     * the staff cancel it and, when the customer still wants it, make a new order.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DISPATCH_RESULT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or a permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'not_failed, already_returned, version_conflict', type: CourierShapes::ERROR_DISPATCH)]
    public function resolveFailure(DispatchResolveFailureRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reason = $request->filled('cancel_reason') ? CancelReason::from((string) $request->input('cancel_reason')) : null;

        return $this->moved(app(StaffDeliveries::class)->resolveFailure($user, $uuid, FailureDecision::from((string) $request->input('decision')), $reason, $request->seenVersion()));
    }

    /**
     * Kodsiz topshirish: hand over without the code
     *
     * Marks the order delivered although the customer's code was not given (lost, locked after five wrong tries):
     * `reason` is kept in the audit log. 409 `final_state`. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DISPATCH_RESULT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'final_state, invalid_state, version_conflict', type: CourierShapes::ERROR_DISPATCH)]
    public function overrideConfirm(DispatchOverrideConfirmRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->moved(app(StaffDeliveries::class)->overrideConfirm($user, $uuid, (string) $request->input('reason'), $request->seenVersion()));
    }

    /**
     * Ovqat qaytdi: the food came back
     *
     * After a failure or a cancellation on the way. `result` received: the store has the food
     * (`times.returned_at`, `flags.return_pending` cleared). lost: it did not come back; needs courier_cash.manage
     * (403 without) and a `note`; its worth in cash goes to the courier's account (422 `decision_not_allowed` while the
     * server keeps no courier's cash). 409 `invalid_state`: nothing to bring back. 409 `busy`: the courier's account is in
     * use, try again. Permission: orders.assign_courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DISPATCH_RESULT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or a permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'invalid_state, busy, version_conflict', type: CourierShapes::ERROR_DISPATCH)]
    public function returned(DispatchReturnedRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $note = $request->filled('note') ? (string) $request->input('note') : null;

        return $this->moved(app(StaffDeliveries::class)->returned($user, $uuid, ReturnResult::from((string) $request->input('result')), $note, $request->seenVersion()));
    }

    private function moved(Delivery $delivery): JsonResponse
    {
        return $this->success(['uuid' => (string) $delivery->uuid, 'state' => $delivery->state->value, 'version' => (int) $delivery->version], 'OK');
    }
}
