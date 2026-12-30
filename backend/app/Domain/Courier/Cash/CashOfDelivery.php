<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Deliveries\DeliveryFoods;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Deliveries\SyncIssues;
use App\Domain\Courier\Earnings\CourierPay;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\HandoverSource;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.3, 5.4): the cash of one delivery: what its food is worth to the courier's account, and
 * the lines a delivered one makes. Used inside the move (CourierCash) and by the retry (RetryCourierCashBookings).
 *
 * One delivery may see more than one food (DeliveryFoods): what was lost is cooked again and leaves once more. Each is accounted for once.
 * A lost one is a `goods_lost` of the courier who had it, under its number; the customer pays once, and that is the one `collected` that
 * holds, of the courier who took the cash. A food that was lost and is with the customer after all was not lost: its `goods_lost` is taken
 * back, whoever's it is, and the cash is booked as any other. The lines of a delivery, and which of them hold: CashLines.
 */
class CashOfDelivery
{
    /**
     * The key of the `delivered` line whose cash could not be booked: `{self: bool, paid: bool}`, who its courier was at the door:
     * keepsTheCash(), and whether the store paid them (CourierPay). They may be promoted, demoted or gone when it is booked
     */
    public const DUE = 'cash_due';

    public function __construct(
        private readonly CashAccounts $accounts,
        private readonly PermissionService $permissions,
        private readonly SyncIssues $issues,
    ) {}

    /** Only the store's own couriers have an account (7B). */
    public static function isOurs(Delivery $delivery): bool
    {
        // The column, not the cast: it takes `fleet` already, the enum does not
        return ($delivery->getAttributes()['courier_kind'] ?? CourierKind::OWN->value) === CourierKind::OWN->value;
    }

    /** S: the cash worth of an order's food at the pickup: the rule by which DeliveryWriter puts it on the row, for a mode known already. */
    public static function goods(Order $order, CourierPayMode $mode): Money
    {
        $cash = DeliveryWriter::cashToCollect($order);

        return $mode === CourierPayMode::DELIVERY_FEE && $cash->isPositive() ? Money::max($cash->minus($order->delivery_price), 0) : $cash;
    }

    /** What a delivered order that is not booked yet adds to the balance of its courier: its cash without the fee they keep, nothing where they hand it over at once. */
    public function expected(Order $order, Delivery $delivery): Money
    {
        $then = $this->then($delivery);

        return ($then['self'] ?? $this->isSelf($delivery)) ? Money::zero() : Money::of($delivery->cash_to_collect)->minus($this->fee($order, $delivery, $then));
    }

    /** The booking failed: who the courier is now goes on the journal's line. In savepoints: the delivery goes on, whatever fails here too. */
    public function markDue(Delivery $delivery): void
    {
        rescue(fn () => DB::transaction(function () use ($delivery) {
            $line = $this->deliveredLine($delivery);
            $line?->update(['payload' => [self::DUE => ['self' => $this->isSelf($delivery), 'paid' => CourierPay::paid($delivery)]] + $line->payload]);
        }));
    }

    /**
     * What markDue() wrote; null: nothing (it failed too, or the line is pruned), and who they are now is asked.
     *
     * @return array{self: bool, paid: bool}|null
     */
    public function then(Delivery $delivery): ?array
    {
        $due = $this->deliveredLine($delivery)->payload[self::DUE] ?? null;

        return is_array($due) && isset($due['self'], $due['paid']) ? ['self' => (bool) $due['self'], 'paid' => (bool) $due['paid']] : null;
    }

    /**
     * The owner or a manager of the store who delivers by themselves: the money is with the store already, no limit is asked
     * of them and they keep no fee.
     */
    public function keepsTheCash(?User $courier, int $storeId): bool
    {
        return $courier !== null && (int) $courier->store_id === $storeId && $this->permissions->has($courier, Permission::COURIER_CASH_MANAGE);
    }

    /** keepsTheCash() of the delivery's own courier; whoever of the staff carries it themself (`self`) is one, whatever their role. */
    public function keepsTheCashOf(Delivery $delivery, int $courierId): bool
    {
        return ($delivery->self && $delivery->courier_id === $courierId) || $this->keepsTheCash(User::query()->find($courierId), (int) $delivery->store_id);
    }

    /** Whether a delivered order makes any line. */
    public function hasAny(Order $order, Delivery $delivery): bool
    {
        return Money::of($delivery->cash_to_collect)->isPositive() || $this->fee($order, $delivery)->isPositive();
    }

    /**
     * Books a delivered order: takes back the loss of the food it was delivered with, if there is one, then `collected` and `fee_kept`; for a
     * holder of courier_cash.manage `collected` and the hand-over of it. The delivery's row is locked; the accounts are locked here. Marks
     * the row.
     *
     * @param  array{self: bool, paid: bool}|null  $then  a booking tried again: then()
     * @return list<int> the couriers whose accounts changed
     */
    public function book(Order $order, Delivery $delivery, ?int $performedBy, ?array $then = null): array
    {
        $courierId = (int) $delivery->courier_id;
        $lines = CashLines::of($delivery);
        if ($lines->holding([CashEntryType::COLLECTED])->isNotEmpty()) {
            // On an account already: a person said so meanwhile (`cash_kept`)
            $delivery->update(['cash_booking' => CashBooking::BOOKED, 'cash_booked_at' => now()]);

            return [];
        }
        $said = $this->deliveredLine($delivery);
        $food = $said->food_no ?? DeliveryFoods::last($delivery);
        $loss = $lines->loss($food);
        $loss = $loss !== null && $lines->holds($loss) ? $loss : null;
        $accounts = $this->accounts->lock((int) $delivery->store_id, [$courierId, $loss?->courier_id]);
        $changed = [];
        if ($loss !== null) {
            $this->takeBack($accounts[$loss->courier_id], $lines, $loss, $performedBy ?? $courierId);
            $changed[] = $loss->courier_id;
            if (($found = $said->payload[DeliveryFoods::FOUND] ?? null) !== null) {
                // Or did they carry another one? Nobody told of a pickup: a person says so (`cash_kept`), and the loss is put back
                $this->issues->open($delivery, $courierId, CourierIssueReason::LOST_THEN_DELIVERED, CourierOpType::DELIVERED, is_string($found) ? $found : null);
            }
        }
        if ($this->collect($accounts[$courierId], $lines, $order, $delivery, $performedBy ?? $courierId, $food, then: $then)) {
            $changed[] = $courierId;
        }
        $delivery->update($changed !== [] ? ['cash_booking' => CashBooking::BOOKED, 'cash_booked_at' => now()] : ['cash_booking' => null, 'cash_booked_at' => null]);

        return array_values(array_unique($changed));
    }

    /**
     * The lines of an order whose cash is with $account's courier. $account is locked.
     *
     * @param  int  $food  which one the customer got
     * @param  array{self: bool, paid: bool}|null  $then
     * @return bool whether there is anything to say: the lines hold now
     */
    public function collect(CourierCashAccount $account, CashLines $lines, Order $order, Delivery $delivery, int $performedBy, int $food, ?int $issueId = null, ?array $then = null): bool
    {
        $about = $this->about($delivery) + ['issue_id' => $issueId, 'food_no' => $food];
        $cash = Money::of($delivery->cash_to_collect);
        if ($cash->isPositive()) {
            $this->put($account, $lines, CashEntryType::COLLECTED, $cash, $performedBy, $about);
        }
        if ($then['self'] ?? $this->keepsTheCashOf($delivery, $account->courier_id)) {
            // No more than they owe: who paid in before the pickup (as anybody may) has handed it over
            $over = Money::min($cash, $account->balance);
            if ($over->isPositive()) {
                $this->handOver($account, $lines, $delivery, $over, $performedBy);
            }

            return $cash->isPositive();
        }
        // The pay is the delivery's courier's: one who says they had the cash of an order somebody else has now earned nothing by it
        $fee = $delivery->courier_id === $account->courier_id ? $this->fee($order, $delivery, $then) : Money::zero();
        if ($fee->isPositive()) {
            $this->put($account, $lines, CashEntryType::FEE_KEPT, $fee->negated(), $performedBy, $about);
        }

        return $cash->isPositive() || $fee->isPositive();
    }

    /**
     * Takes $line back, or, where it was taken back before, puts it back: the same sum, the other way round. $account, the line's
     * courier's, is locked.
     */
    public function takeBack(CourierCashAccount $account, CashLines $lines, CourierCashEntry $line, int $performedBy, ?int $issueId = null, ?string $note = null): CourierCashEntry
    {
        $last = $lines->lastOf($line);
        $entry = $this->accounts->write($account, CashEntryType::ADJUSTMENT, Money::of($last->amount)->negated(), $performedBy, [
            'branch_id' => $line->branch_id, 'order_id' => $line->order_id, 'delivery_id' => $line->delivery_id,
            'food_no' => $line->food_no, 'reverses_id' => $last->id, 'issue_id' => $issueId, 'note' => $note,
        ]);
        $lines->add($entry);

        return $entry;
    }

    /**
     * A line of this courier's that a delivery has once (a loss: once for each food, `food_no`): written, put back where it was taken back
     * (with the sum it had), left alone where it holds. The unique indexes of the journal count the lines that were taken back too.
     *
     * @param  array{branch_id?: int|null, order_id?: int|null, delivery_id?: int|null, handover_id?: int|null, issue_id?: int|null, food_no?: int|null, note?: string|null}  $about
     * @return CourierCashEntry|null what was written; null: it holds already
     */
    public function put(CourierCashAccount $account, CashLines $lines, CashEntryType $type, Money $amount, int $performedBy, array $about): ?CourierCashEntry
    {
        $line = $lines->written([$type], $account->courier_id)
            ->first(fn (CourierCashEntry $line) => $type !== CashEntryType::GOODS_LOST || $line->food_no === ($about['food_no'] ?? null));
        if ($line === null) {
            $entry = $this->accounts->write($account, $type, $amount, $performedBy, $about);
            $lines->add($entry);

            return $entry;
        }

        return $lines->holds($line) ? null : $this->takeBack($account, $lines, $line, $performedBy, $about['issue_id'] ?? null, $about['note'] ?? null);
    }

    /**
     * @return array{branch_id: int|null, order_id: int, delivery_id: int}
     */
    public function about(Delivery $delivery): array
    {
        return ['branch_id' => $delivery->branch_id, 'order_id' => $delivery->order_id, 'delivery_id' => $delivery->id];
    }

    /**
     * The delivery fee the courier keeps: the very sum they are shown to have earned (CourierPay), of a cash order and of one paid online alike.
     *
     * @param  array{self: bool, paid: bool}|null  $then
     */
    private function fee(Order $order, Delivery $delivery, ?array $then = null): Money
    {
        return ($then['paid'] ?? CourierPay::paid($delivery)) ? CourierPay::fee($order, $delivery) : Money::zero();
    }

    private function handOver(CourierCashAccount $account, CashLines $lines, Delivery $delivery, Money $amount, int $performedBy): void
    {
        $before = $lines->written([CashEntryType::HANDOVER], $account->courier_id)->first();
        $handover = $before !== null ? null : CourierCashHandover::create([
            'store_id' => $account->store_id,
            'branch_id' => $delivery->branch_id,
            'courier_id' => $account->courier_id,
            'direction' => HandoverDirection::IN,
            'balance_before' => $account->balance,
            'counted_amount' => $amount->toString(),
            'source' => HandoverSource::SELF,
            'received_by' => $account->courier_id,
            // One per delivery and courier, whoever books it and however often it is tried
            'request_key' => "self:{$delivery->uuid}" . ($account->courier_id === $delivery->courier_id ? '' : ":{$account->courier_id}"),
        ]);
        $this->put($account, $lines, CashEntryType::HANDOVER, $amount->negated(), $performedBy, $this->about($delivery) + ['handover_id' => $handover?->id]);
    }

    private function deliveredLine(Delivery $delivery): ?DeliveryEvent
    {
        return DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', DeliveryEventType::DELIVERED->value)->orderByDesc('id')->first();
    }

    private function isSelf(Delivery $delivery): bool
    {
        // Read, not the relation: a delivery that has just changed hands may still carry the former courier's
        return $delivery->courier_id !== null && $this->keepsTheCashOf($delivery, $delivery->courier_id);
    }
}
