<?php

namespace App\Domain\Partner\Models;

use App\Domain\Partner\Enums\BranchPauseEndReason;
use App\Domain\Partner\Enums\BranchPauseReason;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 8, H2 (docs/PHASE8_PLAN.md 6.1, 6.8): a branch paused until a moment ("busy"). The branch says
 * `temporarily_closed` meanwhile; this row says until when and what to put back. At most one open row per branch (a
 * partial unique index). Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $branch_id
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon $until
 * @property BranchPauseReason $reason
 * @property int $created_by
 * @property \Illuminate\Support\Carbon|null $ended_at null: the pause is on
 * @property int|null $ended_by null with ended_at: the clock, or a change nobody signed in made
 * @property BranchPauseEndReason|null $end_reason
 * @property BranchStatus $previous_status always `active`: a closed branch cannot be paused
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class BranchPause extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'branch_id', 'started_at', 'until', 'reason', 'created_by', 'ended_at', 'ended_by', 'end_reason', 'previous_status', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'started_at' => 'datetime',
            'until' => 'datetime',
            'reason' => BranchPauseReason::class,
            'created_by' => 'integer',
            'ended_at' => 'datetime',
            'ended_by' => 'integer',
            'end_reason' => BranchPauseEndReason::class,
            'previous_status' => BranchStatus::class,
        ];
    }

    /**
     * @param  Builder<BranchPause>  $query
     * @return Builder<BranchPause>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
