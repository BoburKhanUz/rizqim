<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * P6-55 / B9 (module ingredient_stoplist): an ingredient the store's dishes use. Stopping it on a branch closes every
 * critically linked dish there at once (App\Domain\Pos\Ingredients). Not a recipe: no quantities.
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property string $name
 * @property string|null $unit free text shown by the stop-list (kept as it was)
 *
 * A1 (tannarx kartasi): the same row is the masalliq of recipes and costing (App\Domain\Pos\Costing).
 * @property \App\Enums\MenuUnit|null $base_unit the unit it is bought and priced in; null: not priced yet
 * @property \App\Enums\IngredientKind $kind raw (price journal) or prepared (priced by its own recipe)
 * @property string|null $supplier_note
 * @property \Illuminate\Support\Carbon|null $archived_at an ingredient in use is archived, never deleted
 */
class Ingredient extends Model
{
    use BelongsToStore;
    use \App\Traits\HasPublicUuid;

    protected $guarded = ['id'];

    protected $casts = [
        'store_id' => 'integer',
        'base_unit' => \App\Enums\MenuUnit::class,
        'kind' => \App\Enums\IngredientKind::class,
        'archived_at' => 'datetime',
    ];

    protected $attributes = [
        'kind' => 'raw',
    ];

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_ingredients')->withPivot('is_critical')->withTimestamps();
    }

    /**
     * A1: the price journal, newest first.
     *
     * @return HasMany<IngredientPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(IngredientPrice::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    /**
     * A1: the recipe lines (of any version) that name it.
     *
     * @return HasMany<RecipeLine, $this>
     */
    public function recipeLines(): HasMany
    {
        return $this->hasMany(RecipeLine::class);
    }

    /**
     * A1: the versions of its own recipe (a prepared ingredient).
     *
     * @return HasMany<Recipe, $this>
     */
    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isPrepared(): bool
    {
        return $this->kind === \App\Enums\IngredientKind::PREPARED;
    }

    /**
     * A1: whether a price row, a recipe line or a recipe of its own names it (then it is archived instead of deleted,
     * and its base unit and kind are locked). A2: or a row of the stock ledger: its quantities are in the base unit,
     * and the ledger's keys refuse the delete.
     */
    public function isReferenced(): bool
    {
        return $this->prices()->exists() || $this->recipeLines()->exists() || $this->recipes()->exists()
            || StockMovement::query()->where('store_id', $this->store_id)->where('ingredient_id', $this->id)->exists();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }
}
