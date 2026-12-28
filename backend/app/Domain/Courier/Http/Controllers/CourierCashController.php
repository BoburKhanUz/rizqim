<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Cash\CashPages;
use App\Domain\Courier\Earnings\CourierEarnings;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\NotImplemented;
use App\Domain\Courier\Http\Requests\CourierCashRequest;
use App\Domain\Courier\Http\Requests\CourierDeliveriesRequest;
use App\Domain\Courier\Http\Requests\CourierEarningsRequest;
use App\Domain\Courier\Staff\PageCursor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 7, wave K2 (docs/PHASE7_K2_PLAN.md 2.2): the courier's own cash account and earnings. Contract: K2-S0 (fixtures
 * `courier.cash`, `courier.earnings`); behaviour: K2-S3 (cash) and K2-S4 (earnings), each behind a class of its own
 * asked for with app(). A courier reads their own only, of the store they are signed in to.
 */
#[Group('Courier app', 'Kuryer ilovasi: smena, yetkazishlar, sinxronlash (Phase 7).')]
class CourierCashController extends Controller
{
    use ApiResponse;

    /**
     * Pulim: the courier's cash account
     *
     * What the caller owes the store (`balance`; below zero the store owes them), the cash worth of the food they carry
     * (`held`), their `limit`, what the store may give back now (`max_payout`), and the account's lines, newest first,
     * 50 a page (`cursor` from `next_cursor`). Read live: refresh it on `courier.cash_changed`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::COURIER_CASH . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    public function cash(CourierCashRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pages = app(CashPages::class);

        return $this->success($pages->account((int) $user->store_id, (int) $user->id) + $pages->entries((int) $user->store_id, (int) $user->id, PageCursor::read($request->input('cursor'))), 'OK');
    }

    /**
     * Daromadim: the courier's earnings
     *
     * What the caller earned with the deliveries of the days `from`..`to` of the store's time zone (left out: the last 30;
     * 90 at most: 422), how many they were and the cash they collected, and the same by day (the days with a delivery,
     * oldest first).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::EARNINGS . '}')]
    #[ApiDocResponse(403, 'courier_app_off, not_courier', type: CourierShapes::ERROR)]
    public function earnings(CourierEarningsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$from, $to] = CourierDeliveriesRequest::days($request->input('from'), $request->input('to'), CourierEarnings::TIMEZONE);

        return $this->success(app(CourierEarnings::class)->between($user, $from, $to), 'OK');
    }
}
