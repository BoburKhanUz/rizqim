<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * T4 step 16 (T4 design 3): menu conversion of one product on one local day of its store: sessions that viewed it,
 * sessions that added it to the cart, quantity ordered (migration 2026_12_24_100050). Read-only for Eloquent: the
 * primary key is (date, store_id, product_id), so there is no save() or find(); the reports queue writes with the
 * query builder. Under row-level security (TenantRls::TABLES).
 *
 * @property \Illuminate\Support\Carbon $date
 * @property int $store_id
 * @property int $product_id
 * @property int $view_sessions
 * @property int $add_to_cart_sessions
 * @property string $ordered_quantity
 * @property \Illuminate\Support\Carbon $computed_at
 */
class ProductDaily extends Model
{
    use BelongsToStore;

    protected $table = 'analytics_product_daily';

    // (date, store_id, product_id): no single key, rows are never saved through Eloquent
    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'ordered_quantity' => 'decimal:3',
            'computed_at' => 'datetime',
        ];
    }
}
