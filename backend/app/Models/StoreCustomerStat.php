<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * T4 step 13 (T4 design 3): a store's customer, summed from its delivered orders at that store (migration
 * 2026_12_24_100000). Rebuilt by the reports queue (App\Domain\Analytics\Customers); read by the owner's customer
 * report. Read-only for Eloquent: the primary key is (store_id, user_id), so there is no save() or find(); the
 * rollup writes with the query builder. Under row-level security (TenantRls::TABLES).
 *
 * @property int $store_id
 * @property int $user_id
 * @property \Illuminate\Support\Carbon $first_order_at
 * @property \Illuminate\Support\Carbon|null $second_order_at
 * @property \Illuminate\Support\Carbon $last_order_at
 * @property int $delivered_orders
 * @property string $revenue
 * @property int $canceled_orders
 * @property string $first_channel
 * @property int|null $first_branch_id
 * @property \Illuminate\Support\Carbon $computed_at
 */
class StoreCustomerStat extends Model
{
    use BelongsToStore;

    protected $table = 'store_customer_stats';

    // (store_id, user_id): no single key, rows are never saved through Eloquent
    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    // The customer's id never leaves in a serialized row (toArray, JSON): the owner's report shows totals, not ids
    protected $hidden = ['user_id'];

    protected function casts(): array
    {
        return [
            'first_order_at' => 'datetime',
            'second_order_at' => 'datetime',
            'last_order_at' => 'datetime',
            'delivered_orders' => 'integer',
            'revenue' => 'decimal:2',
            'canceled_orders' => 'integer',
            'computed_at' => 'datetime',
        ];
    }
}
