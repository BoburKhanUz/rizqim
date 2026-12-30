<?php

namespace App\Domain\Fleet\Sync;

use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryFoods;
use App\Domain\Courier\Deliveries\DeliveryMoves;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Deliveries\SyncIssues;
use App\Domain\Courier\Confirmation\HandoverCode;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\SyncOp;
use App\Domain\Courier\Sync\CourierSync;
use App\Domain\Courier\Sync\SyncOutcome;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCourierBusy;
use App\Domain\Fleet\FleetDeliveries;
use App\Domain\Fleet\Models\FleetOp;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\OrderAlertService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * POST /fleet/courier/sync: what CourierSync does, by a courier whose deliveries are of many stores. Each op runs in the store
 * of its delivery, found among the caller's own (`fleet_assignments`); a delivery that never was theirs is `not_assigned`, and
 * nothing is kept of the op (there is no store to say it was about).
 *
 * A word that came after the order went another way opens no issue for the store: what to do with it is RIZQIM's to decide with
 * its courier, and the refusal stays in `fleet_ops`.
 */
class FleetSync extends CourierSync
{
    public function __construct(
        OrderStatusService $orders,
        DeliveryMoves $moves,
        HandoverCode $code,
        DeliveryConfirmation $confirmation,
        DeliveryAdoption $adoption,
        SyncIssues $issues,
        DeliveryPresenter $presenter,
        DeliveryFoods $foods,
        private readonly FleetAssignments $assignments,
        private readonly TenantContext $tenant,
    ) {
        parent::__construct($orders, $moves, $code, $confirmation, $adoption, $issues, $presenter, $foods);
    }

    protected function one(User $courier, Device $device, array $op, Carbon $at, Carbon $now): array
    {
        // The store first: a transaction keeps the store it was opened with
        $one = fn () => $this->inStoreOf($courier, $op, fn () => parent::one($courier, $device, $op, $at, $now))
            ?? $this->answer($op, CourierSyncStatus::REJECTED, CourierSyncRejectReason::NOT_ASSIGNED);
        try {
            return $one();
        } catch (FleetCourierBusy) {
            // Food of theirs is in their hands (takenBefore()) while they are asked for another order, of any store: that one goes on.
            // Here, with no lock held: two orders are never locked at once
            $this->assignments->passOnOffer($courier);

            return $one();
        }
    }

    /** Asked for one more order at this very moment: the phone sends the op again. */
    protected function isBusy(\Throwable $e): bool
    {
        return $e instanceof FleetCourierBusy || parent::isBusy($e);
    }

    protected function giveUp(User $courier, Device $device, array $op, Carbon $at, Carbon $now): ?array
    {
        return $this->inStoreOf($courier, $op, fn () => parent::giveUp($courier, $device, $op, $at, $now));
    }

    protected function storeOf(User $courier): int
    {
        return $this->tenant->storeId() ?? throw new \LogicException('An op of a RIZQIM courier runs in the store of its delivery.');
    }

    /** As the login role: `fleet_ops` is the platform's table. Every question of it names the op, or the courier and the delivery. */
    protected function registry(\Closure $work): mixed
    {
        return TenantRls::asApp(fn () => $work(FleetOp::query()));
    }

    /** By the op_id alone: used for another store's delivery already, it is answered as any op_id used twice. */
    protected function stored(User $courier, array $op): ?SyncOp
    {
        return $this->registry(fn (Builder $ops) => $ops->where('op_id', $op['op_id'])->first());
    }

    protected function issue(Delivery $delivery, int $courierId, CourierIssueReason $reason, CourierOpType $type, string $opId): void {}

    protected function readable(User $courier, ?Delivery $delivery, ?CourierSyncRejectReason $reason): ?array
    {
        $shape = parent::readable($courier, $delivery, $reason);

        return $shape !== null && $delivery !== null ? FleetDeliveries::told($shape, $delivery) : null;
    }

    /**
     * Its payment was taken back while they were on their way to the store: the order goes back, and they are told not to take it.
     * A word sent offline is of food that has left: it goes on (the store reads `unpaid_online`).
     */
    protected function pickedUp(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): SyncOutcome
    {
        if (!$op->offline && $this->assignments->freeUnpaid($order)) {
            return SyncOutcome::rejected(CourierSyncRejectReason::NOT_ASSIGNED, ['cause' => 'payment_canceled', 'message' => FleetAssignments::UNPAID]);
        }

        return parent::pickedUp($order, $delivery, $courier, $op);
    }

    /**
     * "Oldim" pressed without a connection before the order fell to its store, and heard after: the food is with them, whatever was
     * decided since. The order is theirs again and leaves in the same move, or nothing is written and the refusal stays.
     */
    protected function takenBefore(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): ?SyncOutcome
    {
        $accepted = $this->assignments->acceptedBefore($order, $delivery, (int) $courier->id, $op);
        if ($accepted === null) {
            return null;
        }
        try {
            return DB::transaction(function () use ($order, $courier, $op, $accepted) {
                $delivery = $this->assignments->takeAgain($order, (int) $courier->id, $accepted);
                $taken = $this->pickedUp($order, $delivery, $courier, $op->since($accepted));
                DB::afterCommit(fn () => rescue(fn () => app(OrderAlertService::class)->rizqimTookIt($order->fresh() ?? $order)));

                return $taken;
            });
        } catch (OrderTransitionException $e) {
            if ($this->isBusy($e)) {
                throw $e;
            }

            return null;
        }
    }

    /** The food is not ready by the store's word yet and leaves all the same: the order gets its courier in that very move. */
    protected function leaving(Order $order, Delivery $delivery, User $courier): array
    {
        return FleetAssignments::leaving($order, $delivery, $courier);
    }

    /** "Oldim" of an order that went back to its store meanwhile: a plain sentence, for the food is in front of them, or with them. */
    protected function answer(array $op, CourierSyncStatus $status, ?CourierSyncRejectReason $reason = null, ?array $data = null, ?array $delivery = null): array
    {
        if ($data === null && $reason === CourierSyncRejectReason::NOT_ASSIGNED && $op['type'] === CourierOpType::PICKED_UP->value) {
            $data = ['message' => $op['offline'] ? FleetAssignments::NOT_YOURS_TAKEN : FleetAssignments::NOT_YOURS];
        }

        return parent::answer($op, $status, $reason, $data, $delivery);
    }

    /**
     * @param  array<string, mixed>  $op
     * @param  \Closure(): (array<string, mixed>|null)  $work
     * @return array<string, mixed>|null
     */
    private function inStoreOf(User $courier, array $op, \Closure $work): ?array
    {
        $storeId = $this->assignments->storeOf((int) $courier->id, (string) $op['delivery_uuid']);

        return $storeId !== null ? $this->tenant->runAs($storeId, $work) : null;
    }
}
