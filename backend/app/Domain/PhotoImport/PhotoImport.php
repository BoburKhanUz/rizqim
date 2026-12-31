<?php

namespace App\Domain\PhotoImport;

use App\Enums\MenuImportPhotoStatus;
use App\Enums\MenuImportStatus;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entering of something from photos: of a menu, of a stock receipt. Whether it is being read, ready or failed is
 * worked out from its photos; applied and discarded are stored.
 *
 * Cast attributes, declared because Larastan does not read casts from the casts() method:
 *
 * @property int $id
 * @property int $store_id
 * @property MenuImportStatus|null $closed applied | discarded; null: open
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property array<string, mixed>|null $result what applying it did
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Database\Eloquent\Collection<int, ImportedPhoto> $photos
 */
abstract class PhotoImport extends Model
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
     * @return HasMany<covariant ImportedPhoto, $this>
     */
    abstract public function readings(): HasMany;

    /**
     * The photos the import is made of now, in order.
     *
     * @return HasMany<covariant ImportedPhoto, $this>
     */
    abstract public function photos(): HasMany;

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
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
        $states = $this->photos->map(fn (ImportedPhoto $photo) => $photo->state());

        return match (true) {
            $states->contains(MenuImportPhotoStatus::READING) => MenuImportStatus::READING,
            $states->contains(MenuImportPhotoStatus::DONE) => MenuImportStatus::READY,
            default => MenuImportStatus::FAILED,
        };
    }
}
