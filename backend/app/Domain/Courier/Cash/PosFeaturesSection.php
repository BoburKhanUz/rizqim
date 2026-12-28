<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Pos\Setup\PosBootstrapContributor;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Device;
use App\Models\User;

/**
 * Phase 7, K2 (docs/PHASE7_K2_PLAN.md 1, row 7): `features.courier_app` of GET /pos/bootstrap: whether this store's till shows the
 * couriers' cash (/pos/courier-cash). A till that does not know the key ignores it; one that reads an older server without it
 * shows nothing.
 */
class PosFeaturesSection implements PosBootstrapContributor
{
    /**
     * @return array{features: array{courier_app: bool}}
     */
    public function contribute(User $user, Branch $branch, ?Device $device): array
    {
        return ['features' => ['courier_app' => Features::enabledInRequest(Features::COURIER_APP, (int) $branch->store_id)]];
    }
}
