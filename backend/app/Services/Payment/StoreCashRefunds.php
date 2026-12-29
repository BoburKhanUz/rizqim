<?php

namespace App\Services\Payment;

use App\Domain\Pos\Billing\OnlineTillPayment;
use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Billing\TillMoney;
use App\Domain\Pos\Shifts\ShiftService;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Models\Device;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\RefundNotices;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * L wave (owner's decision): the cash of a marketplace order is the store's to give back. Once its refund is decided
 * (StoreOwnRefund::markable) it is paid from the till's open shift, as one cash_out movement of the category
 * `order_refund` with the order's number; a store without a till hands it over and marks it by hand. Both write the sum
 * as returned once, under the order's lock: whoever comes second gets 409 `already_returned`. The ledger, the commission
 * and the payment's status are not touched: the decision changed them.
 *
 * Online only, as the couriers' cash is: a till without the server cannot know what was decided, and nothing of its own
 * work (payments, receipts, shifts, refunds of its bills) waits for this.
 */
class StoreCashRefunds
{
    /** A branch whose till opened a shift within these days has a till: it pays from the drawer, not by a mark. */
    public const TILL_DAYS = 7;

    /** Most rows one page of the till shows. */
    public const LIMIT = 100;

    public function __construct(
        private readonly ShiftService $shifts,
        private readonly AuditLogger $audit,
        private readonly RefundNotices $notices,
    ) {}

    /**
     * What the store still has to give back of this order in cash.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     */
    public static function dueOf(Order $order, iterable $payments): Money
    {
        return Money::sum(...array_map(fn (Payment $payment) => StoreOwnRefund::leftByHand($payment), self::cashOf($order, $payments)));
    }

    public function hasTill(Order $order): bool
    {
        return PosShift::query()->where('store_id', $order->store_id)
            ->when($order->branch_id !== null, fn (Builder $shifts) => $shifts->where('branch_id', $order->branch_id))
            ->where(fn (Builder $shifts) => $shifts->where('status', ShiftStatus::OPEN->value)->orWhere('opened_at', '>=', now()->subDays(self::TILL_DAYS)))
            ->exists();
    }

    /**
     * The orders whose cash is still to be given back at these branches, the longest waiting first. `bill`: a till took the
     * money (review LR, E1: whichever shift, closed or not): this list only names the order, its bill gives the money back.
     *
     * @param  list<int>|null  $branchIds  null: every branch of the store
     * @return list<array{order: Order, amount: Money, decided_at: string|null, bill: bool}>
     */
    public function owed(int $storeId, ?array $branchIds): array
    {
        $here = fn () => Order::query()->where('store_id', $storeId)->where('payment_method', 'cash')
            ->when($branchIds !== null, fn (Builder $orders) => $orders->where(fn (Builder $own) => $own->whereIn('branch_id', $branchIds ?? [])->orWhereNull('branch_id')));
        $payments = StoreOwnRefund::openByHand(Payment::query())->where('payments.store_id', $storeId)
            ->where(fn (Builder $cash) => $cash->where('payments.provider', 'cash')->orWhereNotNull('payments.shift_id'))
            ->whereIn('payments.order_id', $here()->select('id'))
            ->orderBy('payments.id')->limit(self::LIMIT)->get()->groupBy('order_id');
        $orders = Order::query()->with('user:id,name')->whereKey($payments->keys()->all())->get()->keyBy('id');

        $rows = [];
        foreach ($payments as $orderId => $own) {
            $order = $orders->get($orderId);
            $due = $order !== null ? self::dueOf($order, $own) : Money::zero();
            $bill = $order !== null && !$due->isPositive() && !in_array($order->status, OnlineTillPayment::CLOSED, true);
            $due = $bill ? TillMoney::due($order, $own) : $due;
            if ($order !== null && $due->isPositive()) {
                $rows[] = ['order' => $order, 'amount' => $due, 'decided_at' => $own->map(fn (Payment $payment) => self::decidedAt($payment))->filter()->min(), 'bill' => $bill];
            }
        }
        foreach (TillMoney::owedOrders($here()->with('user:id,name'), self::LIMIT) as $order) {
            $rows[] = ['order' => $order, 'amount' => OnlineTillPayment::held($order), 'decided_at' => TillMoney::since($order), 'bill' => true];
        }
        usort($rows, fn (array $a, array $b) => strcmp((string) $a['decided_at'], (string) $b['decided_at']));

        return array_slice($rows, 0, self::LIMIT);
    }

    /**
     * Gives the money to the customer from the drawer of an open shift.
     *
     * @param  Money  $expected  the sum the cashier was shown and counted out
     * @param  Closure|null  $applied  marks the request's Idempotency-Key, in the same transaction
     *
     * @throws PosActionException
     */
    public function payFromTill(Order $order, PosShift $shift, Money $expected, User $user, ?Device $device, ?string $approvalToken, ?Closure $applied = null): Money
    {
        $paid = DB::transaction(function () use ($order, $shift, $expected, $user, $device, $approvalToken, $applied) {
            // The shift first, then the order: the order every money write of the till takes them in
            $shift = PosShift::lockForMoney((int) $shift->id);
            [$order, $payments, $due] = $this->locked($order);
            if (!$due->equals($expected)) {
                throw PosActionException::conflict('amount_changed', "Qaytariladigan summa o'zgardi: endi {$this->sum($due)}. Ro'yxatni yangilang.", ['amount' => $due->toString()]);
            }
            $movement = $this->shifts->recordOrderRefund($shift, $payments[0], $due, (string) $order->short_code, $user, $device, $approvalToken);
            foreach ($payments as $payment) {
                StoreOwnRefund::markReturned($payment, (int) $user->id, 'till', (string) $movement->uuid);
            }
            $this->record($order, $due, 'till', $user, $device);
            if ($applied !== null) {
                $applied();
            }

            return $due;
        });
        $this->notices->returned($order, $paid, StoreOwnRefund::REFUND_BY_CASH);

        return $paid;
    }

    /**
     * The mark of a store without a till: the cash was handed over.
     *
     * @throws PosActionException
     */
    public function markByStore(Order $order, User $user): Money
    {
        $paid = DB::transaction(function () use ($order, $user) {
            [$order, $payments, $due] = $this->locked($order);
            if ($this->hasTill($order)) {
                throw PosActionException::conflict('use_till', "Bu filialda kassa ishlaydi: pulni kassadagi ochiq smenadan qaytaring («Mijozga qaytariladigan pul»).");
            }
            foreach ($payments as $payment) {
                StoreOwnRefund::markReturned($payment, (int) $user->id, 'store');
            }
            $this->record($order, $due, 'store', $user, null);

            return $due;
        });
        $this->notices->returned($order, $paid, StoreOwnRefund::REFUND_BY_CASH);

        return $paid;
    }

    /**
     * @return array{0: Order, 1: non-empty-list<Payment>, 2: Money} the order and its open cash payments, locked, and their sum
     *
     * @throws PosActionException
     */
    private function locked(Order $order): array
    {
        $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
        $all = Payment::where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
        $payments = array_values(array_filter(self::cashOf($order, $all), fn (Payment $payment) => StoreOwnRefund::leftByHand($payment)->isPositive()));
        if ($payments === []) {
            // Review LR, E2: money a till took goes back on its bill, never from this list nor by a mark
            if (TillMoney::on($order)->isPositive()) {
                throw PosActionException::conflict(TillMoney::REASON, TillMoney::GIVEN_BACK_BY . " #{$order->short_code} buyurtmasini raqami bilan toping va «Pulni qaytarish»ni bosing.");
            }
            $done = $all->contains(fn (Payment $payment) => StoreOwnRefund::isStoreCash($order, $payment) && StoreOwnRefund::returnedByHand($payment)->isPositive());

            throw $done
                ? PosActionException::conflict('already_returned', 'Bu buyurtma puli mijozga allaqachon qaytarilgan.')
                : PosActionException::conflict('nothing_to_return', "Bu buyurtma bo'yicha naqd qaytariladigan pul yo'q.");
        }

        return [$order, $payments, self::dueOf($order, $payments)];
    }

    /**
     * @param  iterable<Payment>  $payments
     * @return list<Payment> the cash payments whose refund was decided
     */
    private static function cashOf(Order $order, iterable $payments): array
    {
        return array_values(array_filter(StoreOwnRefund::markable($order, $payments)['payments'], fn (Payment $payment) => StoreOwnRefund::isStoreCash($order, $payment)));
    }

    private function record(Order $order, Money $amount, string $via, User $user, ?Device $device): void
    {
        $this->audit->record('order.cash_refund_returned', $order, [], [], ['amount' => $amount->toString(), 'via' => $via], ['actor' => $user, 'device' => $device]);
    }

    private static function decidedAt(Payment $payment): ?string
    {
        $payload = $payment->payload ?? [];
        $at = collect((array) ($payload['manual_refund_approved'] ?? []))->pluck('approved_at')->push($payload['manual_refund_flagged_at'] ?? null)->filter()->max();

        return is_string($at) ? $at : null;
    }

    private function sum(Money $amount): string
    {
        return \App\Services\Admin\Orders\RefundRequestService::uzs($amount);
    }
}
