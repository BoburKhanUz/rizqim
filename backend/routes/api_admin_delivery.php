<?php

use App\Http\Controllers\Api\V1\Admin\AdminDeliveryController;
use App\Http\Controllers\Api\V1\Admin\AdminDeliveryCourierController;
use App\Http\Controllers\Api\V1\Admin\AdminDeliveryPayoutController;
use App\Http\Controllers\Api\V1\Admin\AdminDeliveryZoneController;
use App\Http\Middleware\EnsureIdempotency;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

// PHASE8 2D: Yetkazish, RIZQIM's own couriers. Loaded from routes/api_admin.php inside the auth:admin group (prefix
// /api/v1/admin, names admin.*). `fleet.admin`: 404 while FLEET_ENABLED is off; the payouts stay reachable while anything was ever
// earned. Reads need admin.delivery.view (the payouts, what others earn: admin.finance.view or admin.payouts.approve), couriers, zones and tariffs
// admin.couriers.manage, payouts admin.payouts.approve; every write a step-up (admin.recent). The route name is the audit action,
// but for what App\Domain\Fleet records itself (fleet.courier_*, fleet_zone.*, fleet_tariff.saved).

Route::prefix('delivery')->name('delivery.')->group(function () {
    Route::middleware(['fleet.admin', 'admin.can:delivery.view'])->group(function () {
        Route::get('/today', [AdminDeliveryController::class, 'today'])->name('today');
        Route::get('/couriers', [AdminDeliveryCourierController::class, 'index'])->name('couriers');
        Route::get('/couriers/{id}', [AdminDeliveryCourierController::class, 'show'])->where('id', RowId::ROUTE_PATTERN)->name('couriers.courier');
        Route::get('/zones', [AdminDeliveryZoneController::class, 'index'])->name('zones');
    });

    Route::middleware(['fleet.admin', 'admin.can:couriers.manage', 'admin.recent'])->group(function () {
        Route::post('/couriers', [AdminDeliveryCourierController::class, 'store'])->name('couriers.added');
        Route::post('/couriers/{id}/approve', [AdminDeliveryCourierController::class, 'approve'])->where('id', RowId::ROUTE_PATTERN)->name('couriers.approved');
        Route::post('/couriers/{id}/block', [AdminDeliveryCourierController::class, 'block'])->where('id', RowId::ROUTE_PATTERN)->name('couriers.blocked');
        Route::put('/couriers/{id}', [AdminDeliveryCourierController::class, 'update'])->where('id', RowId::ROUTE_PATTERN)->name('couriers.saved');
        Route::put('/couriers/{id}/zone', [AdminDeliveryCourierController::class, 'zone'])->where('id', RowId::ROUTE_PATTERN)->name('couriers.zone');
        Route::post('/zones', [AdminDeliveryZoneController::class, 'store'])->name('zones.created');
        Route::put('/zones/{id}', [AdminDeliveryZoneController::class, 'update'])->where('id', RowId::ROUTE_PATTERN)->name('zones.saved');
        Route::put('/zones/{id}/open', [AdminDeliveryZoneController::class, 'open'])->where('id', RowId::ROUTE_PATTERN)->name('zones.opened');
        Route::post('/zones/{id}/tariff', [AdminDeliveryZoneController::class, 'tariff'])->where('id', RowId::ROUTE_PATTERN)->name('zones.tariff_saved');
    });

    Route::middleware('fleet.admin:payouts')->prefix('payouts')->group(function () {
        Route::middleware('admin.can:finance.view,payouts.approve')->group(function () {
            Route::get('/', [AdminDeliveryPayoutController::class, 'index'])->name('payouts');
            Route::get('/{id}', [AdminDeliveryPayoutController::class, 'show'])->where('id', RowId::ROUTE_PATTERN)->name('payouts.list');
        });
        Route::middleware(['admin.can:payouts.approve', 'admin.recent'])->group(function () {
            Route::post('/', [AdminDeliveryPayoutController::class, 'store'])->middleware(EnsureIdempotency::class . ':admin.delivery.payouts.store')->name('payouts.created');
            Route::post('/{id}/approve', [AdminDeliveryPayoutController::class, 'approve'])->where('id', RowId::ROUTE_PATTERN)
                ->middleware(EnsureIdempotency::class . ':admin.delivery.payouts.approve')->name('payouts.approved');
            Route::post('/{id}/reject', [AdminDeliveryPayoutController::class, 'reject'])->where('id', RowId::ROUTE_PATTERN)
                ->middleware(EnsureIdempotency::class . ':admin.delivery.payouts.reject')->name('payouts.rejected');
            Route::post('/{id}/paid', [AdminDeliveryPayoutController::class, 'paid'])->where('id', RowId::ROUTE_PATTERN)
                ->middleware(EnsureIdempotency::class . ':admin.delivery.payouts.paid')->name('payouts.paid');
        });
    });
});
