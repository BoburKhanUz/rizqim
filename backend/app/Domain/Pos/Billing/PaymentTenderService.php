<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Pos\Contracts\PosTender;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Domain\Pos\Shifts\ShiftService;
use App\Domain\Pos\Sync\UnallocatedPayments;
use App\Domain\Pos\Tips\ShiftTips;
use App\Domain\Pos\Tips\TipMethod;
use App\Domain\Pos\Tips\TipService;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Events\Broadcast\BillChangedBroadcast;
use App\Models\CashMovement;
use App\Models\Device;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosQrPayment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\PosTip;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Review L (LH 3), owner's decision: "cash" was pressed and the guest paid by card. A payment of a paid bill is moved
 * to the type it was really made with, while the shift that took it is open, with pos.refund or a manager's approval
 * and a reason. Only which type the sum stands under changes: never the order, the stock, the cost, the sum or the
 * bill. The X, the Z, the drawer, the card totals and every report read the payment, so they follow by themselves; the
 * drawer's `sale` row and the payment's tip are moved here.
 *
 * Only between the types a cashier enters by hand: cash, card (a separate bank terminal) and a QR or a transfer
 * confirmed by hand. A payment a provider confirmed, a deposit, nasiya, keshbek or a certificate has a ledger behind it:
 * refused.
 *
 * The sale receipt: a paid bill's receipt is already registered, and the fiscal layer has no correction of a registered
 * receipt (FiscalIssuer: a sale, an advance, a credit, a refund). So it stays as it is: `payload.fiscal_tender` keeps the
 * type it was registered with, a later REFUND receipt goes in that same form (BillFiscalizer::refundPayment), and the
 * receipt is marked for the accountant (ReceiptTenderMarks). The same for a bill that waits only for its receipt
 * (CoveredOrders): once written, the receipt keeps the payments of the sale; one never written yet takes the new type.
 */
final class PaymentTenderService
{
    public const TENDERS = [PosTender::CASH, PosTender::CARD, PosTender::QR];

    /** payments.payload: every change, oldest first: {from, to, at, by, approved_by, reason}. */
    public const CHANGES = 'tender_changes';

    /** payments.payload: the type the sale receipt was registered with: {tender, card_type, transaction_id, card_last4}. */
    public const FISCAL = 'fiscal_tender';

    public function __construct(
        private readonly ShiftService $shifts,
        private readonly ShiftTips $shiftTips,
        private readonly ManagerApprovalService $approvals,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  string  $from  the type the cashier saw: someone else changed it meanwhile — 409, never overwritten
     * @param  array{card_type?: string|null, transaction_id?: string|null, card_last4?: string|null, reference?: string|null}  $details
     *
     * @throws PosActionException
     */
    public function change(User $user, Payment $payment, string $from, string $to, array $details, string $reason, ?string $approvalToken, ?string $shiftUuid, ?Device $device, ?Closure $applied = null): OrderBill
    {
        $order = Order::findOrFail($payment->order_id);
        $target = PosTender::tryFrom($to);
        if ($payment->bill_id === null || !in_array(PosTender::tryFrom((string) $payment->provider), self::TENDERS, true)) {
            throw PosActionException::invalid('tender_change_unsupported', "Bu to'lovning turini o'zgartirib bo'lmaydi (zaklad, nasiya, keshbek yoki sertifikat). Pulni qaytaring va qayta to'lov oling.");
        }
        if ($target === null || !in_array($target, self::TENDERS, true)) {
            throw PosActionException::invalid('tender_change_unsupported', "To'lovni faqat naqd, karta yoki QR (o'tkazma) ga o'zgartirish mumkin.");
        }
        if (PosQrPayment::where('payment_id', $payment->id)->exists()) {
            throw PosActionException::invalid('tender_change_provider', "Bu to'lovni to'lov tizimining o'zi tasdiqlagan: turi o'zgarmaydi. Xato bo'lsa, pulni qaytaring.");
        }
        $card = $target === PosTender::CARD ? PaymentService::cardDetails($details) : ['card_type' => null, 'transaction_id' => null, 'card_last4' => null];
        $reference = $target === PosTender::QR && filled($details['reference'] ?? null) ? mb_substr(trim((string) $details['reference']), 0, 100) : null;

        $shift = $this->shifts->forAction($user, $shiftUuid, (int) $order->branch_id);
        if ((int) $payment->shift_id !== (int) $shift->id) {
            $own = $payment->shift_id !== null ? PosShift::find($payment->shift_id) : null;
            throw $own?->isOpen()
                ? PosActionException::conflict('tender_change_other_till', "Bu to'lovni boshqa kassa olgan: turini o'sha kassada o'zgartiring.")
                : self::shiftClosed();
        }

        $bill = DB::transaction(function () use ($user, $payment, $order, $shift, $from, $target, $card, $reference, $reason, $approvalToken, $device, $applied) {
            // The shift's row first, as payments, refunds and the Z take it: a Z of the same second is either after
            // this change, or has already closed the shift and nothing moves
            $shift = PosShift::lockForMoney((int) $shift->id);
            if (!$shift->isOpen()) {
                throw self::shiftClosed();
            }
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $bill = OrderBill::findOrFail($payment->bill_id);
            $source = (string) $payment->provider;
            if ($source !== $from) {
                throw PosActionException::conflict('tender_already_changed', "Bu to'lovning turi hozirgina o'zgartirilgan. Schyotni qayta oching.", ['tender' => $source]);
            }
            if ($source === $target->value) {
                throw PosActionException::invalid('tender_same', "To'lov turi avvalgidek: boshqa turni tanlang.");
            }
            if (UnallocatedPayments::isLate($payment)) {
                throw self::shiftClosed();
            }
            if ($bill->status !== BillStatus::PAID && !CoveredOrders::isWaiting($bill)) {
                throw PosActionException::conflict('bill_not_fiscalized', "Schyotning sotuv cheki hali chiqmagan. Chek chiqqach o'zgartiring; to'liq to'lanmagan schyotda esa to'lovni qaytaring va qayta oling.");
            }
            if ($payment->status !== PaymentStatus::PAID) {
                throw PosActionException::conflict('payment_refunded', "Bu to'lov to'liq qaytarilgan: turini o'zgartirib bo'lmaydi.");
            }
            // A part already given back through the bank terminal (or the QR) says the money did come that way; a part
            // given back in cash left the drawer whichever way the guest paid, and stays there
            $back = PosRefund::where('payment_id', $payment->id)->whereNotIn('method', [PosTender::CASH->value, $target->value])->exists();
            if ($back) {
                throw PosActionException::conflict('payment_partly_refunded', "Bu to'lovning bir qismi o'z yo'li bilan qaytarilgan: turini o'zgartirib bo'lmaydi. Hisobchiga ayting.");
            }

            $approvedBy = $this->approvals->authorize($user, Permission::POS_REFUND, $order, $approvalToken, $device);
            $this->moveTips($payment, $shift, $target);

            $payload = (array) ($payment->payload ?? []);
            $payload[self::CHANGES] = [...array_values((array) ($payload[self::CHANGES] ?? [])), [
                'from' => $source,
                'to' => $target->value,
                'at' => now()->toIso8601String(),
                'by' => (int) $user->id,
                'approved_by' => $approvedBy,
                'reason' => $reason,
            ]];
            // Written, though perhaps not registered yet: it goes with the payments it was written with (ReceiptRebuild)
            if ($bill->getAttribute('fiscal_receipt_uuid') !== null || FiscalReceipt::forSubject(OrderBill::FISCAL_SUBJECT, (int) $bill->id)->exists()) {
                $payload[self::FISCAL] ??= [
                    'tender' => $source,
                    'card_type' => $payment->getAttribute('card_type'),
                    'transaction_id' => $payment->getAttribute('transaction_id'),
                    'card_last4' => $payment->getAttribute('card_last4'),
                ];
            }
            $payment->forceFill([
                'provider' => $target->value,
                // What the guest handed over and the change belong to cash alone
                'tendered_amount' => null,
                'change_amount' => null,
                'reference' => $reference,
                'payload' => $payload,
            ] + $card)->save();

            if ($source === PosTender::CASH->value) {
                CashMovement::where('payment_id', $payment->id)->where('shift_id', $shift->id)->where('type', CashMovementType::SALE->value)->delete();
            }
            if ($target === PosTender::CASH) {
                $this->shifts->recordSale($shift, $payment, $user, $device);
            }

            $this->audit->record('pos.payment_tender_changed', $order, ['tender' => $source], ['tender' => $target->value], array_filter([
                'payment' => $payment->uuid,
                'bill' => $bill->uuid,
                'amount' => Money::of($payment->amount)->toString(),
                'card_type' => $card['card_type'],
                'reason' => $reason,
                'approved_by' => $approvedBy,
            ], fn ($value) => $value !== null), ['actor' => $user, 'device' => $device]);

            if ($applied) {
                $applied();
            }

            return $bill;
        });

        event(new BillChangedBroadcast($order, $bill, 'payment'));

        return $bill;
    }

    /**
     * The type the payment's registered sale receipt says, when it is not the type the payment has now; else null.
     */
    public static function registeredAs(Payment $payment): ?string
    {
        $tender = ((array) ($payment->payload ?? []))[self::FISCAL]['tender'] ?? null;

        return is_string($tender) && $tender !== $payment->provider ? $tender : null;
    }

    /**
     * A tip came with its payment: it was charged on the terminal, or lay in the drawer, together with it. Not when the
     * drawer already paid it out, or the day's pool was split and closed.
     *
     * @throws PosActionException
     */
    private function moveTips(Payment $payment, PosShift $shift, PosTender $target): void
    {
        $tips = PosTip::where('payment_id', $payment->id)->lockForUpdate()->get();
        $method = TipMethod::forTender($target);
        if ($tips->isEmpty() || $method === null) {
            return;
        }
        foreach ($tips as $tip) {
            if (TipService::closedFor($tip)) {
                throw PosActionException::conflict('tips_period_closed', "Bu to'lov bilan olingan choy puli bo'lingan va yopilgan: to'lov turini o'zgartirib bo'lmaydi.");
            }
        }
        PosTip::whereKey($tips->modelKeys())->update(['method' => $method->value, 'updated_at' => now()]);
        if ($this->shiftTips->cash($shift)->isLessThan($this->shiftTips->paidOut($shift))) {
            throw PosActionException::conflict('tips_paid_out', "Bu to'lov bilan olingan choy puli kassadan berib bo'lingan: to'lov turini o'zgartirib bo'lmaydi.");
        }
    }

    private static function shiftClosed(): PosActionException
    {
        return PosActionException::conflict('tender_change_shift_closed', "To'lovni olgan smena yopilgan: turi o'zgarmaydi, Z o'zgarishsiz qoladi. Farqni hisobchiga ayting.");
    }
}
