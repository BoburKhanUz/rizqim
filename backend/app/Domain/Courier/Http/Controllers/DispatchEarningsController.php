<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Earnings\CourierEarnings;
use App\Domain\Courier\Earnings\StoreEarnings;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\CourierDeliveriesRequest;
use App\Domain\Courier\Http\Requests\CourierEarningsRequest;
use App\Domain\Courier\Http\Requests\DispatchEarningsPaidRequest;
use App\Domain\Courier\Http\Requests\DispatchEarningsUnpaidRequest;
use App\Domain\Courier\Models\CourierSettings;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Idempotency\IdempotencyService;
use App\Support\Money;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * What the store's couriers earned (docs/COURIER.md "Daromad"), beside their cash and with its permission. As the cash, it is
 * the store's: a branch-bound manager sees every courier's.
 */
#[Group('Dispatch', "Kuryerlarni boshqarish: jonli ro'yxat, yetkazishlar, muammolar, sozlamalar (Phase 7).")]
class DispatchEarningsController extends Controller
{
    use ApiResponse;

    /**
     * Kuryerlar haqi: what each courier earned
     *
     * For the days `from`..`to` of the store's time zone (left out: the last 30; 90 at most: 422): the store's couriers, with nothing earned
     * too, whoever else delivered or earned something then, and whoever has anything not paid from any day; former couriers too
     * (`active: false`). `total`: the very sum the courier reads
     * (GET /courier/earnings) = `in_cash_account` (delivery fees the courier keeps, settled in their cash account) + `paid`
     * + `unpaid`. `unpaid_all`: not paid, of any day. `payments`: the "paid" marks of these days, each of which can be undone
     * (POST /dispatch/earnings/{courier_id}/unpaid). `without_pay`: how many of `deliveries` brought no pay; `app_off`: how many more were
     * delivered while the store had no courier app, where no pay is written. `pay_mode`: what the store pays by now. Permission: courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::STORE_EARNINGS . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    public function index(CourierEarningsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$from, $to] = CourierDeliveriesRequest::days($request->input('from'), $request->input('to'), CourierEarnings::TIMEZONE);

        return $this->success(['from' => $from->toDateString(), 'to' => $to->toDateString(),
            'pay_mode' => CourierSettings::forStore((int) $user->store_id)->pay_mode, 'couriers' => app(StoreEarnings::class)->between((int) $user->store_id, $from, $to)], 'OK');
    }

    /**
     * Haq to'landi: mark the days' earnings paid
     *
     * Says that the store has paid them; no money moves and no till is asked. `amount` is the days' `unpaid` as it was seen: 409
     * `earnings_changed` (`unpaid`: what it is now) when it is another sum by now, 409 `already_paid` when nothing is left. An
     * earning is paid once, whatever is sent. 422 `self_pay`: nobody marks their own. 404 `not_found`: nobody who ever earned here.
     * Permission: courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::EARNINGS_PAID . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'already_paid, earnings_changed', type: CourierShapes::ERROR)]
    public function paid(DispatchEarningsPaidRequest $request, string $courier_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$from, $to] = CourierDeliveriesRequest::days($request->validated('from'), $request->validated('to'), CourierEarnings::TIMEZONE);
        // The key is spent together with the marks, on the request of the middleware (as DispatchCashController::shortage)
        $paid = app(StoreEarnings::class)->markPaid((int) $user->store_id, (int) $courier_id, $from, $to, Money::of($request->validated('amount')), $user,
            fn () => app(IdempotencyService::class)->markApplied(request()));

        return $this->success(['paid' => $paid->toString()], 'OK');
    }

    /**
     * Belgini bekor qilish: a "paid" mark put by mistake
     *
     * Takes one mark off (`paid_at` and `amount` of one of the courier's `payments`): what it named is owed again and can be marked
     * paid once more. No money moves and no till shift changes, open or closed: cash that came back goes into the open shift as a
     * `cash_in`. 409 `not_paid`: the mark is gone already; 409 `earnings_changed` (`paid`: what it is) when the sum is another one.
     * 422 `self_pay`: nobody undoes their own. 404 `not_found`: nobody who ever earned here. Audited with the reason. Permission:
     * courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::EARNINGS_UNPAID . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'not_paid, earnings_changed', type: CourierShapes::ERROR)]
    public function unpaid(DispatchEarningsUnpaidRequest $request, string $courier_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $unpaid = app(StoreEarnings::class)->undoPaid((int) $user->store_id, (int) $courier_id, Carbon::parse($request->validated('paid_at')), Money::of($request->validated('amount')),
            $request->validated('reason'), $user, fn () => app(IdempotencyService::class)->markApplied(request()));

        return $this->success(['unpaid' => $unpaid->toString()], 'OK');
    }
}
