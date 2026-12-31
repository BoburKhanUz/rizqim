<?php

namespace App\Models;

use App\Domain\PhotoImport\ImportedPhoto;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo of a stock import, a page of its paper, and one reading of it.
 *
 * @property int $stock_import_id
 * @property string $picture_hash SHA-256 of the picture
 * @property array<string, mixed>|null $paper as App\Domain\StockPhoto\Printed\Paper gives it
 */
class StockImportPhoto extends ImportedPhoto
{
    protected static function settings(): string
    {
        return 'stock.photo';
    }

    protected function casts(): array
    {
        return parent::casts() + ['paper' => 'array'];
    }

    /**
     * @return BelongsTo<StockImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(StockImport::class, 'stock_import_id');
    }
}
