<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.2): what the staff must decide about. One open issue per delivery, reason and courier: a
 * later op of theirs joins it (its `type` and `op_id`), and the staff are told once. Two couriers' words are two questions (K2): whose
 * food the customer got, and what the other one has. Inside the order's lock.
 */
class SyncIssues
{
    public function open(Delivery $delivery, int $courierId, CourierIssueReason $reason, CourierOpType $type, ?string $opId): CourierSyncIssue
    {
        $issue = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->where('reason', $reason->value)->where('courier_id', $courierId)->open()->lockForUpdate()->first();
        if ($issue !== null) {
            $issue->update(['type' => $type, 'op_id' => $opId]);

            return $issue;
        }

        $issue = CourierSyncIssue::create([
            'store_id' => $delivery->store_id,
            'branch_id' => $delivery->branch_id,
            'courier_id' => $courierId,
            'delivery_id' => $delivery->id,
            'op_id' => $opId,
            'type' => $type,
            'reason' => $reason,
        ]);
        if (app()->bound(CourierNotifier::class)) {
            app(CourierNotifier::class)->syncIssue($issue);
        }

        return $issue;
    }

    /** Whether a courier's late word that nobody has decided about says that food left the store. */
    public function tellOfFood(Delivery $delivery): bool
    {
        return CourierSyncIssue::query()->where('delivery_id', $delivery->id)->whereIn('reason', [CourierIssueReason::NOT_ASSIGNED->value, CourierIssueReason::TOO_OLD->value])->open()->exists();
    }
}
