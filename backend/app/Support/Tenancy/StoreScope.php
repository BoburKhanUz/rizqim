<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * M4 stage 2: `where <table>.store_id = ?` while a tenant is bound (TenantContext), nothing otherwise; no row at all
 * where the request is closed and no store is named (TenantContext::closed()). Applied when the
 * query runs, so the store bound at that moment counts. Saving, deleting or refreshing a loaded model does not go
 * through global scopes (Eloquent's newModelQuery / newQueryWithoutScopes): the scope filters reads and mass
 * updates/deletes through the model's query builder only.
 */
final class StoreScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(TenantContext::class);
        $storeId = $tenant->storeId();
        if ($storeId !== null) {
            $builder->where($model->qualifyColumn('store_id'), $storeId);
        } elseif ($tenant->isClosed()) {
            // No store of nobody's: a condition that is never true
            $builder->whereRaw('1 = 0');
        }
    }
}
