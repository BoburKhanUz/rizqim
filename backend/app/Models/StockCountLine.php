<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A3 (nazorat): one ingredient of a stock count (migration 2026_12_31_100100): what was counted, in the ingredient's
 * base unit, and — once the count is posted — the figures frozen at that moment. Before posting those are NULL.
 * Written only by App\Domain\Pos\Stock\Control\StockCounts; the lines of a posted or cancelled count never change (a
 * trigger refuses it). Under row-level security (TenantRls::TABLES).
 *
 * `expected_quantity`, `difference` and `unit_cost` are NOT for somebody who only counts (stock.count without
 * stock.adjust): a blind count shows the typed quantity alone. `unit_cost` is money (StockView::seesMoney).
 *
 * @property int $id
 * @property int $count_id
 * @property int $store_id
 * @property int $branch_id
 * @property int $ingredient_id
 * @property numeric-string $counted_quantity base unit, 6 decimals; 0 is a valid count
 * @property int|null $entered_by
 * @property numeric-string|null $expected_quantity what the ledger held at counted_at; may be negative
 * @property numeric-string|null $difference counted - expected: the quantity of the `adjust` row
 * @property numeric-string|null $unit_cost so'm per base unit the difference was valued at; null: no price known
 * @property \Illuminate\Support\Carbon|null $counted_at the count's counted_at, copied at posting
 * @property int|null $previous_line_id the previous posted line of this branch and ingredient
 * @property int|null $movement_id the `adjust` row; null when the difference was 0
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StockCountLine extends Model
{
    use BelongsToStore;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'count_id' => 'integer',
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'ingredient_id' => 'integer',
            'counted_quantity' => 'decimal:6',
            'entered_by' => 'integer',
            'expected_quantity' => 'decimal:6',
            'difference' => 'decimal:6',
            'unit_cost' => 'decimal:4',
            'counted_at' => 'datetime',
            'previous_line_id' => 'integer',
            'movement_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StockCount, $this>
     */
    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'count_id');
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
