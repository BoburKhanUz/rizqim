<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\CashPages;
use App\Domain\Courier\Cash\CashPeople;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\CourierCashRequest;
use App\Domain\Courier\Http\Requests\CourierRequest;
use App\Domain\Courier\Http\Requests\DispatchCashChargeRequest;
use App\Domain\Courier\Http\Requests\DispatchCashLimitRequest;
use App\Domain\Courier\Http\Requests\DispatchCashNonCashRequest;
use App\Domain\Courier\Http\Requests\DispatchCashPayoutRequest;
use App\Domain\Courier\Http\Requests\DispatchCashReceiveRequest;
use App\Domain\Courier\Http\Requests\DispatchCashShortageRequest;
use App\Domain\Courier\Staff\PageCursor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Idempotency\IdempotencyService;
use App\Support\Money;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 7, wave K2 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash in the panel and the Mini App, without a till (at the
 * till: /pos/courier-cash). Contract: K2-S0 (fixtures `dispatch.cash*`); behaviour: K2-S3.
 *
 * {courier_id}: anybody with an account in the caller's store, blocked and former couriers too; anybody else is 404
 * `not_found`. The account is the store's: a branch-bound manager sees it whole. A money write happens once per
 * Idempotency-Key, whichever screen sent it (the till, the Mini App, Telegram). Every write is audited.
 */
#[Group('Dispatch', "Kuryerlarni boshqarish: jonli ro'yxat, yetkazishlar, muammolar, sozlamalar (Phase 7).")]
class DispatchCashController extends Controller
{
    use ApiResponse;

    /**
     * Kuryerlar puli: the accounts
     *
     * Everybody who may deliver in the store, and a former or blocked courier (`active: false`) with something still
     * open. `max_receivable`: the most that can be received now (the debt, the food carried and `due_orders`);
     * `max_payout`: the most that can be given back; `due_orders`: the orders the courier has to pay in for before the
     * pickup, with what is still missing for each. Permission: courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<' . CourierShapes::CASH_ACCOUNT . '>}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(app(CashPages::class)->accounts((int) $user->store_id), 'OK');
    }

    /**
     * Kuryer puli tarixi: the lines of an account
     *
     * Newest first, 50 a page (`cursor` from `next_cursor`). Permission: courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_ENTRIES . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    public function entries(CourierCashRequest $request, string $courier_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pages = app(CashPages::class);
        if (!$pages->has((int) $user->store_id, (int) $courier_id)) {
            throw CashPeople::notFound();
        }

        return $this->success($pages->entries((int) $user->store_id, (int) $courier_id, PageCursor::read($request->input('cursor'))), 'OK');
    }

    /**
     * Kuryer limiti: set a courier's own limit
     *
     * Counts from the next pickup on; food that is out already stays out. `limit`: the one that holds now (the courier's
     * own, or the store's after null). 409 `busy`: the account is in use, nothing was written, try again with the same key.
     * Permission: staff.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_LIMIT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'busy', type: CourierShapes::ERROR)]
    public function limit(DispatchCashLimitRequest $request, string $courier_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $limit = $request->validated('cash_limit');
        $holds = app(CashOffice::class)->setLimit((int) $user->store_id, (int) $courier_id, $limit !== null ? Money::of($limit) : null, $user);

        return $this->success(['limit' => $holds->toString()], 'OK');
    }

    /**
     * Pulni oldim: receive the courier's cash
     *
     * 422 `exceeds_due` (`max`): more than the courier can owe; `nothing_to_hand_over`: they owe nothing; `self_receive`:
     * nobody receives their own cash. 409 `busy`: the account is in use, try again with the same key. Permission:
     * courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_RECEIVED . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'busy', type: CourierShapes::ERROR)]
    public function receive(DispatchCashReceiveRequest $request, string $courier_id): JsonResponse
    {
        $done = app(CashDesk::class)->receive($this->handover($request, $courier_id, 'counted_amount'));

        return $this->success(['handover_uuid' => (string) $done->handover->uuid, 'balance' => $done->balance->toString(), 'held' => $done->held->toString()], 'OK');
    }

    /**
     * Pulni qaytardim: pay the courier back
     *
     * What the courier paid in for food that came back, or earned from it. 422 `exceeds_credit` (`max`): more than the
     * store owes them, or the food they carry is worth. 409 `busy`. Permission: courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_PAID_OUT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'busy', type: CourierShapes::ERROR)]
    public function payout(DispatchCashPayoutRequest $request, string $courier_id): JsonResponse
    {
        $done = app(CashDesk::class)->payout($this->handover($request, $courier_id, 'amount'));

        return $this->success(['handover_uuid' => (string) $done->handover->uuid, 'balance' => $done->balance->toString()], 'OK');
    }

    /**
     * Mijoz o'tkazma bilan to'lagan: the order's cash was not cash
     *
     * Takes the whole cash of a delivered order off the courier's account, once. 422 `not_collected`: that order's cash is
     * not on this account. 409 `already_reversed`, `busy`. 404: no such order of the store. Permission:
     * courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_BALANCE . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'already_reversed, busy', type: CourierShapes::ERROR)]
    public function nonCash(DispatchCashNonCashRequest $request, string $courier_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $balance = app(CashOffice::class)->nonCash((int) $user->store_id, (int) $courier_id, $request->validated('order_uuid'), $request->validated('note'), $user,
            fn () => app(IdempotencyService::class)->markApplied(request()));

        return $this->success(['balance' => $balance->toString()], 'OK');
    }

    /**
     * Kamomadni yopish: write a debt off
     *
     * The store gives up `amount` of what the courier owes. 422 `exceeds_balance` (`max`). 409 `busy`. Permission:
     * courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_BALANCE . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'busy', type: CourierShapes::ERROR)]
    public function shortage(DispatchCashShortageRequest $request, string $courier_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // The key is spent together with the line: a repeat after a lost answer never writes a second one off. On the request
        // of the middleware: a form request has attributes of its own
        $balance = app(CashOffice::class)->shortage((int) $user->store_id, (int) $courier_id, Money::of($request->validated('amount')), $request->validated('reason'), $user,
            fn () => app(IdempotencyService::class)->markApplied(request()));

        return $this->success(['balance' => $balance->toString()], 'OK');
    }

    /**
     * Qarz yozish: charge a courier by hand
     *
     * `amount` more is owed, for a reason somebody answers for: food that nobody's line says was lost, a mistake put right. With
     * `order_uuid` it is that order's one correction: 409 `already_charged` when the order has a charge, or a `non-cash`,
     * already. A wrong charge is taken back with `shortage`; a second one for the same order goes without `order_uuid`. 409
     * `busy`. 404 `not_found`: no such courier of the store, or an order this courier never carried in it. Permission:
     * courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_BALANCE . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'already_charged, busy', type: CourierShapes::ERROR)]
    public function charge(DispatchCashChargeRequest $request, string $courier_id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $balance = app(CashOffice::class)->charge((int) $user->store_id, (int) $courier_id, Money::of($request->validated('amount')), $request->validated('reason'),
            $request->validated('order_uuid'), $user, fn () => app(IdempotencyService::class)->markApplied(request()));

        return $this->success(['balance' => $balance->toString()], 'OK');
    }

    /** Without a till: the caller, at their own store. The key of the request is the key of the money. */
    private function handover(CourierRequest $request, string $courierId, string $field): CashHandover
    {
        /** @var User $user */
        $user = $request->user();

        return new CashHandover((int) $user->store_id, (int) $courierId, Money::of($request->validated($field)), $user,
            (string) $request->header(IdempotencyService::HEADER), $request->validated('note'));
    }
}
