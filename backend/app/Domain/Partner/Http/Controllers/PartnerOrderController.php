<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\Requests\CancelPreviewRequest;
use App\Domain\Partner\Orders\CancelPreview;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\StaffOrderScope;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 8, wave H1 (docs/PHASE8_PLAN.md 5.6, 6.2): what the partner app asks about an order besides the staff order
 * routes (StaffOrderController), which it uses as they are. Fixtures: `orders.*`.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class PartnerOrderController extends Controller
{
    /**
     * Bekor qilishdan oldin: what cancelling the order would do with its money
     *
     * Writes nothing. Show `text`; offer `reasons`; with `hold_required` make the person hold the button. `refund`: the
     * way back that asks most of the store, `refunds`: every one with its amount. Send `status` back as `expect_status`
     * and `refund` and `paid_amount` as they are with POST /staff/orders/{uuid}/status: 409 `stale` when the order or its
     * money moved since. `allowed` false: `text` says why, there is nothing to press. 404
     * `not_found`: also another store's order, or another branch's for a branch-bound caller.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::CANCEL_PREVIEW . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no orders.cancel', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    public function cancelPreview(CancelPreviewRequest $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        $to = OrderStatus::from((string) $request->validated('status'));
        $order = Order::query()->where('uuid', $uuid)->first();
        if ($order === null || !app(StaffOrderScope::class)->allows($user, Permission::ORDERS_CANCEL, $order)) {
            return PartnerAnswer::refuse(404, 'not_found', 'Buyurtma topilmadi.');
        }
        // The right the cancellation itself asks for (OrderPolicy::changeStatus)
        if (Gate::forUser($user)->denies('changeStatus', [$order, $to])) {
            return PartnerAnswer::refuse(403, 'forbidden', "Sizda bu buyurtma holatini o'zgartirishga ruxsat yo'q.");
        }

        return PartnerAnswer::ok(app(CancelPreview::class)->of($order, $to));
    }
}
