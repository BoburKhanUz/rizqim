<?php

namespace App\Models;

use App\Enums\StockWasteReason;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A3 (nazorat): the header of one manual write-off of raw ingredients (migration 2026_12_31_100100): who, when, which
 * branch and why. Its lines are its `waste` rows in the ledger (stock_movements: source_type writeoff, source_id =
 * id; quantity negative). Never edited: a wrong write-off is voided and its rows are reversed. Written only by
 * App\Domain\Pos\Stock\Control\StockWriteoffs. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int $branch_id
 * @property StockWasteReason $reason
 * @property string|null $note
 * @property string $idempotency_key
 * @property \Illuminate\Support\Carbon $written_at
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StockWriteoff extends Model
{
    use \App\Traits\HasPublicUuid;
    use BelongsToStore;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'reason' => StockWasteReason::class,
            'written_at' => 'datetime',
            'created_by' => 'integer',
            'voided_at' => 'datetime',
            'voided_by' => 'integer',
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
     * Every ledger row of the write-off, the reversal rows of a void included, in posting order.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'source_id')->where('source_type', StockMovement::SOURCE_WRITEOFF)->orderBy('id');
    }
}
