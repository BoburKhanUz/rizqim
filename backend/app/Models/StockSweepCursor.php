<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * A3 (nazorat): how far the cooked-void pass of the stock sweep has walked through a store's voided lines (migration
 * 2026_12_31_100100): the (voided_at, id) of the last line it looked at. One row per store, written by the sweep with
 * the query builder (the key is store_id, there is no id). Under row-level security (TenantRls::TABLES).
 *
 * @property int $store_id
 * @property \Illuminate\Support\Carbon|null $void_cursor_at
 * @property int|null $void_cursor_id
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StockSweepCursor extends Model
{
    use BelongsToStore;

    public const CREATED_AT = null;

    protected $primaryKey = 'store_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'void_cursor_at' => 'datetime',
            'void_cursor_id' => 'integer',
        ];
    }
}
