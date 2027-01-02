<?php

/*
| RIZQIM's field agents (docs/AGENTS.md): their Mini App and its bot. Required from routes/api.php inside its /v1 prefix group.
|
| `agents.enter` comes before everything (bootstrap/app.php): 404 while config('agents.enabled') is off, else the whole request runs
| with every store shut (TenantContext::closed()). The token of an agent opens these routes and its own sign-out, no other
| (App\Domain\Agents\AgentWall): a route added here needs nothing, a route of a store must never be added here.
|
| `agents.agent`: the caller is an agent who has joined and is not blocked. A place that is not the caller's is 404 `not_found`.
*/

use App\Domain\Agents\Http\Controllers\AgentConsentController;
use App\Domain\Agents\Http\Controllers\AgentDisputeController;
use App\Domain\Agents\Http\Controllers\AgentDraftController;
use App\Domain\Agents\Http\Controllers\AgentOpeningController;
use App\Domain\Agents\Http\Controllers\AgentPayController;
use App\Domain\Agents\Http\Controllers\AgentPeopleController;
use App\Domain\Agents\Http\Controllers\AgentWebhookController;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\VerifyTelegramSecretToken;
use Illuminate\Support\Facades\Route;

Route::post('/telegram/agents/webhook', [AgentWebhookController::class, 'handle'])->middleware(['agents.enter', VerifyTelegramSecretToken::class . ':agent_telegram']);

Route::prefix('agents')->middleware(['agents.enter', 'courier.envelope'])->group(function () {
    // Every launch of the Mini App: the proof is Telegram's signature
    Route::post('/session', [AgentPeopleController::class, 'session'])->middleware('throttle:agents-session');

    Route::middleware(['auth:sanctum', 'agents.agent', 'throttle:agents'])->group(function () {
        Route::get('/me', [AgentPeopleController::class, 'me']);
        Route::get('/today', [AgentPeopleController::class, 'today']);
        Route::get('/pay', [AgentPayController::class, 'show']);
        Route::post('/pay/disputes', [AgentDisputeController::class, 'store'])->middleware('throttle:agents-dispute');
        Route::get('/places', [AgentPeopleController::class, 'places']);
        Route::get('/similar', [AgentDraftController::class, 'similar'])->middleware('throttle:agents-similar');
        Route::get('/geocode/reverse', [AgentPeopleController::class, 'address'])->middleware('throttle:geocode');

        Route::prefix('places/{uuid}')->whereUuid('uuid')->group(function () {
            Route::get('/', [AgentPeopleController::class, 'place']);
            Route::put('/', [AgentDraftController::class, 'update']);
            Route::post('/photo', [AgentDraftController::class, 'photo'])->middleware('throttle:agents-photo');
            Route::get('/photo/{kind}', [AgentDraftController::class, 'showPhoto'])->whereIn('kind', ['outside', 'stand']);
            Route::post('/submit', [AgentDraftController::class, 'submit'])->middleware(['throttle:agents-submit', EnsureIdempotency::class . ':agents.submit']);
            Route::post('/give-up', [AgentDraftController::class, 'giveUp']);
            Route::post('/contacted', [AgentDraftController::class, 'contacted']);
            Route::post('/pos-wanted', [AgentDraftController::class, 'posWanted']);

            Route::post('/consent/send', [AgentConsentController::class, 'send']);
            Route::post('/consent', [AgentConsentController::class, 'give'])->middleware(EnsureIdempotency::class . ':agents.consent');

            Route::post('/checks', [AgentOpeningController::class, 'checks']);
            Route::post('/test-order', [AgentOpeningController::class, 'testOrder'])->middleware(['throttle:agents-test-order', EnsureIdempotency::class . ':agents.test_order']);
            Route::post('/open', [AgentOpeningController::class, 'open'])->middleware(EnsureIdempotency::class . ':agents.open');
        });
    });
});
