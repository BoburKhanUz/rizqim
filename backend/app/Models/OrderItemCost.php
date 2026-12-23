<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * Wave A1 (tannarx kartasi, design 3.2): what one sold line cost (migration 2026_12_29_100300), written once by the
 * sweeper of the `reports` queue (App\Domain\Pos\Costing\Sweep\CostSweeper) and never recomputed. Read-only for
 * Eloquent: the sweeper writes with the query builder, a plain INSERT of the lines that have no row yet, read under
 * the store's stock-ledger lock (A2: a row that is there after all raises, and the line's stock movements roll back
 * with it). Under row-level security
 * (TenantRls::TABLES); no foreign keys.
 *
 * @property int $order_item_id
 * @property int $order_id
 * @property int $store_id
 * @property int|null $branch_id
 * @property int|null $product_variant_id
 * @property \Illuminate\Support\Carbon|null $business_date
 * @property \Illuminate\Support\Carbon $sold_at the instant the line was costed at
 * @property string $quantity
 * @property string|null $unit_cost so'm per sold unit, 4 decimals
 * @property string $modifiers_cost
 * @property string|null $cost_total
 * @property int|null $recipe_id the recipe version used
 * @property string $status costed | partial | no_recipe
 * @property string $cost_source
 * @property \Illuminate\Support\Carbon $computed_at
 */
class OrderItemCost extends Model
{
    use BelongsToStore;

    public const COSTED = 'costed';

    /** An ingredient had no price: the figures are the priced part only, never shown as the line's cost */
    public const PARTIAL = 'partial';

    public const NO_RECIPE = 'no_recipe';

    public const SOURCE_RECIPE_PRICE = 'recipe_price';

    protected $table = 'order_item_costs';

    protected $primaryKey = 'order_item_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'sold_at' => 'datetime',
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'modifiers_cost' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'computed_at' => 'datetime',
        ];
    }
}
