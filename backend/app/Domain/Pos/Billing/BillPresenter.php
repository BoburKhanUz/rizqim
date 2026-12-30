<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Pos\Menu\Combos;
use App\Domain\Pos\Contracts\AdvanceLedger;
use App\Domain\Pos\Orders\PickupQueue;
use App\Domain\Pos\Tips\TipPresenter;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Collection;

/**
 * The JSON of bills, payments and refunds for the till (amounts as decimal strings, quantities as numbers). The card's
 * transaction id is shown to staff as typed (it is the bank terminal's receipt number, not card data).
 */
final class BillPresenter
{
    public const BILL = 'array{uuid: string, order_uuid: string, number: int, status: string, split_mode: string, subtotal: string, discount: string, room_fee_amount: string, min_spend_topup_amount: string, service_charge_amount: string, place_fee_amount: string, packaging_amount: string, packaging_lines: list<array{rule_id: int, name: string, quantity: int, unit: string, amount: string}>, banquet_amount: string, banquet_lines: list<array{kind: string, name: string, quantity: string, unit: string, amount: string}>, total: string, paid_amount: string, due_amount: string, ways_out?: array{mark: bool, refund: bool}, guests_share: int|null, seat_no: int|null, per_guest_amount: string|null, printed_count: int, printed_at: string|null, paid_at: string|null, fiscal: ' . PosFiscalReceipt::FISCAL . ', items: list<array{order_item_id: int, product_name: string, variant_name: string|null, unit: string, quantity: int|float, amount: string, discount_amount: string, combo_parts: list<array{slot_name: string, name: string, variant_name: string|null, quantity: int, label: string}>|null}>, payments: list<' . self::PAYMENT . '>, tips_amount: string, tips: list<' . TipPresenter::TIP . '>, service_charge_notice: string|null, ticket: ' . PickupQueue::TICKET . '|null, created_at: string|null}';

    public const PAYMENT = 'array{uuid: string, tender: string, amount: string, tendered_amount: string|null, change_amount: string|null, card_type: string|null, transaction_id: string|null, card_last4: string|null, reference: string|null, status: string, paid_at: string|null, tip_amount: string, registered_tender: string|null}';

    public const REFUND = 'array{uuid: string, order_uuid: string|null, bill_uuid: string|null, payment_uuid: string|null, amount: string, method: string, reason: string, approved_by: int|null, fiscal: ' . PosFiscalReceipt::FISCAL . ', created_at: string|null}';

    public const ORDER = 'array{uuid: string, status: string, payment_status: string, version: int, queue_number: int|null, ticket: ' . PickupQueue::TICKET . '|null, business_date: string|null, bill_locked_at: string|null, closed_at: string|null, total_price: string, billed_amount: string, paid_amount: string, unbilled_amount: string|null, fiscal_pending: bool, bills_out_of_date: bool, booking_uuid: string|null, deposit_available: string, cancel_after_refund: bool}';

    /**
     * @return array<string, mixed>
     */
    public function bill(OrderBill $bill, ?Order $order = null): array
    {
        $order ??= Order::find($bill->order_id);
        $payments = Payment::where('bill_id', $bill->id)->orderBy('id')->get();
        $paid = self::paidOf($bill, $payments);
        $total = Money::of($bill->total);
        $shares = OrderBillItem::where('bill_id', $bill->id)->orderBy('order_item_id')->get();
        $items = OrderItem::withTrashed()->whereIn('id', $shares->pluck('order_item_id'))->get()->keyBy('id');
        $guests = $bill->getAttribute('guests_share');

        return [
            'uuid' => $bill->uuid,
            'order_uuid' => (string) $order?->uuid,
            'number' => (int) $bill->number,
            'status' => $bill->status->value,
            'split_mode' => (string) $bill->split_mode,
            'subtotal' => Money::of($bill->subtotal)->toString(),
            'discount' => Money::of($bill->discount)->toString(),
            'room_fee_amount' => Money::of($bill->room_fee_amount)->toString(),
            'min_spend_topup_amount' => Money::of($bill->min_spend_topup_amount)->toString(),
            'service_charge_amount' => Money::of($bill->service_charge_amount)->toString(),
            'place_fee_amount' => Money::of($bill->place_fee_amount)->toString(),
            // P6-34: the bill's packaging and its lines (each its own line on the bill and the receipt)
            'packaging_amount' => Money::of($bill->getAttribute('packaging_amount'))->toString(),
            'packaging_lines' => $order !== null ? array_map(fn (array $line) => [
                'rule_id' => (int) $line['rule_id'],
                'name' => (string) $line['name'],
                'quantity' => (int) $line['quantity'],
                'unit' => (string) $line['unit'],
                'amount' => (string) $line['amount'],
            ], \App\Domain\Pos\Takeaway\PackagingRules::shareLines($order, Money::of($bill->getAttribute('packaging_amount'))->toTiyin())) : [],
            // P6-54: a banquet event's package, hall rent and extras on its final bill, and their lines
            'banquet_amount' => Money::of($bill->getAttribute('banquet_amount'))->toString(),
            'banquet_lines' => Money::of($bill->getAttribute('banquet_amount'))->isPositive() ? array_map(fn ($line) => [
                'kind' => (string) ($line['kind'] ?? ''),
                'name' => (string) ($line['name'] ?? ''),
                'quantity' => (string) ($line['quantity'] ?? '1'),
                'unit' => (string) ($line['unit'] ?? ''),
                'amount' => (string) ($line['amount'] ?? '0'),
            ], \App\Domain\Pos\Banquet\Ops\BanquetFiscal::linesOf($order)) : [],
            'total' => $total->toString(),
            'paid_amount' => $paid->toString(),
            'due_amount' => Money::max(Money::zero(), $total->minus($paid))->toString(),
        ] + self::waysOut($bill, $payments) + [
            'guests_share' => $guests !== null ? (int) $guests : null,
            // P6-24: the guest a by_guest bill is for (order_items.seat_no); null on every other bill
            'seat_no' => $bill->getAttribute('seat_no') !== null ? (int) $bill->getAttribute('seat_no') : null,
            // "Kishi boshiga" on the printed bill: whole so'm, rounded up so the guests never come short
            'per_guest_amount' => $guests ? Money::fromTiyin(intdiv($total->toTiyin() + (int) $guests * 100 - 1, (int) $guests * 100) * 100)->toString() : null,
            'printed_count' => (int) $bill->printed_count,
            'printed_at' => $bill->printed_at?->toIso8601String(),
            'paid_at' => $bill->paid_at?->toIso8601String(),
            // P3-26: with the receipt as registered (fiscal sign, number, QR, lines), for the till to print
            'fiscal' => PosFiscalReceipt::fiscal($bill->getAttribute('fiscal_status'), $bill->getAttribute('fiscal_receipt_uuid'), $bill->getAttribute('fiscal_error'), (int) $bill->getAttribute('store_id')),
            'items' => $shares->map(function (OrderBillItem $share) use ($items) {
                $item = $items->get($share->order_item_id);

                return [
                    'order_item_id' => (int) $share->order_item_id,
                    'product_name' => (string) ($item->product_name ?? ''),
                    'variant_name' => $item?->variant_name,
                    'unit' => (string) ($item?->unit->value ?? 'piece'),
                    'quantity' => Quantity::of($share->quantity)->toNumber(),
                    'amount' => Money::of($share->amount)->toString(),
                    'discount_amount' => Money::of($share->discount_amount)->toString(),
                    // P6-31 (owner decision 30.10.2026): a combo is one line; its parts are listed under it, never priced
                    'combo_parts' => $item?->isComboLine() ? Combos::receiptParts($item->combo_parts) : null,
                ];
            })->values()->all(),
            'payments' => $payments->map(fn (Payment $payment) => $this->payment($payment))->values()->all(),
            // P6-22: the tips given with this bill's payments — on top of the bill, never on its receipt (what the
            // guest handed over = total + tips_amount); the service charge notice when the bill has a service charge
            // or a cover
            'tips_amount' => TipPresenter::billTotal((int) $bill->id)->toString(),
            'tips' => app(TipPresenter::class)->ofBill((int) $bill->id),
            'service_charge_notice' => $order !== null && (Money::of($bill->service_charge_amount)->isPositive() || Money::of($bill->place_fee_amount)->isPositive())
                ? ServiceChargeRules::noticeFor($order) : null,
            // P6-13: the queue number printed on the receipt and its talon (a counter order with the queue_numbers module)
            'ticket' => $order !== null ? PickupQueue::ticket($order) : null,
            'created_at' => $bill->created_at?->toIso8601String(),
        ];
    }

    /**
     * What can be done now about a bill that waits only for its receipt (CoveredOrders), also when it has none at all, and
     * about one given back whole whose receipt nobody can answer for (CoveredOrders::waitsForWord: only the mark); no key
     * for any other bill or with the ways out off. `mark`: the receipt was made on another device and may be marked so
     * (POST /pos/bills/{uuid}/fiscal-manual). `refund`: its money, or what is left of it, can be given back though the
     * receipt never came. Who may, and with whose PIN, is asked when it is done.
     *
     * @param  Collection<int, Payment>  $payments  the bill's
     * @return array{}|array{ways_out: array{mark: bool, refund: bool}}
     */
    private static function waysOut(OrderBill $bill, Collection $payments): array
    {
        if (!CoveredOrders::isWaiting($bill)) {
            return $payments->contains('status', PaymentStatus::REFUNDED->value) && CoveredOrders::waitsForWord($bill) ? ['ways_out' => ['mark' => true, 'refund' => false]] : [];
        }
        $receipt = FiscalReceipt::forSubject(OrderBill::FISCAL_SUBJECT, (int) $bill->id)->orderByDesc('id')->first();

        return ['ways_out' => [
            'mark' => $receipt === null || in_array($receipt->status, [FiscalReceiptStatus::PENDING, FiscalReceiptStatus::FAILED], true),
            'refund' => $payments->contains(fn (Payment $payment) => TillMoney::left($payment)->isPositive()),
        ]];
    }

    /**
     * What the bill's payments hold. A bill still to be paid counts what PaymentService counts: a payment given back on
     * it (RefundService, a reversal) is owed again, and `due_amount` is what the till collects. A paid bill, and one that
     * waits only for its receipt (CoveredOrders), stays paid whatever is refunded from it since (the refunds tell that),
     * at its total: money reversed before it was paid and taken again is not counted twice.
     *
     * @param  Collection<int, Payment>  $payments  the bill's
     */
    private static function paidOf(OrderBill $bill, Collection $payments): Money
    {
        $paid = Money::sum(...$payments->where('status', 'paid')->pluck('amount')->all());
        $back = $payments->where('status', 'refunded');
        $sold = $bill->status === BillStatus::PAID || ($back->isNotEmpty() && CoveredOrders::isWaiting($bill));
        if ($bill->status->isPayable() && !$sold) {
            return $paid;
        }
        $taken = $paid->plus(Money::sum(...$back->pluck('amount')->all()));

        return $sold ? Money::min($taken, Money::of($bill->total)) : $taken;
    }

    /**
     * @return array<string, mixed>
     */
    public function payment(Payment $payment): array
    {
        return [
            'uuid' => (string) $payment->uuid,
            'tender' => (string) $payment->provider,
            'amount' => Money::of($payment->amount)->toString(),
            'tendered_amount' => $payment->tendered_amount !== null ? Money::of($payment->tendered_amount)->toString() : null,
            'change_amount' => $payment->change_amount !== null ? Money::of($payment->change_amount)->toString() : null,
            'card_type' => $payment->getAttribute('card_type'),
            'transaction_id' => $payment->getAttribute('transaction_id'),
            'card_last4' => $payment->getAttribute('card_last4'),
            'reference' => $payment->getAttribute('reference'),
            'status' => $payment->status->value,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            // P6-22: the tip taken with this payment, as taken (not part of `amount`)
            'tip_amount' => TipPresenter::paymentTip((int) $payment->id)->toString(),
            // Review L (LH 3): the type the registered sale receipt says, when the payment's was put right since
            'registered_tender' => PaymentTenderService::registeredAs($payment),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function refund(PosRefund $refund): array
    {
        return [
            'uuid' => (string) $refund->uuid,
            'order_uuid' => Order::whereKey($refund->order_id)->value('uuid'),
            'bill_uuid' => OrderBill::whereKey($refund->bill_id)->value('uuid'),
            'payment_uuid' => Payment::whereKey($refund->payment_id)->value('uuid'),
            'amount' => Money::of($refund->amount)->toString(),
            'method' => (string) $refund->method,
            'reason' => (string) $refund->reason,
            'approved_by' => $refund->approved_by !== null ? (int) $refund->approved_by : null,
            'fiscal' => PosFiscalReceipt::fiscal($refund->getAttribute('fiscal_status'), $refund->getAttribute('fiscal_receipt_uuid'), $refund->getAttribute('fiscal_error'), (int) $refund->getAttribute('store_id')),
            'created_at' => $refund->created_at?->toIso8601String(),
        ];
    }

    /**
     * The order's billing state: what is billed, paid and left, and whether a receipt is awaited ("fiskal kutmoqda").
     *
     * @return array<string, mixed>
     */
    public function order(Order $order): array
    {
        $bills = OrderBill::where('order_id', $order->id)->current()->get();
        $payments = Payment::whereIn('bill_id', $bills->pluck('id'))->get()->groupBy('bill_id');
        $paid = Money::sum(...$bills->map(fn (OrderBill $bill) => self::paidOf($bill, $payments->get($bill->id, collect())))->all());

        $unbilled = null;
        $outOfDate = false;
        try {
            $billable = BillableOrder::of($order);
            $taken = $bills->filter(fn (OrderBill $bill) => $bill->status === BillStatus::PAID || Payment::where('bill_id', $bill->id)->exists())->pluck('id');
            $open = $bills->whereNotIn('id', $taken->all());
            $unbilled = Money::fromTiyin($billable->total())->minus(Money::sum(...$open->pluck('total')->all()))->toString();
            $outOfDate = $open->contains(fn (OrderBill $bill) => $bill->basis !== $billable->basis);
        } catch (PosActionException) {
            $outOfDate = true;
        }

        return [
            'uuid' => (string) $order->uuid,
            'status' => $order->status->value,
            'payment_status' => $order->payment_status->value,
            'version' => (int) $order->getAttribute('version'),
            'queue_number' => $order->queue_number,
            'ticket' => PickupQueue::ticket($order),
            'business_date' => $order->business_date?->toDateString(),
            'bill_locked_at' => $order->bill_locked_at?->toIso8601String(),
            'closed_at' => $order->closed_at?->toIso8601String(),
            'total_price' => Money::of($order->total_price)->toString(),
            'billed_amount' => Money::sum(...$bills->pluck('total')->all())->toString(),
            'paid_amount' => $paid->toString(),
            'unbilled_amount' => $unbilled,
            'fiscal_pending' => $bills->contains(fn (OrderBill $bill) => $bill->status !== BillStatus::PAID && in_array($bill->getAttribute('fiscal_status'), ['pending', 'failed'], true)),
            'bills_out_of_date' => $outOfDate,
            // P3-26: the booking the order was opened from and what its deposits still hold (PosTender::PREPAYMENT)
            'booking_uuid' => self::bookingUuid($order),
            'deposit_available' => self::depositAvailable($order)->toString(),
            // L review F2: false when the money went back after the sale's shift was closed (the sale stays that day's)
            'cancel_after_refund' => ($order->closed_at === null && !CoveredOrders::covers($order)) || !\App\Domain\Pos\Orders\PosOrderService::soldInClosedShift($order),
        ];
    }

    /**
     * The uuid of the booking an order was opened from (orders.booking_id, P3-17); null for any other order.
     */
    public static function bookingUuid(Order $order): ?string
    {
        $bookingId = $order->getAttribute('booking_id');

        return $bookingId !== null ? Booking::whereKey((int) $bookingId)->value('uuid') : null;
    }

    /**
     * What the order's booking deposits still hold to pay its bills with (AdvanceLedger; zero without a booking).
     */
    public static function depositAvailable(Order $order): Money
    {
        if ($order->getAttribute('booking_id') === null || !app()->bound(AdvanceLedger::class)) {
            return Money::zero();
        }

        return app(AdvanceLedger::class)->available($order);
    }
}
