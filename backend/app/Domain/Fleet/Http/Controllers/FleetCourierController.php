<?php

namespace App\Domain\Fleet\Http\Controllers;

use App\Domain\Courier\Earnings\CourierEarnings;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\EndShiftWithCash;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Enums\OfferMode;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\OldApp;
use App\Domain\Courier\Http\Requests\CourierDeliveriesRequest;
use App\Domain\Courier\Http\Requests\CourierEarningsRequest;
use App\Domain\Courier\Http\Requests\CourierShiftStartRequest;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Shifts\CourierDevice;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\FleetEarnings;
use App\Domain\Fleet\FleetShifts;
use App\Domain\Fleet\Http\FleetShapes;
use App\Domain\Fleet\Models\FleetShift;
use App\Domain\Pos\Releases\AppReleaseState;
use App\Domain\Pos\Releases\AppVersion;
use App\Domain\Pos\Releases\PosAppReleases;
use App\Domain\Realtime\ChangeRevision;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\User;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stage 2 of docs/PHASE8_COURIERS_PLAN.md: a RIZQIM courier's own state and shift. The answers have the shape of /courier/*
 * (CourierController), so that one app reads both; what differs is in docs/FLEET_API.md.
 *
 * Every /fleet/courier/* route: 404 `not_found` while RIZQIM's couriers are switched off; 401 for a blocked courier; 403
 * `not_courier` for any other account; 403 `fleet_not_approved` until RIZQIM has approved them (but for GET me). A write needs
 * an Idempotency-Key. Switched off or blocked with food in hand: that delivery is finished (GET me, deliveries, sync, shift/end),
 * the other routes are 404.
 */
#[Group('RIZQIM courier', 'RIZQIM kuryeri: smena, yetkazishlar, sinxronlash.')]
class FleetCourierController extends Controller
{
    use ApiResponse;

    /** `courier.kind`: whose courier the account is (the store's own answer has no such key) */
    public const KIND = 'fleet';

    /**
     * Men: the courier, their shift and RIZQIM's settings
     *
     * GET /courier/me for a courier without a store: `courier.store` and `courier.branch` are null, `courier.kind` is `fleet`
     * and `courier.state` new | approved. `ingest`, `gps` and `cash` are null: they are not tracked and never take cash. Conditional:
     * send the last ETag in If-None-Match.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetShapes::ME . '}')]
    #[ApiDocResponse(403, 'not_courier', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found: switched off', type: CourierShapes::ERROR)]
    #[ApiDocResponse(426, 'app_outdated', type: CourierShapes::ERROR_OUTDATED)]
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deviceId = CourierDevice::idOf($user);
        $device = $deviceId !== null ? Device::query()->find($deviceId) : null;
        if (($outdated = OldApp::refusal($request, $device, $user)) !== null) {
            return $outdated;
        }

        $rev = app(ChangeRevision::class)->user((int) $user->id);
        $shift = app(FleetShifts::class)->open((int) $user->id);
        $release = $device !== null ? app(PosAppReleases::class)->forTerminal($device, null, null, $request->header(AppVersion::HEADER)) : null;
        $settings = CourierSettings::ofFleet();

        return $this->success([
            'courier' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'phone' => $user->phone,
                'store' => null,
                'branch' => null,
                'permissions' => [Permission::DELIVERIES_MANAGE->value],
                'kind' => self::KIND,
                'state' => app(FleetCouriers::class)->state((int) $user->id)?->value,
            ],
            'shift' => $shift !== null ? $this->present($shift, $deviceId) : null,
            'ingest' => null,
            'settings' => [
                'offer_mode' => OfferMode::OFFER->value,
                'offer_timeout_s' => $settings->offer_timeout_s,
                'decline_enabled' => $settings->decline_enabled,
                'decline_reasons' => array_map(fn (DeclineReason $reason) => $reason->value, DeclineReason::choices()),
                // Each delivery says its own: the store of the order decides
                'confirmation' => ConfirmationMode::NONE->value,
                'fail_reasons' => array_map(fn (FailReason $reason) => $reason->value, FailReason::cases()),
                'fail_wait_s' => $settings->fail_wait_s,
                'fail_return_after_s' => $settings->fail_return_after_s,
                'arrival_radius_m' => $settings->arrival_radius_m,
                'max_active' => $settings->max_active,
                'tracking_required' => false,
                'end_shift_with_cash' => EndShiftWithCash::WARN->value,
                'pay_mode' => $settings->pay_mode->value,
            ],
            'gps' => null,
            'cash' => null,
            'release' => [
                'state' => $release['state'] ?? AppReleaseState::OK->value,
                'latest' => $release['latest'] ?? null,
                'url' => $release['url'] ?? null,
            ],
            'server_time' => now()->toJSON(),
            'rev' => $rev,
        ], 'OK');
    }

    /**
     * Smenani boshlash: start the shift
     *
     * As POST /courier/shift/start. Refused besides: 409 `store_shift_open`: the same person's shift at a store is open (their
     * other account).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetShapes::SHIFT_START . '}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved, device_invalid', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'shift_on_other_device, store_shift_open', type: CourierShapes::ERROR_TAKEOVER)]
    #[ApiDocResponse(426, 'app_outdated', type: CourierShapes::ERROR_OUTDATED)]
    public function shiftStart(CourierShiftStartRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $device = CourierDevice::of($user, (string) $request->input('device_uuid'));
        if (($outdated = OldApp::refusal($request, $device, $user)) !== null) {
            return $outdated;
        }
        if ($request->input('notifications_enabled') !== null && !$request->boolean('notifications_enabled')) {
            throw CourierRefusal::notificationsRequired();
        }
        $shift = app(FleetShifts::class)->start($user, $device, $request->boolean('takeover'));

        return $this->success(['shift' => $this->present($shift, (int) $device->id), 'ingest' => null, 'gps' => null], 'OK');
    }

    /**
     * Smenani tugatish: end the shift
     *
     * As POST /courier/shift/end: what was not picked up goes back to its store; 409 `active_deliveries` while food is with the
     * courier.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SHIFT_END . '}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'active_deliveries', type: CourierShapes::ERROR_DELIVERIES)]
    public function shiftEnd(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(['shift' => $this->present(app(FleetShifts::class)->end($user), CourierDevice::idOf($user))], 'OK');
    }

    /**
     * Daromadim: what the courier earned
     *
     * The shape of GET /courier/earnings, of all stores together: the days `from`..`to` in Tashkent (left out: the last 30; 90 at
     * most: 422), `total` and `days[].amount` with the trips that ended without a hand-over, `deliveries` without them. A day
     * is here when something was earned on it. `cash_collected` is always "0.00". Besides: `paid` and `unpaid`, what of `total` RIZQIM
     * has transferred to the courier and what it has not yet (it pays once a week).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetShapes::EARNINGS . '}')]
    #[ApiDocResponse(403, 'not_courier, fleet_not_approved', type: CourierShapes::ERROR)]
    public function earnings(CourierEarningsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$from, $to] = CourierDeliveriesRequest::days($request->input('from'), $request->input('to'), CourierEarnings::TIMEZONE);

        return $this->success(app(FleetEarnings::class)->between((int) $user->id, $from, $to), 'OK');
    }

    /**
     * @return array{uuid: string, state: string, started_at: string|null, ended_at: string|null, end_reason: string|null, needs_reassign: bool, this_device: bool}
     */
    private function present(FleetShift $shift, ?int $deviceId): array
    {
        return [
            'uuid' => (string) $shift->uuid,
            'state' => $shift->state()->value,
            'started_at' => $shift->started_at->toJSON(),
            'ended_at' => $shift->ended_at?->toJSON(),
            'end_reason' => $shift->end_reason?->value,
            'needs_reassign' => false,
            'this_device' => $deviceId !== null && $shift->device_id === $deviceId,
        ];
    }
}
