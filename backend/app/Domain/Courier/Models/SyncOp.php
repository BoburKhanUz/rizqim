<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * One op of a courier's phone and what was answered to it: a store's (CourierOp, `courier_ops`) or RIZQIM's (Fleet\Models\
 * FleetOp, `fleet_ops`). The two tables have the same columns and are read by the same code (Sync\CourierSync).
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
abstract class SyncOp extends Model
{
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
