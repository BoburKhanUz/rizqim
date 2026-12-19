<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's review of a store (wave Q1, e-commerce law O'RQ-1173 art. 13: kept and never altered). Nothing edits or
 * deletes a row: the author's account going away leaves it without an author (user_id NULL, shown as DELETED_AUTHOR),
 * a store row with reviews cannot be hard-deleted, and a team member may only hide one on legal grounds (hidden_at,
 * hidden_by, hidden_reason: AdminStoreReviewController), which takes it out of the public list and of the store's
 * average and count (recount()) and leaves its stars and text as written.
 *
 * @property \Illuminate\Support\Carbon|null $hidden_at
 */
class StoreRating extends Model
{
    use BelongsToStore;

    /** The public author of a review whose account no longer exists */
    public const DELETED_AUTHOR = "O'chirilgan foydalanuvchi";

    protected $fillable = [
        'user_id',
        'store_id',
        'order_id',
        'rating',
        'comment',
    ];

    // Moderation is internal: set only by AdminStoreReviewController (forceFill), shown only in the admin list
    protected $hidden = ['hidden_at', 'hidden_by', 'hidden_reason'];

    protected $casts = ['hidden_at' => 'datetime'];

    /**
     * Reviews customers see and the store's rating counts: the ones not hidden.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * The store's rating and review_count from its visible reviews. Call it inside a transaction that holds the
     * store's row lock ($store read under it), so every committed review and hide is seen.
     */
    public static function recount(Store $store): void
    {
        $totals = static::query()->where('store_id', $store->id)->visible()
            ->selectRaw('COUNT(*) as count, AVG(rating) as average')
            ->toBase()
            ->first();

        $store->update([
            'rating' => round((float) ($totals->average ?? 0), 2),
            'review_count' => (int) ($totals->count ?? 0),
        ]);
    }

    /**
     * With the author loaded and gone (the account was deleted), the review carries DELETED_AUTHOR in its place, so
     * every public list shows the same.
     *
     * @return array<string, mixed>
     */
    public function toArray()
    {
        $array = parent::toArray();
        if ($this->relationLoaded('user') && $this->getRelation('user') === null) {
            $array['user'] = ['id' => null, 'name' => self::DELETED_AUTHOR];
        }

        return $array;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
