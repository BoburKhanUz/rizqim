<?php

namespace App\Domain\Pos\Shifts;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Billing\RefundService;
use App\Domain\Pos\Contracts\PosTender;
use App\Enums\OrderChannel;
use App\Models\CashMovement;
use App\Models\FiscalManualMark;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The X report of a shift (and, frozen at closing, its Z report; POS_SPEC 2.3, 2.13, research R21, R22): money taken
 * by tender and card type, by channel and by waiter (with the service charge they brought in), discounts, voided
 * lines, refunds, booking deposits taken and applied, sales on credit and debt repayments, the cash drawer's
 * movements and the cash expected in it. Amounts are decimal strings.
 *
 * Audit au1 F3: `refunds.late` — refunds of an earlier shift's payments recorded after its Z (they are in `refunds`
 * and `sales.refunded` of THIS shift, never of the closed one; review L, LH 4: any tender, `items` names each bill and
 * the day it was sold); `refunds.pending_qr` — QR refunds asked on this shift
 * the provider has not answered yet (not refunds yet: a warning before the Z, never a refusal).
 *
 * Wave X round 2: `late_payments` — money the till took offline that reached the server after its shift was closed
 * (UnallocatedPayments::adoptLate: the till's next shift adopts the payment, `payments.payload.late_sync`). The money
 * was physically taken during the closed shift: its cash was counted at that close or came into this shift inside
 * the opening cash, its card slip is in the bank terminal's earlier day total. So it is NOT in `sales.received`,
 * `sales.net`, `by_tender`, `cards`, `by_channel`, `by_waiter` or `cash.*` of this shift (it would be a shortage of
 * exactly that amount), and has no drawer row: `late_payments` {count, amount, cash} is its one line. It is revenue of
 * THIS shift's business day (the closed shift's Z is frozen; DayReport adds the line into `grand_total`). A bill it
 * pays is a bill of this shift (`sales.bills`, `sales.bills_total`: what was sold), and a refund of it is a refund of
 * the shift it is given on (`refunds`, `sales.refunded`; cash: a `refund` drawer row, so the expected cash goes down).
 * Wave L: a cash tip given with it is late the same way: in `tips`, in `late_payments.tips`, never in `cash.tips`.
 *
 * What belongs to the shift: payments, refunds, cash movements and bills paid with its id; voided lines of its branch
 * during its time; deposits and repayments (P3-17 tables) taken on its terminal during its time (a cash
 * repayment by its own shift_id, audit au1 F1); deposits refunded
 * on it (booking_payments.refunded_shift_id; cash ones were paid from its drawer). Cash deposits and cash repayments count toward the expected
 * cash, cash deposit refunds against it: the booking and account tables stay the one record of that money (nothing
 * of it is copied into cash_movements, so it can never be counted twice).
 *
 * Complimentary bills (audit au3 M2; round 2): a bill a 100% discount took whole is settled with no payment row. It
 * is a bill and an order of the shift with no takings: in `sales.bills` (so `sales.average_bill` = bills_total / bills
 * counts it, as the owner's analytics count a delivered order of 0), in `discounts` and `discounts.complimentary`, and
 * its order is counted in `by_channel[].orders` and `by_waiter[].orders` (amount 0) though no payment names it.
 *
 * P6-22: tips (choy puli) are not revenue: they are their own section (`tips`, App\Domain\Pos\Tips\ShiftTips), never
 * in `sales` or `by_tender`. Cash tips stay in the drawer (cash.tips, read from pos_tips like the deposits) until paid
 * out: a `wage` movement of category `tips` (cash.tip_payouts, not in cash.wages).
 *
 * P6-43: gift certificates are their own section (`vouchers`, App\Domain\Pos\Vouchers\ShiftVouchers): one sold is an
 * advance (never in `sales`; its cash counts toward the expected cash, cash.vouchers, read from voucher_entries), one
 * spent is the `voucher` tender (in `by_tender`, the prepayment part of the sale receipt, like a deposit offset).
 *
 * P6-53: banquet schedule payments are their own section (`banquets`, App\Domain\Pos\Banquet\Payments\ShiftBanquets):
 * advances (never in `sales`; cash.banquets toward the expected cash) and refunds of cancelled events (cash
 * .banquet_refunds off it), read from banquet_payment_entries.
 *
 * `unreceipted` (RefusedWaysOut; no such key with it off or in an older Z): sales whose money this shift took and whose
 * receipt is missing, and refunds given on it without theirs. The sales are bills of this shift like the paid ones (in
 * `sales.bills`, `discounts`, `by_waiter`): a receipt that comes later leaves them there and adds nothing to another shift.
 * `manual_receipts` and `refunded_without_receipt` (the same flag): withoutOurReceipt().
 */
final class ShiftReport
{
    private const COUNT_AMOUNT = 'array{count: int, amount: string}';

    /**
     * Money that reached the server after its shift was closed, adopted by this one (a Z kept before round 2 of wave X
     * has no such key). `tips` (wave L): the cash tips given with it, only when there are any.
     */
    public const LATE_PAYMENTS = 'array{count: int, amount: string, cash: string, tips?: string}';

    /** "Onlayn buyurtma puli": of the takings, the money of online pickup orders paid at the till (a Z kept before review L has no such key). */
    public const ONLINE_ORDERS = 'array{count: int, amount: string, cash: string}';

    /**
     * Delivery stage 1, "Yetkazishdan naqd": cash the customers gave to staff who carried the orders themselves
     * (SelfDeliveryCash): each in one Z, whatever is refunded later. To read only: in no other sum of the report. Only in a
     * store with `self_delivery`, or with such cash left from when it had it.
     */
    public const SELF_DELIVERY_CASH = 'list<array{user_id: int, name: string|null, count: int, amount: string}>';

    /** Refunds of earlier, closed shifts' payments given on this one; `items` (review L, LH 4): the bills they belong to (no such key in an older Z). */
    public const LATE_REFUNDS = 'array{count: int, amount: string, items?: list<' . \App\Domain\Pos\Billing\LateRefundLines::LINE . '>}';

    /**
     * "Cheki chiqmagan sotuvlar": sales and refunds of the shift whose receipt is missing. The amount of the sales is what
     * this shift took for them (less than their total when a part was paid on an earlier one).
     */
    public const UNRECEIPTED = 'array{sales: ' . self::COUNT_AMOUNT . ', refunds: ' . self::COUNT_AMOUNT . '}';

    /** One drawer movement, as the X/Z report and POST /pos/shifts/{uuid}/cash-movements show it. */
    public const MOVEMENT = 'array{uuid: string, type: string, category: string|null, amount: string, note: string|null, employee: array{id: int, name: string|null}|null, user: array{id: int, name: string|null}|null, approved_by: int|null, approver?: array{id: int, name: string|null}|null, created_at: string|null}';

    /** The fields of the X report (ShiftPresenter::SUMMARY adds the Z report's own). */
    public const REPORT_FIELDS = 'shift_uuid: string, generated_at: string, unreceipted?: ' . self::UNRECEIPTED . ', manual_receipts?: ' . self::COUNT_AMOUNT . ', refunded_without_receipt?: ' . self::COUNT_AMOUNT . ', period: array{from: string, to: string|null}, sales: array{bills: int, received: string, refunded: string, net: string, bills_total: string, subtotal: string, discount: string, room_fee: string, min_spend_topup: string, service_charge: string, place_fee: string, packaging: string, average_bill: string}, by_tender: list<array{tender: string, count: int, amount: string}>, cards: list<array{card_type: string, count: int, amount: string}>, qr_providers: ' . \App\Domain\Pos\QrPayments\ShiftQrPayments::SHAPE . ', by_channel: list<array{channel: string, orders: int, amount: string}>, online_orders?: ' . self::ONLINE_ORDERS . ', self_delivery_cash?: ' . self::SELF_DELIVERY_CASH . ', by_waiter: list<array{waiter_id: int|null, name: string|null, orders: int, bills: int, amount: string, service_charge: string}>, discounts: array{count: int, amount: string, offline?: ' . self::COUNT_AMOUNT . ', complimentary?: ' . self::COUNT_AMOUNT . '}, continued?: ' . self::COUNT_AMOUNT . ', tender_changes?: ' . self::COUNT_AMOUNT . ', late_payments?: ' . self::LATE_PAYMENTS . ', voids: ' . self::COUNT_AMOUNT . ', batch_writeoffs: ' . \App\Domain\Pos\Menu\ShiftWriteOffs::SHAPE . ', refunds: array{count: int, amount: string, by_method: list<array{method: string, count: int, amount: string}>, late?: ' . self::LATE_REFUNDS . ', pending_qr?: ' . self::COUNT_AMOUNT . '}, deposits: array{taken: array{count: int, amount: string, cash: string}, applied: ' . self::COUNT_AMOUNT . ', refunded: array{count: int, amount: string, cash: string}}, credit: array{sales: ' . self::COUNT_AMOUNT . ', repayments: array{count: int, amount: string, cash: string}}, tips: ' . \App\Domain\Pos\Tips\ShiftTips::SHAPE . ', vouchers: ' . \App\Domain\Pos\Vouchers\ShiftVouchers::SHAPE . ', banquets: ' . \App\Domain\Pos\Banquet\Payments\ShiftBanquets::SHAPE . ', cash: array{opening: string, sales: string, refunds: string, cash_in: string, cash_out: string, wages: string, purchases: string, deposits: string, deposit_refunds: string, repayments: string, tips: string, tip_payouts: string, vouchers: string, banquets: string, banquet_refunds: string, expected: string, opening_check?: ' . OpeningCheck::SHAPE . '}, movements: list<' . self::MOVEMENT . '>';

    /** The X report (and, as kept at closing, the Z report's body: ShiftPresenter::SUMMARY). */
    public const REPORT = 'array{' . self::REPORT_FIELDS . '}';

    /**
     * @return array<string, mixed>
     */
    public function build(PosShift $shift): array
    {
        $from = $shift->opened_at;
        $to = $shift->closed_at ?? now();

        $payments = Payment::query()
            ->where('payments.shift_id', $shift->id)
            ->whereIn('payments.status', ['paid', 'refunded'])
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->leftJoin('order_bills', 'order_bills.id', '=', 'payments.bill_id')
            ->get(['payments.id', 'payments.provider', 'payments.amount', 'payments.card_type', 'payments.order_id', 'payments.payload', 'orders.channel', 'orders.waiter_id as order_waiter_id', 'order_bills.waiter_id as bill_waiter_id']);

        // Wave X round 2: money that came after its own shift was closed is this shift's `late_payments` line, never
        // its takings (see the class comment)
        [$latePayments, $payments] = $payments->partition(fn (Payment $payment) => \App\Domain\Pos\Sync\UnallocatedPayments::isLate($payment));

        $byTender = [];
        foreach (PosTender::cases() as $tender) {
            $rows = $payments->where('provider', $tender->value);
            $byTender[] = ['tender' => $tender->value, 'count' => $rows->count(), 'amount' => $this->sum($rows->pluck('amount'))];
        }

        $cards = $payments->where('provider', PosTender::CARD->value)->groupBy(fn ($row) => (string) ($row->card_type ?? 'other'))
            ->map(fn ($rows, $type) => ['card_type' => (string) $type, 'count' => $rows->count(), 'amount' => $this->sum($rows->pluck('amount'))])
            ->sortKeys()->values()->all();

        $bills = OrderBill::query()
            ->where('order_bills.shift_id', $shift->id)
            ->tap(CoveredOrders::sold(...))
            ->join('orders', 'orders.id', '=', 'order_bills.order_id')
            ->get(['order_bills.*', 'order_bills.waiter_id as bill_waiter_id', 'orders.waiter_id as order_waiter_id', 'orders.channel as order_channel']);
        // Audit au3 M2: bills the discount took whole (settled with no payment row and no receipt). Round 2: their
        // orders are orders of the shift all the same — counted by channel and by waiter beside the paying ones
        $complimentary = $bills->filter(fn ($bill) => !Money::of($bill->total)->isPositive() && Money::of($bill->discount)->isPositive());

        $channels = [];
        foreach ($payments as $row) {
            $channels[(string) $row->getRawOriginal('channel')][(int) $row->order_id] = true;
        }
        foreach ($complimentary as $bill) {
            $channels[(string) $bill->getAttribute('order_channel')][(int) $bill->order_id] = true;
        }
        ksort($channels);
        $byChannel = [];
        foreach ($channels as $channel => $orders) {
            $byChannel[] = ['channel' => (string) $channel, 'orders' => count($orders), 'amount' => $this->sum($payments->filter(fn (Payment $row) => (string) $row->getRawOriginal('channel') === (string) $channel)->pluck('amount'))];
        }

        $online = $payments->reject(fn (Payment $row) => OrderChannel::tryFrom((string) $row->getRawOriginal('channel'))?->isPos() ?? true);

        // The waiter of a bill and of its payments, as in the pay statements (StaffPayMetrics): by the branch's
        // sales_attribution — the waiter stamped on the bill at payment (else the order's), or the order's now
        $atPayment = app(\App\Domain\Pos\StaffPay\StaffPaySettings::class)->salesAttribution($shift->branch()->firstOrFail())
            === \App\Domain\Pos\StaffPay\SalesAttribution::AT_PAYMENT;
        $waiterOf = fn (Payment|OrderBill $row) => (int) (($atPayment ? $row->getAttribute('bill_waiter_id') : null) ?? $row->getAttribute('order_waiter_id'));

        // toBase(): a shift with bills and no payment at all (a complimentary bill alone) has an empty Eloquent
        // collection here, which only merges models
        $waiterIds = $payments->toBase()->map($waiterOf)->merge($bills->toBase()->map($waiterOf))->filter()->unique()->values();
        $names = User::whereIn('id', $waiterIds)->pluck('name', 'id');
        $byWaiter = [];
        // The waiters who took money, and (round 2) those whose only bills are complimentary: no payment row, but
        // their order and bill are counted (amount 0)
        $paidBy = $payments->groupBy($waiterOf);
        $freeBy = $complimentary->toBase()->groupBy($waiterOf);
        foreach ($paidBy->keys()->merge($freeBy->keys())->unique() as $waiterId) {
            $rows = $paidBy->get($waiterId) ?? collect();
            $waiterBills = $bills->filter(fn (OrderBill $bill) => $waiterOf($bill) === (int) $waiterId);
            $byWaiter[] = [
                'waiter_id' => $waiterId ?: null,
                'name' => $waiterId ? ($names[$waiterId] ?? null) : null,
                'orders' => $rows->pluck('order_id')->merge(($freeBy->get($waiterId) ?? collect())->pluck('order_id'))->map(fn ($id) => (int) $id)->unique()->count(),
                'bills' => $waiterBills->count(),
                'amount' => $this->sum($rows->pluck('amount')),
                'service_charge' => $this->sum($waiterBills->pluck('service_charge_amount')),
            ];
        }
        usort($byWaiter, fn ($a, $b) => [$a['waiter_id'] === null, $a['waiter_id']] <=> [$b['waiter_id'] === null, $b['waiter_id']]);

        $voids = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.branch_id', $shift->branch_id)
            ->whereNotNull('order_items.voided_at')
            ->whereNull('order_items.combo_parent_id') // P6-31: a voided combo is one void, not one per part
            // Money review: a flagged pre-order line the system voided at billing (BillService::voidUnclaimed) took
            // nothing and was never on a bill: not a line the staff voided
            ->where(fn ($query) => $query->whereNull('order_items.unavailable_reason')->orWhereNotNull('order_items.voided_by'))
            ->whereBetween('order_items.voided_at', [$from, $to])
            ->selectRaw('count(*) as count, coalesce(sum(order_items.total_price), 0) as amount')
            ->first();

        $refunds = PosRefund::where('shift_id', $shift->id)->get(['id', 'store_id', 'method', 'amount', 'origin_shift_id', 'created_at', 'bill_id', 'fiscal_status']);
        // Audit au1 F3: of them, refunds of an earlier shift's payments recorded after its Z (a QR refund the provider
        // answered late; round 2: unallocated card money given back while no shift was open — recorded before this
        // shift opened and adopted by it); and QR refunds asked on this shift that still have no answer (a warning)
        $lateRefunds = $refunds->filter(fn (PosRefund $refund) => $refund->origin_shift_id !== null || ($refund->created_at !== null && $refund->created_at->lte($from)));
        $pendingQr = \App\Models\PosQrRefundAttempt::where('shift_id', $shift->id)
            ->whereIn('status', [\App\Domain\Pos\QrPayments\QrRefundStatus::REQUESTED->value, \App\Domain\Pos\QrPayments\QrRefundStatus::UNKNOWN->value])
            ->pluck('amount');
        $refundsByMethod = $refunds->groupBy('method')
            ->map(fn ($rows, $method) => ['method' => (string) $method, 'count' => $rows->count(), 'amount' => $this->sum($rows->pluck('amount'))])
            ->sortKeys()->values()->all();

        $deposits = $this->deposits($shift, $from, $to);
        $repayments = $this->repayments($shift, $from, $to);

        $movements = CashMovement::where('shift_id', $shift->id)->orderBy('id')->get();
        $cashOf = fn (CashMovementType $type) => $this->sum($movements->where('type', $type)->pluck('amount'));

        $expected = Money::of($shift->opening_cash);
        foreach ($movements as $movement) {
            if ($movement->type !== CashMovementType::OPENING) {
                $expected = $movement->type->sign() > 0 ? $expected->plus($movement->amount) : $expected->minus($movement->amount);
            }
        }
        $tips = app(\App\Domain\Pos\Tips\ShiftTips::class);
        $cashTips = $tips->cash($shift);
        $lateTips = $latePayments->isEmpty() ? Money::zero() : $tips->late($shift);
        $expected = $expected->plus($deposits['taken_cash'])->plus($repayments['cash'])->minus($deposits['refunded_cash'])->plus($cashTips);
        // P6-43: cash gift certificates sold on the shift (an advance, not a sale)
        $vouchers = app(\App\Domain\Pos\Vouchers\ShiftVouchers::class);
        $voucherCash = $vouchers->cash($shift);
        $expected = $expected->plus($voucherCash);
        // P6-53: banquet schedule payments taken in cash on the shift (advances), cash refunds of cancelled events
        $banquets = app(\App\Domain\Pos\Banquet\Payments\ShiftBanquets::class);
        $banquetCash = $banquets->cash($shift);
        $expected = $expected->plus($banquetCash['taken'])->minus($banquetCash['refunded']);
        $tipPayouts = $movements->filter(fn (CashMovement $movement) => $movement->type === CashMovementType::WAGE && $movement->category === 'tips');

        $employees = User::whereIn('id', $movements->pluck('employee_id')->merge($movements->pluck('user_id'))->merge($movements->pluck('approved_by'))->filter()->unique())->pluck('name', 'id');

        $received = $this->sum($payments->pluck('amount'));
        $refunded = $this->sum($refunds->pluck('amount'));

        return [
            'shift_uuid' => $shift->uuid,
            'generated_at' => now()->toIso8601String(),
            'period' => ['from' => $from->toIso8601String(), 'to' => $shift->closed_at?->toIso8601String()],
        ] + (RefusedWaysOut::on() ? ['unreceipted' => [
            'sales' => [
                'count' => ($waiting = $bills->where('status', '!=', BillStatus::PAID))->count(),
                'amount' => CoveredOrders::takenBy((int) $shift->id, $waiting->pluck('id')->all())->toString(),
            ],
            'refunds' => $this->countAmount($refunds
                // No bill and nothing recorded: money given back that is due no receipt (ShiftService::pendingReceipts)
                ->reject(fn (PosRefund $refund) => in_array($refund->fiscal_status, ['issued', RefundService::NO_RECEIPT, FiscalReceiptStatus::WITHDRAWN->value], true) || ($refund->fiscal_status === null && $refund->bill_id === null))
                ->pluck('amount')),
        ]] + $this->withoutOurReceipt($shift, $bills, $refunds) : []) + [
            'sales' => [
                'bills' => $bills->count(),
                'received' => $received,
                'refunded' => $refunded,
                'net' => Money::of($received)->minus($refunded)->toString(),
                'bills_total' => $this->sum($bills->pluck('total')),
                'subtotal' => $this->sum($bills->pluck('subtotal')),
                'discount' => $this->sum($bills->pluck('discount')),
                'room_fee' => $this->sum($bills->pluck('room_fee_amount')),
                'min_spend_topup' => $this->sum($bills->pluck('min_spend_topup_amount')),
                'service_charge' => $this->sum($bills->pluck('service_charge_amount')),
                'place_fee' => $this->sum($bills->pluck('place_fee_amount')),
                // P6-34: the packaging lines of the bills (their own receipt lines)
                'packaging' => $this->sum($bills->pluck('packaging_amount')),
                'average_bill' => $bills->count() > 0
                    ? Money::fromTiyin(intdiv(Money::of($this->sum($bills->pluck('total')))->toTiyin(), $bills->count()))->toString()
                    : '0.00',
            ],
            'by_tender' => $byTender,
            'cards' => $cards,
            // P6-41: the `qr` payments by provider (click, payme, uzqr; manual: a static QR confirmed by hand)
            'qr_providers' => app(\App\Domain\Pos\QrPayments\ShiftQrPayments::class)->forShift($shift),
            'by_channel' => $byChannel,
            // Review L: of the takings above (not on top of them), the money of online pickup orders paid at this till
            'online_orders' => [
                'count' => $online->pluck('order_id')->unique()->count(),
                'amount' => $this->sum($online->pluck('amount')),
                'cash' => $this->sum($online->where('provider', PosTender::CASH->value)->pluck('amount')),
            ],
        ] + (($carried = app(SelfDeliveryCash::class)->forShift($shift)) !== [] || SelfDelivery::on((int) $shift->store_id) ? ['self_delivery_cash' => $carried] : []) + [
            'by_waiter' => $byWaiter,
            'discounts' => [
                'count' => $bills->filter(fn ($bill) => Money::of($bill->discount)->isPositive())->count(),
                'amount' => $this->sum($bills->pluck('discount')),
                // Wave M5 S2: of them, given at the till without internet (a Z report kept before S2 has no such key)
                'offline' => \App\Domain\Pos\Sync\OfflineDiscounts::ofBills($bills),
                // Audit au3 M2: of them, bills the discount took whole (100%: settled with no payment and no receipt)
                'complimentary' => [
                    'count' => $complimentary->count(),
                    'amount' => $this->sum($complimentary->pluck('discount')),
                ],
            ],
            // Wave M5 S6-a: payments taken by a staff member who went on without a PIN ("PIN'siz davom etilgan"; a Z
            // report kept before S6 has no such key)
            'continued' => \App\Domain\Pos\Sync\ContinuedStaff::ofShift($shift),
            // Review L (LH 3): payments moved to another type (PaymentTenderService); they stand in `by_tender` as the
            // type they have now, their registered receipts say the other
            'tender_changes' => [
                'count' => ($changed = $payments->filter(fn (Payment $payment) => \App\Domain\Pos\Billing\PaymentTenderService::registeredAs($payment) !== null))->count(),
                'amount' => $this->sum($changed->pluck('amount')),
            ],
            // Wave X round 2: money taken offline in an earlier, closed shift that this one adopted (not in `sales`,
            // `by_tender` or `cash`)
            'late_payments' => [
                'count' => $latePayments->count(),
                'amount' => $this->sum($latePayments->pluck('amount')),
                'cash' => $this->sum($latePayments->where('provider', PosTender::CASH->value)->pluck('amount')),
            ] + ($lateTips->isPositive() ? ['tips' => $lateTips->toString()] : []),
            'voids' => ['count' => (int) ($voids->count ?? 0), 'amount' => Money::of($voids->amount ?? 0)->toString()],
            // P6-15: portions of a batch written off at this terminal during the shift (BatchService::writeOff)
            'batch_writeoffs' => app(\App\Domain\Pos\Menu\ShiftWriteOffs::class)->forShift($shift),
            'refunds' => [
                'count' => $refunds->count(),
                'amount' => $refunded,
                'by_method' => $refundsByMethod,
                // Audit au1 F3 (a Z report kept before it has neither key)
                'late' => ['count' => $lateRefunds->count(), 'amount' => $this->sum($lateRefunds->pluck('amount')), 'items' => \App\Domain\Pos\Billing\LateRefundLines::of($lateRefunds)],
                'pending_qr' => ['count' => $pendingQr->count(), 'amount' => $this->sum($pendingQr)],
            ],
            'deposits' => [
                'taken' => ['count' => $deposits['count'], 'amount' => $deposits['amount'], 'cash' => $deposits['taken_cash']],
                'applied' => [
                    'count' => $payments->where('provider', PosTender::PREPAYMENT->value)->count(),
                    'amount' => $this->sum($payments->where('provider', PosTender::PREPAYMENT->value)->pluck('amount')),
                ],
                'refunded' => ['count' => $deposits['refunded_count'], 'amount' => $deposits['refunded'], 'cash' => $deposits['refunded_cash']],
            ],
            'credit' => [
                'sales' => [
                    'count' => $payments->where('provider', PosTender::ACCOUNT->value)->count(),
                    'amount' => $this->sum($payments->where('provider', PosTender::ACCOUNT->value)->pluck('amount')),
                ],
                'repayments' => ['count' => $repayments['count'], 'amount' => $repayments['amount'], 'cash' => $repayments['cash']],
            ],
            // P6-22: tips on their own lines (not revenue)
            'tips' => $tips->forShift($shift),
            // P6-43: gift certificates sold (advances) and spent (the prepayment part of sale receipts)
            'vouchers' => $vouchers->forShift($shift),
            // P6-53: banquet advances taken (ADVANCE receipts) and refunds of cancelled events
            'banquets' => $banquets->forShift($shift),
            'cash' => [
                'opening' => Money::of($shift->opening_cash)->toString(),
                'sales' => $cashOf(CashMovementType::SALE),
                'refunds' => $cashOf(CashMovementType::REFUND),
                'cash_in' => $cashOf(CashMovementType::CASH_IN),
                'cash_out' => $cashOf(CashMovementType::CASH_OUT),
                'wages' => Money::of($cashOf(CashMovementType::WAGE))->minus($this->sum($tipPayouts->pluck('amount')))->toString(),
                'purchases' => $cashOf(CashMovementType::PURCHASE),
                'deposits' => $deposits['taken_cash'],
                'deposit_refunds' => $deposits['refunded_cash'],
                'repayments' => $repayments['cash'],
                // P6-22: cash tips in the drawer, and the ones paid out to the staff
                'tips' => $cashTips->toString(),
                'tip_payouts' => $this->sum($tipPayouts->pluck('amount')),
                'vouchers' => $voucherCash->toString(),
                'banquets' => $banquetCash['taken']->toString(),
                'banquet_refunds' => $banquetCash['refunded']->toString(),
                'expected' => $expected->toString(),
                // Wave L (finding 9): `opening` against the last count of the drawer (told, in no sum)
                'opening_check' => OpeningCheck::of($shift),
            ],
            'movements' => $movements->map(fn (CashMovement $movement) => [
                'uuid' => $movement->uuid,
                'type' => $movement->type->value,
                'category' => $movement->category,
                'amount' => Money::of($movement->amount)->toString(),
                'note' => $movement->note,
                'employee' => $movement->employee_id ? ['id' => (int) $movement->employee_id, 'name' => $employees[$movement->employee_id] ?? null] : null,
                'user' => $movement->user_id ? ['id' => (int) $movement->user_id, 'name' => $employees[$movement->user_id] ?? null] : null,
                'approved_by' => $movement->approved_by !== null ? (int) $movement->approved_by : null,
                // P3-26: the approving manager as {id, name}, like employee and user
                'approver' => $movement->approved_by !== null ? ['id' => (int) $movement->approved_by, 'name' => $employees[$movement->approved_by] ?? null] : null,
                'created_at' => $movement->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * The cash the drawer should hold now (X) or held at closing (Z).
     */
    public function expectedCash(PosShift $shift): Money
    {
        return Money::of($this->build($shift)['cash']['expected']);
    }

    /**
     * Booking deposits (P3-17's booking_payments) taken on this terminal during the shift, and refunded on this
     * shift (cash ones from its drawer).
     *
     * @return array{count: int, amount: string, taken_cash: string, refunded_count: int, refunded: string, refunded_cash: string}
     */
    private function deposits(PosShift $shift, Carbon $from, Carbon $to): array
    {
        $taken = $shift->device_id === null ? collect() : DB::table('booking_payments')
            ->where('device_id', $shift->device_id)
            ->whereBetween('created_at', [$from, $to])
            ->get(['amount', 'tender']);

        $refunded = DB::table('booking_payments')
            ->where('refunded_shift_id', $shift->id)
            ->where('refunded_amount', '>', 0)
            ->get(['refunded_amount', 'tender']);

        return [
            'count' => $taken->count(),
            'amount' => $this->sum($taken->pluck('amount')),
            'taken_cash' => $this->sum($taken->where('tender', 'cash')->pluck('amount')),
            'refunded_count' => $refunded->count(),
            'refunded' => $this->sum($refunded->pluck('refunded_amount')),
            'refunded_cash' => $this->sum($refunded->where('tender', 'cash')->pluck('refunded_amount')),
        ];
    }

    /**
     * Nasiya repayments (P3-17's customer_account_entries) of the shift: by `shift_id` (cash, audit au1 F1), else taken
     * on this terminal during the shift.
     *
     * @return array{count: int, amount: string, cash: string}
     */
    private function repayments(PosShift $shift, Carbon $from, Carbon $to): array
    {
        // Audit au1 F1: a cash repayment keeps the shift whose drawer took it; a row without one (card, QR, and rows
        // from before the column) is this terminal's during the shift's time, as before
        $rows = DB::table('customer_account_entries')
            ->where('type', 'repayment')
            ->where(fn ($query) => $query->where('shift_id', $shift->id)
                ->when($shift->device_id !== null, fn ($query) => $query->orWhere(fn ($old) => $old->whereNull('shift_id')
                    ->where('device_id', $shift->device_id)
                    ->whereBetween('created_at', [$from, $to]))))
            ->get(['amount', 'tender']);

        // A repayment lowers the debt: its entry amount is negative (P3-17); the money taken is its absolute value
        $taken = fn ($rows) => $rows->pluck('amount')->map(fn ($amount) => Money::of(is_numeric($amount) ? (string) $amount : 0)->abs()->toString());

        return [
            'count' => $rows->count(),
            'amount' => $this->sum($taken($rows)),
            'cash' => $this->sum($taken($rows->where('tender', 'cash'))),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $amounts
     * @return array{count: int, amount: string}
     */
    private function countAmount(\Illuminate\Support\Collection $amounts): array
    {
        return ['count' => $amounts->count(), 'amount' => $this->sum($amounts)];
    }

    /**
     * @param  iterable<mixed>  $amounts
     */
    private function sum(iterable $amounts): string
    {
        $sum = Money::zero();
        foreach ($amounts as $amount) {
            $sum = $sum->plus(Money::of(is_numeric($amount) ? (string) $amount : 0));
        }

        return $sum->toString();
    }

    /**
     * What is settled without a receipt of ours: sales whose receipt was made on another device and marked by hand (what
     * this shift took for them), and sales given back whole before any receipt of theirs was registered, for which none
     * is sent (how many, and the money given back on this shift).
     *
     * @param  Collection<int, OrderBill>  $bills  sold on the shift
     * @param  Collection<int, PosRefund>  $refunds  given on it
     * @return array{manual_receipts: array{count: int, amount: string}, refunded_without_receipt: array{count: int, amount: string}}
     */
    private function withoutOurReceipt(PosShift $shift, Collection $bills, Collection $refunds): array
    {
        $marks = FiscalManualMark::where('store_id', $shift->store_id)->whereIn('receipt_uuid', $bills->pluck('fiscal_receipt_uuid')->filter())->pluck('receipt_uuid');
        $marked = $bills->whereIn('fiscal_receipt_uuid', $marks);
        $withdrawn = $refunds->where('fiscal_status', FiscalReceiptStatus::WITHDRAWN->value);

        return [
            'manual_receipts' => ['count' => $marked->count(), 'amount' => CoveredOrders::takenBy((int) $shift->id, $marked->pluck('id')->all())->toString()],
            'refunded_without_receipt' => ['count' => $withdrawn->unique('bill_id')->count(), 'amount' => $this->sum($withdrawn->pluck('amount'))],
        ];
    }
}
