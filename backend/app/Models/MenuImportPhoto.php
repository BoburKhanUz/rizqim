<?php

namespace App\Models;

use App\Domain\PhotoImport\ImportedPhoto;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo of a menu import, and one reading of it.
 *
 * @property int $menu_import_id
 * @property list<array<string, mixed>>|null $dishes as App\Domain\MenuPhoto\Printed\DishList gives them
 */
class MenuImportPhoto extends ImportedPhoto
{
    protected static function settings(): string
    {
        return 'menu.photo';
    }

    protected function casts(): array
    {
        return parent::casts() + ['dishes' => 'array'];
    }

    /**
     * @return BelongsTo<MenuImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(MenuImport::class, 'menu_import_id');
    }
}
