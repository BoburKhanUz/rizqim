<?php

/*
| Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.3): the staff's side of the courier app: who is on shift, the store's
| deliveries, what a courier's sync left to decide, the courier settings. Required from routes/api.php inside its /v1
| prefix group. The contract of K1-S0 (fixtures: packages/api-spec/fixtures/courier/dispatch.*), built by K1-S2
| (App\Domain\Courier\Staff).
|
| /dispatch/*, not /owner/couriers/*: a manager and the Mini App use them as well as the panel. Who: a staff login of
| a store with the `courier_app` flag (403 `courier_app_off`) holding the route's permission (403, as on every staff
| route), never a till's PIN session (`not-staff-session`: 403 `staff_session_not_allowed`; the tills' own courier routes
| are K2's /pos/courier-cash/*). The second permission of a body (`decision: cancel` needs orders.cancel;
| `result: lost` and `override_limit` need courier_cash.manage, a K2 permission) is the handler's check. Store and
| branch scoping in the handlers (another store's delivery: 404; a branch-bound caller: their branch only).
|
| Every write needs an Idempotency-Key (`idempotency.required`: 400 `idempotency_key_required`). A write on a delivery
| answers `{uuid, state, version}` only (the stored answer of the key holds nothing of the customer) and may send the
| `version` it saw (409 `version_conflict`). A refusal's `data` is always an object (`courier.envelope`); a malformed
| {uuid} or {id} (18 digits at most) is a 404 `not_found` in the envelope (bootstrap/app.php).
|
| /dispatch/cash*: wave K2 (docs/PHASE7_K2_PLAN.md 2.2), built by K2-S3; the till's half is /pos/courier-cash*
| (routes/api_pos_billing.php). K3 fills `position` of /dispatch/couriers/live.
*/

use App\Domain\Courier\Http\Controllers\DispatchCashController;
use App\Domain\Courier\Http\Controllers\DispatchCourierController;
use App\Domain\Courier\Http\Controllers\DispatchDeliveryController;
use App\Domain\Courier\Http\Controllers\DispatchEarningsController;
use App\Domain\Courier\Http\Controllers\DispatchIssueController;
use App\Domain\Courier\Http\Controllers\DispatchSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['courier.envelope', 'auth:sanctum', 'not-staff-session', 'staff.store', 'tenant', 'feature:courier_app', 'throttle:api'])->prefix('dispatch')->group(function () {
    Route::middleware('permission:orders.assign_courier')->group(function () {
        Route::get('/couriers/live', [DispatchCourierController::class, 'live']);
        Route::post('/couriers/{id}/shift/end', [DispatchCourierController::class, 'endShift'])->where('id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.shift_end');

        Route::get('/deliveries', [DispatchDeliveryController::class, 'index']);
        Route::post('/deliveries/{uuid}/reassign', [DispatchDeliveryController::class, 'reassign'])->whereUuid('uuid')->middleware('idempotency.required:dispatch.reassign');
        Route::post('/deliveries/{uuid}/pickup', [DispatchDeliveryController::class, 'pickup'])->whereUuid('uuid')->middleware('idempotency.required:dispatch.pickup');
        Route::post('/deliveries/{uuid}/release', [DispatchDeliveryController::class, 'release'])->whereUuid('uuid')->middleware('idempotency.required:dispatch.release');
        Route::post('/deliveries/{uuid}/override-confirm', [DispatchDeliveryController::class, 'overrideConfirm'])->whereUuid('uuid')->middleware('idempotency.required:dispatch.override_confirm');
        Route::post('/deliveries/{uuid}/returned', [DispatchDeliveryController::class, 'returned'])->whereUuid('uuid')->middleware('idempotency.required:dispatch.returned');
    });

    // retry: orders.assign_courier; cancel: orders.cancel (the handler checks the decision's own one)
    Route::post('/deliveries/{uuid}/resolve-failure', [DispatchDeliveryController::class, 'resolveFailure'])->whereUuid('uuid')
        ->middleware(['permission:orders.assign_courier,orders.cancel', 'idempotency.required:dispatch.resolve_failure']);

    Route::middleware('permission:orders.cancel')->group(function () {
        Route::get('/issues', [DispatchIssueController::class, 'index']);
        Route::post('/issues/{uuid}/resolve', [DispatchIssueController::class, 'resolve'])->whereUuid('uuid')->middleware('idempotency.required:dispatch.issue_resolve');
    });

    // K2: the couriers' cash without a till
    Route::middleware('permission:courier_cash.manage')->prefix('cash')->group(function () {
        Route::get('/', [DispatchCashController::class, 'index']);
        Route::get('/{courier_id}/entries', [DispatchCashController::class, 'entries'])->where('courier_id', '[0-9]{1,18}');
        Route::post('/{courier_id}/receive', [DispatchCashController::class, 'receive'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.cash_receive');
        Route::post('/{courier_id}/payout', [DispatchCashController::class, 'payout'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.cash_payout');
        Route::post('/{courier_id}/non-cash', [DispatchCashController::class, 'nonCash'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.cash_non_cash');
        Route::post('/{courier_id}/shortage', [DispatchCashController::class, 'shortage'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.cash_shortage');
        Route::post('/{courier_id}/charge', [DispatchCashController::class, 'charge'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.cash_charge');
    });

    // What the couriers earned, that the store has paid it, and that it has not after all
    Route::middleware('permission:courier_cash.manage')->prefix('earnings')->group(function () {
        Route::get('/', [DispatchEarningsController::class, 'index']);
        Route::post('/{courier_id}/paid', [DispatchEarningsController::class, 'paid'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.earnings_paid');
        Route::post('/{courier_id}/unpaid', [DispatchEarningsController::class, 'unpaid'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.earnings_unpaid');
    });

    Route::middleware('permission:staff.manage')->group(function () {
        Route::put('/cash/{courier_id}/limit', [DispatchCashController::class, 'limit'])->where('courier_id', '[0-9]{1,18}')->middleware('idempotency.required:dispatch.cash_limit');
        Route::get('/settings', [DispatchSettingsController::class, 'show']);
        Route::put('/settings', [DispatchSettingsController::class, 'update'])->middleware('idempotency.required:dispatch.settings');
    });
});
