<?php

namespace App\Services\Payment;

use App\Domain\Pos\Billing\OnlineTillPayment;
use App\Domain\Pos\Billing\TillMoney;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Owner decision 4: money paid into the store's own provider account (payment_owner STORE, OrderMerchantAccount) is
 * the store's to give back: RIZQIM holds none of it and has no way to send it back — Click, Payme, Uzum and Paynet
 * refunds are made in the store's own cabinet, and a Paylov payment is given back by RIZQIM's payment/cancel with the
 * store's account only while that works (once it failed for good, `manual_refund_required`, the store refunds it in its
 * Paylov business panel). Such a refund is labelled with the one machine code `refund_by: store_own_account` (Uzbek
 * text LABEL) on the admin order card and its payments, on refund requests, on the partner order detail and on the
 * customer's own order.
 *
 * The label never changes the money: commission on a delivered store-owned order is reversed only after a two-person
 * check (OrderStatusService::refund, RefundRequestService, StoreRefundReviewDecision).
 *
 * Review finding 5: such a refund is `returned` (done: "Ovqatxona o'z hisobidan qaytardi") once every such payment is
 * seen back — the provider's cancel arrived (refunded / cancelled), or, for providers that never confirm a refund
 * (Click, Uzum, Paynet; Paylov after its cancel failed for good), a platform member marked it done by hand
 * (markReturned: payload `refunded_manually_by`, never the provider's status).
 *
 * L wave (owner's decision): the cash of a marketplace order is in the store's till, so the store gives it back too:
 * `refund_by: store_cash` (CASH_LABEL). It is paid from the till's open shift (StoreCashRefunds::payFromTill), or marked
 * by hand by a store without a till, or by a platform member. isStoreOwned and isStores keep their meaning (money in the
 * store's provider account): the two-person check and RefundPlan do not change for cash.
 *
 * What was returned by hand is kept as a sum (MANUAL_AMOUNT) and is written once: returnedByHand and owedByHand, never
 * past the payment; RefundRequestService::balanceOf counts it, so money recorded as returned cannot be asked for again.
 */
final class StoreOwnRefund
{
    public const REFUND_BY = 'store_own_account';

    public const LABEL = "Pulni ovqatxona o'z hisobidan qaytaradi";

    /** Review finding 5: the done state of LABEL. */
    public const RETURNED_LABEL = "Pulni ovqatxona o'z hisobidan qaytardi";

    /** L wave: the cash of a marketplace order, given back by the store from its till. */
    public const REFUND_BY_CASH = 'store_cash';

    public const CASH_LABEL = 'Pulni ovqatxona naqd qaytaradi';

    public const CASH_RETURNED_LABEL = 'Pulni ovqatxona naqd qaytardi';

    /** Payload keys of a refund a platform member marked done by hand (markReturned). */
    public const MANUAL_BY = 'refunded_manually_by';

    public const MANUAL_AT = 'refunded_manually_at';

    /** How many approved manual shares (manual_refund_approved) the mark covered: a later approved share is not done yet. */
    public const MANUAL_COVERS = 'refunded_manually_covers';

    /** How much was given back by hand so far, a money string (a mark made before the L wave has none: returnedByHand). */
    public const MANUAL_AMOUNT = 'refunded_manually_amount';

    /** Who recorded it: `till` (with MANUAL_MOVEMENT), `store` (by hand, a store without a till) or `platform`. */
    public const MANUAL_VIA = 'refunded_manually_via';

    /** The till's cash movements that gave it back: uuids. */
    public const MANUAL_MOVEMENTS = 'refunded_manually_movements';

    /** Set while everything decided so far is returned (openByHand's index leaves these out); a new decision takes it away. */
    public const SETTLED = 'manual_refund_settled';

    /**
     * Whether the order is "store-owned" in the sense of owner decision 4: paid online straight into the store's own
     * provider account (payment_owner STORE, OrderMerchantAccount), not cash. A cash order (the store's till) and a POS
     * order (cash, commission 0) are not: their refunds are unchanged. OrderStatusService refuses a person's refund of
     * such an order once delivered unless it went through a two-person check.
     */
    public static function isStoreOwned(Order $order): bool
    {
        return OrderMerchantAccount::isStore($order) && $order->payment_method !== 'cash';
    }

    /**
     * Whether giving this payment's money back is the store's, never RIZQIM's: a provider payment of a store-owned
     * order (keshbek goes back to the balance and cash is in the store's till anyway) that RIZQIM cannot refund itself.
     * A refund the store already made in its own cabinet (StoreRefundReview held it) is the store's too.
     */
    public static function isStores(Order $order, Payment $payment): bool
    {
        if (!self::isStoreOwned($order) || in_array($payment->provider, ['keshbek', 'cash'], true)) {
            return false;
        }
        if (is_array($payment->payload[StoreRefundReview::KEY] ?? null)) {
            return true;
        }
        if ($payment->provider === 'paylov' && $payment->provider_transaction_id !== null) {
            // RIZQIM's payment/cancel (with the store's account) gives it back, unless it was refused for good
            return !empty($payment->payload['manual_refund_required']);
        }

        return true;
    }

    /** L wave: whether the payment is cash the store took for a marketplace order (a POS order's refunds are the till's own). */
    public static function isStoreCash(Order $order, Payment $payment): bool
    {
        return $payment->provider === 'cash' && $order->payment_method === 'cash' && !$order->channel->isPos();
    }

    /**
     * The cash of a delivered marketplace order that nobody wrote down as taken: checkout writes a pending cash payment and
     * the hand-over leaves it so (only cash taken at the till makes a paid one). The food was handed over for that cash, so a
     * refund may be asked of it. Null when any payment of the order was paid.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     */
    private static function takenOnDelivery(Order $order, iterable $payments): ?Payment
    {
        if ($order->status !== OrderStatus::DELIVERED) {
            return null;
        }
        $payments = collect($payments);
        if ($payments->contains(fn (Payment $payment) => in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true))) {
            return null;
        }

        return $payments->first(fn (Payment $payment) => $payment->status === PaymentStatus::PENDING && self::isStoreCash($order, $payment));
    }

    /**
     * The order's payments with that cash as paid, for reading a balance; nothing is written.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     * @return Collection<int, Payment>
     */
    public static function withCash(Order $order, iterable $payments): Collection
    {
        $payments = collect($payments);
        $cash = self::takenOnDelivery($order, $payments);

        return $cash === null ? $payments : $payments->map(fn (Payment $payment) => $payment === $cash ? (clone $payment)->setAttribute('status', PaymentStatus::PAID) : $payment);
    }

    /**
     * Writes that cash down as paid, when a refund of it is approved. The order's lock is the caller's. No PaymentPaid: the
     * delivery booked the commission already, and cash earns no referral bonus.
     *
     * @param  iterable<Payment>  $payments  the order's payments, locked
     */
    public static function recordCash(Order $order, iterable $payments): void
    {
        $cash = self::takenOnDelivery($order, $payments);
        if ($cash === null) {
            return;
        }
        $delivered = $order->statusHistories()->where('status', OrderStatus::DELIVERED->value)->min('created_at');
        $cash->update(['status' => PaymentStatus::PAID, 'paid_at' => $delivered ?? now()]);
        $order->update(['payment_status' => PaymentStatus::PAID->value]);
    }

    /** Who gives this payment's money back when a refund of it is made by hand: the store's code, or null (RIZQIM). */
    public static function refundBy(Order $order, Payment $payment): ?string
    {
        return match (true) {
            self::isStoreCash($order, $payment) => self::REFUND_BY_CASH,
            self::isStores($order, $payment) => self::REFUND_BY,
            default => null,
        };
    }

    /** The words of a `refund_by` code, done or to do; null for RIZQIM's. */
    public static function label(?string $refundBy, bool $returned = false): ?string
    {
        return match ($refundBy) {
            self::REFUND_BY_CASH => $returned ? self::CASH_RETURNED_LABEL : self::CASH_LABEL,
            self::REFUND_BY => $returned ? self::RETURNED_LABEL : self::LABEL,
            default => null,
        };
    }

    /**
     * Whether a refund of this payment was recorded: flagged for someone to make by hand by a cancel or a refund
     * (manual_refund_required), a share of an approved refund request (manual_refund_approved), or a refund the store
     * made in its own cabinet that waits for (or got) a manager's decision (StoreRefundReview).
     */
    public static function refundRecorded(Payment $payment): bool
    {
        return !empty($payment->payload['manual_refund_required']) || !empty($payment->payload['manual_refund_approved'])
            || is_array($payment->payload[StoreRefundReview::KEY] ?? null);
    }

    /**
     * The order's `refund_by`: store_own_account or store_cash once a refund of money RIZQIM cannot move was recorded,
     * else null.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     */
    public static function of(Order $order, iterable $payments): ?string
    {
        $recorded = self::recorded($order, $payments);

        return $recorded === [] ? null : self::refundBy($order, $recorded[0]);
    }

    /**
     * Whether this payment's money is seen back: the provider's cancel arrived (refunded or cancelled), or a platform
     * member marked the store's refund done by hand and no approved share came after that mark.
     */
    public static function returned(Payment $payment): bool
    {
        if (in_array($payment->status, [PaymentStatus::REFUNDED, PaymentStatus::CANCELLED], true)) {
            return true;
        }

        return self::markedReturned($payment);
    }

    /** Whether this payment's refund was marked done by hand, covering everything decided about it. */
    public static function markedReturned(Payment $payment): bool
    {
        return is_numeric($payment->payload[self::MANUAL_BY] ?? null) && !self::leftByHand($payment)->isPositive();
    }

    /**
     * How much of this payment was decided to go back by hand: all of it once it was flagged (the order was cancelled,
     * rejected or refunded, or Paylov's cancel failed), else the approved shares.
     */
    public static function owedByHand(Payment $payment): Money
    {
        $amount = Money::of($payment->amount);
        if (!empty($payment->payload['manual_refund_required'])) {
            return $amount;
        }

        return Money::min($amount, self::approvedShares($payment));
    }

    /** How much of this payment was recorded as given back by hand (never more than the payment). */
    public static function returnedByHand(Payment $payment): Money
    {
        $payload = $payment->payload ?? [];
        if (!is_numeric($payload[self::MANUAL_BY] ?? null)) {
            return Money::zero();
        }
        $amount = Money::of($payment->amount);
        if (is_string($payload[self::MANUAL_AMOUNT] ?? null)) {
            return Money::min($amount, Money::of($payload[self::MANUAL_AMOUNT]));
        }
        // A mark made before the sum was kept: the shares it covered, all of the payment when there was none
        $covers = (int) ($payload[self::MANUAL_COVERS] ?? 0);

        return $covers === 0 ? $amount : Money::min($amount, self::approvedShares($payment, $covers));
    }

    /** What is still to be given back of this payment by hand. */
    public static function leftByHand(Payment $payment): Money
    {
        return $payment->status === PaymentStatus::PAID
            ? Money::max(Money::zero(), self::owedByHand($payment)->minus(self::returnedByHand($payment)))
            : Money::zero();
    }

    private static function approvedShares(Payment $payment, ?int $first = null): Money
    {
        $rows = array_values((array) ($payment->payload['manual_refund_approved'] ?? []));

        return Money::sum(...array_map(fn ($row) => Money::of((string) ($row['amount'] ?? '0')), $first === null ? $rows : array_slice($rows, 0, $first)));
    }

    /**
     * Records that everything decided about this payment so far was given back by hand; the only writer of these keys. The
     * caller holds the payment's lock and has checked leftByHand. The payment's status, the ledger and the commission stay
     * as they are: the decision to refund changed them already.
     *
     * @return Money what this record added
     */
    public static function markReturned(Payment $payment, int $staffId, string $via, ?string $movement = null): Money
    {
        $left = self::leftByHand($payment);
        $payload = $payment->payload ?? [];
        $payment->forceFill(['payload' => array_merge($payload, [
            self::MANUAL_BY => $staffId,
            self::MANUAL_AT => now()->toIso8601String(),
            self::MANUAL_COVERS => count((array) ($payload['manual_refund_approved'] ?? [])),
            self::MANUAL_AMOUNT => self::returnedByHand($payment)->plus($left)->toString(),
            self::MANUAL_VIA => $via,
            self::SETTLED => true,
        ], $movement !== null ? [self::MANUAL_MOVEMENTS => [...(array) ($payload[self::MANUAL_MOVEMENTS] ?? []), $movement]] : [])])->save();

        return $left;
    }

    /**
     * Whether everything paid of this order was given back and written down so: nobody owes the customer anything of it. An
     * order paid with no paid payment to read is not (somebody has to look).
     *
     * @param  iterable<Payment>  $payments  the order's payments
     */
    public static function allReturned(iterable $payments): bool
    {
        $paid = collect($payments)->filter(fn (Payment $payment) => $payment->status === PaymentStatus::PAID);

        return $paid->isNotEmpty() && $paid->every(fn (Payment $payment) => self::returnedByHand($payment)->isGreaterThanOrEqualTo(Money::of($payment->amount)));
    }

    /**
     * Payments whose refund by hand was decided and not settled yet, for the lists of what is still owed (a partial index,
     * payments_refund_by_hand_index). The caller reads leftByHand of each: a mark made before SETTLED was kept is still here.
     *
     * @param  Builder<Payment>  $payments
     * @return Builder<Payment>
     */
    public static function openByHand(Builder $payments): Builder
    {
        return $payments->where('payments.status', PaymentStatus::PAID->value)->whereRaw(self::OPEN_BY_HAND);
    }

    /** The index's own condition (database/migrations/2027_01_15_160100). */
    public const OPEN_BY_HAND = "(payments.payload->>'manual_refund_required' = 'true' OR payments.payload->>'manual_refund_approved' IS NOT NULL) AND payments.payload->>'manual_refund_settled' IS NULL";

    /**
     * The order's store refunds recorded on payments the store must give back (refundRecorded and refundBy).
     *
     * @param  iterable<Payment>  $payments  the order's payments
     * @return list<Payment>
     */
    public static function recorded(Order $order, iterable $payments): array
    {
        $recorded = [];
        foreach ($payments as $payment) {
            if (self::refundRecorded($payment) && self::refundBy($order, $payment) !== null) {
                $recorded[] = $payment;
            }
        }

        return $recorded;
    }

    /**
     * Whether the order's store refund is done (every recorded payment returned); null when there is none. The admin
     * card and the partner order detail show RETURNED_LABEL then, never the instruction to refund (a store that
     * already refunded must not be told to refund again).
     *
     * @param  iterable<Payment>  $payments  the order's payments
     */
    public static function returnedOf(Order $order, iterable $payments): ?bool
    {
        $recorded = self::recorded($order, $payments);

        return $recorded === [] ? null : collect($recorded)->every(fn (Payment $payment) => self::returned($payment));
    }

    /**
     * What the customer sees of such a refund (GET /orders, their own orders): `returned` once every such payment is
     * seen back (returned()), until then false ("the restaurant refunds it"). Null when there is no such refund. Money a
     * till took for the order is the till's to give back, whatever it was paid with (OnlineTillPayment).
     *
     * @param  iterable<Payment>  $payments  the order's payments
     * @return array{refund_by: string, returned: bool}|null
     */
    public static function forCustomer(Order $order, iterable $payments): ?array
    {
        $till = OnlineTillPayment::refundForCustomer($order, $payments);
        if ($till !== null) {
            return $till;
        }
        $returned = self::returnedOf($order, $payments);

        return $returned === null ? null : ['refund_by' => (string) self::of($order, $payments), 'returned' => $returned];
    }

    /**
     * The payments a platform member may mark as given back by hand (markReturned): by the store, from its own account or in
     * cash, or (refundBy null) by RIZQIM, from its provider cabinet. Their refund was decided — a share of an approved refund request (manual_refund_approved), or a refund flagged
     * by a cancel or a refund of the order (manual_refund_required on a cancelled, rejected or refunded order; Paylov's
     * cancel that failed for good) — and they are not seen back yet. `reason`: null (some to mark), `already` (all done),
     * `not_store_own_refund` (a POS order: its refunds are the till's own), `till_money` (a till took it: given back on its
     * bill, never by a mark, whether or not a refund was asked for; TillMoney) or `no_approved_refund` (no refund by hand
     * decided for it yet; keshbek goes back to the balance by itself).
     *
     * @param  iterable<Payment>  $payments  the order's payments
     * @return array{reason: string|null, payments: list<Payment>}
     */
    public static function markable(Order $order, iterable $payments): array
    {
        if ($order->channel->isPos()) {
            return ['reason' => 'not_store_own_refund', 'payments' => []];
        }
        $closed = in_array($order->status, [OrderStatus::REFUNDED, OrderStatus::CANCELED, OrderStatus::REJECTED], true);
        $decided = collect($payments)->filter(fn (Payment $payment) => $payment->provider !== 'keshbek' && (!empty($payment->payload['manual_refund_approved'])
            || (!empty($payment->payload['manual_refund_required']) && ($closed || ($payment->payload['manual_refund_reason'] ?? null) === 'paylov_cancel_failed'))))->values()->all();
        if ($decided === []) {
            // Review G (G4): "ask for a refund first" is no answer when the till holds the money: such a request is refused too
            $atTill = collect($payments)->contains(fn (Payment $payment) => TillMoney::took($payment) && TillMoney::left($payment)->isPositive());

            return ['reason' => $atTill ? TillMoney::REASON : 'no_approved_refund', 'payments' => []];
        }
        $open = array_values(array_filter($decided, fn (Payment $payment) => !self::returned($payment)));
        $marked = array_values(array_filter($open, fn (Payment $payment) => !TillMoney::took($payment)));
        if ($open !== [] && $marked === []) {
            return ['reason' => TillMoney::REASON, 'payments' => []];
        }

        return ['reason' => $open === [] ? 'already' : null, 'payments' => $marked];
    }

    /**
     * Sets `refund` (forCustomer) on each of a customer's own orders (GET /orders) as a serialized relation, nothing
     * written back. One query per 1 000 orders, only for orders paid into the store's own account or in cash.
     *
     * @param  \Illuminate\Support\Collection<int, Order>  $orders
     */
    public static function attachForCustomer(\Illuminate\Support\Collection $orders): void
    {
        foreach ($orders->values()->chunk(1000) as $chunk) {
            $ids = $chunk->filter(fn (Order $order) => OrderMerchantAccount::isStore($order) || $order->payment_method === 'cash')->map(fn (Order $order) => (int) $order->id)->values()->all();
            $payments = $ids === [] ? collect() : Payment::query()->whereIn('order_id', $ids)
                ->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload', 'shift_id'])->groupBy('order_id');
            foreach ($chunk as $order) {
                $refund = self::forCustomer($order, $payments->get($order->id, collect()));
                $order->setRelation('refund', $refund !== null ? collect($refund) : null);
            }
        }
    }

    /**
     * The `refund_by` of the money of this order still paid (a refund request not decided yet): the store's code or null.
     *
     * @param  iterable<Payment>  $payments  the order's payments
     */
    public static function wouldBe(Order $order, iterable $payments): ?string
    {
        foreach ($payments as $payment) {
            if ($payment->status === PaymentStatus::PAID && self::refundBy($order, $payment) !== null) {
                return self::refundBy($order, $payment);
            }
        }

        return null;
    }
}
