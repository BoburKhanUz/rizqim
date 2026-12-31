<?php

namespace App\Models;

use App\Enums\StockPackUnit;
use App\Enums\StockRowUnit;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * What a name on a supplier's paper means to this store (docs/STOCK_PHOTO.md): which ingredient it is, what it was counted in
 * and how much one sack, box or bunch holds. Kept from the receipts entered from photos; the last one counts.
 *
 * @property int $store_id
 * @property string $name_key App\Domain\PhotoImport\NameKey of the name as printed
 * @property int $ingredient_id
 * @property StockRowUnit $unit
 * @property numeric-string|null $pack_each base units in one sack or box
 * @property StockPackUnit|null $pack_unit the pack that was weighed
 * @property numeric-string|null $piece_each kilograms (litres) in one piece or bunch
 * @property StockRowUnit|null $piece_unit which of them
 */
class StockPaperName extends Model
{
    use BelongsToStore;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['store_id' => 'integer', 'ingredient_id' => 'integer', 'unit' => StockRowUnit::class, 'pack_unit' => StockPackUnit::class, 'piece_unit' => StockRowUnit::class];
    }
}
