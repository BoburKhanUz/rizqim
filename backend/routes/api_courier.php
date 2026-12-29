<?php

/*
| Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.2): the courier app's own routes. Required from routes/api.php inside its
| /v1 prefix group. The frozen contract of K1-S0 (fixtures: packages/api-spec/fixtures/courier/courier.*), built by
| K1-S1.
|
| Who: a staff login (a personal Sanctum token of the courier app, the Mini App or the panel) of a store that has the
| `courier_app` flag (403 `courier_app_off`) and who may deliver: a holder of deliveries.manage or
| orders.assign_courier (`courier.access`: 403 `not_courier`), so an owner or manager standing in as a courier gets
| the same answers. Not a till's PIN session (`not-staff-session`: 403 `staff_session_not_allowed`). 120 requests a
| minute per caller (throttle:courier). A courier reads and moves their own deliveries only (the handlers: another
| courier's is 404).
|
| Every write but POST /courier/sync needs an Idempotency-Key (`idempotency.required`: 400
| `idempotency_key_required`; checked after the flag and the gate, see bootstrap/app.php). Sync carries an op_id per
| action instead. GET /courier/me and GET /courier/deliveries are conditional GETs on the caller's revision
| (RevisionMap: deliveries and courier_shifts touch the courier's `user` scope).
|
| A refusal's `data` is always an object (`courier.envelope`: `{}` when there is nothing to say), and a malformed
| {uuid} is a 404 `not_found` in the envelope (bootstrap/app.php).
|
| K3: every request is a sign of life of the phone (`courier.heard`), and the start of a shift hands out the token of its
| positions (`courier.ingest-token`, outside the Idempotency-Key check: a token is never kept in a table).
|
| /courier/cash and /courier/earnings: wave K2 (docs/PHASE7_K2_PLAN.md 2.2), built by K2-S3 and K2-S4.
|
| /courier/locations (K3) stands apart: no session, no store and no flag, only the ingest token of an open shift
| (`courier.ingest`: 401 `ingest_invalid`). It must stay so: its php-fpm pool (`geo`) opens no PostgreSQL connection,
| so nothing that reads the database may be put on it, `throttle:` neither (it writes the shared Redis; nginx limits).
*/

use App\Domain\Courier\Http\Controllers\CourierCashController;
use App\Domain\Courier\Http\Controllers\CourierController;
use App\Domain\Courier\Http\Controllers\CourierDeliveryController;
use App\Domain\Courier\Http\Controllers\CourierLocationController;
use App\Domain\Courier\Http\Controllers\CourierSyncController;
use App\Domain\Courier\Http\Middleware\RestoreShiftKey;
use App\Http\Middleware\ConditionalGet;
use Illuminate\Support\Facades\Route;

Route::middleware(['courier.envelope', 'auth:sanctum', 'not-staff-session', 'staff.store', 'tenant', 'feature:courier_app', 'courier.access', 'throttle:courier', 'courier.heard'])->prefix('courier')->group(function () {
    Route::get('/me', [CourierController::class, 'me'])->middleware([RestoreShiftKey::class, ConditionalGet::using('user', 120)]);
    Route::post('/shift/start', [CourierController::class, 'shiftStart'])->middleware(['courier.ingest-token', 'idempotency.required:courier.shift_start']);
    Route::post('/shift/end', [CourierController::class, 'shiftEnd'])->middleware('idempotency.required:courier.shift_end');

    Route::get('/deliveries', [CourierDeliveryController::class, 'index'])->middleware(ConditionalGet::using('user', 120));
    Route::get('/deliveries/{uuid}', [CourierDeliveryController::class, 'show'])->whereUuid('uuid');
    Route::post('/deliveries/{uuid}/accept', [CourierDeliveryController::class, 'accept'])->whereUuid('uuid')->middleware('idempotency.required:courier.accept');
    Route::post('/deliveries/{uuid}/decline', [CourierDeliveryController::class, 'decline'])->whereUuid('uuid')->middleware('idempotency.required:courier.decline');

    Route::post('/sync', [CourierSyncController::class, 'sync']);

    Route::get('/cash', [CourierCashController::class, 'cash']);
    Route::get('/earnings', [CourierCashController::class, 'earnings']);
});

Route::post('/courier/locations', [CourierLocationController::class, 'store'])->middleware(['courier.envelope', 'courier.ingest', 'courier.locations-body']);
