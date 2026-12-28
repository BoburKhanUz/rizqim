<?php

namespace App\Domain\Partner\Pause;

use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Models\BranchPause;

/**
 * Phase 8, H2-S0 (docs/PHASE8_PLAN.md 6.2, 6.8): the pauses of a store's branches as every answer shows them. H2-S3 adds
 * what starts and ends one.
 */
class BranchPauses
{
    /**
     * The open pauses of these branches. One whose time is over is still open until branches:end-pauses has put the
     * status back (a minute at most): the branch is closed until then, and the answer says so.
     *
     * @param  array<int, int>  $branchIds
     * @return array<int, BranchPause> by branch id
     */
    public function open(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        return BranchPause::query()->open()->whereIn('branch_id', $branchIds)->get()->keyBy('branch_id')->all();
    }

    /**
     * @return array{until: string}|null PartnerShapes::PAUSE
     */
    public static function shown(?BranchPause $pause): ?array
    {
        return $pause !== null ? ['until' => PartnerTime::iso($pause->until)] : null;
    }
}
