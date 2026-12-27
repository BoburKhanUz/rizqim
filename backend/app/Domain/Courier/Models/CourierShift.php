<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\CourierShiftState;
use App\Models\Branch;
use App\Models\Concerns\BelongsToStore;
use App\Models\Device;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K1 (5.1): a courier's shift. Open while `ended_at` is null; one open shift per courier (partial unique
 * index courier_shifts_open_unique). `needs_reassign`: the courier was blocked or signed out with a delivery on the
 * way; the shift ends (signed_out) once those are resolved. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $courier_id
 * @property int|null $device_id
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $ended_at
 * @property CourierShiftEndReason|null $end_reason
 * @property bool $needs_reassign
 * @property int $deliveries_count
 * @property string $cash_collected
 * @property string $earnings
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CourierShift extends Model
{
    use BelongsToStore;
    use HasPublicUuid;

    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'courier_id', 'device_id', 'started_at', 'ended_at', 'end_reason', 'needs_reassign',
        'deliveries_count', 'cash_collected', 'earnings', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'courier_id' => 'integer',
            'device_id' => 'integer',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'end_reason' => CourierShiftEndReason::class,
            'needs_reassign' => 'boolean',
            'deliveries_count' => 'integer',
            'cash_collected' => 'decimal:2',
            'earnings' => 'decimal:2',
        ];
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function state(): CourierShiftState
    {
        return $this->isOpen() ? CourierShiftState::OPEN : CourierShiftState::ENDED;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
