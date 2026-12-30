<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fleet\FleetToday;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/** PHASE8 2D: Yetkazish → Bugun. Off (FLEET_ENABLED): 404. */
#[Group('Admin')]
class AdminDeliveryController extends AdminController
{
    /**
     * Yetkazish: today
     *
     * `couriers`: RIZQIM's couriers on shift, `state` free, offered, accepted, carrying or returning. `deliveries`: what is on its way,
     * without anything of the customer. `counts`: of the orders placed today (Tashkent) that RIZQIM was to bring, how many a
     * RIZQIM courier took, how many fell to the restaurant (`reasons`: why) and how many still wait for a courier; `orders` counts
     * the cancelled as well. Needs admin.delivery.view.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{couriers: list<array{id: int, name: string, zone: string|null, since: string, state: string, state_label: string}>, deliveries: list<array{order: array{uuid: string, short_code: string|null}, restaurant: string, courier: array{id: int, name: string}, state: string, state_label: string, since: string|null}>, counts: array{orders: int, courier: int, restaurant: int, searching: int}, reasons: list<array{reason: string, label: string, count: int}>}}')]
    public function today(FleetToday $today): JsonResponse
    {
        return $this->success($today->read());
    }
}
