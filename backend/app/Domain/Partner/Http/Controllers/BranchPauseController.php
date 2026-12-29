<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Delivery\ZoneResolver;
use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerBranch;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Http\Requests\BranchPauseRequest;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Pause\BranchPauses;
use App\Domain\Partner\Pause\PauseRefusal;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 8, wave H2 (docs/PHASE8_PLAN.md 6.2, 6.8): "busy": a branch closed to the marketplace for a while, that opens by
 * itself. Fixtures: `pause.*`; `pause` of GET /owner/branches: `branches.list`.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class BranchPauseController extends Controller
{
    /**
     * Pauza: close a branch to new marketplace orders until a moment
     *
     * `minutes`, or `until_close` (the end of the working hours the branch is in now, after midnight too); exactly one
     * of the two. `status` becomes `temporarily_closed`; at `until` the branch opens by itself (within a minute). The
     * hall, the till and orders already placed go on. Already paused: the new `until` replaces the old one, longer or
     * shorter. A status set by hand meanwhile (PATCH /owner/branches/{id}) ends the pause and stands. 409
     * `branch_not_open`: closed by hand already. 422 `no_closing_time` (round the clock), `outside_hours`: only with
     * `until_close`. 404 `not_found`: also another branch's for a branch-bound caller.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::BRANCH_PAUSE . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no branches.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(409, 'branch_not_open', type: PartnerShapes::ERROR)]
    public function pause(BranchPauseRequest $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (PartnerBranch::find($user, (int) $id, Permission::BRANCHES_MANAGE) === null) {
            return PartnerAnswer::noSuchBranch();
        }
        $minutes = $request->validated('minutes');
        $paused = app(BranchPauses::class)->start((int) $user->store_id, (int) $id, $user, $minutes !== null ? (int) $minutes : null);

        return match ($paused) {
            null => PartnerAnswer::noSuchBranch(),
            PauseRefusal::BRANCH_NOT_OPEN => PartnerAnswer::branchNotOpen(),
            PauseRefusal::NO_CLOSING_TIME => PartnerAnswer::noClosingTime(),
            PauseRefusal::OUTSIDE_HOURS => PartnerAnswer::outsideHours(),
            default => $this->answer(...$paused),
        };
    }

    /**
     * Pauzani tugatish: open the branch now
     *
     * Puts back the status the branch had. Not paused (any more): 200, nothing changes, `pause` is null and `status` says
     * how the branch is; a branch closed by hand stays closed.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::BRANCH_PAUSE . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no branches.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    public function resume(string $id): JsonResponse
    {
        $user = request()->user();
        $branch = PartnerBranch::find($user, (int) $id, Permission::BRANCHES_MANAGE);
        $branch = $branch !== null ? app(BranchPauses::class)->resume((int) $user->store_id, (int) $id, $user) : null;

        return $branch !== null ? $this->answer($branch) : PartnerAnswer::noSuchBranch();
    }

    private function answer(Branch $branch, ?BranchPause $pause = null): JsonResponse
    {
        $now = CarbonImmutable::now();

        return PartnerAnswer::ok([
            'branch_id' => (int) $branch->id,
            'status' => $branch->status->value,
            // As the branch list says it: the status, the active flag and the working hours
            'is_open_now' => app(ZoneResolver::class)->isBranchOpen($branch, $now, $branch->store),
            'pause' => BranchPauses::shown($pause),
            'server_time' => PartnerTime::iso($now),
        ]);
    }
}
