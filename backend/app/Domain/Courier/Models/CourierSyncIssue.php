<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Models\Concerns\BelongsToStore;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K1 (5.2): something of a courier's sync the staff must decide about (GET /dispatch/issues). `type` is the
 * op that raised it, `reason` why (CourierIssueReason, which names the decisions it allows); `payload` holds what the
 * list shows besides (the resolver's `note`; never a confirmation code). Open while `resolved_at` is null; one open issue
 * per delivery and reason (partial unique): another late op of the same kind updates the open row (`type`, `op_id`). Under
 * row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $courier_id
 * @property int|null $delivery_id
 * @property string|null $op_id
 * @property CourierOpType $type
 * @property CourierIssueReason $reason
 * @property array<string, mixed> $payload
 * @property int|null $resolved_by
 * @property \Illuminate\Support\Carbon|null $resolved_at
 * @property CourierIssueDecision|null $decision
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CourierSyncIssue extends Model
{
    use BelongsToStore;
    use HasPublicUuid;

    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'courier_id', 'delivery_id', 'op_id', 'type', 'reason', 'payload', 'resolved_by', 'resolved_at',
        'decision', 'created_at', 'updated_at',
    ];

    protected $attributes = ['payload' => '{}'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'courier_id' => 'integer',
            'delivery_id' => 'integer',
            'type' => CourierOpType::class,
            'reason' => CourierIssueReason::class,
            'payload' => 'array',
            'resolved_by' => 'integer',
            'resolved_at' => 'datetime',
            'decision' => CourierIssueDecision::class,
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
