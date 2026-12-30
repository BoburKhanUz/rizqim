<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalPayment;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Fiscal\TaxRegime;
use App\Domain\Pos\Contracts\PosTender;
use App\Enums\PaymentStatus;
use App\Events\Broadcast\BillChangedBroadcast;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The receipts of POS bills (P3-18 on P3-11's FiscalIssuer and FiscalLineBuilder):
 *
 *  - a bill whose payments cover it gets a SALE receipt for its full total: its lines (its share of each order line,
 *    after its share of the discount) and its charges (room fee, minimum spend top-up, service charge, place fee);
 *  - the payments map one to one: cash, card (card type and the bank terminal's transaction id), QR as they are
 *    (Wave P: a UzQR one as a bank card payment with the operator's RRN, uzqrCard());
 *    the part paid from a booking deposit (PosTender::PREPAYMENT) as `prepayment: true` in the deposit's own form
 *    (the advance receipt was issued when it was taken: bo'nak → sotuv, research §5), and so the part paid with a gift
 *    certificate (PosTender::VOUCHER, P6-43: receipted as an advance when sold); the part closed on credit
 *    (PosTender::ACCOUNT, nasiya) as `credit: true` (not money received now; research §5: the sale receipt is for
 *    the full amount when the food is served, a CREDIT receipt follows each repayment, P3-17);
 *  - the bill becomes `paid` only once its receipt is `issued`; a pending or failed receipt leaves the order
 *    "fiskal kutmoqda" (retry: POST /pos/bills/{uuid}/fiscal-retry, which sends a failed receipt again — review
 *    P3-35, FiscalIssuer::reissue; a receipt the provider confirms later finishes the bill through the
 *    fiscal.receipt_updated event);
 *  - a refund gets a REFUND receipt naming the bill's sale receipt, its lines the refunded share of the bill's;
 *  - audit au3 M2: a bill whose total is 0 (a 100% discount) gets NO receipt (`fiscal_status` = `not_required`):
 *    the cashier settles it with no tender and it is paid at once.
 *
 * Receipts are asked for outside any transaction (so the sandbox or a provider answers at once) and under a stable
 * idempotency key, so asking again returns the same receipt.
 *
 * With config('fiscal.refused_ways_out') on, a receipt that is written but not registered is asked for again through
 * ReceiptRebuild: with its fiscal data of today, its total and payments as they were written at the sale (whatever was
 * paid or given back on the bill since); and a refund says the lines of the REGISTERED sale receipt, not of the menu.
 * Money given back before the sale was registered waits for it, or neither is sent (settleGivenBack).
 */
final class BillFiscalizer
{
    /**
     * `fiscal_status` of a bill or refund that is due no receipt (audit au3): a zero bill settled as complimentary
     * (M2: a sale receipt of 0 is not a valid fiscal document), a payment reversed on an unpaid bill (M1).
     */
    public const NO_RECEIPT = 'not_required';

    public function __construct(
        private readonly FiscalIssuer $issuer,
        private readonly OrderCloser $closer,
        private readonly ReceiptLineSource $source,
        private readonly ReceiptRebuild $rebuild,
    ) {}

    /**
     * The bill's receipt lines; throws FiscalException (422) when a line cannot be receipted (no MXIK...), which is
     * checked before any payment is taken.
     *
     * @return list<FiscalLine>
     */
    public function lines(OrderBill $bill): array
    {
        return $this->source->saleLines($bill);
    }

    /**
     * Asks for the bill's sale receipt when its payments cover it, and applies the answer.
     */
    public function issue(OrderBill $bill, ?User $actor = null): OrderBill
    {
        $bill = $bill->fresh() ?? $bill;
        if ($bill->status === BillStatus::PAID || $bill->status === BillStatus::VOID) {
            return $bill;
        }
        if (($receipt = $this->written(OrderBill::FISCAL_SUBJECT, (int) $bill->id, self::saleKey($bill))) !== null) {
            try {
                return $this->again($bill, $receipt, $actor);
            } catch (FiscalException) {
                // Said on the bill by again()
                return $bill->fresh() ?? $bill;
            }
        }

        $payments = CoveredOrders::isWaiting($bill)
            ? collect(CoveredOrders::payments($bill))
            : Payment::where('bill_id', $bill->id)->where('status', 'paid')->orderBy('id')->get();
        if (Money::sum(...$payments->pluck('amount')->all())->isLessThan($bill->total)) {
            return $bill;
        }
        // Audit au3 M2: a zero bill (a 100% discount) has nothing to receipt: a sale receipt of 0 is refused by every
        // provider and by FiscalDocumentValidator. Once the cashier settled it (PaymentService::complimentary marks
        // it `pending`, as a covered bill is) it is paid without a receipt; one nobody settled is left alone
        if (!Money::of($bill->total)->isPositive()) {
            return $bill->getAttribute('fiscal_status') === 'pending' ? $this->apply($bill, null, self::NO_RECEIPT, null, $actor) : $bill;
        }

        try {
            $document = new FiscalDocument(
                type: FiscalReceiptType::SALE,
                storeId: (int) $bill->store_id,
                branchId: $bill->branch_id !== null ? (int) $bill->branch_id : null,
                deviceId: ($deviceId = $payments->last()?->getAttribute('device_id')) !== null ? (int) $deviceId : null,
                lines: $this->lines($bill),
                payments: $this->payments($bill, $payments->all()),
                total: Money::of($bill->total),
                idempotencyKey: self::saleKey($bill),
                subjectType: OrderBill::FISCAL_SUBJECT,
                subjectId: (int) $bill->id,
                // P3-31: a bill paid offline is receipted at sync; the receipt keeps when the money was taken
                soldAt: $payments->last()?->getAttribute('offline_paid_at'),
            );
            // A receipt the provider refused before is sent again (review P3-35: the till's retry, the order's or the
            // shift's close)
            $result = $this->issuer->reissue($document);
        } catch (Throwable $e) {
            if (!$e instanceof FiscalException) {
                report($e);
            }

            return $this->apply($bill, null, 'failed', $e instanceof FiscalException ? $e->getMessage() : "Fiskal chekni so'rab bo'lmadi.", $actor);
        }

        return $this->apply($bill, $result->receiptUuid, $result->status, $result->error, $actor);
    }

    /**
     * issue() for a person who pressed "qayta urinish": what only a person may decide is thrown, not just written on
     * the bill.
     *
     * @throws FiscalException 409 sale_changed: nothing was sent
     */
    public function retry(OrderBill $bill, ?User $actor = null): OrderBill
    {
        $bill = $bill->fresh() ?? $bill;
        $receipt = $bill->status->isPayable() ? $this->written(OrderBill::FISCAL_SUBJECT, (int) $bill->id, self::saleKey($bill)) : null;

        return $receipt !== null ? $this->again($bill, $receipt, $actor) : $this->issue($bill, $actor);
    }

    /**
     * The receipt written under the key, with the ways out on; null: none yet (or they are off): it is asked for as ever.
     */
    private function written(string $subjectType, int $subjectId, string $key): ?FiscalReceipt
    {
        return RefusedWaysOut::on() ? FiscalReceipt::forSubject($subjectType, $subjectId)->where('idempotency_key', $key)->first() : null;
    }

    /**
     * Only what a person must decide is thrown; any other failure is said on the bill, as at the first issue.
     *
     * @throws FiscalException ReceiptRebuild::send
     */
    private function again(OrderBill $bill, FiscalReceipt $receipt, ?User $actor): OrderBill
    {
        try {
            $sent = $this->rebuild->send($receipt, $actor);
        } catch (Throwable $e) {
            $bill = $this->apply($bill, $receipt->uuid, ($receipt->fresh() ?? $receipt)->status->value, self::said($e), $actor);

            return $e instanceof FiscalException ? throw $e : $bill;
        }

        // Somebody else is sending it now: that one writes what comes of it
        return $sent->busy ? ($bill->fresh() ?? $bill) : $this->apply($bill, $receipt->uuid, $sent->receipt->status->value, $sent->error(), $actor);
    }

    /** What a failure says on the bill or the refund; one that is not ours to explain goes to the log */
    private static function said(Throwable $e): string
    {
        if ($e instanceof FiscalException) {
            return $e->getMessage();
        }
        report($e);

        return "Fiskal chekni so'rab bo'lmadi.";
    }

    private static function saleKey(OrderBill $bill): string
    {
        return "pos-bill:{$bill->uuid}:sale";
    }

    private static function refundKey(PosRefund $refund): string
    {
        return "pos-refund:{$refund->uuid}";
    }

    /**
     * What the provider said about the bill's receipt (now, or later through fiscal.receipt_updated): `issued` pays
     * the bill and closes the order once every bill is paid. Safe to call twice.
     */
    public function apply(OrderBill $bill, ?string $receiptUuid, string $status, ?string $error = null, ?User $actor = null): OrderBill
    {
        $changed = DB::transaction(function () use (&$bill, $receiptUuid, $status, $error, $actor) {
            $order = Order::whereKey($bill->order_id)->lockForUpdate()->firstOrFail();
            $bill = OrderBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($bill->status === BillStatus::PAID || $bill->status === BillStatus::VOID) {
                return false;
            }

            $bill->forceFill([
                'fiscal_receipt_uuid' => $receiptUuid ?? $bill->getAttribute('fiscal_receipt_uuid'),
                'fiscal_status' => $status,
                'fiscal_error' => in_array($status, ['issued', self::NO_RECEIPT], true) ? null : ($error !== null ? mb_substr($error, 0, 500) : null),
            ]);
            // `not_required` (a zero bill, issue()) settles the bill as an issued receipt does
            $settled = $status === 'issued' || ($status === self::NO_RECEIPT && !Money::of($bill->total)->isPositive());
            if ($settled) {
                // The waiter at payment time: PaymentService stamps it when the payments cover the bill; a bill paid
                // without one (nothing to pay) takes the order's waiter now
                $bill->forceFill(['status' => BillStatus::PAID->value, 'paid_at' => now(), 'waiter_id' => $bill->getAttribute('waiter_id') ?? $order->waiter_id]);
            }
            $bill->save();

            if ($settled) {
                $this->paidBack($order, $bill, $this->closer->closeIfSettled($order, $actor));
            }

            return true;
        });

        if ($changed) {
            $order = Order::find($bill->order_id);
            if ($order !== null) {
                event(new BillChangedBroadcast($order, $bill, 'fiscal'));
            }
        }
        // What the refunds given before the sale's receipt waited for
        $this->settleGivenBack($bill);

        return $bill;
    }

    /**
     * The receipt came for a sale whose money is all back already (a full refund that is receipted like any other,
     * RefusedWaysOut::fullRefundWithoutReceipts): the order is not `paid` but `refunded`, and an online pickup still to be
     * handed over is to be paid again. Inside apply()'s transaction.
     */
    private function paidBack(Order $order, OrderBill $bill, bool $closed): void
    {
        $last = PosRefund::where('bill_id', $bill->id)->where('fiscal_status', FiscalReceiptStatus::WAITING_SALE)->orderByDesc('id')->first();
        if ($last === null || Payment::where('bill_id', $bill->id)->where('status', PaymentStatus::PAID->value)->exists()) {
            return;
        }
        if ($closed && !Payment::where('order_id', $order->id)->whereNotNull('bill_id')->where('status', PaymentStatus::PAID->value)->exists()) {
            Order::whereKey($order->id)->update(['payment_status' => PaymentStatus::REFUNDED->value]);
        }
        if (!in_array($order->status, OnlineTillPayment::CLOSED, true)) {
            OnlineTillPayment::givenBack($order, $bill, $last);
        }
    }

    /**
     * The receipts of a bill whose money, all of it or a part, was given back before its sale was registered
     * (RefundService; the refunds are `waiting_sale`). Safe to call at any time, also twice at once:
     *
     * - the sale is registered (found now, sent since, marked by hand): each refund gets its own receipt;
     * - all of the money is back and the provider certainly does not hold the sale: the sale is withdrawn, neither it nor
     *   the refunds are ever sent (RefusedWaysOut::fullRefundWithoutReceipts), all of them say `withdrawn`;
     * - anything else (a part was given back; the answer to the sale was lost; it is being sent right now): they wait.
     *
     * `withdrawn` is not trusted for ever: a request that was already asking for the sale's receipt when the money went
     * back may write it a moment later, and then it is one of the three above again. Asks the provider: never inside a
     * transaction, and never undoes the refund.
     */
    public function settleGivenBack(OrderBill $bill): void
    {
        try {
            $refunds = fn () => PosRefund::where('bill_id', $bill->id)->whereIn('fiscal_status', [FiscalReceiptStatus::WAITING_SALE, FiscalReceiptStatus::WITHDRAWN->value]);
            if (!$refunds()->exists()) {
                return;
            }
            $bill = $bill->fresh() ?? $bill;
            $sale = $this->saleReceipt($bill);
            if (CoveredOrders::givenBackWhole($bill)) {
                $sale = $sale !== null ? $this->withdraw($sale) : null;
                if ($sale === null || $sale->status === FiscalReceiptStatus::WITHDRAWN) {
                    $word = ['fiscal_status' => FiscalReceiptStatus::WITHDRAWN->value, 'fiscal_error' => null];
                    OrderBill::whereKey($bill->id)->update($word + ($sale !== null ? ['fiscal_receipt_uuid' => $sale->uuid] : []));
                    $refunds()->update($word);
                }
            }
            if ($sale?->status === FiscalReceiptStatus::ISSUED) {
                // Void or paid since: apply() writes nothing on it any more
                OrderBill::whereKey($bill->id)->whereIn('status', [BillStatus::PAID->value, BillStatus::VOID->value])
                    ->update(['fiscal_receipt_uuid' => $sale->uuid, 'fiscal_status' => $sale->status->value, 'fiscal_error' => null]);
                $refunds()->orderBy('id')->get()->each(fn (PosRefund $refund) => $this->issueRefund($refund));
            }
        } catch (Throwable $e) {
            // The money is back whatever happens here; MissingReceipts comes to it again
            report($e);
        }
    }

    /**
     * Withdraws the sale's receipt unless the provider holds it or may; the receipt as it is then.
     */
    private function withdraw(FiscalReceipt $sale): FiscalReceipt
    {
        if (!in_array($sale->status, [FiscalReceiptStatus::PENDING, FiscalReceiptStatus::FAILED], true)) {
            return $sale;
        }
        $fiscal = app(FiscalService::class);
        try {
            return $fiscal->withdraw($sale, $fiscal->askProvider($sale));
        } catch (FiscalException) {
            // Held, perhaps held, or being sent at this moment
            return $sale->fresh() ?? $sale;
        }
    }

    private function saleReceipt(OrderBill $bill): ?FiscalReceipt
    {
        return FiscalReceipt::forSubject(OrderBill::FISCAL_SUBJECT, (int) $bill->id)->where('idempotency_key', self::saleKey($bill))->first();
    }

    /**
     * What a refund without a receipt of its own waits for or does without (`waiting_sale`, `withdrawn`); null: its bill's
     * sale receipt is there to be named, or was in a month archived since.
     */
    private function heldBySale(PosRefund $refund): ?string
    {
        $status = $refund->getAttribute('fiscal_status');
        $held = in_array($status, [FiscalReceiptStatus::WAITING_SALE, FiscalReceiptStatus::WITHDRAWN->value], true);
        $bill = $held || RefusedWaysOut::on() ? OrderBill::find($refund->bill_id) : null;
        if ($bill === null) {
            return null;
        }

        return match ($this->saleReceipt($bill)?->status) {
            FiscalReceiptStatus::ISSUED => null,
            FiscalReceiptStatus::WITHDRAWN => FiscalReceiptStatus::WITHDRAWN->value,
            FiscalReceiptStatus::PENDING, FiscalReceiptStatus::FAILED => FiscalReceiptStatus::WAITING_SALE,
            null => $held && $bill->getAttribute('fiscal_status') !== FiscalReceiptStatus::ISSUED->value ? $status : null,
        };
    }

    /**
     * Whether the refund's receipt is made and marked by hand: the sale's was (ManualFiscalMark), so our provider does not
     * know the sale and registers no refund of it (FiscalService::attempt). Nothing is sent again by itself.
     */
    public function waitsForHand(PosRefund $refund): bool
    {
        $receipt = $refund->getAttribute('fiscal_status') === FiscalReceiptStatus::ISSUED->value ? null
            : FiscalReceipt::forSubject(PosRefund::FISCAL_SUBJECT, (int) $refund->id)->where('idempotency_key', self::refundKey($refund))->first();

        return $receipt !== null && $receipt->status === FiscalReceiptStatus::FAILED && $receipt->originalReceipt?->markedByHand() === true;
    }

    /**
     * Asks for the refund's REFUND receipt (or again, after a failure) and records the answer.
     */
    public function issueRefund(PosRefund $refund): PosRefund
    {
        $refund = $refund->fresh() ?? $refund;
        // Audit au3 M1: a payment reversed on an unpaid bill has no sale receipt: no REFUND receipt is ever asked for
        if (in_array($refund->getAttribute('fiscal_status'), ['issued', self::NO_RECEIPT], true)) {
            return $refund;
        }
        if (($held = $this->heldBySale($refund)) !== null) {
            return $refund->getAttribute('fiscal_status') === $held ? $refund : $this->applyRefund($refund, null, $held);
        }
        if ($this->waitsForHand($refund)) {
            return $refund;
        }
        $bill = OrderBill::find($refund->bill_id);
        $sale = $bill !== null && RefusedWaysOut::on() ? $this->source->saleReceipt($bill) : null;
        $hand = $sale?->markedByHand() === true;

        if (!$hand && ($receipt = $this->written(PosRefund::FISCAL_SUBJECT, (int) $refund->id, self::refundKey($refund))) !== null) {
            try {
                $sent = $this->rebuild->send($receipt);
            } catch (Throwable $e) {
                return $this->applyRefund($refund, $receipt->uuid, ($receipt->fresh() ?? $receipt)->status->value, self::said($e));
            }

            return $sent->busy ? ($refund->fresh() ?? $refund) : $this->applyRefund($refund, $receipt->uuid, $sent->receipt->status->value, $sent->error());
        }

        try {
            if ($bill === null || $bill->getAttribute('fiscal_receipt_uuid') === null) {
                throw FiscalException::originalReceipt("Asl sotuv cheki topilmadi.");
            }
            $payment = Payment::findOrFail($refund->payment_id);
            $amount = Money::of($refund->amount);

            $document = new FiscalDocument(
                type: FiscalReceiptType::REFUND,
                storeId: (int) $refund->store_id,
                branchId: $refund->branch_id !== null ? (int) $refund->branch_id : null,
                deviceId: $refund->device_id !== null ? (int) $refund->device_id : null,
                lines: $this->source->refundLines($bill, $amount, $sale),
                payments: [$this->refundPayment($bill, $payment, $amount)],
                total: $amount,
                idempotencyKey: self::refundKey($refund),
                originalReceiptUuid: (string) $bill->getAttribute('fiscal_receipt_uuid'),
                subjectType: PosRefund::FISCAL_SUBJECT,
                subjectId: (int) $refund->id,
                taxRegime: $sale !== null ? TaxRegime::ofStore($sale->tax_regime) : null,
            );
            // Of a sale made on another device: only written down, to be made there and marked too
            $result = $hand ? app(FiscalService::class)->recordForHand($document) : $this->issuer->reissue($document);
        } catch (Throwable $e) {
            if (!$e instanceof FiscalException) {
                report($e);
            }

            return $this->applyRefund($refund, null, 'failed', $e instanceof FiscalException ? $e->getMessage() : "Fiskal chekni so'rab bo'lmadi.");
        }

        return $this->applyRefund($refund, $result->receiptUuid, $result->status, $result->error);
    }

    public function applyRefund(PosRefund $refund, ?string $receiptUuid, string $status, ?string $error = null): PosRefund
    {
        $refund->forceFill([
            'fiscal_receipt_uuid' => $receiptUuid ?? $refund->getAttribute('fiscal_receipt_uuid'),
            'fiscal_status' => $status,
            'fiscal_error' => $status === 'issued' ? null : ($error !== null ? mb_substr($error, 0, 500) : null),
        ])->save();

        return $refund;
    }

    /**
     * @param  list<Payment>  $payments
     * @return list<FiscalPayment>
     */
    private function payments(OrderBill $bill, array $payments): array
    {
        $fiscal = [];
        foreach ($payments as $payment) {
            $tender = PosTender::tryFrom((string) $payment->provider);
            $amount = Money::of($payment->amount);
            // P6-54: an event's advances offset on its final bill, in the forms they were taken in
            if ($tender === PosTender::PREPAYMENT && ($banquet = \App\Domain\Pos\Banquet\Ops\BanquetFiscal::prepayments($bill, $amount)) !== null) {
                array_push($fiscal, ...$banquet);
                continue;
            }
            $fiscal[] = match ($tender) {
                // P6-16: the bank terminal's transaction (RRN) number and, when typed, the card's last four digits
                PosTender::CARD => new FiscalPayment(FiscalPaymentForm::CARD, $amount, cardType: $payment->getAttribute('card_type'), transactionId: $payment->getAttribute('transaction_id'), cardLast4: $payment->getAttribute('card_last4')),
                PosTender::QR => $this->uzqrCard($payment, $amount) ?? new FiscalPayment(FiscalPaymentForm::QR, $amount),
                PosTender::PREPAYMENT => new FiscalPayment($this->depositForm($bill), $amount, prepayment: true),
                // P6-43: a gift certificate was receipted as an advance when sold: its part is prepayment, in the sale's form
                PosTender::VOUCHER => new FiscalPayment($this->voucherForm($payment), $amount, prepayment: true),
                // Nasiya: the full sale is receipted now, the money comes later with CREDIT receipts (P3-17); the
                // form is a placeholder until the provider says how an unpaid part is shown (T4)
                PosTender::ACCOUNT => new FiscalPayment(FiscalPaymentForm::CASH, $amount, credit: true),
                default => new FiscalPayment(FiscalPaymentForm::CASH, $amount),
            };
        }

        return $fiscal;
    }

    /**
     * The form the order's booking deposits were taken in (P3-17's booking_payments): the advance receipt's form, as
     * a sale paid by an advance shows it; cash when they were taken in more than one form or cannot be found.
     */
    private function depositForm(OrderBill $bill): FiscalPaymentForm
    {
        $order = Order::find($bill->order_id);
        // P6-54: an event's order: the form of its advances (one form, else cash)
        if ($order !== null && ($banquet = \App\Domain\Pos\Banquet\Ops\BanquetFiscal::prepayments($bill, Money::of($bill->total))) !== null) {
            return count($banquet) === 1 ? $banquet[0]->form : FiscalPaymentForm::CASH;
        }
        $tenders = DB::table('booking_payments')
            ->where(fn ($query) => $query->where('order_id', $bill->order_id)
                ->when($order?->getAttribute('booking_id') !== null, fn ($query) => $query->orWhere('booking_id', $order?->getAttribute('booking_id'))))
            ->distinct()
            ->pluck('tender')
            ->all();

        return count($tenders) === 1 ? (FiscalPaymentForm::tryFrom((string) $tenders[0]) ?? FiscalPaymentForm::CASH) : FiscalPaymentForm::CASH;
    }

    /**
     * The refund receipt's payment: the refunded payment's form; review P3-35: a deposit part goes back to the advance
     * (`prepayment`, in the deposit's form), a nasiya part comes off the debt (`credit`): no money leaves the till.
     */
    private function refundPayment(OrderBill $bill, Payment $payment, Money $amount): FiscalPayment
    {
        if ($payment->provider === PosTender::QR->value && ($card = $this->uzqrCard($payment, $amount)) !== null) {
            return $card;
        }
        // Review L (LH 3): the payment's type was put right after the sale receipt was registered: the refund names
        // that receipt and goes in its form
        $registered = ((array) ($payment->payload ?? []))[PaymentTenderService::FISCAL] ?? null;
        if (is_array($registered)) {
            return new FiscalPayment(
                form: $this->formOf((string) ($registered['tender'] ?? '')),
                amount: $amount,
                cardType: $registered['card_type'] ?? null,
                transactionId: $registered['transaction_id'] ?? null,
                cardLast4: $registered['card_last4'] ?? null,
            );
        }

        return match (PosTender::tryFrom((string) $payment->provider)) {
            PosTender::PREPAYMENT => new FiscalPayment($this->depositForm($bill), $amount, prepayment: true),
            PosTender::ACCOUNT => new FiscalPayment(FiscalPaymentForm::CASH, $amount, credit: true),
            // P6-43: back onto the gift certificate (the advance), no money leaves the till
            PosTender::VOUCHER => new FiscalPayment($this->voucherForm($payment), $amount, prepayment: true),
            default => new FiscalPayment(
                form: $this->formOf((string) $payment->provider),
                amount: $amount,
                cardType: $payment->getAttribute('card_type'),
                transactionId: $payment->getAttribute('transaction_id'),
                cardLast4: $payment->getAttribute('card_last4'),
            ),
        };
    }

    /**
     * Wave P: a UzQR payment is a bank card payment on the receipt (SetRetail10's UzQR plugin: "Оплата Единый UzQR
     * приравнивается к оплате банковской картой"), with the operator's RRN (else its pay_id), the card type and the
     * card's last four digits as its confirmation recorded them (QrPaymentService::askUzQr). The payment stays a `qr`
     * tender in the shift (it never went through the bank terminal). Null for any other QR.
     */
    private function uzqrCard(Payment $payment, Money $amount): ?FiscalPayment
    {
        if ((($payment->payload ?? [])['qr_provider'] ?? null) !== \App\Domain\Pos\QrPayments\QrProvider::UZQR->value) {
            return null;
        }
        $qr = \App\Models\PosQrPayment::where('store_id', $payment->store_id)->where('payment_id', $payment->id)->first();
        $confirm = (array) (($qr->provider_payload ?? [])['confirm'] ?? []);
        $text = fn (string $key, int $max) => is_string($confirm[$key] ?? null) && $confirm[$key] !== '' ? mb_substr($confirm[$key], 0, $max) : null;
        $last4 = $text('card_last4', 4);

        return new FiscalPayment(
            FiscalPaymentForm::CARD,
            $amount,
            cardType: $text('card_type', 32),
            transactionId: $text('rrn', 128) ?? $text('pay_id', 128),
            cardLast4: $last4 !== null && preg_match('/^\d{4}$/', $last4) === 1 ? $last4 : null,
            // Review 11 M3: card money that never went through the bank terminal (BankTerminalReconciler leaves it out)
            channel: \App\Domain\Pos\QrPayments\QrProvider::UZQR->value,
        );
    }

    /**
     * P6-43: the form the gift certificate was sold in (its advance receipt's), kept on the payment at redemption.
     */
    private function voucherForm(Payment $payment): FiscalPaymentForm
    {
        return FiscalPaymentForm::tryFrom((string) (($payment->payload ?? [])['form'] ?? '')) ?? FiscalPaymentForm::CASH;
    }

    private function formOf(string $tender): FiscalPaymentForm
    {
        return match ($tender) {
            PosTender::CARD->value => FiscalPaymentForm::CARD,
            PosTender::QR->value => FiscalPaymentForm::QR,
            default => FiscalPaymentForm::CASH,
        };
    }
}
