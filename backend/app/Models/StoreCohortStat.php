<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * T4 step 13 (T4 design 3): one cell of a store's cohort table: the customers whose first delivered order was in
 * `cohort_month` (the first day of the store's local month) and who ordered `month_offset` months later, with their
 * orders and revenue (migration 2026_12_24_100010). Read-only for Eloquent (composite primary key); the rollup
 * writes with the query builder. Under row-level security (TenantRls::TABLES).
 *
 * @property int $store_id
 * @property \Illuminate\Support\Carbon $cohort_month
 * @property int $month_offset
 * @property int $customers
 * @property int $orders
 * @property string $revenue
 * @property \Illuminate\Support\Carbon $computed_at
 */
class StoreCohortStat extends Model
{
    use BelongsToStore;

    protected $table = 'store_cohort_stats';

    // (store_id, cohort_month, month_offset): no single key, rows are never saved through Eloquent
    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cohort_month' => 'date',
            'month_offset' => 'integer',
            'customers' => 'integer',
            'orders' => 'integer',
            'revenue' => 'decimal:2',
            'computed_at' => 'datetime',
        ];
    }
}
