<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A2 (ombor daftari): the balance and the moving average of one ingredient in one branch (migration
 * 2026_12_30_100100). Kept by App\Domain\Pos\Stock\StockLedger beside the ledger and rebuildable from it
 * (`stock:rebuild`). READ-ONLY for Eloquent: the key is (branch_id, ingredient_id), there is no id; the ledger writes
 * with the query builder. The quantity may be negative. Under row-level security (TenantRls::TABLES).
 *
 * @property int $store_id
 * @property int $branch_id
 * @property int $ingredient_id
 * @property numeric-string $quantity base unit, 6 decimals; may be negative
 * @property numeric-string|null $avg_cost so'm per base unit, 4 decimals; null: never priced
 * @property \Illuminate\Support\Carbon|null $last_in_at
 * @property int|null $last_movement_id
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class IngredientStock extends Model
{
    use BelongsToStore;

    public const CREATED_AT = null;

    protected $primaryKey = null;

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'ingredient_id' => 'integer',
            'quantity' => 'decimal:6',
            'avg_cost' => 'decimal:4',
            'last_in_at' => 'datetime',
            'last_movement_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
