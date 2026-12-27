<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * Phase 7, K1 (7.2): the registry of the ops of POST /courier/sync. An op claims its row first (unique store_id +
 * op_id: a concurrent repeat waits on the index and reads the stored answer), in a transaction of its own. The key does
 * not hold the courier: a hit whose `courier_id` is not the caller's is answered `not_assigned` without a delivery, never
 * with the other courier's stored result. `status`
 * is applied, duplicate or rejected (with `reason`); a `retry` answer leaves no row. Pruned after 30 days. Under
 * row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property string $op_id
 * @property int $courier_id
 * @property int|null $device_id
 * @property int $seq
 * @property CourierOpType $type
 * @property int|null $delivery_id
 * @property CourierSyncStatus $status
 * @property CourierSyncRejectReason|null $reason
 * @property array<string, mixed>|null $result_data the `data` of the stored result; never a code, a coordinate, a phone or an address
 * @property \Illuminate\Support\Carbon $occurred_at
 * @property \Illuminate\Support\Carbon $received_at
 */
class CourierOp extends Model
{
    use BelongsToStore;

    public $timestamps = false;

    protected $fillable = ['store_id', 'op_id', 'courier_id', 'device_id', 'seq', 'type', 'delivery_id', 'status', 'reason', 'result_data', 'occurred_at', 'received_at'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'courier_id' => 'integer',
            'device_id' => 'integer',
            'seq' => 'integer',
            'type' => CourierOpType::class,
            'delivery_id' => 'integer',
            'status' => CourierSyncStatus::class,
            'reason' => CourierSyncRejectReason::class,
            'result_data' => 'array',
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }
}
