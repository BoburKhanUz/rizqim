<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\FleetAssignmentState;
use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\Fleet;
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
 * @property \Illuminate\Support\Carbon|null $accepted_at null: an offer they never took
 * @property \Illuminate\Support\Carbon|null $ended_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FleetAssignment extends Model
{
    protected $fillable = ['delivery_uuid', 'courier_id', 'store_id', 'state', 'expires_at', 'accepted_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'courier_id' => 'integer',
            'store_id' => 'integer',
            'state' => FleetAssignmentState::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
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

    /**
     * What its courier may read and move: theirs, now or once. Of a blocked one, and of everybody while RIZQIM's couriers are switched
     * off, only the delivery whose food is with them (Fleet::finishing).
     *
     * @param  Builder<self>  $query
     */
    public function scopeReachable(Builder $query): void
    {
        $query->where(fn (Builder $open) => $open->whereIn('state', FleetAssignmentState::food())
            ->when(Fleet::enabled(), fn (Builder $any) => $any->orWhereNotExists(FleetCourier::query()->select('id')
                ->whereColumn('fleet_couriers.courier_id', 'fleet_assignments.courier_id')->where('fleet_couriers.state', FleetCourierState::BLOCKED->value))));
    }
}
