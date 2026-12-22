<?php

namespace App\Models;

use App\Enums\RecipeUnit;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A1: one ingredient of a recipe version, as the cook typed it; store_id is its version's (Recipe).
 * Gross quantity = quantity / (1 - loss_percent / 100). Negative only in a modifier's recipe.
 *
 * @property int $id
 * @property int $store_id
 * @property int $recipe_id
 * @property int $ingredient_id
 * @property numeric-string $quantity
 * @property RecipeUnit $unit
 * @property numeric-string $loss_percent
 * @property int $sort_order
 * @property-read Ingredient|null $ingredient
 */
class RecipeLine extends Model
{
    use BelongsToStore;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'store_id' => 'integer',
        'recipe_id' => 'integer',
        'ingredient_id' => 'integer',
        'quantity' => 'decimal:3',
        'unit' => RecipeUnit::class,
        'loss_percent' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    /**
     * @return BelongsTo<Recipe, $this>
     */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
