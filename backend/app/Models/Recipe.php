<?php

namespace App\Models;

use App\Enums\MenuUnit;
use App\Enums\RecipeSource;
use App\Enums\RecipeTarget;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\CarbonInterface;

/**
 * A1: ONE VERSION of a recipe. The target is exactly one of product_id / product_variant_id / modifier_id /
 * ingredient_id (a prepared ingredient). The current version has valid_to NULL; App\Domain\Pos\Costing\Recipes closes
 * it and inserts the next one, a version is never edited or deleted.
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property int|null $modifier_id
 * @property int|null $ingredient_id
 * @property int $version_no
 * @property \Illuminate\Support\Carbon $valid_from
 * @property \Illuminate\Support\Carbon|null $valid_to
 * @property numeric-string $yield_quantity what the lines make, in yield_unit (unit cost = sum of lines / yield)
 * @property MenuUnit $yield_unit
 * @property RecipeSource $source
 * @property string|null $note
 * @property int|null $created_by
 * @property-read \Illuminate\Database\Eloquent\Collection<int, RecipeLine> $lines
 */
class Recipe extends Model
{
    use BelongsToStore;
    use \App\Traits\HasPublicUuid;

    protected $guarded = ['id'];

    protected $casts = [
        'store_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'modifier_id' => 'integer',
        'ingredient_id' => 'integer',
        'version_no' => 'integer',
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
        'yield_quantity' => 'decimal:3',
        'yield_unit' => MenuUnit::class,
        'source' => RecipeSource::class,
        'created_by' => 'integer',
    ];

    /**
     * @return HasMany<RecipeLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(RecipeLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function target(): RecipeTarget
    {
        foreach (RecipeTarget::cases() as $target) {
            if ($this->getAttribute($target->column()) !== null) {
                return $target;
            }
        }

        throw new \LogicException("Recipe {$this->id} has no target.");
    }

    public function targetId(): int
    {
        return (int) $this->getAttribute($this->target()->column());
    }

    public function isCurrent(): bool
    {
        return $this->valid_to === null;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfTarget(Builder $query, RecipeTarget $target, int $id): Builder
    {
        return $query->where($target->column(), $id);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('valid_to');
    }

    /**
     * The versions in force at $at: valid_from <= $at < valid_to.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeValidAt(Builder $query, CarbonInterface $at): Builder
    {
        return $query->where('valid_from', '<=', $at)->where(fn (Builder $open) => $open->whereNull('valid_to')->orWhere('valid_to', '>', $at));
    }
}
