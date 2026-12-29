<?php

namespace App\Services\Payment;

use App\Domain\Pos\Billing\OnlineTillPayment;
use App\Enums\PaymentStatus;
use App\Enums\RefundRoute;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Orders\RefundRequestService;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Which way the money of an order goes back when the order is cancelled, rejected or refunded: THE decision, and only
 * the decision (nothing is written here). OrderStatusService carries it out, on rows it holds locked (locked()); the
 * partner app's cancel preview tells it beforehand (read()). A new payment method or rule is decided here, once, and
 * CancelPreviewEqualityTest holds the two to each other by what a cancellation really did.
 *
 * - An order paid with keshbek: each paid keshbek payment goes back to the customer's balance, less what approved
 *   refund requests already returned of it; an old order without any keshbek row, its total ($unrecorded).
 * - Any other paid order: a Paylov payment with a transaction goes back through Paylov ($provider); every other paid
 *   payment, and the total of an order marked paid without a paid row, is given back by hand ($manual).
 * - Money a till took for an online pickup order (OnlineTillPayment, review L), all of the order or a part of it: by
 *   hand too, but at the till ($till): its refund there takes it out of the drawer and prints the refund receipt.
 * - Any other order that is not `paid`: nothing.
 *
 * An order is paid one way only: the method chosen at checkout is never changed, every provider's callback refuses an
 * order of another method, and the till bills its own orders and the pickups to be paid in cash, no other
 * (OrderPaidOneWayTest). Other paid money on a keshbek
 * order is therefore a row written by hand or a new way to pay that forgot this class: no way back is decided for it,
 * it is `$stranded`, and the refund says so in the log and in the admin panel's list of money owed
 * (OrderStatusService::refundKeshbek).
 */
final class RefundPlan
{
    /**
     * @param  list<array{payment: Payment, left: Money, returned: Money}>  $balance  paid keshbek payments: what still
     *                                                                                goes back, what requests returned
     * @param  Money|null  $unrecorded  the total of an old keshbek order without a keshbek row
     * @param  Collection<int, Payment>  $provider  given back by the provider itself
     * @param  Collection<int, Payment>|null  $manual  given back by hand; empty: the order's total without a row;
     *                                                 null: nothing is
     * @param  Money  $manualAmount  how much by hand
     * @param  bool  $byStore  the money by hand is (also) in the store's own provider account
     * @param  Collection<int, Payment>|null  $stranded  other paid payments of a keshbek order, which nothing gives back
     * @param  Money|null  $till  a till's money on an online order, given back at the till
     */
    private function __construct(
        public readonly array $balance,
        public readonly ?Money $unrecorded,
        public readonly Collection $provider,
        public readonly ?Collection $manual,
        public readonly Money $manualAmount,
        public readonly bool $byStore,
        public readonly ?Collection $stranded = null,
        public readonly ?Money $till = null,
    ) {}

    /** The plan on rows locked for the caller's transaction (which holds the order's lock already). */
    public static function locked(Order $order): self
    {
        return self::make($order, true);
    }

    /** The plan as things stand now, without a lock. */
    public static function read(Order $order): self
    {
        return self::make($order, false);
    }

    /** Whether the order's money is keshbek still on it: it goes back to the balance and no other way. */
    public static function returnsToBalance(Order $order): bool
    {
        return $order->payment_method === 'keshbek' && $order->payment_status === PaymentStatus::PAID;
    }

    /**
     * Each way back with its amount; a way nothing goes is left out.
     *
     * @return list<array{route: RefundRoute, amount: Money, till?: true}>  `till`: by hand, at the till
     */
    public function parts(): array
    {
        $balance = Money::sum($this->unrecorded, ...array_column($this->balance, 'left'));

        return array_values(array_filter([
            $balance->isPositive() ? ['route' => RefundRoute::BALANCE, 'amount' => $balance] : null,
            $this->provider->isNotEmpty() ? ['route' => RefundRoute::PROVIDER_AUTO, 'amount' => $this->providerAmount()] : null,
            $this->manual !== null ? ['route' => $this->byStore ? RefundRoute::STORE_OWN : RefundRoute::MANUAL, 'amount' => $this->manualAmount] : null,
            $this->till?->isPositive() ? ['route' => RefundRoute::MANUAL, 'amount' => $this->till, 'till' => true] : null,
        ]));
    }

    /** All of the money that goes back, whichever way. */
    public function total(): Money
    {
        return Money::sum(...array_column($this->parts(), 'amount'));
    }

    /** The way back that asks most of the store. */
    public function heaviest(): RefundRoute
    {
        return array_reduce($this->parts(), fn (RefundRoute $worst, array $part) => $worst->heavier($part['route']), RefundRoute::NONE);
    }

    public function providerAmount(): Money
    {
        return Money::sum(...$this->provider->pluck('amount')->all());
    }

    private static function make(Order $order, bool $lock): self
    {
        $till = OnlineTillPayment::held($order);
        if ($till->isPositive()) {
            return new self([], null, collect(), null, Money::zero(), false, null, $till);
        }
        if ($order->payment_status !== PaymentStatus::PAID) {
            return new self([], null, collect(), null, Money::zero(), false);
        }
        $toBalance = self::returnsToBalance($order);
        /** @var Collection<int, Payment> $payments */
        $payments = $order->payments()
            ->when(!$toBalance, fn ($query) => $query->where('status', PaymentStatus::PAID->value))
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        return $toBalance ? self::toBalance($order, $payments) : self::elsewhere($order, $payments);
    }

    /**
     * Review L4: the total only without any row, whatever its status: an order whose keshbek row exists but is no
     * longer paid (given back already, refunded or cancelled) gets nothing back again.
     *
     * @param  Collection<int, Payment>  $payments  the order's payments, any status
     */
    private static function toBalance(Order $order, Collection $payments): self
    {
        [$rows, $others] = $payments->partition(fn (Payment $payment) => $payment->provider === 'keshbek')->all();
        $paid = $rows->filter(fn (Payment $payment) => $payment->status === PaymentStatus::PAID)->values();
        $returned = $paid->isEmpty() ? [] : RefundRequestService::balanceOf($paid, RefundRequestService::approvedRequests([(int) $order->id])->get())['allocated'];
        $balance = [];
        foreach ($paid as $payment) {
            $before = Money::min(Money::of($payment->amount), $returned[(int) $payment->id] ?? Money::zero());
            $balance[] = ['payment' => $payment, 'left' => Money::of($payment->amount)->minus($before), 'returned' => $before];
        }

        return new self($balance, $rows->isEmpty() ? Money::of($order->total_price) : null, collect(), null, Money::zero(), false,
            $others->filter(fn (Payment $payment) => $payment->status === PaymentStatus::PAID)->values());
    }

    /**
     * @param  Collection<int, Payment>  $payments  the order's paid payments
     */
    private static function elsewhere(Order $order, Collection $payments): self
    {
        // Wave P: a Paylov payment is given back in full through Paylov's payment/cancel, never by hand from the start
        [$provider, $manual] = $payments->partition(fn (Payment $payment) => $payment->provider === 'paylov' && $payment->provider_transaction_id !== null)
            ->map(fn (Collection $part) => $part->values())->all();
        if ($manual->isEmpty() && $provider->isNotEmpty()) {
            return new self([], null, $provider, null, Money::zero(), false);
        }
        $paid = Money::sum(...$manual->pluck('amount')->all());

        return new self([], null, $provider, $manual, $paid->isZero() ? Money::of($order->total_price) : $paid,
            // Owner decision 4: money in the store's own account goes back from there, never from RIZQIM
            $manual->contains(fn (Payment $payment) => StoreOwnRefund::isStores($order, $payment)));
    }
}
