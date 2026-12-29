<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerBranch;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Http\Requests\TodayRequest;
use App\Domain\Partner\Today\TodayFigures;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Services\Auth\PermissionService;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 8, wave H2 (docs/PHASE8_PLAN.md 6.2, 6.8): "Bugun". Fixtures: `today.*`.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class PartnerTodayController extends Controller
{
    /**
     * Bugun: today's orders, revenue and alarm
     *
     * The store's calendar day. The figures of GET /owner/reports/sales of that day (`summary`) under the same names, to
     * the tiyin: orders by the day they were placed, `revenue` the total of the delivered ones, `canceled_count` with the
     * rejected ones. The till's own business day (GET /owner/reports/day) is another figure. `alarm.missed_count`: nobody
     * answered, or later than five minutes. At most a minute old (`computed_at`). 404 `not_found`: another store's
     * branch, or another branch's for a branch-bound caller.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::TODAY . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no reports.view', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    public function show(TodayRequest $request): JsonResponse
    {
        $user = $request->user();
        $branchId = $request->validated('branch_id');
        // Without a branch: the whole store, or the one branch the caller works in
        $branchId = $branchId !== null ? (int) $branchId : app(PermissionService::class)->actingBranchId($user);
        if ($branchId !== null && PartnerBranch::find($user, $branchId, Permission::REPORTS_VIEW) === null) {
            return PartnerAnswer::noSuchBranch();
        }

        return PartnerAnswer::ok(app(TodayFigures::class)->of($user->store, $branchId) + ['server_time' => PartnerTime::iso(CarbonImmutable::now())]);
    }
}
