<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\NotImplemented;
use App\Domain\Courier\Http\Requests\CourierCashRequest;
use App\Domain\Courier\Http\Requests\DispatchCashChargeRequest;
use App\Domain\Courier\Http\Requests\DispatchCashLimitRequest;
use App\Domain\Courier\Http\Requests\DispatchCashNonCashRequest;
use App\Domain\Courier\Http\Requests\DispatchCashPayoutRequest;
use App\Domain\Courier\Http\Requests\DispatchCashReceiveRequest;
use App\Domain\Courier\Http\Requests\DispatchCashShortageRequest;
use App\Http\Controllers\Controller;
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
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function index(Request $request): JsonResponse
    {
        return NotImplemented::response();
    }

    /**
     * Kuryer puli tarixi: the lines of an account
     *
     * Newest first, 50 a page (`cursor` from `next_cursor`). Permission: courier_cash.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_ENTRIES . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function entries(CourierCashRequest $request, string $courier_id): JsonResponse
    {
        return NotImplemented::response();
    }

    /**
     * Kuryer limiti: set a courier's own limit
     *
     * Counts from the next pickup on; food that is out already stays out. `limit`: the one that holds now (the courier's
     * own, or the store's after null). Permission: staff.manage.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::CASH_LIMIT . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function limit(DispatchCashLimitRequest $request, string $courier_id): JsonResponse
    {
        return NotImplemented::response();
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
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function receive(DispatchCashReceiveRequest $request, string $courier_id): JsonResponse
    {
        return NotImplemented::response();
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
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function payout(DispatchCashPayoutRequest $request, string $courier_id): JsonResponse
    {
        return NotImplemented::response();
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
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function nonCash(DispatchCashNonCashRequest $request, string $courier_id): JsonResponse
    {
        return NotImplemented::response();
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
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function shortage(DispatchCashShortageRequest $request, string $courier_id): JsonResponse
    {
        return NotImplemented::response();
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
    #[ApiDocResponse(501, 'not_implemented (until K2-S3)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function charge(DispatchCashChargeRequest $request, string $courier_id): JsonResponse
    {
        return NotImplemented::response();
    }
}
