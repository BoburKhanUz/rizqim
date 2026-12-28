<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\NotImplemented;
use App\Domain\Courier\Http\Requests\PosCourierCashPayoutRequest;
use App\Domain\Courier\Http\Requests\PosCourierCashReceiveRequest;
use App\Http\Controllers\Api\V1\PosBilling\PosBillingController;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 7, wave K2 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash at the till: the same accounts as /dispatch/cash, and the
 * money goes through the drawer of an open shift. Contract: K2-S0 (fixtures `pos.*`); behaviour: K2-S3T. The till's
 * envelope and rules (PosBillingController): 428 without an Idempotency-Key, refusals as PosActionException.
 *
 * Online only: the till's offline queue takes no courier money. Nothing of the till's own work asks for these: a payment,
 * a receipt, a shift, X and Z never read the couriers' tables.
 */
#[Group('POS: billing', "Kassa: schyot, bo'lish, to'lov, qaytarish, smena, X/Z va menejer tasdig'i (P3-18).")]
#[HeaderParameter('Idempotency-Key', description: "Required on every change: a new UUID per action, the same one when retrying it (428 without).", type: 'string')]
class PosCourierCashController extends PosBillingController
{
    /**
     * Couriers' cash
     *
     * The accounts of the store's couriers: what each owes, may pay in (`max_receivable`, `due_orders`) or be paid
     * (`max_payout`). Needs pos.cash_in_out, pos.open_shift or pos.close_shift, and a store with the courier app (403
     * `courier_app_off`; `features.courier_app` of the bootstrap says it beforehand).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<' . CourierShapes::TILL_CASH_ACCOUNT . '>}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until K2-S3T)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function index(Request $request): JsonResponse
    {
        $this->staff($request);

        return NotImplemented::response();
    }

    /**
     * Receive a courier's cash
     *
     * Into the drawer of the open shift `shift_uuid`, as one `cash_in` movement of the category `courier`. 422 `exceeds_due`
     * (`max`), `nothing_to_hand_over`, `self_receive`; 409 `shift_closed`, `busy` (try again with the same key); 404 for
     * another store's courier or another branch's shift. Needs pos.cash_in_out, or a manager's `approval_token` for it
     * (403 `approval_required`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::TILL_CASH_RECEIVED . '}')]
    #[ApiDocResponse(403, 'courier_app_off, approval_required (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'shift_closed, busy', type: CourierShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until K2-S3T)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function receive(PosCourierCashReceiveRequest $request, string $courier_id): JsonResponse
    {
        $this->staff($request);
        $this->requireIdempotencyKey($request);

        return NotImplemented::response();
    }

    /**
     * Pay a courier back
     *
     * From the drawer of the open shift `shift_uuid`, as one `cash_out` movement of the category `courier`. 422
     * `exceeds_credit` (`max`); 409 `not_enough_cash` (`expected_cash`), `shift_closed`, `busy`; 404 as for receiving. Needs
     * pos.cash_in_out, or a manager's `approval_token` for it (403 `approval_required`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::TILL_CASH_PAID_OUT . '}')]
    #[ApiDocResponse(403, 'courier_app_off, approval_required (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(409, 'not_enough_cash, shift_closed, busy', type: CourierShapes::ERROR_TILL_CASH)]
    #[ApiDocResponse(501, 'not_implemented (until K2-S3T)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function payout(PosCourierCashPayoutRequest $request, string $courier_id): JsonResponse
    {
        $this->staff($request);
        $this->requireIdempotencyKey($request);

        return NotImplemented::response();
    }

    /**
     * The couriers' block of a shift
     *
     * Beside the X or Z report, which does not wait for it: what the shift received from couriers and paid back, what was paid in
     * for food not delivered yet, and who still owes. 404: another branch's shift. Needs pos.close_shift or reports.view.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CourierShapes::SHIFT_COURIER_CASH . '}')]
    #[ApiDocResponse(403, 'courier_app_off (data.reason), or the permission is missing (no reason)', type: CourierShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: CourierShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until K2-S3T)', type: CourierShapes::NOT_IMPLEMENTED)]
    public function shiftSummary(Request $request, string $uuid): JsonResponse
    {
        $this->staff($request);

        return NotImplemented::response();
    }
}
