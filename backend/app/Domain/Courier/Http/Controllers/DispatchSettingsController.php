<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\DispatchSettingsRequest;
use App\Domain\Courier\Staff\StoreCourierSettings;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 7, wave K1 (docs/PHASE7_PLAN.md 7.3, section 6 courier_settings): the store's courier settings. Contract:
 * K1-S0 (fixtures `dispatch.settings*`); behaviour: K1-S2.
 */
#[Group('Dispatch', "Kuryerlarni boshqarish: jonli ro'yxat, yetkazishlar, muammolar, sozlamalar (Phase 7).")]
class DispatchSettingsController extends Controller
{
    use ApiResponse;

    /**
     * Sozlamalar: the courier settings
     *
     * A store that never saved them reads the defaults. `courier_gps` is there, and true, only while the couriers of the store
     * are tracked (read only): `tracking_required` and `track_idle` change nothing in any other store. Permission: staff.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SETTINGS . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(app(StoreCourierSettings::class)->read((int) $user->store_id), 'OK');
    }

    /**
     * Sozlamalarni o'zgartirish: change the courier settings
     *
     * Any subset of the fields; the answer is the whole object. A change applies to deliveries assigned after it
     * (a delivery keeps the confirmation and pay mode it was picked up with). Audited. Permission: staff.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SETTINGS . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    public function update(DispatchSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(app(StoreCourierSettings::class)->change($user, $request->validated()), 'OK');
    }
}
