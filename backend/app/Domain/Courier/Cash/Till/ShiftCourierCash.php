<?php

namespace App\Domain\Courier\Cash\Till;

use App\Domain\Courier\Cash\CashPositions;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Models\CashMovement;
use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;

/**
 * Phase 7, K2-S3T (docs/PHASE7_PLAN.md 5.3): the couriers' block beside the X or Z of a shift (CourierShapes::SHIFT_COURIER_CASH).
 * The report itself never asks for it. `received` and `paid_out` are the shift's, from the same movements its expected cash
 * counts; the rest is how the store stands with its couriers now, whichever till or manager took their cash.
 *
 * Reads without a lock; the number of queries does not grow with the couriers.
 */
class ShiftCourierCash
{
    public function __construct(private readonly CashPositions $positions) {}

    /**
     * @return array{received: string, paid_out: string, prepaid_undelivered: string, outstanding: list<array{courier: array{id: int, name: string}, balance: string}>}
     */
    public function of(PosShift $shift): array
    {
        $storeId = (int) $shift->store_id;
        $moved = CashMovement::query()->where('shift_id', $shift->id)->where('category', CashMovementType::COURIER_CATEGORY)
            ->groupBy('type')->selectRaw('type, sum(amount) as total')->toBase()->pluck('total', 'type');

        // What each owes, a delivered order whose booking is still due included
        $owes = $this->positions->due(null, $storeId);
        foreach (CourierCashAccount::query()->where('store_id', $storeId)->where('balance', '!=', 0)->get(['courier_id', 'balance']) as $account) {
            $owes[(int) $account->courier_id] = Money::of($account->balance)->plus($owes[(int) $account->courier_id] ?? 0);
        }
        // The food they carry or are about to: what they may have paid in for
        $goods = $this->positions->inHand(null, $storeId);
        foreach ($this->positions->awaited($storeId, null) as $one) {
            $courierId = (int) $one['delivery']->courier_id;
            $goods[$courierId] = $one['goods']->plus($goods[$courierId] ?? 0);
        }

        $prepaid = Money::zero();
        $open = [];
        foreach ($owes as $courierId => $balance) {
            $ahead = Money::min(Money::max($balance->negated(), 0), $goods[$courierId] ?? 0);
            $prepaid = $prepaid->plus($ahead);
            $rest = $balance->plus($ahead);
            if (!$rest->isZero()) {
                $open[$courierId] = $rest;
            }
        }

        return [
            'received' => Money::of($moved[CashMovementType::CASH_IN->value] ?? 0)->toString(),
            'paid_out' => Money::of($moved[CashMovementType::CASH_OUT->value] ?? 0)->toString(),
            'prepaid_undelivered' => $prepaid->toString(),
            'outstanding' => array_values(User::query()->whereKey(array_keys($open))->orderBy('name')->orderBy('id')->get(['id', 'name'])->map(fn (User $courier) => [
                'courier' => ['id' => (int) $courier->id, 'name' => (string) $courier->name],
                'balance' => $open[(int) $courier->id]->toString(),
            ])->all()),
        ];
    }
}
