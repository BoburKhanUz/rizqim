<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\FleetAssignmentState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Which delivery of which store is, or was, with a RIZQIM courier: how the platform finds the store of a delivery its courier
 * names. One row per offer. Not scoped by a store (it answers "which store"), and a table of the platform
 * (TenantRls::PLATFORM_ONLY): written by FleetMirror alone, read by FleetAssignments. Nothing of the customer is in it.
 *
 * @property int $id
 * @property string $delivery_uuid deliveries.uuid of store_id
 * @property int $courier_id users.id
 * @property int $store_id
 * @property FleetAssignmentState $state
 * @property \Illuminate\Support\Carbon|null $expires_at while offered
 * @property \Illuminate\Support\Carbon|null $ended_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FleetAssignment extends Model
{
    protected $fillable = ['delivery_uuid', 'courier_id', 'store_id', 'state', 'expires_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'courier_id' => 'integer',
            'store_id' => 'integer',
            'state' => FleetAssignmentState::class,
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('state', FleetAssignmentState::live());
    }
}
