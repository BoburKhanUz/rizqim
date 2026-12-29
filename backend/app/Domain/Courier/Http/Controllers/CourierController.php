<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Enums\OfferMode;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\CourierShiftStartRequest;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Shifts\CourierDevice;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Courier\Tracking\IngestToken;
use App\Domain\Pos\Releases\AppReleaseState;
use App\Domain\Pos\Releases\AppVersion;
use App\Domain\Pos\Releases\PosAppReleases;
use App\Domain\Realtime\ChangeRevision;
use App\Enums\DeviceApp;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ConditionalGet;
use App\Models\Device;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.2): the courier's own state and shift. Contract: K1-S0 (routes, bodies,
 * shapes, fixtures `courier.me*`, `courier.shift_*`); behaviour: K1-S1.
 *
 * Every /courier/* route: a staff login of a store with the `courier_app` flag (403 `courier_app_off`) who may
 * deliver (403 `not_courier`), 120 requests a minute. A write needs an Idempotency-Key (400
 * `idempotency_key_required`).
 */
#[Group('Courier app', 'Kuryer ilovasi: smena, yetkazishlar, sinxronlash (Phase 7).')]
class CourierController extends Controller
{
    use ApiResponse;

    /**
     * Men: the courier, their shift and the store's settings
     *
     * What the app reads first and after every reconnect. `shift`: the open shift or null; `this_device: false`: it is
     * open on another phone (or on this one before a reinstall): this one works after a takeover
     * (POST /courier/shift/start with `takeover: true`). `settings`: what the app
     * needs of the store's courier settings (`decline_reasons` and `fail_reasons` are codes; the app holds the texts).
     * `cash`: what the courier owes the store (`balance`, below zero: the store owes them), the cash worth of the food they carry
     * (`held`) and their limit; null while the server keeps no courier's cash. `ingest` (the token of
     * POST /courier/locations) and `gps` (how often to look and to send) are null while the store's couriers are not tracked, and `ingest` off shift: the app then tracks nothing. `release`: `state` ok | update_available |
     * update_required with the latest version and its download address. `rev`: the caller's revision (the same one
     * GET /courier/deliveries carries). Conditional: send the last ETag in If-None-Match. `server_time`: when this
     * answer was made; a 304 brings none and the app keeps the last one, so the clock skew is worked out of the answer
     * of POST /courier/sync, which is never conditional.
     *
     * 426 `app_outdated` (`current`, `minimum`, `url`, `courier`: whose token it is) when the app is below the minimum version: only here, on
     * sign-in and on POST /courier/shift/start, never on sync or the lists.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::ME . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    #[ApiDocResponse(426, 'app_outdated', type: CourierShapes::ERROR_OUTDATED)]
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deviceId = CourierDevice::idOf($user);
        $device = $deviceId !== null ? Device::query()->find($deviceId) : null;
        if (($outdated = $this->outdated($request, $device)) !== null) {
            return $outdated;
        }

        // The settings and the permissions are the store's; both tokens are read before what they cover
        $storeId = (int) $user->store_id;
        ConditionalGet::depends($request, 'store', $storeId);
        $rev = app(ChangeRevision::class)->user((int) $user->id);

        $shifts = app(CourierShifts::class);
        $shift = $shifts->open((int) $user->id, $storeId);
        if ($shift !== null && $deviceId !== null && $shift->device_id === $deviceId) {
            // Redis lost it, or its day ran out: the shift goes on (a 304 does the same: RestoreShiftKey)
            $shifts->keepKey($shift, $deviceId);
        }
        $release = $device !== null ? app(PosAppReleases::class)->forTerminal($device, null, null, $request->header(AppVersion::HEADER)) : null;
        $settings = CourierSettings::forStore($storeId);

        return $this->success([
            'courier' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'phone' => $user->phone,
                'store' => ['id' => $storeId, 'name' => (string) $user->store?->name],
                'branch' => $user->branch !== null ? ['id' => (int) $user->branch->id, 'name' => (string) $user->branch->name] : null,
                'permissions' => array_map(fn (Permission $permission) => $permission->value, app(PermissionService::class)->permissionsFor($user)),
            ],
            'shift' => $shift !== null ? $this->present($shift, $deviceId) : null,
            'ingest' => $shift !== null ? IngestToken::forPhone($shift, $deviceId) : null,
            'settings' => [
                'offer_mode' => $settings->offer_mode->value,
                'offer_timeout_s' => $settings->offer_timeout_s,
                'decline_enabled' => $settings->decline_enabled,
                'decline_reasons' => array_map(fn (DeclineReason $reason) => $reason->value, DeclineReason::choices()),
                'confirmation' => app(DeliveryConfirmation::class)->mode($storeId)->value,
                'fail_reasons' => array_map(fn (FailReason $reason) => $reason->value, FailReason::cases()),
                'fail_wait_s' => $settings->fail_wait_s,
                'fail_return_after_s' => $settings->fail_return_after_s,
                'arrival_radius_m' => $settings->arrival_radius_m,
                'max_active' => $settings->max_active,
                'tracking_required' => $settings->tracking_required,
                'end_shift_with_cash' => $settings->end_shift_with_cash->value,
                'pay_mode' => $settings->pay_mode->value,
            ],
            'gps' => Gps::enabledFor($storeId) ? Gps::rules($settings) : null,
            'cash' => app(CourierCashBook::class)->summary($storeId, (int) $user->id),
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
     * Opens the courier's shift on this device (`device_uuid`). Already open on this device: the same answer. Open
     * on another device: 409 `shift_on_other_device` with `takeover: true`; sent again with `takeover: true` (a new
     * Idempotency-Key) the shift moves here and the other device is signed out of it. `ingest` and `gps`: as in
     * GET /courier/me.
     *
     * Refusals (ShiftStartRefusal): 422 `notifications_required` (only when the app says `notifications_enabled: false`
     * and the store offers deliveries; left out = unknown, not refused); 422 `tracking_required` (only when the app says
     * `location_enabled: false`, the store's couriers are tracked and it requires it); 426
     * `app_outdated`. A blocked account is a 401 here as on every route.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SHIFT_START . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'shift_on_other_device', type: CourierShapes::ERROR_TAKEOVER)]
    #[ApiDocResponse(426, 'app_outdated', type: CourierShapes::ERROR_OUTDATED)]
    public function shiftStart(CourierShiftStartRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $device = CourierDevice::of($user, (string) $request->input('device_uuid'));
        if (($outdated = $this->outdated($request, $device)) !== null) {
            return $outdated;
        }
        if ($request->has('notifications_enabled') && $request->input('notifications_enabled') !== null && !$request->boolean('notifications_enabled')
            && CourierSettings::forStore((int) $user->store_id)->offer_mode === OfferMode::OFFER) {
            throw CourierRefusal::notificationsRequired();
        }
        // Null: an app that does not say (before K3), never refused
        $located = $request->input('location_enabled') !== null ? $request->boolean('location_enabled') : null;
        $tracked = Gps::enabledFor((int) $user->store_id);
        if ($located === false && $tracked && CourierSettings::forStore((int) $user->store_id)->tracking_required) {
            throw CourierRefusal::trackingRequired();
        }

        $shift = app(CourierShifts::class)->start($user, $device, $request->boolean('takeover'), $located);

        // `ingest` is put in by HandOutIngest: this answer is kept in PostgreSQL for a repeat, and a token is not
        return $this->success([
            'shift' => $this->present($shift, (int) $device->id),
            'ingest' => null,
            'gps' => $tracked ? Gps::rules(CourierSettings::forStore((int) $user->store_id)) : null,
        ], 'OK');
    }

    /**
     * 426 of an app below the registry's minimum. The version the request carries wins over the stored one, which the
     * guard refreshes at most once a minute.
     */
    private function outdated(Request $request, ?Device $device): ?JsonResponse
    {
        $refusal = app(PosAppReleases::class)->pairingRefusal(DeviceApp::COURIER->value, $device?->platform, $request->header(AppVersion::HEADER) ?? $device?->app_version);

        if ($refusal === null) {
            return null;
        }
        /** @var User $user */
        $user = $request->user();

        // Whose token it is: this app cannot read `me` any more, and sends the actions that wait in it only for their owner
        return $this->error("Ilova eskirgan. Yangi versiyani o'rnating.", $refusal + ['courier' => ['id' => (int) $user->id, 'store_id' => (int) $user->store_id]], 426);
    }

    /**
     * Smenani tugatish: end the shift
     *
     * No body. Already ended: the same answer. 409 `active_deliveries` while a delivery is on the way (picked up, at
     * the customer, or failed and not brought back): `deliveries[]` names them (`uuid`, `order_code`, `state`).
     * Offers and accepted orders that were not picked up go back to the store. 409 `cash_in_hand` (`balance`): K2,
     * only when the store set end_shift_with_cash to block.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SHIFT_END . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'active_deliveries, cash_in_hand', type: CourierShapes::ERROR_DELIVERIES)]
    public function shiftEnd(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $shifts = app(CourierShifts::class);
        $shift = $shifts->open((int) $user->id, (int) $user->store_id) ?? $shifts->last((int) $user->id, (int) $user->store_id) ?? throw CourierRefusal::noShift();

        return $this->success(['shift' => $this->present($shifts->end($shift, CourierShiftEndReason::MANUAL, $user), CourierDevice::idOf($user))], 'OK');
    }

    /**
     * @return array{uuid: string, state: string, started_at: string|null, ended_at: string|null, end_reason: string|null, needs_reassign: bool, this_device: bool}
     */
    private function present(CourierShift $shift, ?int $deviceId): array
    {
        return [
            'uuid' => (string) $shift->uuid,
            'state' => $shift->state()->value,
            'started_at' => $shift->started_at->toJSON(),
            'ended_at' => $shift->ended_at?->toJSON(),
            'end_reason' => $shift->end_reason?->value,
            'needs_reassign' => $shift->needs_reassign,
            'this_device' => $deviceId !== null && $shift->device_id === $deviceId,
        ];
    }
}
