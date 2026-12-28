<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Alerts\AlertPhones;
use App\Domain\Partner\Alerts\AlertSound;
use App\Domain\Partner\Alerts\AlertSource;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\App\AppBootstrap;
use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Http\Requests\AlertDeviceRequest;
use App\Domain\Partner\Http\Requests\AlertReceiptsRequest;
use App\Domain\Partner\Http\Requests\OrderAlertsRequest;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ConditionalGet;
use App\Models\Branch;
use App\Models\User;
use App\Services\Order\StaffOrderScope;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 8, wave H0 (docs/PHASE8_PLAN.md 4, 6.2): the alarm of a new order, as the partner's mobile app (and the web
 * panel and the Mini App, for the list and "seen") uses it. Fixtures: `alerts.*`.
 *
 * Never from a staff PIN session on a terminal (403 `staff_session_not_allowed`): a till answers through
 * POST /pos/order-alerts/{order_uuid}/ack. Another store's alert, or another branch's for a branch-bound caller, is
 * 404 `not_found`. No Idempotency-Key anywhere: every request here may be sent twice.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class OrderAlertController extends Controller
{
    /**
     * Ochiq signallar: the alerts that ring now
     *
     * `ring`: whether the caller's open app sounds for the alarm, by the rule of the pushes: their choice for the branch
     * (`off`, `escalation` before the second step) and "not at work" are false, so is a phone that muted this alert;
     * nobody else's phone may sound: true all the same. False never hides an alarm: it stays on the list, without a
     * sound. True counts from `phone_ring_at` on. A mode, a colleague's phone or a step of the escalation changes it, with
     * a new ETag; `alert.opened` comes again when the second step begins.
     *
     * State `ringing` only, the oldest first; the caller's branches, or `branch_id` alone (404 `not_found`: not a branch
     * of the caller's). `kind` accept: the order waits for a decision (POST /staff/orders/{uuid}/status); seen: paid
     * online, somebody must see it (POST /staff/alerts/{id}/ack). Conditional: send the last ETag in If-None-Match. 403
     * `role_not_supported`: asked from the partner app by a cashier or a waiter, whose app it is not (GET
     * /staff/app/bootstrap refuses them too); from the web panel and the Mini App they read it by orders.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ALERTS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, role_not_supported, or no orders.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    public function index(OrderAlertsRequest $request): JsonResponse
    {
        $user = $request->user();
        if (AppBootstrap::refuses($user)) {
            return PartnerAnswer::roleNotSupported();
        }
        $branchId = $request->validated('branch_id');
        $scope = app(StaffOrderScope::class);
        if ($branchId !== null) {
            $branch = Branch::query()->where('store_id', $user->store_id)->find((int) $branchId);
            if ($branch === null || !$scope->allowsBranch($user, Permission::ORDERS_MANAGE, $branch)) {
                return PartnerAnswer::refuse(404, 'not_found', 'Filial topilmadi.');
            }
        }
        $branchIds = $scope->branchIds($user);
        $alerts = OrderAlert::query()->ringing()->with('order')
            ->where('store_id', $user->store_id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', (int) $branchId))
            ->orderBy('started_at')->orderBy('id')->get()
            ->filter(fn (OrderAlert $alert) => $alert->order !== null);
        $device = data_get($user->currentAccessToken(), 'device_id');
        [$rings, $until] = app(AlertSound::class)->of($user, $device !== null ? (int) $device : null, $alerts->toBase());
        if ($until !== null) {
            ConditionalGet::validUntil(request(), $until); // the middleware's request: a form request is a copy with attributes of its own
        }

        return PartnerAnswer::ok([
            'alerts' => $alerts->map(fn (OrderAlert $alert) => PartnerAnswer::alert($alert, $alert->order, $rings[(int) $alert->id] ?? true))->values()->all(),
            'server_time' => PartnerTime::iso(now()),
        ]);
    }

    /**
     * Ko'rdim: answer an alert of kind `seen`
     *
     * No body. Every phone goes quiet. Already answered: 200 with who did it first, nothing changes. `expired`: the
     * late answer is written, the state stays. `void`: 200, nothing is written (the `ack_*` fields are null). 422
     * `decision_required`: kind `accept` that nobody decided yet; only accepting or rejecting the order answers it.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ACK . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no orders.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(422, 'decision_required', type: PartnerShapes::ERROR)]
    public function ack(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $alert = $this->find($user, $id);
        if ($alert === null) {
            return PartnerAnswer::noSuchAlert();
        }
        $alert = app(OrderAlerts::class)->see((int) $alert->id, $user, AlertSource::of($request));

        return $alert !== null ? PartnerAnswer::ok(PartnerAnswer::ack($alert, $alert->order()->firstOrFail())) : PartnerAnswer::decisionRequired();
    }

    /**
     * Ovozni o'chirish: no more rings of this alert on this phone
     *
     * The other phones ring on and the escalation goes on. Works before the phone's first ring too, and on an alert
     * that is closed (nothing changes). `data` is an empty object. 403 `device_mismatch`: not an active phone of the
     * caller's with the partner app.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: object}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, device_mismatch', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    public function mute(AlertDeviceRequest $request, string $id): JsonResponse
    {
        $user = $request->user();
        $phones = app(AlertPhones::class);
        $phone = $phones->own($user, (string) $request->validated('device_uuid'));
        if ($phone === null) {
            return PartnerAnswer::notYourPhone();
        }
        $alert = $this->find($user, $id);
        if ($alert === null) {
            return PartnerAnswer::noSuchAlert();
        }
        $phones->mute($alert, $phone, $user);

        return PartnerAnswer::ok();
    }

    /**
     * Signalni sinash: a test alarm on the caller's own phones
     *
     * No body. Sent 15 seconds later, so that the person can lock the phone. `devices`: how many phones it goes to; 0:
     * none has a push token. Six an hour per person (429, Retry-After).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::TEST . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(429, 'More than six tests in an hour', type: PartnerShapes::ERROR_EMPTY)]
    public function test(Request $request): JsonResponse
    {
        [$at, $devices] = app(AlertPhones::class)->test($request->user());

        return PartnerAnswer::ok(['send_at' => PartnerTime::iso($at), 'devices' => $devices]);
    }

    /**
     * Eshitdim: the test alarm was heard on this phone
     *
     * The phone counts as ready from now on. 403 `device_mismatch`: not an active phone of the caller's with the
     * partner app.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::READY . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, device_mismatch', type: PartnerShapes::ERROR)]
    public function confirmTest(AlertDeviceRequest $request): JsonResponse
    {
        $phones = app(AlertPhones::class);
        $phone = $phones->own($request->user(), (string) $request->validated('device_uuid'));

        return $phone !== null ? PartnerAnswer::ok(['alert_ready_at' => PartnerTime::iso($phones->confirm($phone))]) : PartnerAnswer::notYourPhone();
    }

    /**
     * Qabul jurnali: which rings this phone got
     *
     * For measuring, and `channel_enabled`: false marks the phone as not ready, true takes that mark away. At most 50
     * items, none is allowed. An item of an alert the server does not know, or of a ring this phone was never sent, is
     * skipped; the same item again changes nothing (the first report of a ring stays). `server_time`: from it the phone
     * works out how far its own clock is off. 403 `device_mismatch`: not an active phone of the caller's with the
     * partner app.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::SERVER_TIME . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, device_mismatch', type: PartnerShapes::ERROR)]
    public function receipts(AlertReceiptsRequest $request): JsonResponse
    {
        $user = $request->user();
        $phones = app(AlertPhones::class);
        $phone = $phones->own($user, (string) $request->validated('device_uuid'));
        if ($phone === null) {
            return PartnerAnswer::notYourPhone();
        }
        $phones->receipts($user, $phone, $request->boolean('channel_enabled'), $request->validated('items'));

        return PartnerAnswer::ok(['server_time' => PartnerTime::iso(now())]);
    }

    /** An alert of the caller's store and branches; null: 404. */
    private function find(User $user, string $id): ?OrderAlert
    {
        $branchIds = app(StaffOrderScope::class)->branchIds($user);

        return OrderAlert::query()->where('store_id', $user->store_id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->find((int) $id);
    }
}
