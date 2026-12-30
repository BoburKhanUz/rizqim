<?php

namespace App\Domain\Fleet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a RIZQIM courier earned: one row an event, never changed (a trigger refuses it), each `op_id` once. Written by
 * App\Domain\Fleet\FleetEarnings only.
 *
 * @property int $id
 * @property string $op_id
 * @property int $courier_id users.id
 * @property int|null $order_id
 * @property int|null $delivery_id
 * @property string $type DELIVERY | FAILED_TRIP
 * @property numeric-string $amount + = RIZQIM owes the courier
 */
class FleetEntry extends Model
{
    /** The courier's share of a delivered order's fee */
    public const DELIVERY = 'delivery';

    /** The same share of an order nobody took at the door: RIZQIM's own cost (docs/PHASE8_COURIERS_PLAN.md 8.5) */
    public const FAILED_TRIP = 'failed_trip';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'courier_id' => 'integer',
            'order_id' => 'integer',
            'delivery_id' => 'integer',
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }
}
