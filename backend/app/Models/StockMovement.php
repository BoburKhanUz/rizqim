<?php

namespace App\Models;

use App\Enums\StockMovementKind;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A2 (ombor daftari): one row of the stock ledger (migration 2026_12_30_100100): one ingredient, one event, in the
 * ingredient's base unit. Append-only (a trigger refuses UPDATE and DELETE) and written only by
 * App\Domain\Pos\Stock\StockLedger::post(), which keeps ingredient_stocks beside it: never create a row with
 * Eloquent. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $branch_id
 * @property int $ingredient_id
 * @property StockMovementKind $kind
 * @property numeric-string $quantity signed, 6 decimals: in and return > 0, sale and batch_open < 0; a reversal has the opposite sign
 * @property numeric-string|null $unit_cost so'm per base unit, 4 decimals
 * @property numeric-string|null $amount what was paid (`in` rows only; negative on a reversal)
 * @property numeric-string $quantity_after the branch's balance after this row
 * @property numeric-string|null $avg_cost_after the moving average after this row; set only on the `in` rows that priced it
 * @property string $source_type order_item | menu_batch | receipt | count | writeoff (no foreign key)
 * @property int $source_id
 * @property int $seq
 * @property numeric-string|null $source_quantity menu_batches.quantity_produced this posting brought the ledger up to
 * @property \Illuminate\Support\Carbon $occurred_at
 * @property \Illuminate\Support\Carbon $posted_at
 * @property int|null $created_by
 * @property string|null $note
 */
class StockMovement extends Model
{
    use BelongsToStore;

    public const SOURCE_ORDER_ITEM = 'order_item';

    public const SOURCE_MENU_BATCH = 'menu_batch';

    public const SOURCE_RECEIPT = 'receipt';

    /** A3: a posted stock count (stock_counts.id); kind `adjust` */
    public const SOURCE_COUNT = 'count';

    /** A3: a manual write-off (stock_writeoffs.id); kind `waste` */
    public const SOURCE_WRITEOFF = 'writeoff';

    /** Every value stock_movements.source_type accepts (the CHECK of migration 2026_12_31_100110) */
    public const SOURCES = [self::SOURCE_ORDER_ITEM, self::SOURCE_MENU_BATCH, self::SOURCE_RECEIPT, self::SOURCE_COUNT, self::SOURCE_WRITEOFF];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'ingredient_id' => 'integer',
            'kind' => StockMovementKind::class,
            'quantity' => 'decimal:6',
            'unit_cost' => 'decimal:4',
            'amount' => 'decimal:2',
            'quantity_after' => 'decimal:6',
            'avg_cost_after' => 'decimal:4',
            'source_id' => 'integer',
            'seq' => 'integer',
            'source_quantity' => 'decimal:3',
            'occurred_at' => 'datetime',
            'posted_at' => 'datetime',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
