<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Enums\FleetAssignmentState;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of `fleet_assignments`: the platform's record of who has which delivery follows the store's row, whoever moves
 * it (the courier, the store's staff, an admin, a job), in the transaction and under the order's lock of the move
 * (DeliveryWriter::save calls it for every row that is, or was, with a RIZQIM courier).
 *
 * As the login role (TenantRls::asApp): the move runs under the store's own, which has no right on the table. It touches the rows
 * of the one delivery it is called with, and asks of that courier whether they are busy.
 */
class FleetMirror
{
    /**
     * @throws FleetCourierBusy the courier has another order: nothing was written, the caller's move has to go
     */
    public function follow(Delivery $delivery): void
    {
        $courierId = $delivery->courier_kind === CourierKind::FLEET ? $delivery->courier_id : null;
        $state = FleetAssignmentState::of($delivery);

        TenantRls::asApp(function () use ($delivery, $courierId, $state) {
            $rows = FleetAssignment::query()->where('delivery_uuid', $delivery->uuid)->orderByDesc('id')->lockForUpdate()->get();
            foreach ($rows as $row) {
                if ($row->state->isLive() && $row->courier_id !== $courierId) {
                    $row->update(['state' => FleetAssignmentState::RELEASED, 'expires_at' => null, 'ended_at' => now()]);
                }
            }
            if ($courierId === null) {
                return;
            }

            // The row of this very assignment: a new one begins with an offer
            $row = $rows->first(fn (FleetAssignment $row) => $row->courier_id === $courierId && $row->state !== FleetAssignmentState::RELEASED
                && ($row->state->isLive() || !$state->isBeforePickup()));
            if ($row !== null && !$row->state->isLive() && $state->isLive()
                && FleetAssignment::query()->where('courier_id', $courierId)->whereKeyNot($row->id)->live()->exists()) {
                // Food of an order that was over is with them after all, and they have another one by now: the store's row says so,
                // and this one stays ended (a courier is busy with one)
                return;
            }
            $now = [
                'state' => $state,
                'expires_at' => $state === FleetAssignmentState::OFFERED ? $delivery->offer_expires_at : null,
                // Not of an offer that was cancelled before they answered
                'accepted_at' => $state === FleetAssignmentState::OFFERED ? null : ($row->accepted_at ?? $delivery->accepted_at),
                'ended_at' => $state->isLive() ? null : ($row->ended_at ?? now()),
            ];
            try {
                // A savepoint: a violation must leave the transaction usable
                DB::transaction(fn () => $row !== null ? $row->update($now) : FleetAssignment::query()->create($now + [
                    'delivery_uuid' => $delivery->uuid,
                    'courier_id' => $courierId,
                    'store_id' => $delivery->store_id,
                ]));
            } catch (UniqueConstraintViolationException) {
                // fleet_assignments_courier_live_unique: another store's order reached them a moment ago
                throw new FleetCourierBusy();
            }
        });
    }
}
