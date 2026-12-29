<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Courier\Staff\StaffDeliveries;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.3, 5.4): what the staff put right on a courier's account without any cash changing
 * hands, and the courier's own limit. Each is audited.
 */
class CashOffice
{
    public const REVERSED_TEXT = 'Bu buyurtma puli kuryer hisobidan allaqachon chiqarilgan.';

    public const CHARGED_TEXT = 'Bu buyurtma uchun kuryer hisobiga allaqachon yozilgan.';

    public function __construct(
        private readonly CashAccounts $accounts,
        private readonly CashPositions $positions,
        private readonly CashOfDelivery $cash,
        private readonly CashPeople $people,
        private readonly RetryCourierCashBookings $bookings,
        private readonly OrderStatusService $orders,
        private readonly DeliveryWriter $writer,
        private readonly PermissionService $permissions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * "Mijoz o'tkazma bilan to'lagan": the whole cash of a delivered order off the account it is on, once. $commit as in shortage().
     *
     * @param  (\Closure(): void)|null  $commit
     * @return Money the balance
     *
     * @throws CourierRefusal 404 not_found; 422 not_collected; 409 already_reversed, busy
     */
    public function nonCash(int $storeId, int $courierId, string $orderUuid, string $note, User $staff, ?\Closure $commit = null): Money
    {
        $this->refuseStranger($storeId, $courierId);
        $order = $this->order($storeId, $orderUuid);
        $this->bookings->ofCourier($storeId, $courierId);

        // The order first, as in every move of a delivery
        return $this->answer($storeId, $courierId, fn () => $this->orders->locked($order, function (Order $order) use ($storeId, $courierId, $note, $staff, $commit) {
            $delivery = $this->writer->of($order);

            return $this->accounts->quicklyOrBusy(function () use ($storeId, $courierId, $order, $delivery, $note, $staff, $commit) {
                $account = $this->accounts->lock($storeId, [$courierId])[$courierId];
                $lines = $delivery !== null ? CashLines::of($delivery) : null;
                $collected = $lines?->holding([CashEntryType::COLLECTED], $courierId)->first();
                // Delivered by a manager: the hand-over of it is on the books already, nothing of it is owed
                if ($lines === null || $collected === null || $lines->holding([CashEntryType::HANDOVER], $courierId)->isNotEmpty()) {
                    throw new CourierRefusal('Bu buyurtma puli kuryer hisobiga yozilmagan.', 422, 'not_collected');
                }
                // Their own: what another courier was charged with by hand is not this cash
                if ($lines->holding([CashEntryType::NON_CASH], $courierId)->isNotEmpty()) {
                    throw new CourierRefusal(self::REVERSED_TEXT, 409, 'already_reversed');
                }
                $amount = Money::of($collected->amount);
                $entry = $this->accounts->write($account, CashEntryType::NON_CASH, $amount->negated(), (int) $staff->id, ['note' => $note, 'food_no' => $collected->food_no] + $this->cash->about($delivery));
                // Not the note: it may name the customer, and nothing can be taken out of this journal
                $this->audit->record('courier_cash.non_cash', $order, ['balance' => $entry->balance_before], ['balance' => $entry->balance_after],
                    ['short_code' => $order->short_code, 'courier_id' => $courierId, 'amount' => $amount->toString()], ['actor' => $staff]);
                if ($commit !== null) {
                    $commit();
                }

                return Money::of($entry->balance_after);
            });
        }));
    }

    /**
     * "Kamomadni yopish": the store gives a part of the debt up. $commit runs in the same transaction (the request's key).
     * The reason stays on the line, where an erasure can empty it; the audit log has the sums.
     *
     * @param  (\Closure(): void)|null  $commit
     * @return Money the balance
     *
     * @throws CourierRefusal 404 not_found; 422 exceeds_balance (`max`); 409 busy
     */
    public function shortage(int $storeId, int $courierId, Money $amount, string $reason, User $staff, ?\Closure $commit = null): Money
    {
        $this->refuseStranger($storeId, $courierId);
        $this->bookings->ofCourier($storeId, $courierId);

        return $this->answer($storeId, $courierId, fn () => $this->accounts->quicklyOrBusy(function () use ($storeId, $courierId, $amount, $reason, $staff, $commit) {
            $account = $this->accounts->lock($storeId, [$courierId])[$courierId];
            $max = Money::max($account->balance, 0);
            if ($amount->isGreaterThan($max)) {
                throw new CourierRefusal("Kuryer qarzidan ko'p summani yopib bo'lmaydi: eng ko'pi bilan " . CashText::sum($max) . '.', 422, 'exceeds_balance', ['max' => $max->toString()]);
            }
            $entry = $this->accounts->write($account, CashEntryType::SHORTAGE, $amount->negated(), (int) $staff->id, ['branch_id' => $this->permissions->actingBranchId($staff) ?: null, 'note' => $reason]);
            $this->audit->record('courier_cash.shortage', $account, ['balance' => $entry->balance_before], ['balance' => $entry->balance_after],
                ['courier_id' => $courierId, 'amount' => $amount->toString()], ['actor' => $staff]);
            if ($commit !== null) {
                $commit();
            }

            return Money::of($entry->balance_after);
        }));
    }

    /**
     * "Qarz yozish": a sum the courier owes that no line of theirs says: food that another account was charged with, a mistake. With
     * an order it is that order's one charge by hand, whoever's; what else there is to ask is a charge without the order. $commit as in shortage().
     *
     * @param  (\Closure(): void)|null  $commit
     * @return Money the balance
     *
     * @throws CourierRefusal 404 not_found (also an order this courier never carried); 409 already_charged, busy
     */
    public function charge(int $storeId, int $courierId, Money $amount, string $reason, ?string $orderUuid, User $staff, ?\Closure $commit = null): Money
    {
        if (!$amount->isPositive()) {
            throw new \InvalidArgumentException('A charge of nothing');
        }
        $this->refuseStranger($storeId, $courierId);
        $order = $orderUuid !== null ? $this->order($storeId, $orderUuid) : null;
        $this->bookings->ofCourier($storeId, $courierId);

        $write = fn (?Delivery $delivery) => $this->accounts->quicklyOrBusy(function () use ($storeId, $courierId, $amount, $reason, $staff, $commit, $order, $delivery) {
            $account = $this->accounts->lock($storeId, [$courierId])[$courierId];
            // A line of their own already asks this courier for it: the customer's cash, or food they lost
            $lines = $delivery !== null ? CashLines::of($delivery) : null;
            if ($lines !== null && ($lines->charge() !== null || $lines->holding([CashEntryType::COLLECTED, CashEntryType::GOODS_LOST], $courierId)->isNotEmpty())) {
                throw new CourierRefusal(self::CHARGED_TEXT, 409, 'already_charged');
            }
            $entry = $this->accounts->write($account, CashEntryType::ADJUSTMENT, $amount, (int) $staff->id, ['note' => $reason]
                + ($delivery !== null ? $this->cash->about($delivery) : ['branch_id' => $this->permissions->actingBranchId($staff) ?: null]));
            $this->audit->record('courier_cash.charge', $order ?? $account, ['balance' => $entry->balance_before], ['balance' => $entry->balance_after],
                ['courier_id' => $courierId, 'amount' => $amount->toString()] + ($order !== null ? ['short_code' => $order->short_code] : []), ['actor' => $staff]);
            if ($commit !== null) {
                $commit();
            }

            return Money::of($entry->balance_after);
        });

        return $this->answer($storeId, $courierId, $order === null ? fn () => $write(null) : fn () => $this->orders->locked($order, function (Order $order) use ($write, $courierId) {
            $delivery = $this->writer->of($order);
            if ($delivery === null || !$this->carried($delivery, $courierId)) {
                throw new CourierRefusal('Buyurtma topilmadi.', 404, 'not_found');
            }

            return $write($delivery);
        }));
    }

    /** Whether the order is this courier's now, or its food was once, or they said so when it was not theirs any more: an offer alone is not enough. */
    private function carried(Delivery $delivery, int $courierId): bool
    {
        return ($delivery->courier_id === $courierId && $delivery->state !== DeliveryState::OFFERED)
            || DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)
                ->whereIn('type', [DeliveryEventType::PICKED_UP->value, DeliveryEventType::DELIVERED->value])->exists()
            || CourierSyncIssue::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)->exists();
    }

    /**
     * The courier's own limit; null: the store's again. It counts from the next pickup on.
     *
     * @return Money the limit that holds now
     *
     * @throws CourierRefusal 404 not_found; 409 busy
     */
    public function setLimit(int $storeId, int $courierId, ?Money $limit, User $staff): Money
    {
        $this->refuseStranger($storeId, $courierId);

        try {
            return $this->accounts->quicklyOrBusy(function () use ($storeId, $courierId, $limit, $staff) {
                $account = $this->accounts->lock($storeId, [$courierId])[$courierId];
                $before = $account->cash_limit;
                $account->update(['cash_limit' => $limit?->toString()]);
                if ($account->wasChanged('cash_limit')) {
                    $this->audit->record('courier_cash.limit_changed', $account, ['cash_limit' => $before], ['cash_limit' => $account->cash_limit], ['courier_id' => $courierId], ['actor' => $staff]);
                    $this->accounts->changed($storeId, $courierId);
                }

                return $this->positions->limit($storeId, $account);
            });
        } catch (OrderTransitionException $e) {
            throw StaffDeliveries::refusal($e);
        }
    }

    private function order(int $storeId, string $uuid): Order
    {
        return Order::query()->where('store_id', $storeId)->where('uuid', $uuid)->first() ?? throw new CourierRefusal('Buyurtma topilmadi.', 404, 'not_found');
    }

    private function refuseStranger(int $storeId, int $courierId): void
    {
        if (!$this->people->has($storeId, $courierId)) {
            throw CashPeople::notFound();
        }
    }

    /**
     * @param  \Closure(): Money  $work
     */
    private function answer(int $storeId, int $courierId, \Closure $work): Money
    {
        try {
            $balance = $work();
        } catch (OrderTransitionException $e) {
            throw StaffDeliveries::refusal($e);
        }
        $this->accounts->changed($storeId, $courierId);

        return $balance;
    }
}
