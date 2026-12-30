<?php

namespace App\Domain\Fleet\Http\Controllers;

use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\DeliveryScope;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\CourierDeclineRequest;
use App\Domain\Courier\Http\Requests\CourierDeliveriesRequest;
use App\Domain\Courier\Http\Requests\CourierSyncRequest;
use App\Domain\Courier\Shifts\CourierDevice;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetDeliveries;
use App\Domain\Fleet\FleetShifts;
use App\Domain\Fleet\Http\FleetShapes;
use App\Domain\Fleet\Sync\FleetSync;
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
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Stage 2 of docs/PHASE8_COURIERS_PLAN.md: the deliveries of a RIZQIM courier, of any store. As /courier/deliveries and
 * /courier/sync, with `store.name` in every delivery. Another courier's delivery, a store's own and one that does not exist
 * are the same 404 `not_found`.
 */
#[Group('RIZQIM courier', 'RIZQIM kuryeri: smena, yetkazishlar, sinxronlash.')]
class FleetDeliveryController extends Controller
{
    use ApiResponse;

    /**
     * Yetkazishlar: the courier's deliveries
     *
     * As GET /courier/deliveries (`scope`, `from`, `to`, `cursor`). The days of the history are Tashkent's.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetShapes::DELIVERIES . '}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved', type: CourierShapes::ERROR)]
    public function index(CourierDeliveriesRequest $request, FleetDeliveries $deliveries): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($request->input('scope') === DeliveryScope::HISTORY->value) {
            ConditionalGet::skip($request);
            $after = null;
            if ($request->filled('cursor') && ($after = $deliveries->cursor((string) $request->input('cursor'))) === null) {
                throw ValidationException::withMessages(['cursor' => "Sahifa belgisi noto'g'ri."]);
            }
            [$from, $to] = CourierDeliveriesRequest::days($request->input('from'), $request->input('to'), StoreTimezone::of(null));
            $page = $deliveries->past($user, $from, $to->copy()->addDay(), $after);

            return $this->success(['deliveries' => $page['deliveries'], 'rev' => null, 'next_cursor' => $page['next_cursor']], 'OK');
        }

        // Before the rows it covers: a write in between makes the app read once more, never once too few
        $rev = app(ChangeRevision::class)->user((int) $user->id);

        return $this->success(['deliveries' => $deliveries->listed($user), 'rev' => $rev, 'next_cursor' => null], 'OK');
    }

    /** Yetkazish: one delivery, as GET /courier/deliveries/{uuid}. */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetShapes::DELIVERY . '}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    public function show(Request $request, string $uuid, FleetDeliveries $deliveries): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success($deliveries->one($user, $uuid), 'OK');
    }

    /** Qabul qilish: accept an offer, as POST /courier/deliveries/{uuid}/accept. */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::ACCEPTED . '}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'offer_expired, not_assigned', type: CourierShapes::ERROR)]
    public function accept(Request $request, string $uuid, FleetDeliveries $deliveries, FleetAssignments $assignments): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $delivery = $assignments->accept($deliveries->answered($user, $uuid), $user);

        return $this->success(['state' => $delivery->state->value, 'version' => $delivery->version], 'OK');
    }

    /** Rad etish: decline an offer or an accepted order before the pickup, as POST /courier/deliveries/{uuid}/decline. */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: object}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'already_picked_up, not_assigned', type: CourierShapes::ERROR)]
    public function decline(CourierDeclineRequest $request, string $uuid, FleetDeliveries $deliveries, FleetAssignments $assignments): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $note = $request->input('note');
        $assignments->decline($deliveries->answered($user, $uuid), $user, DeclineReason::from((string) $request->input('reason')), is_string($note) && trim($note) !== '' ? $note : null);

        return $this->success(new \stdClass(), 'OK');
    }

    /**
     * Sinxronlash: send delivery actions
     *
     * As POST /courier/sync: picked_up, arrived, delivered (with `code` where the delivery's `confirmation` asks), failed,
     * returned, of one or many stores in one batch. An op of a delivery that never was the caller's is `not_assigned`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetShapes::SYNC . '}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved, device_mismatch, device_invalid', type: CourierShapes::ERROR_TAKEOVER)]
    public function sync(CourierSyncRequest $request, FleetSync $sync, FleetShifts $shifts): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $device = CourierDevice::of($user, (string) $request->input('device_uuid'));
        $shift = $shifts->open((int) $user->id);
        if ($shift !== null && $shift->device_id !== (int) $device->id) {
            throw CourierRefusal::deviceMismatch();
        }
        $results = $sync->apply($user, $device, array_values((array) $request->validated('ops')), Carbon::parse((string) $request->input('sent_at')));

        return $this->success(['results' => $results, 'rev' => app(ChangeRevision::class)->user((int) $user->id), 'server_time' => now()->toJSON()], 'OK');
    }
}
