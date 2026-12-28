<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Deliveries\SyncIssues;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Notify\CashRefusals;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.3, 5.4; docs/PHASE7_K2_PLAN.md 2.4): the couriers' cash as the moves of a delivery see it.
 * The rules of every method are in the contract. Cash that changes hands at the store: CashDesk; corrections: CashOffice.
 */
class CourierCash implements CourierCashBook
{
    public const LIMIT_TEXT = "Kuryer avval kassaga pul to'lashi kerak.";

    public const NO_CASH_TEXT = "Bu buyurtmada kuryer olgan naqd pul yo'q.";

    public function __construct(
        private readonly CashAccounts $accounts,
        private readonly CashPositions $positions,
        private readonly CashOfDelivery $cash,
        private readonly SyncIssues $issues,
        private readonly AuditLogger $audit,
        private readonly CashGlance $glance,
    ) {}

    public function active(): bool
    {
        return true;
    }

    public function beforePickup(Order $order, Delivery $delivery, int $courierId, ?DeliveryOp $op, bool $override): void
    {
        if (!CashOfDelivery::isOurs($delivery) || $delivery->cash_held_by === $courierId) {
            return;
        }
        if ($op === null || !$op->filled) {
            $this->askTheLimit($order, $delivery, $courierId, $op, $override);

            return;
        }
        // The food left, and the order may end with this very move: whatever happens here, it goes on. The one write that is
        // not inside quickly() is the issue's, in a savepoint of its own (askTheLimit)
        try {
            $this->askTheLimit($order, $delivery, $courierId, $op, $override);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @throws OrderTransitionException
     */
    private function askTheLimit(Order $order, Delivery $delivery, int $courierId, ?DeliveryOp $op, bool $override): void
    {
        $storeId = (int) $delivery->store_id;
        $settings = CourierSettings::forStore($storeId);
        $goods = CashOfDelivery::goods($order, $settings->pay_mode);
        if (!$goods->isPositive() || $this->cash->keepsTheCash(User::query()->find($courierId), $storeId)) {
            return;
        }
        try {
            $account = $this->accounts->quicklyOrBusy(fn () => $this->accounts->lock($storeId, [$courierId, $delivery->cash_held_by]))[$courierId];
        } catch (OrderTransitionException $e) {
            if ($op === null || !$op->filled) {
                throw $e;
            }
            // Nobody is refused here: whether there is something to look at can be read without the lock
            $account = $this->accounts->find($storeId, $courierId);
        }
        $position = $this->positions->of($storeId, $courierId, $account, $settings);
        $due = $position->missingFor($goods);
        // Written off as lost, and the same courier hands it over after all: its worth is in the balance already, not in hand again. Only
        // of a row that is out: what is picked up at the store, or taken over on the way, was cooked again (dueAtPickup() says the same)
        if (!$due->isPositive() || ($delivery->state->hasLeftStore() && !$delivery->handover_pending && $this->cash->isTheLostFood($delivery, $courierId))) {
            return;
        }
        if ($op !== null && ($op->offline || $op->filled)) {
            DB::transaction(fn () => $this->issues->open($delivery, $courierId, CourierIssueReason::OVER_LIMIT, CourierOpType::PICKED_UP, $op->filled ? null : $op->opId));

            return;
        }
        if ($override) {
            $this->audit->record('courier_cash.limit_overridden', $order, [], [], [
                'short_code' => $order->short_code,
                'delivery_uuid' => $delivery->uuid,
                'courier_id' => $courierId,
                'due' => $due->toString(),
                'limit' => $position->limit->toString(),
            ]);

            return;
        }

        rescue(fn () => app(CashRefusals::class)->add((int) $order->id, $courierId));

        throw new OrderTransitionException(self::LIMIT_TEXT, 409, self::CASH_LIMIT, ['due' => $due->toString()]);
    }

    public function moved(Delivery $delivery, ?int $from, ?int $to): void
    {
        if (!CashOfDelivery::isOurs($delivery)) {
            return;
        }
        try {
            // An account is made only for food that is worth something: a store without the app gets no row by a reconcile
            $this->accounts->quickly(fn () => $this->accounts->lock((int) $delivery->store_id, [$from, $to], make: Money::of($delivery->cash_held_amount ?? 0)->isPositive()));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function delivered(Order $order, Delivery $delivery, ?User $actor): void
    {
        if (!CashOfDelivery::isOurs($delivery) || $delivery->courier_id === null) {
            return;
        }
        try {
            $due = DB::transaction(function () use ($order, $delivery) {
                if (!$this->cash->hasAny($order, $delivery)) {
                    return false;
                }
                $delivery->update(['cash_booking' => CashBooking::DUE]);

                return true;
            });
            if (!$due) {
                return;
            }
        } catch (Throwable $e) {
            $delivery->discardChanges();
            report($e);

            return;
        }
        try {
            if ($this->accounts->quickly(fn () => $this->cash->book($order, $delivery, $actor !== null ? (int) $actor->id : null))) {
                $this->accounts->changed((int) $delivery->store_id, $delivery->courier_id);
            }
        } catch (Throwable $e) {
            // Rolled back to the savepoint: the row says `due` (so must its copy in memory, the shift's counter reads it), and
            // RetryCourierCashBookings books it
            $delivery->forceFill(['cash_booking' => CashBooking::DUE, 'cash_booked_at' => null])->syncOriginal();
            report($e);
            $this->cash->markDue($delivery);
        }
    }

    public function closedUnseen(Delivery $delivery, int $holder, string $amount): void
    {
        if (!CashOfDelivery::isOurs($delivery) || !Money::of($amount === '' ? 0 : $amount)->isPositive()) {
            return;
        }
        // Only a row that has ended has cash to be decided about; food that another courier got goes on with them
        $ended = $delivery->state->isFinal();
        try {
            DB::transaction(function () use ($delivery, $holder, $amount, $ended) {
                if ($ended) {
                    $delivery->update(['cash_booking' => CashBooking::REVIEW]);
                }
                $issue = $this->issues->open($delivery, $holder, CourierIssueReason::CASH_UNSETTLED, CourierOpType::DELIVERED, null);
                // The row forgets who and how much, and an open issue may be of an earlier holder. The cash asked about is the last one's
                $issue->update(['payload' => ['held' => [...($issue->payload['held'] ?? []), ['courier_id' => $holder, 'amount' => Money::of($amount)->toString()]]] + $issue->payload]
                    + ($ended ? ['courier_id' => $holder] : []));
            });
        } catch (Throwable $e) {
            if ($ended) {
                $delivery->forceFill(['cash_booking' => null])->syncOriginal();
            }
            report($e);
        }
    }

    public function lost(Delivery $delivery, User $staff, ?string $note): void
    {
        $goods = Money::of($delivery->cash_held_amount ?? 0);
        if (!CashOfDelivery::isOurs($delivery) || $delivery->cash_held_by === null) {
            return;
        }
        $this->accounts->quicklyOrBusy(function () use ($delivery, $staff, $note, $goods) {
            // Paid online: nothing to charge, but who lost it is written down all the same (below)
            $account = $goods->isPositive() ? $this->accounts->lock((int) $delivery->store_id, [$delivery->cash_held_by])[$delivery->cash_held_by] : null;
            // Every food that was lost, also the second one of an order: once, for the caller takes it out of their hands in this transaction
            if ($account !== null) {
                $this->accounts->write($account, CashEntryType::GOODS_LOST, $goods, (int) $staff->id, ['note' => $note] + $this->cash->about($delivery));
            }
            // Not the note: it may name the customer
            $this->audit->record('courier_cash.goods_lost', $delivery->order, [], [], [
                'short_code' => $delivery->order?->short_code,
                'delivery_uuid' => $delivery->uuid,
                'courier_id' => $delivery->cash_held_by,
                'amount' => $goods->toString(),
            ], ['actor' => $staff]);
        });
        if ($goods->isPositive()) {
            $this->accounts->changed((int) $delivery->store_id, $delivery->cash_held_by);
        }
    }

    public function settledIssue(CourierSyncIssue $issue, CourierIssueDecision $decision, User $staff): void
    {
        $order = Order::query()->findOrFail(Delivery::query()->whereKey($issue->delivery_id)->value('order_id'));
        $writer = app(DeliveryWriter::class);
        $delivery = $writer->of($order);
        if ($delivery === null || !$decision->isAboutCash() || !CashOfDelivery::isOurs($delivery)) {
            return;
        }
        // Whoever said "delivered" has the customer's money, whoever holds the food on paper
        $courierId = $issue->type === CourierOpType::DELIVERED ? (int) $issue->courier_id : $delivery->cash_held_by ?? (int) $issue->courier_id;

        $this->accounts->quicklyOrBusy(function () use ($issue, $decision, $staff, $order, $delivery, $writer, $courierId) {
            $account = $this->accounts->lock((int) $delivery->store_id, [$courierId, $delivery->cash_held_by])[$courierId];
            $kept = $decision === CourierIssueDecision::CASH_KEPT;
            // Goods that vanished from a row that went on: off the paper already, and what is on it now is the next courier's
            $elsewhere = $decision === CourierIssueDecision::CASH_SETTLED && $issue->reason === CourierIssueReason::CASH_UNSETTLED && $delivery->cash_booking !== CashBooking::REVIEW;
            $lost = $this->cash->isTheLostFood($delivery, $courierId);
            // Nor is it theirs when they lost their own: the food on paper was cooked again
            $elsewhere = $elsewhere || ($lost && $delivery->cash_held_by !== null && $delivery->cash_held_by !== $courierId);
            if ($kept) {
                if ($lost || $this->cash->collected($delivery) !== null || $this->cash->reversal($delivery, $courierId) !== null) {
                    // The customer's cash is on an account, or this courier was charged for this very food: not asked for twice, and not
                    // passed over in silence. The issue is closed with another decision; who owes it is put right by CashOffice
                    throw new OrderTransitionException(CashOffice::CHARGED_TEXT, 409, 'already_charged');
                }
                if (!$this->cash->collect($account, $order, $delivery, (int) $staff->id, (int) $issue->id)) {
                    throw new OrderTransitionException(self::NO_CASH_TEXT, 422, 'decision_not_allowed', ['decisions' => array_values(array_map(fn (CourierIssueDecision $one) => $one->value,
                        array_filter($issue->reason->decisions(), fn (CourierIssueDecision $one) => $one !== CourierIssueDecision::CASH_KEPT)))]);
                }
            }
            if ($delivery->cash_booking === CashBooking::REVIEW) {
                $delivery->update($kept ? ['cash_booking' => CashBooking::BOOKED, 'cash_booked_at' => now()] : ['cash_booking' => null]);
            }
            // The customer has the food: nobody holds it any more, and nobody is asked to bring it back
            if (!$elsewhere && ($delivery->cash_held_by !== null || $delivery->return_pending)) {
                $writer->save($delivery, ['cash_held_by' => null, 'cash_held_amount' => null, 'return_pending' => false]);
                event(new DeliveryUpdated($delivery));
            }
        });
        $this->accounts->changed((int) $delivery->store_id, $courierId);
    }

    public function summary(int $storeId, int $courierId): ?array
    {
        $position = $this->positions->of($storeId, $courierId, $this->accounts->find($storeId, $courierId));

        return ['balance' => $position->balance->toString(), 'held' => $position->held->toString(), 'limit' => $position->limit->toString()];
    }

    public function dueAtPickup(Order $order, Delivery $delivery, int $courierId): string
    {
        $storeId = (int) $delivery->store_id;
        if (!CashOfDelivery::isOurs($delivery) || $delivery->cash_held_by === $courierId) {
            return Money::zero()->toString();
        }
        $goods = CashOfDelivery::goods($order, $this->glance->settings($storeId)->pay_mode);
        if (!$goods->isPositive() || $this->cash->keepsTheCash($this->glance->person($storeId, $courierId), $storeId)) {
            return Money::zero()->toString();
        }

        return $this->glance->position($storeId, $courierId)->missingFor($goods)->toString();
    }

    public function outstanding(int $courierId, ?int $storeId = null): ?array
    {
        $stores = $storeId !== null ? [$storeId] : CourierCashAccount::query()->where('courier_id', $courierId)->pluck('store_id')
            ->merge(Delivery::query()->where('cash_held_by', $courierId)->distinct()->pluck('store_id'))
            ->merge(Delivery::query()->where('cash_booking', CashBooking::DUE->value)->where('courier_id', $courierId)->distinct()->pluck('store_id'))->map(intval(...))->unique()->values()->all();
        [$balance, $held, $open] = [Money::zero(), Money::zero(), false];
        foreach ($stores as $store) {
            $account = $this->accounts->find($store, $courierId);
            $here = [Money::of($account !== null ? $account->balance : 0), Money::zero()];
            // Asked of every employee who is removed, in every store: whoever has nothing there costs one read of the deliveries
            if ($this->positions->any($courierId, $store)) {
                // Delivered and not booked yet: theirs to pay in, whether the booking worked or not
                $here = [$here[0]->plus($this->positions->due([$courierId], $store)[$courierId] ?? 0), Money::of($this->positions->inHand([$courierId], $store)[$courierId] ?? 0)];
            }
            // What one store owes them does not settle what they owe another
            $open = $open || !$here[0]->isZero() || !$here[1]->isZero();
            [$balance, $held] = [$balance->plus($here[0]), $held->plus($here[1])];
        }

        return $open ? ['balance' => $balance->toString(), 'held' => $held->toString()] : null;
    }

    public function balances(int $storeId, array $courierIds): array
    {
        $balances = array_fill_keys($courierIds, Money::zero()->toString());
        foreach (CourierCashAccount::query()->where('store_id', $storeId)->whereIn('courier_id', $courierIds)->get(['courier_id', 'balance']) as $account) {
            $balances[$account->courier_id] = (string) $account->balance;
        }

        return $balances;
    }
}
