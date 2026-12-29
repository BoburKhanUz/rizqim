<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\DispatchIssueResolveRequest;
use App\Domain\Courier\Http\Requests\DispatchIssuesRequest;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Staff\PageCursor;
use App\Domain\Courier\Staff\StaffIssues;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.3, 5.2): what a courier's sync left for the staff to decide. Contract:
 * K1-S0 (fixtures `dispatch.issues`, `dispatch.issue_resolve*`); behaviour: K1-S2.
 */
#[Group('Dispatch', "Kuryerlarni boshqarish: jonli ro'yxat, yetkazishlar, muammolar, sozlamalar (Phase 7).")]
class DispatchIssueController extends Controller
{
    use ApiResponse;

    /**
     * Muammolar: sync issues
     *
     * The open ones, oldest first (`resolved=1`: the resolved, newest first), 50 a page. `type`: the action that raised
     * it; `reason`: too_old, not_assigned, order_canceled, unpaid_online, code_mismatch, and of the couriers' cash (K2)
     * over_limit, cash_unsettled, lost_then_delivered (more may come); `decisions`: what may be
     * decided about this one. Permission: orders.cancel.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::ISSUES . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    public function index(DispatchIssuesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $issues = app(StaffIssues::class);
        $page = $issues->page($user, $request->boolean('resolved'), PageCursor::read($request->input('cursor')));

        return $this->success([
            'issues' => $page['issues']->map(fn (CourierSyncIssue $issue) => $issues->shape($issue))->values(),
            'next_cursor' => $page['next_cursor'],
        ], 'OK');
    }

    /**
     * Muammoni hal qilish: resolve an issue
     *
     * `decision` must be one of the issue's `decisions` (422 `decision_not_allowed` with them). mark_delivered
     * delivers the order (an ordinary move, with everything that follows); dismiss only closes the issue; cash_kept (the
     * courier has it for the store), cash_returned (to the customer) and cash_settled (with the store, outside the system)
     * say what became of the cash, and need courier_cash.manage once the server keeps the couriers' cash (403 without).
     * `lost_then_delivered`: booked as the lost food, found. dismiss: so it was; cash_kept and cash_returned: it was another
     * food, and the loss is owed again.
     * 409 `already_resolved`, `busy`; 404 `not_found`. Permission: orders.cancel.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::ISSUE . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'already_resolved, busy', type: CourierShapes::ERROR)]
    public function resolve(DispatchIssueResolveRequest $request, string $uuid): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $issues = app(StaffIssues::class);
        $note = $request->filled('note') ? (string) $request->input('note') : null;

        return $this->success($issues->shape($issues->resolve($user, $uuid, CourierIssueDecision::from((string) $request->input('decision')), $note)), 'OK');
    }
}
