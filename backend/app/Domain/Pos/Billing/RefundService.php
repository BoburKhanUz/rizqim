<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Pos\Contracts\AdvanceLedger;
use App\Domain\Pos\Contracts\CustomerAccountLedger;
use App\Domain\Pos\Contracts\PosTender;
use App\Domain\Pos\QrPayments\QrRefundResult;
use App\Domain\Pos\QrPayments\QrRefunds;
use App\Domain\Pos\QrPayments\QrRefundStatus;
use App\Domain\Pos\Shifts\OrderStamp;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\Shifts\ShiftService;
use App\Enums\Permission;
use App\Enums\PaymentStatus;
use App\Models\Device;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosQrPayment;
use App\Models\PosQrRefundAttempt;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Money given back from a paid POS bill (pos.refund, POS_SPEC 2.10, L3): a reason, the payment it comes from, never
 * more than is left of that payment. A cashier without pos.refund needs a manager's approval. Cash leaves the drawer (a
 * refund cash movement, checked under the shift's row lock so a Z closing at the same moment never misses it; more than
 * the drawer should hold is asked about once, `cash_short_ok`, never refused for good); card and QR go back through
 * their provider, or in cash when the guest cannot take them back that way (`method` = cash, not for a QR a provider
 * confirmed).
 *
 * Review L (LH 4): a payment whose own shift is closed is refunded on the till's shift open NOW, by the very same
 * rules; the closed shift, its Z and its day stay as they were, and the refund keeps that shift as its origin
 * (`origin_shift_id`, `refunds.late` of today's X/Z with the bill's number and date, LateRefundLines). Only a payment
 * whose shift is still open on another till is refunded there: that shift's drawer holds the money.
 * Review P3-35: a deposit part (PosTender::PREPAYMENT) goes back to the booking's deposit (AdvanceLedger::reverse:
 * to be offset again, refunded or retained in bookings), a nasiya part (PosTender::ACCOUNT) comes off the customer's
 * debt (CustomerAccountLedger::reverse); neither moves cash. Every refund asks for a REFUND receipt naming the bill's
 * sale receipt, its payment in the refunded payment's form (the deposit part as `prepayment`, the nasiya part as
 * `credit`). P6-43: a gift certificate part (PosTender::VOUCHER) goes back onto the certificate (VoucherLedger::
 * reverse; `prepayment` on the refund receipt), never as cash. Review P6W4 C2: a QR payment a provider confirmed
 * is refunded in two phases (refundQr, QrRefunds): the provider is never asked while the shift's lock is held. A payment refunded in full is `refunded`; an order whose payments all are, too (and may be cancelled).
 *
 * Audit au3 M1: a payment on a bill that is NOT paid yet (a part payment; the guest left, or the wrong tender) is
 * reversed by the same request: the whole payment, the same permission, shift rule and tender routes (cash from the
 * drawer, card / QR through the provider, deposit / nasiya / certificate back where they came from), audited as
 * `pos.payment_reversed`, and NO fiscal refund (the bill has no sale receipt; `fiscal_status` = `not_required`).
 * The bill left without a payment is voided, the open order is unpaid again: bill, change or cancel it as usual.
 *
 * With config('fiscal.refused_ways_out') on, a bill all paid whose sale receipt was refused or never answered
 * (CoveredOrders::isWaiting) is a sale like any other here: any part of its money goes back at once, whatever the provider
 * says. The refund is `waiting_sale` in the same transaction; what becomes of the receipts is settled after it
 * (BillFiscalizer::settleGivenBack), and never undoes it. Once all of the money is back the sale is over (endSale).
 */
final class RefundService
{
    /** pos_refunds.fiscal_status of a payment reversed on an unpaid bill (audit au3 M1): no REFUND receipt is due. */
    public const NO_RECEIPT = BillFiscalizer::NO_RECEIPT;

    public const TENDERS = [PosTender::CASH, PosTender::CARD, PosTender::QR, PosTender::PREPAYMENT, PosTender::ACCOUNT, PosTender::VOUCHER];

    public function __construct(
        private readonly ShiftService $shifts,
        private readonly ShiftReport $report,
        private readonly ManagerApprovalService $approvals,
        private readonly BillFiscalizer $fiscalizer,
        private readonly AuditLogger $audit,
        private readonly ShiftOwnerSummary $owner,
        private readonly AdvanceLedger $advances,
        private readonly CustomerAccountLedger $accounts,
        private readonly \App\Domain\Pos\Contracts\VoucherLedger $vouchers,
    ) {}

    /**
     * @throws PosActionException
     */
    public function refund(User $user, Payment $payment, Money $amount, string $reason, ?string $approvalToken, ?string $shiftUuid, ?Device $device, ?Closure $applied = null, bool $inCash = false, bool $cashShortOk = false): PosRefund
    {
        $order = Order::findOrFail($payment->order_id);
        $tender = PosTender::tryFrom((string) $payment->provider);
        if (!in_array($tender, self::TENDERS, true) || $payment->bill_id === null) {
            throw PosActionException::invalid('refund_tender_invalid', "Bu to'lovni kassada qaytarib bo'lmaydi (schyotga tegishli naqd, karta, QR, zaklad yoki nasiya to'lovi emas).");
        }
        if (!$amount->isPositive()) {
            throw PosActionException::invalid('amount_invalid', "Summa musbat bo'lishi kerak.");
        }

        $this->catchUp($payment);
        $shift = $this->shifts->forAction($user, $shiftUuid, (int) $order->branch_id);
        // Review L (LH 4), before it the money review's reversal of an attached payment: a payment of a closed shift is
        // refunded in this open one — the cash leaves today's drawer — and keeps its own shift as the origin
        $foreign = (int) $payment->shift_id !== (int) $shift->id;
        if ($foreign && $payment->shift_id !== null && PosShift::find($payment->shift_id)?->isOpen()) {
            throw PosActionException::conflict('refund_outside_shift', "Bu to'lovni boshqa kassa olgan va uning smenasi hali ochiq: pulni o'sha kassada qaytaring.");
        }

        $qr = $tender === PosTender::QR ? PosQrPayment::where('payment_id', $payment->id)->first() : null;
        if ($inCash && !in_array($tender, [PosTender::CASH, PosTender::CARD, PosTender::QR], true)) {
            throw PosActionException::invalid('refund_method_invalid', "Zaklad, nasiya va sertifikat to'lovi naqd qaytarilmaydi: u o'z hisobiga qaytadi.");
        }
        if ($qr !== null) {
            if ($inCash) {
                throw PosActionException::invalid('refund_method_invalid', "{$qr->provider->label()} orqali to'langan pul {$qr->provider->label()} orqali qaytadi, naqd emas.");
            }

            return $this->refundQr($user, $payment, $order, $qr, $amount, $reason, $approvalToken, $shift, $device, $applied);
        }
        // How the money goes back: as it was paid, or in cash for a card (or a QR confirmed by hand)
        $method = $inCash ? PosTender::CASH : $tender;

        $refund = DB::transaction(function () use ($user, $payment, $order, $tender, $amount, $reason, $approvalToken, $shift, $device, $applied, $foreign, $method, $cashShortOk) {
            [$shift, $payment, $bill, $left, $reversal] = $this->lockAndCheck($shift, $payment, $amount);

            $approvedBy = $this->approvals->authorize($user, Permission::POS_REFUND, $order, $approvalToken, $device);

            // A warning, not a refusal: the cashier who has the money in hand (change not entered, the owner's own) says
            // so and sends the same refund with `cash_short_ok`; the transaction is rolled back, so the manager's
            // token still stands. A till of before knows no such flag and is told as it always was
            $expected = $method === PosTender::CASH ? $this->report->expectedCash($shift) : null;
            $short = $expected !== null && $amount->isGreaterThan($expected);
            if ($short && !$cashShortOk) {
                throw PosActionException::conflict('not_enough_cash', "Kassada buncha naqd pul yo'q.", ['expected_cash' => $expected->toString()]);
            }

            return $this->record($user, $payment, $order, $bill, $shift, $tender, $amount, $left, $reason, $approvedBy, $device, $applied, originShiftId: $foreign && $payment->shift_id !== null ? (int) $payment->shift_id : null, reversal: $reversal, method: $method, shortOf: $short ? $expected : null);
        });

        return $this->finish($refund);
    }

    /**
     * After the refund is committed: its REFUND receipt, or (audit au3 M1: a payment reversed on an unpaid bill, no
     * sale receipt exists) none, and the tills are told the bill changed.
     */
    private function finish(PosRefund $refund): PosRefund
    {
        $status = $refund->getAttribute('fiscal_status');
        if (!in_array($status, [self::NO_RECEIPT, FiscalReceiptStatus::WAITING_SALE], true)) {
            return $this->fiscalizer->issueRefund($refund);
        }
        $order = Order::find($refund->order_id);
        $bill = OrderBill::find($refund->bill_id);
        if ($status === FiscalReceiptStatus::WAITING_SALE && $bill !== null) {
            $this->fiscalizer->settleGivenBack($bill);
            $refund = $refund->fresh() ?? $refund;
            $bill = $bill->fresh() ?? $bill;
        }
        if ($order !== null && $bill !== null) {
            event(new \App\Events\Broadcast\BillChangedBroadcast($order, $bill, 'payment'));
        }

        return $refund;
    }

    /**
     * The sale's receipt is registered and the bill does not say so yet (what was to write it failed): the bill is paid
     * first, so that this is the refund of a registered sale.
     */
    private function catchUp(Payment $payment): void
    {
        $bill = OrderBill::find($payment->bill_id);
        if ($bill === null || !CoveredOrders::isWaiting($bill)) {
            return;
        }
        $receipt = FiscalReceipt::forSubject(OrderBill::FISCAL_SUBJECT, (int) $bill->id)->where('status', FiscalReceiptStatus::ISSUED->value)->first();
        if ($receipt !== null) {
            $this->fiscalizer->apply($bill, $receipt->uuid, FiscalReceiptStatus::ISSUED->value);
        }
    }

    /**
     * Review P6W4 C2: a QR payment a provider confirmed, in two phases (QrRefunds): (1) a short transaction checks
     * the refund and commits its attempt (`requested`), releasing the shift's lock; (2) the provider is asked outside
     * any transaction; (3) settleQr() records the refund, or the attempt `failed` / `unknown` (409).
     *
     * @throws PosActionException
     */
    private function refundQr(User $user, Payment $payment, Order $order, PosQrPayment $qr, Money $amount, string $reason, ?string $approvalToken, PosShift $shift, ?Device $device, ?Closure $applied): PosRefund
    {
        $qrRefunds = app(QrRefunds::class);
        [$attempt, $statusFirst] = DB::transaction(function () use ($qrRefunds, $user, $payment, $order, $qr, $amount, $reason, $approvalToken, $shift, $device) {
            [$shift, $payment, $bill] = $this->lockAndCheck($shift, $payment, $amount);
            // An open attempt (asked, or not answered) holds the payment: its amount is not refunded again meanwhile
            $attempt = $qrRefunds->resumable((int) $payment->id, $amount, (int) $user->id);

            if ($attempt !== null) {
                // The same refund again: the manager approved it already (its cashier), anyone else asks again
                $approvedBy = (int) $attempt->user_id === (int) $user->id
                    ? $attempt->approved_by
                    : $this->approvals->authorize($user, Permission::POS_REFUND, $order, $approvalToken, $device);
                $statusFirst = $attempt->status !== QrRefundStatus::FAILED;
                $attempt->forceFill(['status' => QrRefundStatus::REQUESTED, 'approved_by' => $approvedBy, 'message' => null])->save();
                $attempt->touch();

                return [$attempt, $statusFirst];
            }

            $approvedBy = $this->approvals->authorize($user, Permission::POS_REFUND, $order, $approvalToken, $device);
            $qrRefunds->assertAmount($qr->refresh(), $amount);

            return [PosQrRefundAttempt::create([
                'uuid' => (string) Str::uuid(),
                'store_id' => $order->store_id,
                'qr_payment_id' => $qr->id,
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'bill_id' => $bill->id,
                'shift_id' => $shift->id,
                'amount' => $amount->toString(),
                'reason' => $reason,
                'user_id' => $user->id,
                'approved_by' => $approvedBy,
                'device_id' => $device?->id,
                'status' => QrRefundStatus::REQUESTED,
            ]), false];
        });

        return $this->settleQr($attempt, $qrRefunds->ask($attempt, $statusFirst), $applied);
    }

    /**
     * Review P6W4 C2: the provider's answer about a QR refund attempt (asked outside any transaction): done — the
     * refund is recorded (its uuid the attempt's, receipts, the shift's refunds; audit au1 F3: when the shift was closed
     * meanwhile the money still went back, and the refund is recorded on the till's open shift with
     * `origin_shift_id`, or with no shift until the till's next one opens — never on the frozen Z), refused — `failed` (409 qr_refund_failed), no answer — `unknown` (409 qr_refund_unknown).
     *
     * @throws PosActionException
     */
    public function settleQr(PosQrRefundAttempt $attempt, QrRefundResult $result, ?Closure $applied = null): PosRefund
    {
        $qr = PosQrPayment::findOrFail($attempt->qr_payment_id);
        if (!$result->ok) {
            $status = $result->unknown ? QrRefundStatus::UNKNOWN : QrRefundStatus::FAILED;
            PosQrRefundAttempt::whereKey($attempt->id)->where('status', QrRefundStatus::REQUESTED->value)
                ->update(['status' => $status->value, 'message' => mb_substr((string) $result->message, 0, 500), 'updated_at' => now()]);
            Log::warning('POS QR refund ' . $status->value, ['attempt' => $attempt->uuid, 'qr' => $qr->uuid, 'message' => $result->message]);
            if ($result->unknown) {
                throw QrRefunds::unknownError();
            }

            throw PosActionException::conflict('qr_refund_failed', "{$qr->provider->label()} pulni qaytarmadi ({$result->message}). Qaytarish amalga oshmadi: keyinroq qayta urinib ko'ring yoki pulni {$qr->provider->label()} kabinetidan qaytaring.", ['provider' => $qr->provider->value]);
        }

        $refund = DB::transaction(function () use ($attempt, $result, $applied) {
            $shift = PosShift::lockForMoney((int) $attempt->shift_id);
            // Audit au1 F3: the shift was closed while the provider was silent: its Z is frozen and must stay right.
            // The refund joins the shift open on the same till now (keeping the shift it came from), or waits,
            // marked late (no shift), for the till's next shift (ShiftService::open): the next X/Z shows it
            $originShiftId = null;
            if (!$shift->isOpen()) {
                $originShiftId = (int) $shift->id;
                $openId = $shift->device_id === null ? null : PosShift::where('device_id', $shift->device_id)
                    ->where('branch_id', $shift->branch_id)
                    ->where('status', \App\Domain\Pos\Shifts\ShiftStatus::OPEN->value)
                    ->value('id');
                $shift = $openId !== null ? PosShift::lockForMoney((int) $openId) : null;
                if ($shift !== null && !$shift->isOpen()) {
                    $shift = null;
                }
            }
            // The order before its payments, as every road that gives money back takes them (TillMoney)
            $order = Order::whereKey($attempt->order_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($attempt->payment_id)->lockForUpdate()->firstOrFail();
            $attempt = PosQrRefundAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($attempt->status === QrRefundStatus::REFUNDED) {
                return PosRefund::findOrFail($attempt->refund_id);
            }
            if ($attempt->status !== QrRefundStatus::REQUESTED) {
                throw QrRefunds::unknownError();
            }
            // Review L (LH 4): asked on today's shift for a payment of a closed one: that shift is the origin. (With no
            // shift to join, the attempt's till is the one whose next shift takes it in: its shift stays the origin)
            if ($shift !== null && $payment->shift_id !== null && (int) $payment->shift_id !== (int) $shift->id) {
                $originShiftId = (int) $payment->shift_id;
            }
            $bill = OrderBill::findOrFail($attempt->bill_id);
            $user = User::findOrFail($attempt->user_id);
            $device = $attempt->device_id !== null ? Device::find($attempt->device_id) : null;
            $amount = Money::of($attempt->amount);
            $left = TillMoney::left($payment);

            return $this->record($user, $payment, $order, $bill, $shift, PosTender::QR, $amount, $left, $attempt->reason, $attempt->approved_by, $device, $applied,
                fn (PosRefund $refund) => app(QrRefunds::class)->settle($attempt, $refund, $result), (string) $attempt->uuid, $originShiftId,
                // Audit au3 M1: the bill never got its sale receipt (still unpaid): a reversal, no fiscal refund
                $this->unpaid($bill));
        });

        return $this->finish($refund);
    }

    /**
     * Locks the shift (first, as payments and the Z do: closed meanwhile, nothing leaves its drawer), the order and the
     * payment (the order first, as a cancel, RIZQIM's approval and a mark by hand do: of two roads at once the second sees
     * what the first gave back), and checks the bill has its sale receipt and the amount fits what is left of the payment.
     *
     * @return array{0: PosShift, 1: Payment, 2: OrderBill, 3: Money, 4: bool}  the last: a reversal on an unpaid bill
     *
     * @throws PosActionException
     */
    private function lockAndCheck(PosShift $shift, Payment $payment, Money $amount): array
    {
        $shift = PosShift::lockForMoney((int) $shift->id);
        if (!$shift->isOpen()) {
            throw PosActionException::conflict('shift_closed', 'Smena yopilgan.');
        }
        Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
        $bill = OrderBill::findOrFail($payment->bill_id);
        // Audit au3 M1: a payment on a bill that is not paid yet is reversed, not refunded (unpaid())
        $reversal = $this->unpaid($bill);
        $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
        if (!$reversal && ($bill->status !== BillStatus::PAID || $bill->getAttribute('fiscal_receipt_uuid') === null) && !CoveredOrders::isWaiting($bill)) {
            throw PosActionException::conflict('bill_not_fiscalized', "Schyotning sotuv cheki hali chiqmagan: qaytarishni keyinroq qiling.");
        }

        $left = TillMoney::left($payment);
        if ($amount->isGreaterThan($left)) {
            throw PosActionException::invalid('refund_exceeds_payment', "Qaytarish summasi to'lovdan qolganidan ({$left->toString()} so'm) ko'p.", ['left' => $left->toString()]);
        }
        if ($reversal && !$amount->equals($left)) {
            throw PosActionException::invalid('reversal_must_be_full', "To'lanmagan schyotdagi to'lov faqat to'liq qaytariladi: {$left->toString()} so'm.", ['left' => $left->toString()]);
        }

        return [$shift, $payment, $bill, $left, $reversal];
    }

    /**
     * Audit au3 M1: whether the bill is still being paid — open or printed, its payments not covering it — so no sale
     * receipt exists or was asked for: a payment on it is REVERSED (the money back by its tender, no fiscal refund).
     * A covered bill waiting for its receipt ("fiskal kutmoqda") is not: its receipt may already be at the provider, and it
     * stays a sale when a part of its money is back already.
     * Decided under the order's row lock (after the shift's, as a payment takes them), so a payment covering the
     * bill at the same moment is either seen or waits.
     */
    private function unpaid(OrderBill $bill): bool
    {
        if (!$bill->status->isPayable()) {
            return false;
        }
        Order::whereKey($bill->order_id)->lockForUpdate()->firstOrFail();
        $bill = OrderBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
        $paid = Money::sum(...Payment::where('bill_id', $bill->id)->where('status', PaymentStatus::PAID->value)->pluck('amount')->all());

        return $bill->status->isPayable() && $paid->isLessThan($bill->total) && !CoveredOrders::isWaiting($bill);
    }

    /**
     * The refund itself, inside the caller's transaction (the shift and the payment locked): the PosRefund, where the
     * money goes back, the payment's (and order's) status, the audit and the owner's message.
     *
     * @param  (Closure(PosRefund): void)|null  $reversed  a QR refund's provider part (QrRefunds::settle)
     * @param  Money|null  $shortOf  the drawer should hold only this much and the cashier went on (`cash_short_ok`)
     *
     * @throws PosActionException
     */
    private function record(User $user, Payment $payment, Order $order, OrderBill $bill, ?PosShift $shift, PosTender $tender, Money $amount, Money $left, string $reason, ?int $approvedBy, ?Device $device, ?Closure $applied, ?Closure $reversed = null, ?string $uuid = null, ?int $originShiftId = null, bool $reversal = false, ?PosTender $method = null, ?Money $shortOf = null): PosRefund
    {
        // Only a late QR refund has no shift (audit au1 F3): every other tender is refunded within its open shift
        if ($shift === null && $tender !== PosTender::QR) {
            throw PosActionException::conflict('shift_closed', 'Smena yopilgan.');
        }
        $method ??= $tender;
        $waiting = !$reversal && CoveredOrders::isWaiting($bill->refresh());
        $refund = PosRefund::create(array_filter([
            'uuid' => $uuid,
            'store_id' => $order->store_id,
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'bill_id' => $bill->id,
            'payment_id' => $payment->id,
            'shift_id' => $shift?->id,
            'origin_shift_id' => $originShiftId,
            'amount' => $amount->toString(),
            'method' => $method->value,
            'reason' => $reason,
            'user_id' => $user->id,
            'approved_by' => $approvedBy,
            'device_id' => $device?->id,
            // Audit au3 M1: a reversal on an unpaid bill has no sale receipt to refund; a sale's that is awaited comes first
            'fiscal_status' => $reversal ? self::NO_RECEIPT : ($waiting ? FiscalReceiptStatus::WAITING_SALE : null),
        ], fn ($value) => $value !== null));
        if ($method === PosTender::CASH) {
            $this->shifts->recordRefund($shift, $refund, $user, $device, $approvedBy);
        }
        if ($tender === PosTender::PREPAYMENT) {
            $this->advances->reverse($order, $amount, $bill->uuid);
        }
        if ($tender === PosTender::ACCOUNT) {
            $account = (string) (($payment->payload ?? [])['account_uuid'] ?? '');
            if ($account === '') {
                throw PosActionException::conflict('account_unknown', "Nasiya to'lovining hisobi topilmadi: qarzni menejer qo'lda tuzatsin.");
            }
            $this->accounts->reverse($account, $amount, $bill->uuid, (string) $refund->uuid, $approvedBy ?? (int) $user->id);
        }
        if ($tender === PosTender::VOUCHER) {
            // P6-43: back onto the gift certificate, never cash
            $voucher = (string) (($payment->payload ?? [])['voucher_uuid'] ?? '');
            if ($voucher === '') {
                throw PosActionException::conflict('voucher_unknown', "Sertifikat to'lovining sertifikati topilmadi.");
            }
            $this->vouchers->reverse($voucher, $amount, $bill->uuid, (string) $refund->uuid, (int) $user->id, $device?->id, (int) $shift->id);
        }
        if ($reversed) {
            // P6-41: the provider already gave it back (QrRefunds, asked outside this transaction)
            $reversed($refund);
        }

        // (a provider's late answer may name more than is left)
        if (!$left->minus($amount)->isPositive()) {
            $payment->forceFill(['status' => PaymentStatus::REFUNDED->value])->save();
            $open = Payment::where('order_id', $order->id)->where('status', PaymentStatus::PAID->value)->whereIn('provider', array_map(fn (PosTender $t) => $t->value, PosTender::cases()))->exists();
            if (!$open) {
                // A reversal leaves an open order unpaid again (it may be paid anew, changed or cancelled)
                Order::whereKey($order->id)->update(['payment_status' => $reversal && $order->getAttribute('closed_at') === null ? PaymentStatus::PENDING->value : PaymentStatus::REFUNDED->value]);
            }
        }
        if ($reversal) {
            // The bill left without any payment is voided: the order is billed again, changed or cancelled as usual.
            // The order's version moves so the tills holding it reload
            if (!Payment::where('bill_id', $bill->id)->where('status', PaymentStatus::PAID->value)->exists()) {
                OrderBill::whereKey($bill->id)->whereIn('status', [BillStatus::OPEN->value, BillStatus::PRINTED->value])
                    ->update(['status' => BillStatus::VOID->value, 'voided_at' => now(), 'updated_at' => now()]);
            }
            Order::whereKey($order->id)->increment('version');
        }
        if ($waiting) {
            $this->endSale((int) $order->id, $bill, $user);
        }
        OnlineTillPayment::givenBack($order, $bill, $refund);

        $this->audit->record($reversal ? 'pos.payment_reversed' : 'pos.refund', $order, [], [], array_filter([
            'refund' => $refund->uuid,
            'payment' => $payment->uuid,
            'bill' => $bill->uuid,
            'amount' => $amount->toString(),
            'method' => $method->value,
            // Paid by card (or QR), given back in cash
            'paid_by' => $method !== $tender ? $tender->value : null,
            // The closed shift that took the money
            'origin_shift' => $originShiftId !== null ? PosShift::whereKey($originShiftId)->value('uuid') : null,
            'reason' => $reason,
            'approved_by' => $approvedBy,
            // L review F6: the till warned that the drawer should not hold this much; the refund was made all the same
            'cash_short' => $shortOf !== null ? true : null,
            'expected_cash' => $shortOf?->toString(),
        ], fn ($value) => $value !== null), ['actor' => $user, 'device' => $device]);

        $this->owner->refund($refund, $user, $approvedBy);

        if ($applied) {
            $applied();
        }

        return $refund;
    }

    /**
     * Money went back from a bill that waits only for its receipt, in that transaction, the order locked. Some of it is
     * still there: the bill waits on, its receipt goes for the full sum and the refund's after it. None is:
     *
     * - no shift that took it is closed and the order is not over: the sale never was. The bill is void, the order unpaid
     *   again, to be billed anew or cancelled with a reason;
     * - otherwise the sale stays where it was counted, as after the refund of any paid bill: the bill is paid, the order
     *   closed as refunded (an online pickup still to be handed over is paid again, OnlineTillPayment::givenBack).
     *
     * With RefusedWaysOut::fullRefundWithoutReceipts() off both receipts are still to come, so the bill waits for its own.
     */
    private function endSale(int $orderId, OrderBill $bill, User $user): void
    {
        if (Payment::where('bill_id', $bill->id)->where('status', PaymentStatus::PAID->value)->exists()) {
            return;
        }
        $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
        if (CoveredOrders::givenBackWhole($bill)) {
            $pos = in_array($order->channel, OrderStamp::CHANNELS, true);
            $open = $order->closed_at === null && in_array($order->status, OnlineTillPayment::ACTIVE, true);
            if ($open && !OnlineTillPayment::onClosedShift($bill)) {
                $bill->forceFill(['status' => BillStatus::VOID->value, 'voided_at' => now()])->save();
            } else {
                $bill->forceFill(['status' => BillStatus::PAID->value, 'paid_at' => now()])->save();
                if ($pos || !$open) {
                    app(OrderCloser::class)->closeIfSettled($order, $user);
                }
            }
        }
        $order = Order::whereKey($orderId)->firstOrFail();
        if (!Payment::where('order_id', $orderId)->whereNotNull('bill_id')->where('status', PaymentStatus::PAID->value)->exists()) {
            $order->forceFill(['payment_status' => $order->closed_at === null ? PaymentStatus::PENDING->value : PaymentStatus::REFUNDED->value]);
        }
        OrderCloser::bumpVersion($order);
        $order->save();
    }
}
