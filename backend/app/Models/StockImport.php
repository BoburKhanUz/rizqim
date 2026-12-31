<?php

namespace App\Models;

use App\Domain\PhotoImport\PhotoImport;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entering of a stock receipt from photos of its paper (docs/STOCK_PHOTO.md): one paper, of one branch. A person has at
 * most one in a branch that is neither applied nor discarded (a unique index says so).
 *
 * @property int $branch_id
 * @property int|null $cash_movement_id the bozorlik expense it was started from
 * @property int|null $stock_receipt_id what applying it made
 * @property int|null $created_by
 * @property array{receipt_uuid: string, lines: int, created: int, total: string}|null $result what applying it did
 * @property \Illuminate\Database\Eloquent\Collection<int, StockImportPhoto> $photos
 */
class StockImport extends PhotoImport
{
    protected function casts(): array
    {
        return parent::casts() + ['branch_id' => 'integer', 'cash_movement_id' => 'integer', 'stock_receipt_id' => 'integer', 'created_by' => 'integer'];
    }

    /**
     * @return HasMany<StockImportPhoto, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(StockImportPhoto::class);
    }

    /**
     * @return HasMany<StockImportPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(StockImportPhoto::class)->whereNull('left_at')->orderBy('n');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<CashMovement, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }
}
