<?php

use App\Http\Controllers\Api\V1\User\AreaDemandController;
use Illuminate\Support\Facades\Route;

// Wave X7: "Do'kon ochilsa xabar bering" (docs/API.md "Yetkazilmaydigan manzil"). Required from routes/api.php inside
// its /v1 prefix group. A signed-in customer's own requests: not a tenant route (the table has no store), limited per
// user. The control centre's list is in routes/api_admin_stores.php (GET /admin/store-demand).
Route::middleware(['auth:sanctum', 'throttle:30,1'])->group(function () {
    Route::get('/area-demand', [AreaDemandController::class, 'show']);
    Route::post('/area-demand', [AreaDemandController::class, 'store']);
    Route::delete('/area-demand', [AreaDemandController::class, 'destroy']);
});
