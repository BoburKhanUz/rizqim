<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A1: one row of an ingredient's price journal (so'm per base unit, 4 decimals). Append-only: written by
 * App\Domain\Pos\Costing\IngredientPrices, never updated or deleted. The price at an instant is the latest row with
 * effective_from <= it (ties by id).
 *
 * @property int $id
 * @property int $store_id
 * @property int $ingredient_id
 * @property numeric-string $price
 * @property \Illuminate\Support\Carbon $effective_from
 * @property string $source manual (A2: receipt, average)
 * @property string|null $note
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class IngredientPrice extends Model
{
    use BelongsToStore;

    public const UPDATED_AT = null;

    public const SOURCE_MANUAL = 'manual';

    protected $guarded = ['id'];

    protected $casts = [
        'store_id' => 'integer',
        'ingredient_id' => 'integer',
        'price' => 'decimal:4',
        'effective_from' => 'datetime',
        'created_by' => 'integer',
    ];

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
