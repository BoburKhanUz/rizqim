<?php

/*
| Phase 8, waves H0 and H1 (docs/PHASE8_PLAN.md 6.2): the alarm of a new order: the partner's mobile app (/staff/alerts*,
| /me/order-alert-*) and the "seen" of a till or a kitchen display (/pos/order-alerts/*). Required from routes/api.php
| inside its /v1 prefix group. The contract: packages/api-spec/fixtures/partner/ (README.md there).
|
| Who: a staff login of a store that has the `partner_app` flag (403 `partner_app_off`). The app's own routes are never
| for a staff PIN session on a terminal (403 `staff_session_not_allowed`); a terminal has the /pos route. Reading the
| alerts and answering one needs orders.manage; what a person does to their own phone or their own alarms needs no
| permission of its own.
|
| No Idempotency-Key in the app's routes: each may be sent twice and changes nothing the second time, so nothing of an
| answer is kept in idempotency_keys. The /pos route takes an optional one, as every change of a till does (its answer
| names the order and a staff member, never the customer). GET /staff/alerts is a conditional GET on the branch's revision (RevisionMap:
| order_alerts). /staff and /pos are the tills' php-fpm pool on purpose (nginx.conf), /me the ordinary one.
*/

use App\Domain\Partner\Http\Controllers\MyOrderAlertController;
use App\Domain\Partner\Http\Controllers\OrderAlertController;
use App\Domain\Partner\Http\Controllers\PartnerAppController;
use App\Domain\Partner\Http\Controllers\PartnerOrderController;
use App\Domain\Partner\Http\Controllers\PosOrderAlertController;
use App\Http\Middleware\ConditionalGet;
use App\Http\Middleware\EnsureIdempotency;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

Route::middleware(['partner.envelope', 'auth:sanctum', 'not-staff-session', 'staff.store', 'tenant', 'feature:partner_app', 'throttle:api'])->group(function () {
    Route::get('/staff/alerts', [OrderAlertController::class, 'index'])->middleware(['permission:orders.manage', ConditionalGet::using('branch', 120)]);
    Route::post('/staff/alerts/test', [OrderAlertController::class, 'test'])->middleware('throttle:partner-alert-test');
    Route::post('/staff/alerts/test/confirm', [OrderAlertController::class, 'confirmTest']);
    Route::post('/staff/alerts/receipts', [OrderAlertController::class, 'receipts']);
    Route::post('/staff/alerts/{id}/ack', [OrderAlertController::class, 'ack'])->where('id', RowId::ROUTE_PATTERN)->middleware('permission:orders.manage');
    Route::post('/staff/alerts/{id}/mute', [OrderAlertController::class, 'mute'])->where('id', RowId::ROUTE_PATTERN);

    // Wave H1: the app's start (the owner and the managers: 403 `role_not_supported`), and what a cancellation would do
    Route::get('/staff/app/bootstrap', [PartnerAppController::class, 'bootstrap']);
    Route::get('/staff/orders/{uuid}/cancel-preview', [PartnerOrderController::class, 'cancelPreview'])->whereUuid('uuid')->middleware('permission:orders.cancel');

    Route::get('/me/order-alert-subscriptions', [MyOrderAlertController::class, 'subscriptions']);
    Route::put('/me/order-alert-subscriptions', [MyOrderAlertController::class, 'updateSubscriptions']);
    Route::put('/me/order-alert-away', [MyOrderAlertController::class, 'away']);
});

Route::middleware(['partner.envelope', 'auth:sanctum', 'staff.store', 'tenant', 'feature:partner_app', 'throttle:api'])->prefix('pos')->group(function () {
    Route::post('/order-alerts/{order_uuid}/ack', [PosOrderAlertController::class, 'ack'])->whereUuid('order_uuid')
        ->middleware(['permission:orders.manage,kitchen.manage', EnsureIdempotency::class . ':pos.order_alerts.ack,optional']);
});
