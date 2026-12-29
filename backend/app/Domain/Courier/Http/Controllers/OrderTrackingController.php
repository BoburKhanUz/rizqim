<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Tracking\OrderTracking;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Traits\ApiResponse;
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
    use ApiResponse;

    /**
     * Kuryer qayerda: follow the courier of an own order (customer)
     *
     * `position` only while the courier is on the way to this customer next (`delivering`, `arrived`) and the
     * point is not older than `visible_s`; else null, and `state` says why. `visible_s`: two minutes, and more while the server
     * slows the phones down; the page hides the point by itself when its age is above it. Near the door of another customer of
     * the same trip it is null too, and the state stays: say the words without a map. `delivering_other`: another customer
     * comes first, `eta_minutes` counts that stop. No surname and no phone number.
     * `pickup`: the branch the order left from, beside `position` only; null as well when the branch has no place.
     * `eta_minutes`: a rough one, in steps of five; null when unknown.
     *
     * Ask again after `next_poll_s`; stop at `finished` and `unavailable`. The ETag is weak and covers everything but
     * `age_s`: after a 304 the page goes on counting the age itself, and asks at the pace of the last 200.
     *
     * 404 `not_found` for an order that is not the caller's.
     */
    #[HeaderParameter('If-None-Match', 'Optional: the ETag of the last 200 answer.', required: false, type: 'string')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::TRACKING . '}')]
    #[ApiDocResponse(304, 'Not Modified: the state and the point are the last ones. No body.', type: 'null')]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    public function show(Request $request, string $uuid): JsonResponse
    {
        // The caller's own order as a customer, whichever store it is at; anybody else's reads as not there
        $order = Order::query()->where('uuid', $uuid)->where('user_id', $request->user()?->id)->first();
        if ($order === null) {
            return response()->json(['success' => false, 'message' => 'Buyurtma topilmadi.', 'data' => ['reason' => 'not_found']], 404);
        }

        $tracking = app(OrderTracking::class)->of($order);
        $response = $this->success($tracking['data'], 'OK');
        $response->setEtag($tracking['etag'], true);
        $response->headers->set('Cache-Control', 'private, no-cache');
        // The same state and the same point: 304 without a body
        $response->isNotModified($request);

        return $response;
    }
}
