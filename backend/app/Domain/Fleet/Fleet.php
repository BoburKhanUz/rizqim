<?php

namespace App\Domain\Fleet;

use App\Domain\Fleet\Enums\FleetAssignmentState;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Domain\Fleet\Models\FleetShift;
use App\Support\Tenancy\TenantRls;

/**
 * The server switch of RIZQIM's own couriers (config/fleet.php): asked before anything of them is read, so that with it off no
 * query of today changes. Switched off with couriers on their way, the food that has left a store is still brought: whoever has it
 * finishes that delivery and does nothing else (docs/PHASE8_COURIERS_PLAN.md, 11.2; docs/OPERATIONS.md).
 */
final class Fleet
{
    public static function enabled(): bool
    {
        return (bool) config('fleet.enabled', false);
    }

    /**
     * Whether food is with this courier, to be handed over or brought back: they may finish it when RIZQIM's couriers are switched off,
     * and when they were blocked meanwhile. Null: with any courier.
     */
    public static function finishing(?int $courierId = null): bool
    {
        // The platform's table, asked for a yes or no
        return TenantRls::asApp(fn () => FleetAssignment::query()->whereIn('state', FleetAssignmentState::food())
            ->when($courierId !== null, fn ($rows) => $rows->where('courier_id', $courierId))->exists());
    }

    /**
     * Whether the session of a courier who may not work any more goes on, for the few routes of FleetWall::finishes(): with food
     * (finishing()), and for a while after an order they had accepted went back to its store, for the phone may have taken the food
     * without a connection and not have said so yet. Whether it changes anything is decided as ever (FleetAssignments::acceptedBefore).
     */
    public static function mayFinish(int $courierId): bool
    {
        return self::finishing($courierId) || (self::enabled() && TenantRls::asApp(fn () => FleetShift::query()->where('courier_id', $courierId)->open()->exists()
            && FleetAssignment::query()->where('courier_id', $courierId)->mayBeOut()->exists()));
    }

    /** Whether the clock (`fleet:tick`) has anything to do: while switched off, until the last order and shift are over. */
    public static function hasWork(): bool
    {
        return self::enabled() || FleetAssignment::query()->live()->exists() || FleetShift::query()->open()->exists()
            || Chain\DeliveryChain::searching()->exists();
    }
}
