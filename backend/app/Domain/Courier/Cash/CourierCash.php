<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Deliveries\DeliveryFoods;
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
use App\Domain\Courier\Models\CourierCashEntry;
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
        private readonly DeliveryFoods $foods,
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
        if (!$due->isPositive()) {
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

    public function delivered(Order $order, Delivery $delivery, ?User $actor, bool $writtenOff = false): void
    {
        if (!CashOfDelivery::isOurs($delivery) || $delivery->courier_id === null) {
            return;
        }
        try {
            $due = DB::transaction(function () use ($order, $delivery, $writtenOff) {
                if (!$writtenOff && !$this->cash->hasAny($order, $delivery)) {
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
            foreach ($this->accounts->quickly(fn () => $this->cash->book($order, $delivery, $actor !== null ? (int) $actor->id : null)) as $courierId) {
                $this->accounts->changed((int) $delivery->store_id, $courierId);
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
                // The row forgets who and how much
                $issue->update(['payload' => ['held' => [...($issue->payload['held'] ?? []), ['courier_id' => $holder, 'amount' => Money::of($amount)->toString()]]] + $issue->payload]);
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
            $charged = null;
            // Every food that was lost, also the second one of an order: once, for the caller takes it out of their hands in this transaction.
            // Lost before, found by a decision, and in their hands again: the debt of then is put back
            if ($account !== null) {
                $charged = $this->cash->put($account, CashLines::of($delivery), CashEntryType::GOODS_LOST, $goods, (int) $staff->id, ['note' => $note, 'food_no' => DeliveryFoods::last($delivery)] + $this->cash->about($delivery));
            }
            // Not the note: it may name the customer
            $this->audit->record('courier_cash.goods_lost', $delivery->order, [], [], [
                'short_code' => $delivery->order?->short_code,
                'delivery_uuid' => $delivery->uuid,
                'courier_id' => $delivery->cash_held_by,
                'amount' => Money::of($charged !== null ? $charged->amount : 0)->toString(),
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
        if ($decision === CourierIssueDecision::CASH_SETTLED) {
            // Off the paper already (closedUnseen()); a row that went on is another courier's
            if ($delivery->cash_booking === CashBooking::REVIEW) {
                $delivery->update(['cash_booking' => null]);
            }

            return;
        }

        // Both say that the customer got the food from this courier; `cash_kept`: and that their cash is with them
        $courierId = (int) $issue->courier_id;
        $kept = $decision === CourierIssueDecision::CASH_KEPT;
        $lines = CashLines::of($delivery);
        if ($issue->reason === CourierIssueReason::LOST_THEN_DELIVERED) {
            // Not the one that was found, as it was booked: that one is lost, and this is what the courier before them had on the way (and
            // has no more; it may have been written off as theirs since), or was cooked again
            $word = $this->foods->toldBy($delivery, $courierId, $issue->saidAt(), true, $issue->heardAt());
            $found = $lines->written([CashEntryType::GOODS_LOST])->first(fn (CourierCashEntry $line) => !$lines->holds($line));
            $under = $word->writtenOff && $word->food !== $found?->food_no ? $lines->loss($word->food) : null;
            // Or it is a later one of their own that the staff have written down as back
            $later = !$word->writtenOff && !$word->othersStays && $word->food !== $found?->food_no && $word->food <= DeliveryFoods::last($delivery);
            $theirs = $under !== null || $later || ($delivery->cash_held_by !== null && !$word->othersStays);
            $food = $theirs ? $word->food : DeliveryFoods::last($delivery) + 1;
            $wrong = collect([$found, $under !== null && $lines->holds($under) ? $under : null])->filter();
            $row = $theirs ? $this->foods->handedOver($delivery, $word) : ['food_no' => $food];
        } else {
            $said = $issue->aboutTheHandOver();
            $word = $this->foods->toldBy($delivery, $courierId, $said->saidAt(), heard: $said->heardAt());
            $food = $word->food;
            // Which food it was is said once: a second word about the same hand-over moves the cash only
            $answered = $issue->isAnsweredSince($said->heardAt());
            $loss = $answered ? null : $lines->loss($food);
            $wrong = collect($loss !== null && $lines->holds($loss) ? [$loss] : []);
            $row = $answered ? [] : $this->foods->handedOver($delivery, $word);
        }
        // Charged by hand for this very sum while the question was open: that was the answer, and it is written as what it is
        $charge = $lines->charge();
        if ($kept && $charge !== null && $charge->courier_id === $courierId && $lines->holds($charge) && $issue->created_at?->lte($charge->created_at) && Money::of($delivery->cash_to_collect)->equals($charge->amount)) {
            $wrong->push($charge);
        }
        // The customer paid once, and got it back or not: whatever else is said of this cash on anybody's account
        $wrong = $wrong->concat($lines->holding([CashEntryType::COLLECTED, CashEntryType::FEE_KEPT, CashEntryType::HANDOVER, CashEntryType::NON_CASH])
            ->filter(fn (CourierCashEntry $line) => !$kept || $line->courier_id !== $courierId));

        $changed = $this->accounts->quicklyOrBusy(function () use ($issue, $staff, $order, $delivery, $courierId, $kept, $lines, $food, $wrong) {
            $accounts = $this->accounts->lock((int) $delivery->store_id, [$courierId, $delivery->cash_held_by, ...$lines->couriers()]);
            foreach ($wrong as $line) {
                $this->cash->takeBack($accounts[$line->courier_id], $lines, $line, (int) $staff->id, (int) $issue->id);
            }
            if ($kept && !$this->cash->collect($accounts[$courierId], $lines, $order, $delivery, (int) $staff->id, $food, (int) $issue->id)) {
                throw new OrderTransitionException(self::NO_CASH_TEXT, 422, 'decision_not_allowed', ['decisions' => array_values(array_map(fn (CourierIssueDecision $one) => $one->value,
                    array_filter($issue->reason->decisions(), fn (CourierIssueDecision $one) => $one !== CourierIssueDecision::CASH_KEPT)))]);
            }

            return array_keys($accounts);
        });
        $delivery->update($kept ? ['cash_booking' => CashBooking::BOOKED, 'cash_booked_at' => now()] : ['cash_booking' => null]);
        if (array_key_exists('cash_held_by', $row)) {
            // Nobody holds it any more, and nobody is asked to bring it back
            $row['return_pending'] = false;
        }
        if ($delivery->fill($row)->isDirty()) {
            $delivery->discardChanges();
            $writer->save($delivery, $row);
            event(new DeliveryUpdated($delivery));
        }
        if ($issue->reason !== CourierIssueReason::LOST_THEN_DELIVERED && $word->unsure && $wrong->contains(fn (CourierCashEntry $line) => $line->type === CashEntryType::GOODS_LOST)) {
            // Booked as the lost food, found. Whether it was that one is a question of its own
            $this->issues->open($delivery, $courierId, CourierIssueReason::LOST_THEN_DELIVERED, CourierOpType::DELIVERED, $said->op_id);
        }
        foreach ($changed as $courier) {
            $this->accounts->changed((int) $delivery->store_id, $courier);
        }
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
