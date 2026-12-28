<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Models\OrderAlert;
use App\Http\Controllers\Controller;
use App\Services\Order\StaffOrderScope;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 8, wave H0 (docs/PHASE8_PLAN.md 4.3, 6.2): "seen" from a till or a kitchen display. Fixtures:
 * `pos_alerts.*`; the button in the POS apps: H2-P.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class PosOrderAlertController extends Controller
{
    /**
     * Ko'rdim (kassa, oshxona ekrani): answer the alert of a paid order from a terminal
     *
     * No body; an Idempotency-Key is accepted, not needed. The same as POST /staff/alerts/{id}/ack, by the order: a terminal knows the order, not the alert.
     * `ack_via` is `pos`. 404 `not_found`: no such order in the caller's store and branch, or it has no alert (a POS
     * order, or one from before the store had the partner app). 422 `decision_required`: accept or reject the order.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ACK . '}')]
    #[ApiDocResponse(403, 'partner_app_off, or neither orders.manage nor kitchen.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(422, 'decision_required', type: PartnerShapes::ERROR)]
    public function ack(Request $request, string $order_uuid): JsonResponse
    {
        $user = $request->user();
        $order = app(StaffOrderScope::class)->query($user)->where('orders.uuid', $order_uuid)->first();
        $alertId = $order !== null ? OrderAlert::query()->where('order_id', $order->id)->value('id') : null;
        if ($order === null || $alertId === null) {
            return PartnerAnswer::noSuchAlert();
        }
        $alert = app(OrderAlerts::class)->see((int) $alertId, $user, OrderAlertAckVia::POS);

        return $alert !== null ? PartnerAnswer::ok(PartnerAnswer::ack($alert, $order)) : PartnerAnswer::decisionRequired();
    }
}
