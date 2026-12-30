<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Courier\Models\SyncOp;

/**
 * The registry of the ops of POST /fleet/courier/sync: CourierOp for a courier without a store. `op_id` is unique for all
 * stores and `store_id` only says which store's delivery it was about: not scoped by it, or the same op_id sent for another
 * store's delivery would be found by nobody. A table of the platform (TenantRls::PLATFORM_ONLY): read and written by
 * App\Domain\Fleet\Sync\FleetSync.
 */
class FleetOp extends SyncOp {}
