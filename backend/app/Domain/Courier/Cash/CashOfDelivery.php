<?php

namespace App\Domain\Courier\Cash;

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
use App\Domain\Courier\Enums\ReturnResult;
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
 * One delivery may see more than one food: what was lost is cooked again and leaves once more. Each is accounted for once. A lost
 * one is a `goods_lost` of the courier who had it, as many as were lost; the customer pays once, and that is the one `collected`, of
 * the courier who took the cash, whoever lost what before. The two are the same money only where they are the same food: the
 * courier's own, written off and not picked up anew since (isTheLostFood()).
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

    /** Whether a delivered order makes any line. */
    public function hasAny(Order $order, Delivery $delivery): bool
    {
        return Money::of($delivery->cash_to_collect)->isPositive() || $this->fee($order, $delivery)->isPositive();
    }

    /**
     * Books a delivered order: `collected`, then `fee_kept`; for a holder of courier_cash.manage `collected` and the
     * hand-over of it. The delivery's row is locked; the account is locked here. Marks the row.
     *
     * @param  array{self: bool, paid: bool}|null  $then  a booking tried again: then()
     * @return bool whether the account changed
     */
    public function book(Order $order, Delivery $delivery, ?int $performedBy, ?array $then = null): bool
    {
        $courierId = (int) $delivery->courier_id;
        $account = $this->accounts->lock((int) $delivery->store_id, [$courierId])[$courierId];
        // On the account already: a person said so meanwhile (`cash_kept`)
        $collected = $this->collected($delivery) !== null;
        if (!$collected && $this->isTheLostFood($delivery, $courierId)) {
            // Lost, found and handed over by the same courier: what it was worth is on their account, a second line would ask for it twice
            $this->issues->open($delivery, $courierId, CourierIssueReason::LOST_THEN_DELIVERED, CourierOpType::DELIVERED, null);
            $delivery->update(['cash_booking' => null, 'cash_booked_at' => null]);

            return false;
        }
        $wrote = !$collected && $this->collect($account, $order, $delivery, $performedBy ?? $courierId, then: $then);
        $delivery->update($wrote || $collected ? ['cash_booking' => CashBooking::BOOKED, 'cash_booked_at' => now()] : ['cash_booking' => null, 'cash_booked_at' => null]);

        return $wrote;
    }

    /**
     * The lines of an order whose cash is with $account's courier. $account is locked.
     *
     * @param  array{self: bool, paid: bool}|null  $then
     * @return bool whether there was anything to write
     */
    public function collect(CourierCashAccount $account, Order $order, Delivery $delivery, int $performedBy, ?int $issueId = null, ?array $then = null): bool
    {
        $about = $this->about($delivery) + ['issue_id' => $issueId];
        $cash = Money::of($delivery->cash_to_collect);
        if ($cash->isPositive()) {
            $this->accounts->write($account, CashEntryType::COLLECTED, $cash, $performedBy, $about);
        }
        if ($then['self'] ?? $this->keepsTheCash(User::query()->find($account->courier_id), (int) $account->store_id)) {
            // No more than they owe: who paid in before the pickup (as anybody may) has handed it over
            $over = Money::min($cash, $account->balance);
            if ($over->isPositive()) {
                $this->handOver($account, $delivery, $over, $performedBy);
            }

            return $cash->isPositive();
        }
        // The pay is the delivery's courier's: one who says they had the cash of an order somebody else has now earned nothing by it
        $fee = $delivery->courier_id === $account->courier_id ? $this->fee($order, $delivery, $then) : Money::zero();
        if ($fee->isPositive()) {
            $this->accounts->write($account, CashEntryType::FEE_KEPT, $fee->negated(), $performedBy, $about);
        }

        return $cash->isPositive() || $fee->isPositive();
    }

    /** The line of the customer's cash, whoever's account it is on: one per delivery (the partial unique index of the table). */
    public function collected(Delivery $delivery): ?CourierCashEntry
    {
        return CourierCashEntry::query()->where('delivery_id', $delivery->id)->where('type', CashEntryType::COLLECTED->value)->first();
    }

    /**
     * Whether the food $courierId has (or had last) is the very one they were charged for: their `goods_lost`, and no pickup of
     * theirs after it. Food they picked up since was cooked again, and is on no line yet; what another courier lost says nothing
     * about them. Ask it with the delivery's row locked: the two lines of its journal are told apart by their ids, which that lock puts in order.
     */
    public function isTheLostFood(Delivery $delivery, int $courierId): bool
    {
        if (!CourierCashEntry::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)->where('type', CashEntryType::GOODS_LOST->value)->exists()) {
            return false;
        }
        $theirs = fn () => DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId);
        $lost = $theirs()->where('type', DeliveryEventType::RETURN_CONFIRMED->value)->where('payload->result', ReturnResult::LOST->value)->max('id');

        return $lost === null || !$theirs()->where('type', DeliveryEventType::PICKED_UP->value)->where('id', '>', $lost)->exists();
    }

    /** A correction about this delivery, `non_cash` or one by hand: $courierId's own, or anybody's. One per courier and delivery. */
    public function reversal(Delivery $delivery, ?int $courierId = null): ?CourierCashEntry
    {
        return CourierCashEntry::query()->where('delivery_id', $delivery->id)->when($courierId !== null, fn ($query) => $query->where('courier_id', $courierId))
            ->whereIn('type', [CashEntryType::NON_CASH->value, CashEntryType::ADJUSTMENT->value])->first();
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

    private function handOver(CourierCashAccount $account, Delivery $delivery, Money $amount, int $performedBy): void
    {
        $handover = CourierCashHandover::create([
            'store_id' => $account->store_id,
            'branch_id' => $delivery->branch_id,
            'courier_id' => $account->courier_id,
            'direction' => HandoverDirection::IN,
            'balance_before' => $account->balance,
            'counted_amount' => $amount->toString(),
            'source' => HandoverSource::SELF,
            'received_by' => $account->courier_id,
            // One per delivery, whoever books it and however often it is tried
            'request_key' => "self:{$delivery->uuid}",
        ]);
        $this->accounts->write($account, CashEntryType::HANDOVER, $amount->negated(), $performedBy, $this->about($delivery) + ['handover_id' => $handover->id]);
    }

    private function deliveredLine(Delivery $delivery): ?DeliveryEvent
    {
        return DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', DeliveryEventType::DELIVERED->value)->orderByDesc('id')->first();
    }

    private function isSelf(Delivery $delivery): bool
    {
        // Read, not the relation: a delivery that has just changed hands may still carry the former courier's
        return $delivery->courier_id !== null && $this->keepsTheCash(User::query()->find($delivery->courier_id), (int) $delivery->store_id);
    }
}
