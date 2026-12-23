<?php

namespace App\Models;

use App\Enums\StockCountStatus;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A3 (nazorat): one stock count of a branch (migration 2026_12_31_100100): draft → submitted → posted, or cancelled.
 * Only posting writes the ledger (`adjust` rows: source_type count, source_id = id). Written only by
 * App\Domain\Pos\Stock\Control\StockCounts. A posted or cancelled count never changes (a trigger refuses it). A
 * branch has at most one open count (partial unique index). Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int $branch_id
 * @property StockCountStatus $status
 * @property string|null $note
 * @property string $idempotency_key
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property int|null $submitted_by
 * @property \Illuminate\Support\Carbon|null $counted_at the instant the count refers to: the server time of submit
 * @property \Illuminate\Support\Carbon|null $posted_at
 * @property int|null $posted_by
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property string|null $reopen_reason why the approver sent it back to its draft; cleared by the next submit
 * @property list<int> $editors ids of everybody who typed or removed a line (kept when the line is gone)
 * @property int $lines_count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StockCount extends Model
{
    use \App\Traits\HasPublicUuid;
    use BelongsToStore;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'status' => StockCountStatus::class,
            'created_by' => 'integer',
            'submitted_at' => 'datetime',
            'submitted_by' => 'integer',
            'counted_at' => 'datetime',
            'posted_at' => 'datetime',
            'posted_by' => 'integer',
            'cancelled_at' => 'datetime',
            'cancelled_by' => 'integer',
            'editors' => 'array',
            'lines_count' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /**
     * @return HasMany<StockCountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class, 'count_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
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
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
