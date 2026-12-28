<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\NotImplemented;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 7, wave K3 (docs/PHASE7_PLAN.md 7.3): where the customer's order is. Contract: K3-S0 (fixtures `order.tracking*`);
 * behaviour: K3-S5.
 */
#[Group('Orders', 'Buyurtmalar: mijoz, ega, menejer va kuryer uchun.')]
class OrderTrackingController extends Controller
{
    /**
     * Kuryer qayerda: follow the courier of an own order (customer)
     *
     * `position` only while the courier is on the way to this customer next (`delivering`, `arrived`) and was heard of in
     * the last two minutes; else null, and `state` says why. `delivering_other`: another customer comes first, `eta_minutes` counts that stop. No surname and no phone number.
     * `eta_minutes`: a rough one, in steps of five; null when unknown.
     *
     * Ask again after `next_poll_s`; stop at `finished` and `unavailable`. The ETag is weak and covers everything but
     * `age_s` and `next_poll_s`: after a 304 the page goes on counting the age itself.
     *
     * 404 `not_found` for an order that is not the caller's.
     */
    #[HeaderParameter('If-None-Match', 'Optional: the ETag of the last 200 answer.', required: false, type: 'string')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::TRACKING . '}')]
    #[ApiDocResponse(304, 'Not Modified: the state and the point are the last ones. No body.', type: 'null')]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until K3-S5)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function show(Request $request, string $uuid): JsonResponse
    {
        // The caller's own order as a customer, whichever store it is at; anybody else's reads as not there
        if (!Order::query()->where('uuid', $uuid)->where('user_id', $request->user()?->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Buyurtma topilmadi.', 'data' => ['reason' => 'not_found']], 404);
        }

        return NotImplemented::response();
    }
}
