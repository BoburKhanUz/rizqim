<?php

namespace App\Models;

use App\Domain\PhotoImport\PhotoImport;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entering of a menu from photos (docs/MENU_PHOTO.md). A store has at most one that is neither applied nor discarded
 * (a unique index says so).
 *
 * @property array{created: int, repriced: int}|null $result what applying it did
 * @property \Illuminate\Database\Eloquent\Collection<int, MenuImportPhoto> $photos
 */
class MenuImport extends PhotoImport
{
    /**
     * @return HasMany<MenuImportPhoto, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(MenuImportPhoto::class);
    }

    /**
     * @return HasMany<MenuImportPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(MenuImportPhoto::class)->whereNull('left_at')->orderBy('n');
    }
}
