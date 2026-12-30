<?php

/*
| P3-18: bills, split, payments, refunds, shifts with X/Z and manager approvals for the till (a normal staff sign-in
| or a staff PIN session on a paired terminal; docs/API.md "Schyot, to'lov va smena"). Required from routes/api.php
| inside its /v1 prefix group. Store and branch scoping live in the controllers (PosBillingController); every change
| takes an Idempotency-Key (required) and, on an order, its version.
*/

use App\Domain\Courier\Http\Controllers\PosCourierCashController;
use App\Http\Controllers\Api\V1\PosBilling\PosApprovalController;
use App\Http\Controllers\Api\V1\PosBilling\PosBillController;
use App\Http\Controllers\Api\V1\PosBilling\PosBillFiscalManualController;
use App\Http\Controllers\Api\V1\PosBilling\PosFiscalReceiptController;
use App\Http\Controllers\Api\V1\PosBilling\PosOrderRefundController;
use App\Http\Controllers\Api\V1\PosBilling\PosRefundController;
use App\Http\Controllers\Api\V1\PosBilling\PosShiftController;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureRefusedWaysOut;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'staff.store', 'tenant', 'throttle:api'])->prefix('pos')->group(function () {
    $idempotent = fn (string $scope) => EnsureIdempotency::class . ':' . $scope;

    // A manager's PIN on the terminal: a one-time approval for one permission (the PIN lockout applies)
    Route::post('/approvals', [PosApprovalController::class, 'store'])->middleware(['throttle:pos-approvals', $idempotent('pos.approvals') . ',optional']);

    // Bills: making and splitting, printing ("NUSXA" on a copy), payments, receipts, closing
    Route::get('/orders/{uuid}/bills', [PosBillController::class, 'index'])->whereUuid('uuid')->middleware(['permission:orders.view', \App\Http\Middleware\ConditionalGet::using('order', 120)]);
    Route::post('/orders/{uuid}/bills', [PosBillController::class, 'store'])->whereUuid('uuid')->middleware(['permission:orders.manage,pos.take_payment', $idempotent('pos.bills.create')]);
    Route::post('/bills/{uuid}/print', [PosBillController::class, 'print'])->whereUuid('uuid')->middleware(['permission:orders.manage,pos.take_payment', $idempotent('pos.bills.print')]);
    // P6 stage A: the waiter app asks the till to print a bill again (pos.reprint_bill or a manager's approval token, checked in the service)
    Route::post('/bills/{uuid}/print-request', [PosBillController::class, 'printRequest'])->whereUuid('uuid')->middleware(['permission:orders.manage,pos.take_payment', $idempotent('pos.bills.print_request')]);
    Route::middleware('permission:pos.take_payment')->group(function () use ($idempotent) {
        Route::post('/bills/{uuid}/payments', [PosBillController::class, 'pay'])->whereUuid('uuid')->middleware($idempotent('pos.bills.pay'));
        Route::post('/bills/{uuid}/fiscal-retry', [PosBillController::class, 'fiscalRetry'])->whereUuid('uuid')->middleware($idempotent('pos.bills.fiscal_retry') . ',optional');
        // P3-26: a receipt as registered, to print it at the till (the cashier has no finance.view)
        Route::get('/fiscal-receipts/{uuid}', [PosFiscalReceiptController::class, 'show'])->whereUuid('uuid');
        Route::post('/orders/{uuid}/close', [PosBillController::class, 'close'])->whereUuid('uuid')->middleware($idempotent('pos.orders.close'));
    });

    // A receipt made on another device, marked by hand (404 while config('fiscal.refused_ways_out') is off): pos.refund,
    // or a manager's token
    Route::post('/bills/{uuid}/fiscal-manual', [PosBillFiscalManualController::class, 'store'])->whereUuid('uuid')->middleware(['permission:pos.take_payment,pos.refund', EnsureRefusedWaysOut::class, $idempotent('pos.bills.fiscal_manual')]);

    // Review L (LH 3): a payment moved to the type it was really made with; pos.refund, or a manager's token
    Route::post('/payments/{uuid}/tender', [\App\Http\Controllers\Api\V1\PosBilling\PosPaymentTenderController::class, 'store'])->whereUuid('uuid')->middleware(['permission:pos.take_payment,pos.refund', $idempotent('pos.payments.tender')]);
    // Refunds: pos.refund, or a manager's approval token (checked in the service)
    Route::post('/refunds', [PosRefundController::class, 'store'])->middleware(['permission:pos.take_payment,pos.refund', $idempotent('pos.refunds')]);

    // L wave: the cash of marketplace orders the store gives back, from the open shift (as a cash movement by hand:
    // pos.cash_in_out, or a manager's approval token for it, checked in the service)
    Route::middleware('permission:pos.cash_in_out,pos.open_shift,pos.close_shift')->group(function () use ($idempotent) {
        Route::get('/order-refunds', [PosOrderRefundController::class, 'index']);
        Route::post('/order-refunds/{uuid}/pay', [PosOrderRefundController::class, 'pay'])->whereUuid('uuid')->middleware($idempotent('pos.order_refunds.pay'));
    });

    // Shifts, the cash drawer, X and Z
    Route::post('/shifts', [PosShiftController::class, 'store'])->middleware(['permission:pos.open_shift', $idempotent('pos.shifts.open')]);
    // Review P3-35: reports.view reads it too (an owner's or manager's summary, read-only, branch-scoped)
    Route::get('/shifts/current', [PosShiftController::class, 'current'])->middleware('permission:pos.open_shift,pos.close_shift,pos.take_payment,reports.view');
    Route::middleware('permission:pos.close_shift,reports.view')->group(function () {
        Route::get('/shifts', [PosShiftController::class, 'index']);
        Route::get('/shifts/{uuid}', [PosShiftController::class, 'show'])->whereUuid('uuid');
        Route::get('/shifts/{uuid}/x-report', [PosShiftController::class, 'xReport'])->whereUuid('uuid');
    });
    // pos.cash_in_out, or a manager's approval token for it (checked in the service)
    Route::post('/shifts/{uuid}/cash-movements', [PosShiftController::class, 'cashMovement'])->whereUuid('uuid')->middleware(['permission:pos.cash_in_out,pos.open_shift,pos.close_shift', $idempotent('pos.shifts.cash')]);
    Route::post('/shifts/{uuid}/close', [PosShiftController::class, 'close'])->whereUuid('uuid')->middleware(['permission:pos.close_shift', $idempotent('pos.shifts.close')]);
    // Wave L: an opening sum typed wrong; orders.cancel or a manager's approval token for it (checked in the service)
    Route::put('/shifts/{uuid}/opening', [PosShiftController::class, 'correctOpening'])->whereUuid('uuid')->middleware(['permission:pos.open_shift', $idempotent('pos.shifts.opening')]);
    // P6-16: the bank terminal's day total of the shift, compared with its card money (never needed to close it)
    Route::put('/shifts/{uuid}/bank-report', [\App\Http\Controllers\Api\V1\PosBilling\PosBankTerminalController::class, 'update'])->whereUuid('uuid')
        ->middleware(['permission:pos.close_shift', 'pos.module:terminal_card_flow', $idempotent('pos.shifts.bank_report')]);
});

// Phase 7, K2 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash at the till, in a store with the courier app (403
// `courier_app_off`). A group of its own: nothing above asks for the flag
Route::middleware(['auth:sanctum', 'staff.store', 'tenant', 'feature:courier_app', 'throttle:api'])->prefix('pos')->group(function () {
    $idempotent = fn (string $scope) => EnsureIdempotency::class . ':' . $scope;

    // As a cash movement by hand: pos.cash_in_out, or a manager's approval token for it (checked in the service)
    Route::middleware('permission:pos.cash_in_out,pos.open_shift,pos.close_shift')->group(function () use ($idempotent) {
        Route::get('/courier-cash', [PosCourierCashController::class, 'index']);
        Route::post('/courier-cash/{courier_id}/receive', [PosCourierCashController::class, 'receive'])->where('courier_id', '[0-9]{1,18}')->middleware($idempotent('pos.courier_cash.receive'));
        Route::post('/courier-cash/{courier_id}/payout', [PosCourierCashController::class, 'payout'])->where('courier_id', '[0-9]{1,18}')->middleware($idempotent('pos.courier_cash.payout'));
    });
    Route::get('/shifts/{uuid}/courier-cash', [PosCourierCashController::class, 'shiftSummary'])->whereUuid('uuid')->middleware('permission:pos.close_shift,reports.view');
});

// Review P6 hardware/LAN (C2): the till's catch-up of the waiters' bill print requests with its own token (it prints
// them while its screen is locked too); App\Domain\Pos\Billing\BillPrintInbox
Route::middleware(['auth:device', 'tenant', 'throttle:pos-sync'])->prefix('pos/bill-print-requests')->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\V1\PosBilling\PosBillPrintRequestController::class, 'index']);
    Route::post('/{requestId}/printed', [\App\Http\Controllers\Api\V1\PosBilling\PosBillPrintRequestController::class, 'printed'])->whereUuid('requestId')
        ->middleware(EnsureIdempotency::class . ':pos.bill_print_requests.printed,optional');
});
