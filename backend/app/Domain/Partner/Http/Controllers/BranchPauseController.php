<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Http\NotImplemented;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\Requests\BranchPauseRequest;
use App\Http\Controllers\Controller;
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
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    public function pause(BranchPauseRequest $request, string $id): JsonResponse
    {
        return NotImplemented::response();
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
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    public function resume(string $id): JsonResponse
    {
        return NotImplemented::response();
    }
}
