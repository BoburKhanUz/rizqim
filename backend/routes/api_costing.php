<?php

/*
| Wave A1 (tannarx kartasi, docs/COSTING.md): the owner's costing pages: ingredients and their price journal, recipes
| (versions), the menu's margin table and "Nima bo'lsa". Required from routes/api.php inside its /v1 prefix group.
| On every plan and in every format: no pos.module, no plan.feature, no billing lock. The web panel only
| (not-staff-session: never a PIN session of a till). Reading: costs.view or costs.manage; writing: costs.manage
| (the owner has both; a manager only by the owner's grant). The cashier, waiter, cook, hostess and courier never
| see a cost, whatever they were granted: role:owner,manager stands before the permission (owner decision 22.12.2026).
| Store scoping in the controllers and services (another store's dish or ingredient: 404).
*/

use App\Enums\RecipeTarget;
use App\Http\Controllers\Api\V1\Management\Costing\CostingIngredientController;
use App\Http\Controllers\Api\V1\Management\Costing\CostingMenuController;
use App\Http\Controllers\Api\V1\Management\Costing\RecipeController;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'staff.store', 'tenant', 'throttle:api', 'not-staff-session', 'role:owner,manager'])->prefix('owner/costing')->group(function () {
    Route::middleware('permission:costs.view,costs.manage')->group(function () {
        Route::get('/ingredients', [CostingIngredientController::class, 'index']);
        Route::get('/ingredients/{id}/prices', [CostingIngredientController::class, 'prices'])->where('id', RowId::ROUTE_PATTERN);
        Route::get('/recipes/{target}/{id}', [RecipeController::class, 'show'])->whereIn('target', RecipeTarget::values())->where('id', RowId::ROUTE_PATTERN);
        // The recipe editor's picker: dishes, variants, modifiers, prepared ingredients (no menu permission needed)
        Route::get('/targets', [RecipeController::class, 'targets']);
        Route::get('/menu', [CostingMenuController::class, 'index']);
        // Computes only: nothing is stored
        Route::post('/menu/what-if', [CostingMenuController::class, 'whatIf']);
        Route::post('/recipes/import-osh/preview', [RecipeController::class, 'oshPreview']);
    });

    Route::middleware('permission:costs.manage')->group(function () {
        Route::post('/ingredients', [CostingIngredientController::class, 'store']);
        // Before /ingredients/{id}: "prices" is not an id
        Route::post('/ingredients/prices', [CostingIngredientController::class, 'setPrices']);
        Route::patch('/ingredients/{id}', [CostingIngredientController::class, 'update'])->where('id', RowId::ROUTE_PATTERN);
        Route::delete('/ingredients/{id}', [CostingIngredientController::class, 'destroy'])->where('id', RowId::ROUTE_PATTERN);
        Route::post('/ingredients/{id}/restore', [CostingIngredientController::class, 'restore'])->where('id', RowId::ROUTE_PATTERN);
        Route::put('/ingredients/{id}/price', [CostingIngredientController::class, 'setPrice'])->where('id', RowId::ROUTE_PATTERN);

        Route::post('/recipes/copy', [RecipeController::class, 'copy']);
        Route::post('/recipes/import-osh', [RecipeController::class, 'oshImport']);
        Route::put('/recipes/{target}/{id}', [RecipeController::class, 'save'])->whereIn('target', RecipeTarget::values())->where('id', RowId::ROUTE_PATTERN);
        Route::delete('/recipes/{target}/{id}', [RecipeController::class, 'destroy'])->whereIn('target', RecipeTarget::values())->where('id', RowId::ROUTE_PATTERN);
    });
});
