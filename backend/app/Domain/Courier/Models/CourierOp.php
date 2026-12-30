<?php

namespace App\Domain\Courier\Models;

use App\Models\Concerns\BelongsToStore;

/**
 * Phase 7, K1 (7.2): the registry of the ops of POST /courier/sync. An op claims its row first (unique store_id +
 * op_id: a concurrent repeat waits on the index and reads the stored answer), in a transaction of its own. The key does
 * not hold the courier: a hit whose `courier_id` is not the caller's is answered `not_assigned` without a delivery, never
 * with the other courier's stored result. `status`
 * is applied, duplicate or rejected (with `reason`); a `retry` answer leaves no row. Pruned after 30 days. Under
 * row-level security (TenantRls::TABLES).
 */
class CourierOp extends SyncOp
{
    use BelongsToStore;
}
