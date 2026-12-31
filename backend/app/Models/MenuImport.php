<?php

namespace App\Models;

use App\Enums\MenuImportPhotoStatus;
use App\Enums\MenuImportStatus;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entering of a menu from photos (docs/MENU_PHOTO.md). A store has at most one that is neither applied nor discarded
 * (a unique index says so). Whether it is being read, ready or failed is worked out from its photos.
 *
 * Cast attributes, declared because Larastan does not read casts from the casts() method:
 *
 * @property int $store_id
 * @property MenuImportStatus|null $closed applied | discarded; null: open
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property array{created: int, repriced: int}|null $result what applying it did
 * @property \Illuminate\Support\Carbon $created_at
 */
class MenuImport extends Model
{
    use BelongsToStore;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'closed' => MenuImportStatus::class,
            'closed_at' => 'datetime',
            'result' => 'array',
        ];
    }

    /**
     * Every reading ever asked for: a photo taken again is another row of the same `n`.
     *
     * @return HasMany<MenuImportPhoto, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(MenuImportPhoto::class);
    }

    /**
     * The photos the import is made of now, in order.
     *
     * @return HasMany<MenuImportPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(MenuImportPhoto::class)->whereNull('left_at')->orderBy('n');
    }

    /**
     * @param  Builder<MenuImport>  $query
     * @return Builder<MenuImport>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed');
    }

    public function status(): MenuImportStatus
    {
        if ($this->closed !== null) {
            return $this->closed;
        }
        $states = $this->photos->map(fn (MenuImportPhoto $photo) => $photo->state());

        return match (true) {
            $states->contains(MenuImportPhotoStatus::READING) => MenuImportStatus::READING,
            $states->contains(MenuImportPhotoStatus::DONE) => MenuImportStatus::READY,
            default => MenuImportStatus::FAILED,
        };
    }
}
