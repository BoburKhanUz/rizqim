<?php

/*
| P3-11: fiscal settings, readiness and the receipts list for the partner web panel (docs/API.md "Fiskal cheklar").
| Required from routes/api.php inside its /v1 prefix group. Store and branch scoping live in the controllers.
*/

use App\Http\Controllers\Api\V1\Fiscal\FiscalManualMarkController;
use App\Http\Controllers\Api\V1\Fiscal\FiscalRebuildPreviewController;
use App\Http\Controllers\Api\V1\Fiscal\FiscalReceiptController;
use App\Http\Controllers\Api\V1\Fiscal\FiscalSettingsController;
use App\Http\Controllers\Api\V1\Fiscal\OfdMarketplaceCardController;
use App\Http\Controllers\Api\V1\Fiscal\UzQrSettingsController;
use App\Http\Middleware\EnsureRefusedWaysOut;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'staff.store', 'tenant', 'throttle:api'])->group(function () {
    // Receipts: read by finance.view or reports.view (a branch-bound caller or a terminal PIN session: their branch)
    Route::get('/owner/fiscal/receipts', [FiscalReceiptController::class, 'index'])->middleware('permission:finance.view,reports.view');
    Route::get('/owner/fiscal/receipts/{uuid}', [FiscalReceiptController::class, 'show'])->whereUuid('uuid')->middleware('permission:finance.view,reports.view');

    // What still blocks fiscal selling (products and charges without MXIK)
    Route::get('/owner/fiscal/readiness', [FiscalSettingsController::class, 'readiness'])->middleware('permission:menu.view,settings.manage');

    // Wave F (step D): the store's read-only card about RIZQIM's own marketplace receipts (the caller's store only)
    Route::get('/owner/fiscal/ofd-marketplace', [OfdMarketplaceCardController::class, 'show'])->middleware('permission:menu.view,settings.manage');

    // The ways out of a refused receipt (404 while config('fiscal.refused_ways_out') is off): the receipt was made on
    // another device. The owner, or a manager for their branch; never from a staff PIN session on a terminal
    Route::post('/owner/fiscal/receipts/{uuid}/manual', [FiscalManualMarkController::class, 'store'])->whereUuid('uuid')
        ->middleware(['not-staff-session', 'permission:pos.refund', EnsureRefusedWaysOut::class, 'idempotency.required:owner.fiscal.receipts.manual']);
    Route::get('/owner/fiscal/receipts/{uuid}/manual/photo', [FiscalManualMarkController::class, 'photo'])->whereUuid('uuid')
        ->middleware(['not-staff-session', 'permission:pos.refund', EnsureRefusedWaysOut::class]);

    // Settings and retries: never from a staff PIN session on a terminal
    Route::middleware(['not-staff-session', 'permission:settings.manage'])->group(function () {
        Route::get('/owner/fiscal/settings', [FiscalSettingsController::class, 'show']);
        Route::put('/owner/fiscal/settings', [FiscalSettingsController::class, 'update']);
        Route::post('/owner/fiscal/receipts/{uuid}/retry', [FiscalReceiptController::class, 'retry'])->whereUuid('uuid');
        Route::get('/owner/fiscal/receipts/{uuid}/rebuild-preview', [FiscalRebuildPreviewController::class, 'show'])->whereUuid('uuid')->middleware(EnsureRefusedWaysOut::class);

        // Wave P: the UzQR credentials (each till's own API key, write-only; the store's STIR)
        Route::get('/owner/fiscal/uzqr', [UzQrSettingsController::class, 'index']);
        Route::put('/owner/fiscal/uzqr/tills/{uuid}', [UzQrSettingsController::class, 'updateTill'])->whereUuid('uuid');
    });
});
