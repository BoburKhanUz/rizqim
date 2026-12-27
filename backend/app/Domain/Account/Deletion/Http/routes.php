<?php

use App\Domain\Account\Deletion\Http\AccountDeletionController;
use Illuminate\Support\Facades\Route;

// Phase 9, C0-S3: the customer's account deletion (contract 6.1). Required inside the /v1 prefix group
// (routes/api_customer.php). A signed-in customer's own account: not tenant routes. The code is sent under its own
// SMS limit (account-deletion-code: 1 a minute and 5 an hour per caller, AccountDeletionServiceProvider, which must
// be registered for these routes to load), the request under the code-guess limit (otp-verify).
Route::middleware(['auth:sanctum', 'not-staff-session', 'throttle:api'])->prefix('me/deletion')->group(function () {
    Route::get('/', [AccountDeletionController::class, 'show']);
    Route::post('/code', [AccountDeletionController::class, 'code'])->middleware('throttle:account-deletion-code');
    Route::post('/', [AccountDeletionController::class, 'store'])->middleware('throttle:otp-verify');
    Route::post('/cancel', [AccountDeletionController::class, 'cancel']);
});
