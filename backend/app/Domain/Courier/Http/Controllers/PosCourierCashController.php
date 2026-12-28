<?php

namespace App\Domain\Courier\Http\Controllers;

use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Cash\CashHandoverResult;
use App\Domain\Courier\Cash\CashPages;
use App\Domain\Courier\Cash\Till\ShiftCourierCash;
use App\Domain\Courier\Cash\Till\ShiftDrawer;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Http\CourierShapes;
use App\Domain\Courier\Http\Requests\PosCourierCashPayoutRequest;
use App\Domain\Courier\Http\Requests\PosCourierCashReceiveRequest;
use App\Domain\Pos\Shifts\ShiftService;
use App\Http\Controllers\Api\V1\PosBilling\PosBillingController;
use App\Models\CashMovement;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Idempotency\IdempotencyService;
use App\Support\Money;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Phase 7, wave K2 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash at the till: the same accounts as /dispatch/cash, and the
 * money goes through the drawer of an open shift. Contract: K2-S0 (fixtures `pos.*`); behaviour: K2-S3's CashDesk and K2-S3T's drawer. The till's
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
    public function index(Request $request): JsonResponse
    {
        $user = $this->staff($request);

        // The till does not say when a courier last paid in (the panel's column)
        return $this->success(array_map(fn (array $row) => Arr::except($row, 'last_received_at'), app(CashPages::class)->accounts((int) $user->store_id)));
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
    public function receive(PosCourierCashReceiveRequest $request, string $courier_id): JsonResponse
    {
        [$done, $movement] = $this->hand(HandoverDirection::IN, $request, (int) $courier_id, 'counted_amount');

        return $this->success([
            'handover_uuid' => (string) $done->handover->uuid,
            'cash_movement_uuid' => $movement,
            'balance' => $done->balance->toString(),
            'held' => $done->held->toString(),
        ], 'OK');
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
    public function payout(PosCourierCashPayoutRequest $request, string $courier_id): JsonResponse
    {
        [$done, $movement] = $this->hand(HandoverDirection::OUT, $request, (int) $courier_id, 'amount');

        return $this->success([
            'handover_uuid' => (string) $done->handover->uuid,
            'cash_movement_uuid' => $movement,
            'balance' => $done->balance->toString(),
        ], 'OK');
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
    public function shiftSummary(Request $request, string $uuid): JsonResponse
    {
        $user = $this->staff($request);

        return $this->success(app(ShiftCourierCash::class)->of($this->tillShift($user, $uuid)), 'OK');
    }

    /**
     * The idempotency key is not marked here (applied()): the hand-over keeps it itself (`request_key`), so a till whose answer
     * was lost, or whose request died after the commit, gets the first answer with the same key.
     *
     * @return array{0: CashHandoverResult, 1: string} and the drawer movement's uuid
     */
    private function hand(HandoverDirection $direction, PosCourierCashReceiveRequest|PosCourierCashPayoutRequest $request, int $courierId, string $field): array
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $shift = $this->tillShift($user, (string) $request->validated('shift_uuid'));
        $drawer = new ShiftDrawer(app(ShiftService::class), $shift, $courierId, $user, $this->terminal($user), $request->validated('approval_token'));
        $handover = new CashHandover((int) $user->store_id, $courierId, Money::of($request->validated($field)), $user, (string) $request->header(IdempotencyService::HEADER), $request->validated('note'), $drawer);

        try {
            $done = $direction === HandoverDirection::IN ? app(CashDesk::class)->receive($handover) : app(CashDesk::class)->payout($handover);
        } catch (CourierRefusal $e) {
            // The till sends a 409 without a reason again and again: this one is final
            throw $e->status === 409 && $e->reason === '' ? new CourierRefusal($e->getMessage(), 409, 'key_used') : $e;
        }

        return [$done, (string) CashMovement::query()->whereKey($done->handover->cash_movement_id)->value('uuid')];
    }

    /** As shift(), with the reason of these routes' other 404. */
    private function tillShift(User $user, string $uuid): PosShift
    {
        $shift = PosShift::query()->where('uuid', $uuid)->where('store_id', $user->store_id)->first();
        $branchIds = $this->scope->branchIds($user);
        if ($shift === null || ($branchIds !== null && !in_array((int) $shift->branch_id, $branchIds, true))) {
            throw new CourierRefusal('Smena topilmadi yoki sizning filialingizga tegishli emas.', 404, 'not_found');
        }

        return $shift;
    }
}
