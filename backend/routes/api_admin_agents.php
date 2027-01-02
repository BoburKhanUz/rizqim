<?php

use App\Http\Controllers\Api\V1\Admin\AdminAgentController;
use App\Http\Controllers\Api\V1\Admin\AdminAgentPlaceController;
use App\Http\Middleware\EnsureIdempotency;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

// Agentlar: RIZQIM's field agents and the places they bring (docs/AGENTS.md). Loaded from routes/api_admin.php inside the auth:admin
// group (prefix /api/v1/admin, names admin.*). `agents.admin`: 404 while AGENTS_ENABLED is off. Reads need admin.agents.view,
// changes admin.agents.manage, making the store (approve) admin.stores.manage as well; what touches a person, a store or many
// places a step-up (admin.recent). The route name is the audit action. An answer with an invitation link is no idempotent one:
// idempotency_keys would keep the link in the clear. A repeat is refused by the phone (409 agent_exists).

Route::middleware('agents.admin')->group(function () {
    Route::middleware('admin.can:agents.view')->group(function () {
        Route::get('/agents', [AdminAgentController::class, 'index'])->name('agents');
        Route::get('/agent-places', [AdminAgentPlaceController::class, 'index'])->name('agents.places');
        Route::get('/agent-places/{uuid}', [AdminAgentPlaceController::class, 'show'])->whereUuid('uuid')->name('agents.place');
        Route::get('/agent-places/{uuid}/photo/{kind}', [AdminAgentPlaceController::class, 'photo'])->whereUuid('uuid')->whereIn('kind', ['outside', 'stand'])->name('agents.place_photo');
    });

    Route::middleware('admin.can:agents.manage')->group(function () {
        Route::post('/agent-places/{uuid}/return', [AdminAgentPlaceController::class, 'giveBack'])->whereUuid('uuid')->name('agents.place_returned');
        Route::post('/store-applications/{uuid}/agent', [AdminAgentController::class, 'giveApplication'])->whereUuid('uuid')->name('agents.application_given');

        Route::middleware('admin.recent')->group(function () {
            Route::post('/agents', [AdminAgentController::class, 'store'])->name('agents.invited');
            Route::post('/agents/{id}/invite', [AdminAgentController::class, 'invite'])->where('id', RowId::ROUTE_PATTERN)->name('agents.invited_again');
            Route::post('/agents/{id}/block', [AdminAgentController::class, 'block'])->where('id', RowId::ROUTE_PATTERN)->name('agents.blocked');
            Route::post('/agents/{id}/unblock', [AdminAgentController::class, 'unblock'])->where('id', RowId::ROUTE_PATTERN)->name('agents.unblocked');
            Route::post('/agents/{id}/move-places', [AdminAgentController::class, 'movePlaces'])->where('id', RowId::ROUTE_PATTERN)
                ->middleware(EnsureIdempotency::class . ':admin.agents.move_places')->name('agents.places_moved');
            Route::post('/agent-places/{uuid}/approve', [AdminAgentPlaceController::class, 'approve'])->whereUuid('uuid')
                ->middleware(['admin.can:stores.manage', EnsureIdempotency::class . ':admin.agents.approve'])->name('agents.place_approved');
        });
    });
});
