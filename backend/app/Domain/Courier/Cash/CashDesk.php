<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\HandoverSource;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Notify\CashNotices;
use App\Domain\Courier\Staff\StaffDeliveries;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.3, 5.4): cash that changes hands between a courier and the store: the one service of
 * the Mini App and the panel (/dispatch/cash), the till (/pos/courier-cash, K2-S3T, with a CashDrawer) and the Telegram button
 * (K2-S5). One hand-over, one entry, at a till one movement of the drawer, once per key.
 *
 * Call it outside a transaction: an account that does not exist yet is made and committed first, so that nothing is locked
 * in `users` while the till's shift is waited for (a tip payout locks the shift, then the employee's row).
 */
class CashDesk
{
    public function __construct(
        private readonly CashAccounts $accounts,
        private readonly CashPositions $positions,
        private readonly CashPeople $people,
        private readonly RetryCourierCashBookings $bookings,
        private readonly PermissionService $permissions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * "Pulni oldim": the courier paid in. At the most what they owe, with the food they carry and are about to carry.
     *
     * @throws CourierRefusal 404 not_found; 422 self_receive, nothing_to_hand_over, exceeds_due (`max`); 409 busy, or the key was used for something else; and whatever the drawer refuses
     */
    public function receive(CashHandover $request): CashHandoverResult
    {
        return $this->hand(HandoverDirection::IN, $request);
    }

    /**
     * "Pulni qaytardim": the store gave the courier cash back. At the most what it owes them, and what the food they carry allows.
     *
     * @throws CourierRefusal 404 not_found; 422 self_receive, exceeds_credit (`max`); 409 busy, or the key was used for something else; and whatever the drawer refuses
     */
    public function payout(CashHandover $request): CashHandoverResult
    {
        return $this->hand(HandoverDirection::OUT, $request);
    }

    private function hand(HandoverDirection $direction, CashHandover $request): CashHandoverResult
    {
        if (!$request->amount->isPositive()) {
            throw new \InvalidArgumentException('A hand-over of nothing');
        }
        if (!$this->people->has($request->storeId, $request->courierId)) {
            throw CashPeople::notFound();
        }
        if ($request->courierId === (int) $request->staff->id) {
            throw new CourierRefusal($direction === HandoverDirection::IN ? "O'z pulingizni o'zingiz qabul qila olmaysiz." : "O'zingizga o'zingiz pul qaytara olmaysiz.", 422, 'self_receive');
        }
        // What is delivered and not booked yet is owed too
        $this->bookings->ofCourier($request->storeId, $request->courierId);

        try {
            $this->accounts->quicklyOrBusy(function () use ($request) {
                if ($this->accounts->find($request->storeId, $request->courierId) === null) {
                    $this->accounts->make($request->storeId, $request->courierId);
                }
            });
            $result = $this->accounts->quicklyOrBusy(fn () => $this->write($direction, $request));
        } catch (OrderTransitionException $e) {
            throw StaffDeliveries::refusal($e);
        } catch (Throwable $e) {
            // The same key at the same moment for another courier (one courier's wait for each other on the account)
            $taken = $e instanceof UniqueConstraintViolationException && str_contains((string) $e->getPrevious()?->getMessage(), 'courier_cash_handovers_store_id_request_key');

            throw $taken ? self::keyUsed() : $e;
        }
        if (!$result->replayed) {
            $this->accounts->changed($request->storeId, $request->courierId);
            CashNotices::handedOver($result);
        }

        return $result;
    }

    private function write(HandoverDirection $direction, CashHandover $request): CashHandoverResult
    {
        $account = $this->accounts->lock($request->storeId, [$request->courierId])[$request->courierId];
        $key = RequestKey::of($request->key);
        $first = CourierCashHandover::query()->where('store_id', $request->storeId)->where('request_key', $key)->first();
        if ($first !== null) {
            return $this->replay($first, $direction, $request);
        }

        $position = $this->positions->of($request->storeId, $request->courierId, $account);
        $direction === HandoverDirection::IN ? $this->refuseMoreThanDue($position, $request) : $this->refuseMoreThanCredit($position, $request);
        // The shift is the last lock, and nothing has been written yet
        $movement = $request->drawer?->move($direction, $request->amount);
        $branchId = $movement !== null ? $movement->branchId : ($this->permissions->actingBranchId($request->staff) ?: null);

        $handover = CourierCashHandover::create([
            'store_id' => $request->storeId,
            'branch_id' => $branchId,
            'courier_id' => $request->courierId,
            'direction' => $direction,
            'balance_before' => $account->balance,
            'counted_amount' => $request->amount->toString(),
            'source' => $movement !== null ? HandoverSource::TILL : HandoverSource::STAFF,
            'received_by' => $request->staff->id,
            'shift_id' => $movement?->shiftId,
            'cash_movement_id' => $movement?->cashMovementId,
            'request_key' => $key,
            'note' => CashAccounts::note($request->note),
        ]);
        $entry = $direction === HandoverDirection::IN
            ? $this->entry($account, CashEntryType::HANDOVER, $request->amount->negated(), $handover, $request)
            : $this->entry($account, CashEntryType::PAYOUT, $request->amount, $handover, $request);
        $this->audit->record($direction === HandoverDirection::IN ? 'courier_cash.receive' : 'courier_cash.payout', $handover, ['balance' => $entry->balance_before], ['balance' => $entry->balance_after], [
            'courier_id' => $request->courierId,
            'amount' => $request->amount->toString(),
            'source' => $handover->source->value,
        ], ['actor' => $request->staff]);

        return new CashHandoverResult($handover, Money::of($entry->balance_after), $position->held);
    }

    private function entry(CourierCashAccount $account, CashEntryType $type, Money $amount, CourierCashHandover $handover, CashHandover $request): CourierCashEntry
    {
        return $this->accounts->write($account, $type, $amount, (int) $request->staff->id, ['branch_id' => $handover->branch_id, 'handover_id' => $handover->id, 'note' => $request->note]);
    }

    /** The key again, from this screen or another: the first one's answer. The same key for other money is a mistake of the client. */
    private function replay(CourierCashHandover $first, HandoverDirection $direction, CashHandover $request): CashHandoverResult
    {
        if ($first->courier_id !== $request->courierId || $first->direction !== $direction || !$request->amount->equals($first->counted_amount)) {
            throw self::keyUsed();
        }
        $entry = CourierCashEntry::query()->where('handover_id', $first->id)->firstOrFail();

        return new CashHandoverResult($first, Money::of($entry->balance_after), Money::sum(...array_values($this->positions->held([$request->courierId], $request->storeId))), true);
    }

    private function refuseMoreThanDue(CashPosition $position, CashHandover $request): void
    {
        $max = $position->maxReceivable(Money::sum(...array_column($this->positions->awaited($request->storeId, $request->courierId), 'goods')));
        if (!$max->isPositive()) {
            throw new CourierRefusal("Kuryerda topshiradigan pul yo'q.", 422, 'nothing_to_hand_over');
        }
        if ($request->amount->isGreaterThan($max)) {
            throw new CourierRefusal("Kuryer buncha pul topshirmaydi: eng ko'pi bilan " . CashText::sum($max) . '.', 422, 'exceeds_due', ['max' => $max->toString()]);
        }
    }

    private function refuseMoreThanCredit(CashPosition $position, CashHandover $request): void
    {
        $max = $position->maxPayout();
        if ($request->amount->isGreaterThan($max)) {
            throw new CourierRefusal("Kuryerga buncha pul qaytarib bo'lmaydi: eng ko'pi bilan " . CashText::sum($max) . '.', 422, 'exceeds_credit', ['max' => $max->toString()]);
        }
    }

    /** The answer of IdempotencyService to a key that came with another request. */
    private static function keyUsed(): CourierRefusal
    {
        return new CourierRefusal("Bu Idempotency-Key boshqa so'rov uchun ishlatilgan. Yangi so'rov uchun yangi kalit yuboring.", 409, '');
    }
}
