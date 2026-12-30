<?php

use App\Http\Controllers\Api\V1\Admin\AdminPosDeviceController;
use App\Http\Controllers\Api\V1\Admin\AdminPosFiscalController;
use App\Http\Controllers\Api\V1\Admin\AdminPosFiscalManualController;
use App\Http\Controllers\Api\V1\Admin\AdminPosInvoiceController;
use App\Http\Controllers\Api\V1\Admin\AdminPosOfdController;
use App\Http\Controllers\Api\V1\Admin\AdminPosOverviewController;
use App\Http\Controllers\Api\V1\Admin\AdminPosReleaseController;
use App\Http\Controllers\Api\V1\Admin\AdminPosShiftController;
use App\Http\Controllers\Api\V1\Admin\AdminPosSyncErrorController;
use App\Http\Controllers\Api\V1\Admin\AdminPosSyncImportController;
use App\Http\Middleware\EnsureRefusedWaysOut;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

// P4-24: POS va obunalar. Loaded from routes/api_admin.php inside the auth:admin group (prefix /api/v1/admin, names
// admin.*). The subscription list, the store subscription panel and the tariff catalog are P4-21's billing API
// (routes/api_admin_billing.php); this file adds what is missing: the invoices across stores, devices, shifts, fiscal
// receipts and offline sync errors.
// Reads: admin.subscriptions.manage or admin.finance.view for invoices, admin.devices.view for the rest. Writes: a
// step-up (admin.recent) and a `reason`; invoices admin.finance.manage, the rest admin.stores.manage. The route name is
// the audit action.
Route::prefix('pos')->name('pos.')->group(function () {
    Route::get('/overview', [AdminPosOverviewController::class, 'index'])
        ->middleware('admin.can:subscriptions.manage,finance.view,devices.view')
        ->name('overview');

    Route::middleware('admin.can:subscriptions.manage,finance.view')->group(function () {
        Route::get('/invoices', [AdminPosInvoiceController::class, 'index'])->name('invoices');
        Route::get('/invoices/{uuid}', [AdminPosInvoiceController::class, 'show'])->whereUuid('uuid')->name('invoice');
    });

    Route::middleware(['admin.can:finance.manage', 'admin.recent'])->group(function () {
        Route::post('/invoices/{uuid}/paid', [AdminPosInvoiceController::class, 'markPaid'])->whereUuid('uuid')->name('invoice_paid');
        Route::post('/invoices/{uuid}/void', [AdminPosInvoiceController::class, 'void'])->whereUuid('uuid')->name('invoice_voided');
    });

    Route::middleware('admin.can:devices.view')->group(function () {
        Route::get('/devices', [AdminPosDeviceController::class, 'index'])->name('devices');
        Route::get('/devices/{uuid}', [AdminPosDeviceController::class, 'show'])->whereUuid('uuid')->name('device');
        Route::get('/shifts', [AdminPosShiftController::class, 'index'])->name('shifts');
        Route::get('/shifts/{uuid}', [AdminPosShiftController::class, 'show'])->whereUuid('uuid')->name('shift');
        Route::get('/fiscal-receipts', [AdminPosFiscalController::class, 'index'])->name('fiscal_receipts');
        Route::get('/fiscal-receipts/{uuid}', [AdminPosFiscalController::class, 'show'])->whereUuid('uuid')->name('fiscal_receipt');
        Route::get('/sync-errors', [AdminPosSyncErrorController::class, 'index'])->name('sync_errors');
        Route::get('/sync-errors/{opId}', [AdminPosSyncErrorController::class, 'show'])->whereUuid('opId')->name('sync_error');
        // Wave M5 S5-a: the registry of POS app releases (read)
        Route::get('/releases', [AdminPosReleaseController::class, 'index'])->name('releases');
        Route::get('/releases/{uuid}', [AdminPosReleaseController::class, 'show'])->whereUuid('uuid')->name('release');
        // Wave F (step D): RIZQIM's own OFD marketplace receipts (docs/OPERATIONS.md section 43) — read
        Route::get('/ofd/overview', [AdminPosOfdController::class, 'overview'])->name('ofd_overview');
        Route::get('/ofd/stores', [AdminPosOfdController::class, 'stores'])->name('ofd_stores');
        Route::get('/ofd/stores/{id}', [AdminPosOfdController::class, 'store'])->where('id', RowId::ROUTE_PATTERN)->name('ofd_store');
        Route::get('/ofd/receipts', [AdminPosOfdController::class, 'receipts'])->name('ofd_receipts');
        Route::get('/ofd/sales', [AdminPosOfdController::class, 'sales'])->name('ofd_sales');
        Route::get('/ofd/daily-reports', [AdminPosOfdController::class, 'dailyReports'])->name('ofd_daily_reports');
    });

    // The photo of a receipt made on another device: for who may mark one (a read: no step-up). 404 with the flag off
    Route::get('/fiscal-receipts/{uuid}/manual/photo', [AdminPosFiscalManualController::class, 'photo'])->whereUuid('uuid')
        ->middleware(['admin.can:stores.manage', EnsureRefusedWaysOut::class])->name('fiscal_receipt_photo');

    Route::middleware(['admin.can:stores.manage', 'admin.recent'])->group(function () {
        Route::post('/devices/{uuid}/revoke', [AdminPosDeviceController::class, 'revoke'])->whereUuid('uuid')->name('device_revoked');
        Route::post('/fiscal-receipts/{uuid}/retry', [AdminPosFiscalController::class, 'retry'])->whereUuid('uuid')->name('fiscal_receipt_retried');
        // 404 while config('fiscal.refused_ways_out') is off
        Route::post('/fiscal-receipts/{uuid}/manual', [AdminPosFiscalManualController::class, 'store'])->whereUuid('uuid')->middleware([EnsureRefusedWaysOut::class, 'idempotency.required:admin.pos.fiscal_manual'])->name('fiscal_receipt_marked');
        Route::post('/sync-errors/{opId}/resolve', [AdminPosSyncErrorController::class, 'resolve'])->whereUuid('opId')->name('sync_error_resolved');
        // Wave M5 S4-b: a till's rescue file imported for any store (docs/OPERATIONS.md, the rescue runbook)
        Route::post('/sync-import', [AdminPosSyncImportController::class, 'store'])->name('sync_imported');
        // Wave M5 S5-a: publishing a POS app version, changing it, withdrawing it (RIZQIM team only, owner answer 9)
        Route::post('/releases', [AdminPosReleaseController::class, 'store'])->name('release_created');
        Route::patch('/releases/{uuid}', [AdminPosReleaseController::class, 'update'])->whereUuid('uuid')->name('release_updated');
        Route::post('/releases/{uuid}/withdraw', [AdminPosReleaseController::class, 'withdraw'])->whereUuid('uuid')->name('release_withdrawn');
        Route::post('/releases/{uuid}/restore', [AdminPosReleaseController::class, 'restore'])->whereUuid('uuid')->name('release_restored');
        Route::delete('/releases/{uuid}', [AdminPosReleaseController::class, 'destroy'])->whereUuid('uuid')->name('release_deleted');
        // Wave F (step D): a store's OFD switch, the komitent confirmation, a live check, a retry and a rebuild
        Route::post('/ofd/stores/{id}/check', [AdminPosOfdController::class, 'check'])->where('id', RowId::ROUTE_PATTERN)->name('ofd_store_checked');
        Route::post('/ofd/stores/{id}/switch', [AdminPosOfdController::class, 'switch'])->where('id', RowId::ROUTE_PATTERN)->name('ofd_store_switched');
        Route::post('/ofd/stores/{id}/komitent', [AdminPosOfdController::class, 'komitent'])->where('id', RowId::ROUTE_PATTERN)->name('ofd_komitent_confirmed');
        Route::post('/ofd/receipts/{uuid}/retry', [AdminPosOfdController::class, 'retry'])->whereUuid('uuid')->name('ofd_receipt_retried');
        Route::post('/ofd/sales/{paymentId}/rebuild', [AdminPosOfdController::class, 'rebuild'])->where('paymentId', RowId::ROUTE_PATTERN)->name('ofd_sale_rebuilt');
        // Review S2: the refund receipt of a cancelled order whose money went back by hand (Click, Payme)
        Route::post('/ofd/sales/{paymentId}/manual-refund', [AdminPosOfdController::class, 'manualRefund'])->where('paymentId', RowId::ROUTE_PATTERN)->name('ofd_manual_refund_receipted');
    });
});
