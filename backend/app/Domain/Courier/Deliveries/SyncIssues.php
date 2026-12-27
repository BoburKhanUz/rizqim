<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.2): what the staff must decide about. One open issue per delivery and reason: a
 * later op of the same kind joins it (its `type` and `op_id`), and the staff are told once. The op of another courier joins
 * it silently, unless they are the first to say "delivered": then the issue is theirs, for `mark_delivered` would give them
 * the order. Inside the order's lock.
 */
class SyncIssues
{
    public function open(Delivery $delivery, int $courierId, CourierIssueReason $reason, CourierOpType $type, ?string $opId): CourierSyncIssue
    {
        $issue = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->where('reason', $reason->value)->open()->lockForUpdate()->first();
        if ($issue !== null) {
            $theirs = (int) $issue->courier_id === $courierId;
            if ($theirs || ($type === CourierOpType::DELIVERED && $issue->type !== CourierOpType::DELIVERED)) {
                $issue->update(['type' => $type, 'op_id' => $opId, 'courier_id' => $courierId]);
            }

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
}
