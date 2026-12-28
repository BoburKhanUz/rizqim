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
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\HandoverSource;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Support\Money;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.3, 5.4): the cash of one delivery: what its food is worth to the courier's account, and
 * the lines a delivered one makes. Used inside the move (CourierCash) and by the retry (RetryCourierCashBookings).
 */
class CashOfDelivery
{
    /** What an entry of a delivery's cash may be: one of them per delivery (the partial unique index of the table) */
    private const CHARGES = [CashEntryType::COLLECTED, CashEntryType::GOODS_LOST];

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

    /** What a delivered order adds to the balance of its courier: its cash without the fee they keep, nothing where they hand it over at once. */
    public function expected(Order $order, Delivery $delivery): Money
    {
        return $this->isSelf($delivery) ? Money::zero() : Money::of($delivery->cash_to_collect)->minus($this->fee($order, $delivery));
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
     * @return bool whether the account changed
     */
    public function book(Order $order, Delivery $delivery, ?int $performedBy): bool
    {
        $courierId = (int) $delivery->courier_id;
        $account = $this->accounts->lock((int) $delivery->store_id, [$courierId])[$courierId];
        $charged = $this->charge($delivery)?->type;
        if ($charged === CashEntryType::GOODS_LOST) {
            // What it was worth is on an account already: a second line would ask for the same money twice
            $this->issues->open($delivery, $courierId, CourierIssueReason::LOST_THEN_DELIVERED, CourierOpType::DELIVERED, null);
            $delivery->update(['cash_booking' => null, 'cash_booked_at' => null]);

            return false;
        }
        // On the account already: a person said so meanwhile (`cash_kept`)
        $wrote = $charged === null && $this->collect($account, $order, $delivery, $performedBy ?? $courierId);
        $delivery->update($wrote || $charged !== null ? ['cash_booking' => CashBooking::BOOKED, 'cash_booked_at' => now()] : ['cash_booking' => null, 'cash_booked_at' => null]);

        return $wrote;
    }

    /**
     * The lines of an order whose cash is with $account's courier. $account is locked.
     *
     * @return bool whether there was anything to write
     */
    public function collect(CourierCashAccount $account, Order $order, Delivery $delivery, int $performedBy, ?int $issueId = null): bool
    {
        $about = $this->about($delivery) + ['issue_id' => $issueId];
        $cash = Money::of($delivery->cash_to_collect);
        if ($cash->isPositive()) {
            $this->accounts->write($account, CashEntryType::COLLECTED, $cash, $performedBy, $about);
        }
        if ($this->keepsTheCash(User::query()->find($account->courier_id), (int) $account->store_id)) {
            // No more than they owe: who paid in before the pickup (as anybody may) has handed it over
            $over = Money::min($cash, $account->balance);
            if ($over->isPositive()) {
                $this->handOver($account, $delivery, $over, $performedBy);
            }

            return $cash->isPositive();
        }
        // The pay is the delivery's courier's: one who says they had the cash of an order somebody else has now earned nothing by it
        $fee = $delivery->courier_id === $account->courier_id ? $this->fee($order, $delivery) : Money::zero();
        if ($fee->isPositive()) {
            $this->accounts->write($account, CashEntryType::FEE_KEPT, $fee->negated(), $performedBy, $about);
        }

        return $cash->isPositive() || $fee->isPositive();
    }

    /** The line that put this delivery's cash on somebody's account, if any did: `collected` or `goods_lost`. */
    public function charge(Delivery $delivery): ?CourierCashEntry
    {
        return CourierCashEntry::query()->where('delivery_id', $delivery->id)->whereIn('type', array_column(self::CHARGES, 'value'))->first();
    }

    /** The line that took it off again: `non_cash`, or a correction. */
    public function reversal(Delivery $delivery): ?CourierCashEntry
    {
        return CourierCashEntry::query()->where('delivery_id', $delivery->id)
            ->whereIn('type', [CashEntryType::NON_CASH->value, CashEntryType::ADJUSTMENT->value])->first();
    }

    /**
     * @return array{branch_id: int|null, order_id: int, delivery_id: int}
     */
    public function about(Delivery $delivery): array
    {
        return ['branch_id' => $delivery->branch_id, 'order_id' => $delivery->order_id, 'delivery_id' => $delivery->id];
    }

    /** The delivery fee the courier keeps: the very sum they are shown to have earned (CourierPay), of a cash order and of one paid online alike. */
    private function fee(Order $order, Delivery $delivery): Money
    {
        return CourierPay::paid($delivery) ? CourierPay::fee($order, $delivery) : Money::zero();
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

    private function isSelf(Delivery $delivery): bool
    {
        // Read, not the relation: a delivery that has just changed hands may still carry the former courier's
        return $delivery->courier_id !== null && $this->keepsTheCash(User::query()->find($delivery->courier_id), (int) $delivery->store_id);
    }
}
