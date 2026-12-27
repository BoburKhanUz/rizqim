<?php

/*
| Phase 9, C0-F: the customer mobile app (PHASE9 plan 6.1, "Yangi yo'llar" 1 to 10). The contract is frozen: paths,
| guards and request rules stay as they are. The answers are the fixtures of packages/api-spec/fixtures/customer.
| (Security review of C0-S1, m10: routes 2 to 4 are limited by their token, with a wide ceiling an address:
| LimitSignInSteps instead of the limits by address.)
| Required from routes/api.php inside its /v1 prefix group. None is a tenant route (tests/Feature/Tenancy/routes.php);
| pools: backend/docker/nginx.conf (app/config and checkout/attempts: customer reads; auth/* and me/*: default).
*/

use App\Domain\Account\Deletion\Http\RefuseWhilePendingDeletion;
use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Domain\CustomerApp\Http\AppConfigController;
use App\Domain\CustomerApp\Identity\Http\LimitSignInSteps;
use App\Domain\CustomerApp\Identity\Http\PhoneChangeController;
use App\Domain\CustomerApp\Identity\Http\SignInNoticeController;
use App\Domain\CustomerApp\Identity\Http\SignInStepsController;
use App\Domain\CustomerApp\Orders\CheckoutAttemptController;
use Illuminate\Support\Facades\Route;

// 1. The app's first request: no token, answered while the app is switched off too (it says `enabled: false`)
Route::get('/app/config', [AppConfigController::class, 'show'])->middleware('throttle:' . CustomerAppServiceProvider::CONFIG_LIMIT);

// Everything else but 10 is closed (403 customer_app_off) until CUSTOMER_APP_ENABLED: `customer-app` comes first, so a closed
// route checks no token and counts no limit
Route::middleware(CustomerAppServiceProvider::MIDDLEWARE)->group(function () {
    // 2-4. No token yet: the steps after POST /auth/phone/verify answered 202. The tokens in the body are the credential
    Route::post('/auth/phone/approval', [SignInStepsController::class, 'approval'])->middleware(LimitSignInSteps::class . ':poll');
    Route::post('/auth/phone/approval/decline', [SignInStepsController::class, 'decline'])->middleware(LimitSignInSteps::class . ':step');
    Route::post('/auth/phone/claim', [SignInStepsController::class, 'claim'])->middleware(LimitSignInSteps::class . ':step');

    // 5-9. A signed-in customer's own account, never a staff PIN session on a terminal
    Route::middleware(['auth:sanctum', 'not-staff-session'])->group(function () {
        Route::get('/me/sign-in-notice', [SignInNoticeController::class, 'show'])->middleware('throttle:api');
        // A notice's public id: 16 random bytes, base64url (anything else is no route: 404)
        Route::post('/me/sign-in-notice/{id}/answer', [SignInNoticeController::class, 'answer'])
            ->where('id', '[A-Za-z0-9_-]{22}')->middleware('throttle:api');

        // The numbers of otp-send, keyed on `new_phone` (CustomerAppServiceProvider::PHONE_CHANGE_LIMIT)
        // (C0-I1: an account waiting for its deletion changes no phone, 409 deletion_pending, before a limit is counted)
        Route::post('/me/phone-change', [PhoneChangeController::class, 'start'])->middleware([RefuseWhilePendingDeletion::class, 'throttle:' . CustomerAppServiceProvider::PHONE_CHANGE_LIMIT]);
        Route::post('/me/phone-change/prove', [PhoneChangeController::class, 'prove'])->middleware([RefuseWhilePendingDeletion::class, 'throttle:otp-verify']);
        Route::post('/me/phone-change/finish', [PhoneChangeController::class, 'finish'])->middleware([RefuseWhilePendingDeletion::class, 'throttle:otp-verify']);
    });
});

// 10. What became of the caller's POST /orders whose answer was lost, by its Idempotency-Key: a UUID (anything else is
// no route: 404). Not behind `customer-app`: the Mini App asks it too, while the app is switched off (C0-S2)
Route::get('/checkout/attempts/{key}', [CheckoutAttemptController::class, 'show'])->whereUuid('key')
    ->middleware(['auth:sanctum', 'not-staff-session', 'throttle:' . CustomerAppServiceProvider::ATTEMPTS_LIMIT]);
