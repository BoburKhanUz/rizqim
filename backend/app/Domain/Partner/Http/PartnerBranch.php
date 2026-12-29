<?php

namespace App\Domain\Partner\Http;

use App\Enums\Permission;
use App\Models\Branch;
use App\Models\User;
use App\Services\Order\StaffOrderScope;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): the branch a request of the partner app names: the caller's store's, and the
 * caller's own for somebody bound to one. Anything else is no branch at all (404 PartnerAnswer::noSuchBranch).
 */
final class PartnerBranch
{
    public static function find(User $user, int $id, Permission $permission): ?Branch
    {
        $branch = Branch::query()->where('store_id', $user->store_id)->find($id);

        return $branch !== null && app(StaffOrderScope::class)->allowsBranch($user, $permission, $branch) ? $branch : null;
    }
}
