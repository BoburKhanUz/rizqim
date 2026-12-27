<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\CourierSyncRequest;
use App\Domain\Courier\Shifts\CourierDevice;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Sync\CourierSync;
use App\Domain\Realtime\ChangeRevision;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.2, Z7, Z8): the delivery actions of the courier app, online and queued.
 * Contract: K1-S0 (fixtures `courier.sync*`, one per result status and per reject reason); behaviour: K1-S1.
 */
#[Group('Courier app', 'Kuryer ilovasi: smena, yetkazishlar, sinxronlash (Phase 7).')]
class CourierSyncController extends Controller
{
    use ApiResponse;

    /**
     * Sinxronlash: send delivery actions
     *
     * The only way the app changes a delivery after the accept: picked_up, arrived, delivered, failed, returned, one
     * or many, in the order they happened. Always 200 for a well-formed batch from the shift's device; `results[]`
     * answers every op in the order sent:
     *
     * - `applied`: done. `duplicate`: already done, by this `op_id` or by another client (the Mini App, staff): reads
     *   as done.
     * - `rejected`: final for this `op_id` (a refused code, code lock or cash limit is decided once more when the op
     *   comes back with `offline: true`), with `reason`: not_assigned, order_canceled, not_ready, invalid_state,
     *   too_old, cash_limit (`data.due`), confirmation_required, code_invalid (`data.attempts_left`), code_locked,
     *   cash_required, wait_required (`data.wait_s`). To try again the app makes a new `op_id`.
     * - `retry`: a passing failure, nothing stored: send the same `op_id` again. The later ops of that delivery in
     *   the batch come back `retry` unapplied; other deliveries go on.
     *
     * An `op_id` sent again answers what was stored for it, `data` included. `server_time` is the server's clock
     * when it answered: the app works its own skew out of it (there is no clock_skew status).
     *
     * `delivery`: the delivery as it is now, or null when it is no longer the caller's (and for `retry`). An op sent
     * with `offline: true` is never refused for a wrong or a missing code or for the cash limit: it is applied and marked
     * for the staff (`flags.disputed`); online a missing code is `confirmation_required`. No Idempotency-Key: the
     * `op_id` is the key. An `op_id` that another courier of the store has used is `not_assigned`: never their stored
     * answer.
     *
     * The device. `device_uuid` must be the device of the caller's token: 403 `device_invalid` (the app signs in again).
     * While the caller's shift is open on another device: 403 `device_mismatch` with `takeover: true` (the app offers
     * POST /courier/shift/start with `takeover: true` and sends the same batch after it). Either way nothing is applied
     * and the app keeps its queue. No open shift is needed: a queue sent after the shift ended, or by a courier who
     * works without one, is applied to every delivery that is or was the caller's.
     *
     * 422: a malformed batch, nothing is applied. 413 `payload_too_large`: over 64 KB (nginx).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SYNC . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier, device_mismatch, device_invalid', type: CourierShapes::ERROR_TAKEOVER)]
    public function sync(CourierSyncRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $device = CourierDevice::of($user, (string) $request->input('device_uuid'));
        $shift = app(CourierShifts::class)->open((int) $user->id, (int) $user->store_id);
        if ($shift !== null && $shift->device_id !== (int) $device->id) {
            throw CourierRefusal::deviceMismatch();
        }

        $results = app(CourierSync::class)->apply($user, $device, array_values((array) $request->validated('ops')), Carbon::parse((string) $request->input('sent_at')));

        return $this->success([
            'results' => $results,
            // After the ops: the app's own changes are not news to it
            'rev' => app(ChangeRevision::class)->user((int) $user->id),
            'server_time' => now()->toJSON(),
        ], 'OK');
    }
}
