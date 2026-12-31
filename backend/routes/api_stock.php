<?php

/*
| Wave A2 (ombor daftari, docs/STOCK.md): the stock pages: balances of a branch, the ledger's movements, stock-in
| ("kirim") with its void, and the shifts' shopping expenses a receipt may be entered from. Required from
| routes/api.php inside its /v1 prefix group. On every plan and in every format: no pos.module, no plan.feature, no
| billing lock. The web panel and the Mini App login only (not-staff-session: never a PIN session of a till).
|
| NOT behind role:owner,manager, unlike the costing pages: the owner may grant stock.view / stock.manage to any role
| (owner decisions 1 and 2, 23.12.2026), so a cook may read "guruch 12 kg" and enter what was brought. Reading:
| stock.view or stock.manage; stock-in, void and the expenses list: stock.manage. A so'm figure is another matter:
| the controllers put one into an answer only for the owner or a manager who holds costs.view or costs.manage
| (App\Domain\Pos\Stock\StockView::seesMoney). Store and branch scoping in the controllers (another store's receipt:
| 404; another branch for a branch-bound caller: 403).
|
| Wave A3 (nazorat): thresholds, write-offs, the waste report and the no-recipe list ride the same two permissions
| (thresholds and writing off: stock.manage). The count pages are their own: stock.count or stock.adjust lets one in
| (stock.count may be granted to any role, and alone it is a BLIND count: the controller gives such a caller no
| expected quantity, no difference, no balance and no so'm). The APPROVER's routes (send a count back, review, post,
| variance, void a write-off) are behind role:owner,manager on top of permission:stock.adjust: a stray override row
| must never let a floor role approve. Cancelling a count is in the counters' group (one's own draft); cancelling as
| an approver is checked in the controller by the same role and permission.
|
| imports: a receipt from a photo of its paper (docs/STOCK_PHOTO.md), behind stock.manage as entering one by hand; another
| store's or branch's import: 404.
*/

use App\Domain\StockPhoto\EnsureStockPhoto;
use App\Http\Controllers\Api\V1\Management\Stock\StockControlController;
use App\Http\Controllers\Api\V1\Management\Stock\StockController;
use App\Http\Controllers\Api\V1\Management\Stock\StockCountController;
use App\Http\Controllers\Api\V1\Management\Stock\StockImportController;
use App\Http\Controllers\Api\V1\Management\Stock\StockReceiptController;
use App\Http\Controllers\Api\V1\Management\Stock\StockWriteoffController;
use App\Http\Middleware\EnsureIdempotency;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'staff.store', 'tenant', 'throttle:api', 'not-staff-session'])->prefix('owner/stock')->group(function () {
    Route::middleware('permission:stock.view,stock.manage')->group(function () {
        Route::get('/balances', [StockController::class, 'balances']);
        Route::get('/movements', [StockController::class, 'movements']);
        Route::get('/receipts', [StockReceiptController::class, 'index']);
        Route::get('/receipts/{uuid}', [StockReceiptController::class, 'show'])->whereUuid('uuid');
        Route::get('/writeoffs', [StockWriteoffController::class, 'index']);
        Route::get('/waste', [StockControlController::class, 'waste']);
    });

    Route::middleware('permission:stock.manage')->group(function () {
        Route::post('/receipts', [StockReceiptController::class, 'store']);
        Route::post('/receipts/{uuid}/void', [StockReceiptController::class, 'void'])->whereUuid('uuid');
        Route::get('/purchases', [StockReceiptController::class, 'purchases']);
        Route::put('/thresholds', [StockControlController::class, 'thresholds']);
        Route::post('/writeoffs', [StockWriteoffController::class, 'store']);
    });

    // A receipt from a photo of its paper (docs/STOCK_PHOTO.md): off (403 stock_photo_off) until the server's switch, the
    // reader and the store's flag are all on
    Route::middleware(['permission:stock.manage', EnsureStockPhoto::class])->prefix('imports')->where(['id' => RowId::ROUTE_PATTERN, 'n' => '[1-4]'])->group(function () {
        // Every photo costs money to read: not while the subscription is locked. A receipt by hand is open as ever
        Route::post('/', [StockImportController::class, 'store'])->middleware(['throttle:10,1,stock-photos', 'billing.unlocked', EnsureIdempotency::class . ':owner.stock_imports.store,optional']);
        Route::get('/open', [StockImportController::class, 'open']);
        Route::get('/{id}', [StockImportController::class, 'show']);
        Route::get('/{id}/photos/{n}', [StockImportController::class, 'photo']);
        Route::post('/{id}/photos/{n}', [StockImportController::class, 'replacePhoto'])->middleware(['throttle:10,1,stock-photos', 'billing.unlocked']);
        Route::delete('/{id}/photos/{n}', [StockImportController::class, 'removePhoto']);
        Route::post('/{id}/apply', [StockImportController::class, 'apply']);
        Route::delete('/{id}', [StockImportController::class, 'destroy']);
    });

    // Also for those who read the profit report (the controller lets the cost permissions count for the owner and a manager only)
    Route::get('/no-recipe', [StockControlController::class, 'noRecipe'])->middleware('permission:stock.view,stock.manage,costs.view,costs.manage');

    Route::middleware('permission:stock.count,stock.adjust')->group(function () {
        Route::get('/counts', [StockCountController::class, 'index']);
        Route::post('/counts', [StockCountController::class, 'store']);
        Route::get('/counts/{uuid}', [StockCountController::class, 'show'])->whereUuid('uuid');
        Route::put('/counts/{uuid}/lines', [StockCountController::class, 'lines'])->whereUuid('uuid');
        Route::post('/counts/{uuid}/submit', [StockCountController::class, 'submit'])->whereUuid('uuid');
        Route::post('/counts/{uuid}/cancel', [StockCountController::class, 'cancel'])->whereUuid('uuid');
    });

    Route::middleware(['role:owner,manager', 'permission:stock.adjust'])->group(function () {
        Route::post('/counts/{uuid}/reopen', [StockCountController::class, 'reopen'])->whereUuid('uuid');
        Route::get('/counts/{uuid}/review', [StockCountController::class, 'review'])->whereUuid('uuid');
        Route::post('/counts/{uuid}/post', [StockCountController::class, 'post'])->whereUuid('uuid');
        Route::get('/counts/{uuid}/variance', [StockCountController::class, 'variance'])->whereUuid('uuid');
        Route::post('/writeoffs/{uuid}/void', [StockWriteoffController::class, 'void'])->whereUuid('uuid');
    });
});
