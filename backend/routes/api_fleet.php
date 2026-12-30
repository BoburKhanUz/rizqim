<?php

/*
| Stage 2 of docs/PHASE8_COURIERS_PLAN.md: RIZQIM's own couriers, people without a store who carry the orders of any store that
| were paid online. Required from routes/api.php inside its /v1 prefix group; contract: docs/FLEET_API.md.
|
| `fleet.enter` comes before everything (bootstrap/app.php): 404 while config('fleet.enabled') is off (unless food is still out: FleetWall::finishes), else the whole request
| runs with every store shut (TenantContext::closed()). A handler opens the one store of the delivery it found among the
| caller's own. The token of a RIZQIM courier opens these routes and its own session's, no other (Fleet\FleetWall): a route added
| here needs nothing, a route of a store must never be added here.
|
| `fleet.courier`: the caller is a RIZQIM courier, not blocked and approved (`:new`: not looked at yet as well).
*/

use App\Domain\Fleet\Http\Controllers\FleetCourierController;
use App\Domain\Fleet\Http\Controllers\FleetDeliveryController;
use App\Http\Middleware\ConditionalGet;
use Illuminate\Support\Facades\Route;

Route::middleware(['fleet.enter', 'courier.envelope', 'auth:sanctum', 'not-staff-session', 'throttle:courier'])->prefix('fleet/courier')->group(function () {
    Route::get('/me', [FleetCourierController::class, 'me'])->middleware(['fleet.courier:new', ConditionalGet::using('user', 120)]);

    Route::middleware('fleet.courier')->group(function () {
        Route::post('/shift/start', [FleetCourierController::class, 'shiftStart'])->middleware('idempotency.required:fleet.shift_start');
        Route::post('/shift/end', [FleetCourierController::class, 'shiftEnd'])->middleware('idempotency.required:fleet.shift_end');

        Route::get('/deliveries', [FleetDeliveryController::class, 'index'])->middleware(ConditionalGet::using('user', 120));
        Route::get('/deliveries/{uuid}', [FleetDeliveryController::class, 'show'])->whereUuid('uuid');
        Route::post('/deliveries/{uuid}/accept', [FleetDeliveryController::class, 'accept'])->whereUuid('uuid')->middleware('idempotency.required:fleet.accept');
        Route::post('/deliveries/{uuid}/decline', [FleetDeliveryController::class, 'decline'])->whereUuid('uuid')->middleware('idempotency.required:fleet.decline');

        // Read when its page opens, not polled: no ETag
        Route::get('/earnings', [FleetCourierController::class, 'earnings']);

        Route::post('/sync', [FleetDeliveryController::class, 'sync']);
    });
});
