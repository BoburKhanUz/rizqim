<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A3 (nazorat): the "kam qoldi" line of an ingredient in a branch (migration 2026_12_31_100100): at or below
 * `min_quantity` (base unit) the ingredient is low. A plain setting: cleared by deleting the row. READ-ONLY for
 * Eloquent: the key is (branch_id, ingredient_id), there is no id; App\Domain\Pos\Stock\Control\StockThresholds
 * writes with the query builder. Under row-level security (TenantRls::TABLES).
 *
 * @property int $store_id
 * @property int $branch_id
 * @property int $ingredient_id
 * @property numeric-string $min_quantity base unit, 6 decimals, above zero
 * @property int|null $updated_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StockThreshold extends Model
{
    use BelongsToStore;

    protected $primaryKey = null;

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'ingredient_id' => 'integer',
            'min_quantity' => 'decimal:6',
            'updated_by' => 'integer',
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
