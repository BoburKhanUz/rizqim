<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Enums\StopListSubject;
use App\Services\Catalog\StopListHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product, variant, modifier or (P6-55) ingredient on a branch's stop-list, until removed or until `until` passes.
 *
 * @property StopListSubject $subject_type
 * @property \Illuminate\Support\Carbon|null $until
 */
class StopListEntry extends Model
{
    use BelongsToStore;

    protected $guarded = ['id'];

    protected $casts = [
        'subject_type' => StopListSubject::class,
        'subject_id' => 'integer',
        'until' => 'datetime',
    ];

    /** Every way an entry comes, changes and goes is kept (a bulk delete tells it itself: StopListService::expire) */
    protected static function booted(): void
    {
        static::created(StopListHistory::started(...));
        static::updated(StopListHistory::changed(...));
        static::deleted(fn (StopListEntry $entry) => StopListHistory::ended([(int) $entry->id]));
    }

    /**
     * Entries in force now (no `until`, or one still ahead).
     *
     * @param  Builder<StopListEntry>  $query
     * @return Builder<StopListEntry>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull('until')->orWhere('until', '>', now()));
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The product, variant or modifier the entry is about (soft-deleted ones included).
     */
    public function subject(): ?Model
    {
        $class = match ($this->subject_type) {
            StopListSubject::PRODUCT => Product::class,
            StopListSubject::VARIANT => ProductVariant::class,
            StopListSubject::MODIFIER => Modifier::class,
            StopListSubject::INGREDIENT => Ingredient::class, // P6-55 (not soft-deleted)
        };

        return $class === Ingredient::class ? Ingredient::find($this->subject_id) : $class::withTrashed()->find($this->subject_id);
    }
}
