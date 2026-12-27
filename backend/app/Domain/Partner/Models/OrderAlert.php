<?php

namespace App\Domain\Partner\Models;

use App\Domain\Partner\Enums\OrderAlertAckReason;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Models\Branch;
use App\Models\Concerns\BelongsToStore;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Phase 8, H0 (docs/PHASE8_PLAN.md 4.3): the alarm of one marketplace order; at most one per order. `id` is the
 * `alert_id` of the pushes. While `ringing` there is a `next_ring_at` and no `closed_at`; every other state the other
 * way round. `acked_*` and `ack_*` are written together, with `acked` or, late, on an `expired` row. The table's
 * CHECKs hold all of it. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $order_id
 * @property OrderAlertKind $kind
 * @property OrderAlertState $state
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon $phone_ring_at the planned first ring of the phones
 * @property \Illuminate\Support\Carbon $ring_until
 * @property \Illuminate\Support\Carbon|null $next_ring_at
 * @property int $tier the last step of the escalation done, 0 to 4
 * @property int $rings_sent the `seq` of the last ring
 * @property \Illuminate\Support\Carbon|null $acked_at
 * @property int|null $acked_by null with acked_at: the system
 * @property OrderAlertAckVia|null $ack_via
 * @property OrderAlertAckReason|null $ack_reason
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property int $version
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OrderAlert extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'branch_id', 'order_id', 'kind', 'state', 'started_at', 'phone_ring_at', 'ring_until', 'next_ring_at', 'tier', 'rings_sent',
        'acked_at', 'acked_by', 'ack_via', 'ack_reason', 'closed_at', 'version', 'created_at', 'updated_at',
    ];

    protected $attributes = ['tier' => 0, 'rings_sent' => 0, 'version' => 1];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'order_id' => 'integer',
            'kind' => OrderAlertKind::class,
            'state' => OrderAlertState::class,
            'started_at' => 'datetime',
            'phone_ring_at' => 'datetime',
            'ring_until' => 'datetime',
            'next_ring_at' => 'datetime',
            'tier' => 'integer',
            'rings_sent' => 'integer',
            'acked_at' => 'datetime',
            'acked_by' => 'integer',
            'ack_via' => OrderAlertAckVia::class,
            'ack_reason' => OrderAlertAckReason::class,
            'closed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeRinging(Builder $query): void
    {
        $query->where('state', OrderAlertState::RINGING->value);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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
    public function ackedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acked_by');
    }

    /**
     * @return HasMany<OrderAlertDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(OrderAlertDelivery::class, 'alert_id');
    }
}
