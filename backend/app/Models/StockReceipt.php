<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A2 (ombor daftari): the header of one stock-in ("kirim", migration 2026_12_30_100100): who, when, which branch,
 * what was paid in all, and the bozorlik expense it came from. Its lines are its `in` rows in the ledger
 * (stock_movements: source_type receipt, source_id = id). Never edited: a wrong receipt is voided and its rows are
 * reversed. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int $branch_id
 * @property int|null $cash_movement_id
 * @property numeric-string $total_amount
 * @property string|null $note
 * @property string $idempotency_key
 * @property \Illuminate\Support\Carbon $received_at
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property string|null $document_number the paper it was entered from (docs/STOCK_PHOTO.md); null: typed by hand
 * @property \Illuminate\Support\Carbon|null $document_date
 * @property string|null $supplier
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StockReceipt extends Model
{
    use \App\Traits\HasPublicUuid;
    use BelongsToStore;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'cash_movement_id' => 'integer',
            'total_amount' => 'decimal:2',
            'received_at' => 'datetime',
            'created_by' => 'integer',
            'voided_at' => 'datetime',
            'voided_by' => 'integer',
            'document_date' => 'date:Y-m-d',
        ];
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Every ledger row of the receipt, the reversal rows of a void included, in posting order.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'source_id')->where('source_type', StockMovement::SOURCE_RECEIPT)->orderBy('id');
    }
}
