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
*/

use App\Http\Controllers\Api\V1\Management\Stock\StockController;
use App\Http\Controllers\Api\V1\Management\Stock\StockReceiptController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'staff.store', 'tenant', 'throttle:api', 'not-staff-session'])->prefix('owner/stock')->group(function () {
    Route::middleware('permission:stock.view,stock.manage')->group(function () {
        Route::get('/balances', [StockController::class, 'balances']);
        Route::get('/movements', [StockController::class, 'movements']);
        Route::get('/receipts', [StockReceiptController::class, 'index']);
        Route::get('/receipts/{uuid}', [StockReceiptController::class, 'show'])->whereUuid('uuid');
    });

    Route::middleware('permission:stock.manage')->group(function () {
        Route::post('/receipts', [StockReceiptController::class, 'store']);
        Route::post('/receipts/{uuid}/void', [StockReceiptController::class, 'void'])->whereUuid('uuid');
        Route::get('/purchases', [StockReceiptController::class, 'purchases']);
    });
});
