<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Http\NotImplemented;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\Requests\TodayRequest;
use App\Http\Controllers\Controller;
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
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    public function show(TodayRequest $request): JsonResponse
    {
        return NotImplemented::response();
    }
}
