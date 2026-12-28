<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Deliveries\CourierDeliveries;
use App\Domain\Courier\Deliveries\DeliveryMoves;
use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\DeliveryScope;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\CourierDeliveriesRequest;
use App\Domain\Courier\Http\Requests\CourierDeclineRequest;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Realtime\ChangeRevision;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ConditionalGet;
use App\Models\User;
use App\Support\StoreTimezone;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.2): the courier's deliveries. Contract: K1-S0 (fixtures
 * `courier.deliveries.*`, `courier.delivery*`, `courier.accept*`, `courier.decline*`); behaviour: K1-S1.
 *
 * A courier reads their own deliveries only: anyone else's, and another store's, is 404 `not_found`; the one exception
 * is a delivery whose food they still hold after it was given to another courier on the way (Delivery::scopeActiveFor).
 * The answers never carry the confirmation code. Accept and decline need a connection (they are not queued); the
 * delivery actions go through POST /courier/sync.
 */
#[Group('Courier app', 'Kuryer ilovasi: smena, yetkazishlar, sinxronlash (Phase 7).')]
class CourierDeliveryController extends Controller
{
    use ApiResponse;

    /**
     * Yetkazishlar: the courier's deliveries
     *
     * `scope=active` (default): every delivery of the caller that is neither final nor released, and the cancelled ones
     * whose food is still out (`flags.return_pending`: bring it back; it leaves the list when the food is back), in the
     * order they are to be done (`sequence`), with `rev` (the caller's revision; `next_cursor` is null). A delivery
     * given to another courier on the way stays in the former courier's list too (`handover.role` to) until the new one
     * confirms. Conditional: send the last ETag in If-None-Match.
     *
     * `scope=history`: final deliveries by the day they ended (`times.ended_at`), newest first, days `from`..`to` of the
     * store's time zone (left out: the last 30; 90 at most), 50 a page (`cursor` from `next_cursor`); `customer` and
     * `dropoff` are null there and `rev` is null.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DELIVERIES . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    public function index(CourierDeliveriesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deliveries = app(CourierDeliveries::class);
        $presenter = app(DeliveryPresenter::class);

        if ($request->input('scope') === DeliveryScope::HISTORY->value) {
            // Past days change with nothing the caller's revision covers (the clock ends "today")
            ConditionalGet::skip($request);
            $after = null;
            if ($request->filled('cursor') && ($after = $deliveries->cursor((string) $request->input('cursor'))) === null) {
                throw ValidationException::withMessages(['cursor' => "Sahifa belgisi noto'g'ri."]);
            }
            [$from, $to] = CourierDeliveriesRequest::days($request->input('from'), $request->input('to'), StoreTimezone::of($user->store));
            $page = $deliveries->history($user, $from, $to->copy()->addDay(), $after);

            return $this->success([
                'deliveries' => $page['deliveries']->map(fn (Delivery $delivery) => $presenter->forCourier($delivery, $user, history: true))->values(),
                'rev' => null,
                'next_cursor' => $page['next_cursor'],
            ], 'OK');
        }

        // Before the rows it covers: a write in between makes the app read once more, never once too few
        $rev = app(ChangeRevision::class)->user((int) $user->id);

        return $this->success([
            'deliveries' => $deliveries->active($user)->map(fn (Delivery $delivery) => $presenter->forCourier($delivery, $user))->values(),
            'rev' => $rev,
            'next_cursor' => null,
        ], 'OK');
    }

    /**
     * Yetkazish: one delivery
     *
     * The delivery as it is now. An offer shows the branch, the address and the money, never the customer (`customer` is
     * null until it is accepted). Once cancelled `customer` and `dropoff` are both null; once delivered, from two hours
     * after `times.ended_at`. `fail`: only while failed (`can_return_at`: when the food may be brought back), and kept
     * when it is cancelled after that. `flags.return_pending`: the order was cancelled while the food is with the courier
     * (bring it back).
     *
     * `flags.handover_pending`: reassigned on the way; the new courier confirms with a picked_up op. Until then
     * `handover` names the other courier: `role` from (the caller is the new one: take the food from them) or to (the
     * caller is the former one: hand it to them; `customer` and `dropoff` are null).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::DELIVERY . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    public function show(Request $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(app(DeliveryPresenter::class)->forCourier(app(CourierDeliveries::class)->readable($user, $uuid), $user), 'OK');
    }

    /**
     * Qabul qilish: accept an offer
     *
     * No body. offered → accepted; already accepted by the caller: the same answer. Only `state` and `version` come
     * back (the stored answer of the Idempotency-Key holds no personal data): read the delivery again. 409
     * `offer_expired`: the offer ran out; 409 `not_assigned`: the order is no longer the caller's.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::ACCEPTED . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'offer_expired, not_assigned', type: CourierShapes::ERROR)]
    public function accept(Request $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $delivery = app(DeliveryMoves::class)->accept(app(CourierDeliveries::class)->answerable($user, $uuid), $user);

        return $this->success(['state' => $delivery->state->value, 'version' => $delivery->version], 'OK');
    }

    /**
     * Rad etish: decline an offer or an accepted order
     *
     * Before the pickup only. An order that was offered automatically goes on to the next courier; one that staff gave
     * to the caller by hand goes back to the store. It is never offered to the caller again. `note` is required with
     * reason other. `data` is an empty object. 403 `decline_disabled`: the store switched declining off; 409
     * `already_picked_up`; 409 `not_assigned`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: object}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier, decline_disabled', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'already_picked_up, not_assigned', type: CourierShapes::ERROR)]
    public function decline(CourierDeclineRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $note = $request->input('note');
        app(DeliveryMoves::class)->decline(
            app(CourierDeliveries::class)->answerable($user, $uuid),
            $user,
            DeclineReason::from((string) $request->input('reason')),
            is_string($note) && trim($note) !== '' ? $note : null,
        );

        return $this->success(new \stdClass(), 'OK');
    }
}
