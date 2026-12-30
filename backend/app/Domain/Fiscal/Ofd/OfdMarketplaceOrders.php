<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalPayment;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptLock;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Orders\RefundRequestService;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Services\Payment\Fiscal\OnlineFiscalReceiptBuilder;
use App\Services\Payment\Fiscal\OnlineFiscalRecorder;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Wave F (design 2.2, 2.5, 5.2): RIZQIM's own receipts of an order whose route is `ofd_marketplace` — the sale
 * receipt of its online payment and the refund receipts of what was given back. Called by the queue jobs
 * (IssueOfdMarketplaceReceipt, IssueOfdMarketplaceRefund) only; nothing here is ever on the path of a payment, a
 * cancellation or a refund, and nothing here decides the route (the order carries it).
 *
 * One receipt per sale:
 *  - the sale receipt's key is `ofd:{paymentId}:sale`, unique per store in fiscal_receipt_keys: a repeated event, a
 *    replayed webhook, two workers at once all end at the same receipt (FiscalService), and a retry sends the same
 *    ReceiptSeq (OfdMarketplaceGateway);
 *  - nothing is issued for an order that already has a receipt a payment provider registered (driver `external`),
 *    or another receipt of ours for a payment that is still paid.
 *
 * Refunds are cumulative: what was given back of the sale's payment so far (the whole payment once it is `refunded`,
 * or once the RIZQIM team confirmed a refund made by hand in the provider's cabinet: confirmManualRefund(); else the
 * approved refund requests' shares on it: RefundRequestService::balanceOf) minus what the refund receipts
 * of the sale already cover is issued as one refund receipt under `ofd:{saleUuid}:refund:{cumulativeRefundedTiyin}`.
 * A trigger that comes twice, or late, finds nothing left; the amount never exceeds the sale. Every refund receipt
 * already written counts as covered, whatever its status: a failed one is sent again by hand ("Qayta yuborish"),
 * never replaced by a second receipt for the same money. A refund waits for its sale to be registered: the sale
 * becoming `issued` asks for the refunds again (OfdMarketplaceOrdersServiceProvider).
 *
 * Where the receipt stands is kept on the payment as payload.fiscal, like the providers' receipts
 * (OnlineFiscalRecorder): provider `ofd_marketplace`, status blocked | pending | failed | recorded, problems,
 * receipt_uuid, non_fiscal (an emulator or test receipt: never shown to a customer); refund_status and
 * refund_receipt_uuid for the latest refund receipt.
 */
class OfdMarketplaceOrders
{
    /** payload.fiscal.provider of a receipt RIZQIM issues itself */
    public const PROVIDER = OfdMarketplace::DRIVER;

    /** The OFD refused the receipt, or the retries ran out: the RIZQIM team looks at it (the owner cannot fix it) */
    public const PROBLEM_REJECTED = 'ofd_rejected';

    /** The receipt could not be written at all (it does not pass the fiscal core's checks) */
    public const PROBLEM_INVALID = 'ofd_document_invalid';

    /**
     * Review S3: the payment provider reported a receipt of its own for this payment before RIZQIM's was registered.
     * Ours is held (not sent) until the RIZQIM team decides (`php artisan ofd:provider-receipt:resolve`): two receipts
     * for one sale at the tax service are worse than one that waits
     */
    public const PROBLEM_PROVIDER_RECEIPT = 'provider_receipt_reported';

    public const HOLD_TEXT = "To'lov tizimi bu to'lov uchun o'z chekini yuborganini xabar qildi: ikkita chek chiqmasligi uchun RIZQIM cheki to'xtatildi. "
        . "RIZQIM jamoasi to\'lov tizimi bilan aniqlashtirsin (OPERATIONS 43-bo'lim), so'ng: php artisan ofd:provider-receipt:resolve.";

    /** Online payment methods a marketplace receipt is ever issued for; never the customer's balance, never cash */
    public const NEVER = ['keshbek', 'cash'];

    /** Order statuses in which a payment flagged `manual_refund_required` is money that goes back by hand */
    public const CLOSED_ORDER_STATUSES = [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED];

    public const MANUAL_REFUSED_NOT_OFD = 'not_ofd_order';

    public const MANUAL_REFUSED_NOT_FLAGGED = 'not_manual_refund';

    public const MANUAL_REFUSED_SALE = 'sale_not_issued';

    public function __construct(
        private readonly FiscalService $fiscal,
        private readonly OnlineFiscalReceiptBuilder $receipts,
        private readonly OnlineFiscalRecorder $recorder,
    ) {}

    public static function saleKey(int $paymentId): string
    {
        return "ofd:{$paymentId}:sale";
    }

    public static function refundKey(string $saleReceiptUuid, int $cumulativeRefundedTiyin): string
    {
        return "ofd:{$saleReceiptUuid}:refund:{$cumulativeRefundedTiyin}";
    }

    /**
     * The payment a sale receipt's key names, or null for any other key. A receipt built again for the same payment
     * (`ofd:{paymentId}:sale:r{n}`) names it too.
     */
    public static function paymentIdOf(string $idempotencyKey): ?int
    {
        return preg_match('/^ofd:(\d+):sale(?::r\d+)?$/', $idempotencyKey, $match) === 1 ? (int) $match[1] : null;
    }

    /**
     * The sale receipt of a paid payment of an `ofd_marketplace` order. Null when nothing was (or is to be) issued:
     * another route, not paid, a provider receipt already on record, or a receipt that cannot be built (flagged on the
     * payment as `blocked` for the owner, like the providers' receipts).
     *
     * $rebuild > 0 (step D, OfdSaleRebuild only, which first proves the OFD holds no number of the earlier receipts):
     * the receipt is built again under `ofd:{paymentId}:sale:r{n}`.
     */
    public function issueSale(Payment $payment, int $rebuild = 0): ?FiscalReceipt
    {
        $order = $payment->order;
        if ($order === null || !MarketplaceFiscalRoute::isOfd($order) || (int) $payment->store_id !== (int) $order->store_id) {
            return null;
        }
        // A payment paid and then given back was still a sale (its refund receipt follows); one never paid was not
        if (in_array($payment->provider, self::NEVER, true) || $payment->paid_at === null
            || !in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true)) {
            return null;
        }

        $key = self::saleKey((int) $payment->id) . ($rebuild > 0 ? ":r{$rebuild}" : '');
        $others = $this->saleReceipts($order)->get()->reject(fn (FiscalReceipt $receipt) => $receipt->idempotency_key === $key);
        if ($this->alreadyReceipted($order, $payment, $others)) {
            return null;
        }

        // A receipt already written under this key is what stands for the payment: this call can only find it again
        // (FiscalService, by the key). Nothing below may write over its state on the payment
        $written = $this->saleReceipts($order)->where('idempotency_key', $key)->exists();

        // Review S3: the provider says it registered a receipt of its own and ours is not written yet: held for the
        // team (a receipt that is written is held, or finished, by the gateway)
        if (!$written && self::providerReceiptHolds($payment)) {
            Log::error('OFD marketplace receipt held: the payment provider reported a receipt of its own for this payment', [
                'order_id' => $order->id, 'store_id' => $order->store_id, 'payment_id' => $payment->id,
            ]);
            $this->recorder->mark($payment, ['provider' => self::PROVIDER, 'status' => OnlineFiscalRecorder::STATUS_BLOCKED, 'problems' => [self::PROBLEM_PROVIDER_RECEIPT]] + self::forceMark());

            return null;
        }

        // The route says RIZQIM issues it: the store's own switch going off after checkout changes nothing
        $receipt = $this->receipts->build($order, true, true);
        if (!$receipt->isIssuable()) {
            if (!$written) {
                $this->recorder->blocked($order, self::PROVIDER, $receipt, $payment);
                $this->recorder->mark($payment, self::forceMark());
            }

            return null;
        }

        $amount = Money::of($payment->amount);
        try {
            $result = $this->fiscal->issueWith(new FiscalDocument(
                type: FiscalReceiptType::SALE,
                storeId: (int) $order->store_id,
                branchId: $order->branch_id !== null ? (int) $order->branch_id : null,
                deviceId: null,
                lines: $receipt->linesWithDelivery(),
                // Paid online through the provider into the platform's account: non-cash, the provider's id on the receipt
                payments: [new FiscalPayment(FiscalPaymentForm::CARD, $amount, transactionId: $payment->provider_transaction_id)],
                total: $amount,
                idempotencyKey: $key,
                subjectType: 'order',
                subjectId: (int) $order->id,
                soldAt: $payment->paid_at,
            ), OfdMarketplace::DRIVER);
        } catch (FiscalException | \InvalidArgumentException $e) {
            $this->invalid($payment, $e, ['status' => OnlineFiscalRecorder::STATUS_FAILED, 'problems' => [self::PROBLEM_INVALID]]);

            return null;
        }

        return FiscalReceipt::where('store_id', $order->store_id)->where('uuid', $result->receiptUuid)->first();
    }

    /**
     * The refund receipts an `ofd_marketplace` order still owes: for each registered sale receipt of ours, what was
     * given back of its payment and is not on a refund receipt yet. Returns the receipts asked for now.
     *
     * @return list<FiscalReceipt>
     */
    public function issueRefunds(Order $order): array
    {
        if (!MarketplaceFiscalRoute::isOfd($order)) {
            return [];
        }

        $sales = $this->saleReceipts($order)->where('driver', OfdMarketplace::DRIVER)->where('status', FiscalReceiptStatus::ISSUED->value)->orderBy('id')->get();
        if ($sales->isEmpty()) {
            // Nothing registered (yet): a sale that is registered later asks again
            return [];
        }

        $issued = [];
        foreach ($sales as $sale) {
            $paymentId = self::paymentIdOf($sale->idempotency_key);
            if ($paymentId === null) {
                continue;
            }
            $refund = $this->issueRefundOf($order, $sale, $paymentId);
            if ($refund !== null) {
                $issued[] = $refund;
            }
        }

        return $issued;
    }

    /**
     * Brings payload.fiscal of the receipt's payment in step with the receipt (pending → recorded / failed), for a
     * sale or a refund receipt of ours. Called after the receipt's commit.
     */
    public function syncPayment(FiscalReceipt $receipt): void
    {
        if ($receipt->driver !== OfdMarketplace::DRIVER || $receipt->subject_type !== 'order' || $receipt->subject_id === null) {
            return;
        }

        $refund = $receipt->type === FiscalReceiptType::REFUND;
        if (!$refund && $receipt->type !== FiscalReceiptType::SALE) {
            return;
        }
        // Step D: a sale receipt that was built again no longer speaks for its payment (the later one does)
        if (!$refund && OfdSaleRebuild::supersededBy($receipt) !== null) {
            return;
        }
        $sale = $refund
            ? ($receipt->original_receipt_id !== null ? FiscalReceipt::where('store_id', $receipt->store_id)->whereKey($receipt->original_receipt_id)->first() : null)
            : $receipt;
        $paymentId = $sale !== null ? self::paymentIdOf($sale->idempotency_key) : null;
        $payment = $paymentId !== null
            ? Payment::where('store_id', $receipt->store_id)->where('order_id', $receipt->subject_id)->whereKey($paymentId)->first()
            : null;
        if ($payment === null) {
            return;
        }

        $status = match ($receipt->status) {
            FiscalReceiptStatus::ISSUED => OnlineFiscalRecorder::STATUS_RECORDED,
            FiscalReceiptStatus::PENDING => OnlineFiscalRecorder::STATUS_PENDING,
            // A receipt of the platform's own driver is never withdrawn (FiscalService::withdraw)
            FiscalReceiptStatus::FAILED, FiscalReceiptStatus::WITHDRAWN => OnlineFiscalRecorder::STATUS_FAILED,
        };

        $this->recorder->mark($payment, $refund
            ? ['provider' => self::PROVIDER, 'refund_status' => $status, 'refund_receipt_uuid' => $receipt->uuid]
            : [
                'provider' => self::PROVIDER,
                'status' => $status,
                'non_fiscal' => (bool) $receipt->non_fiscal,
                'problems' => match (true) {
                    $status !== OnlineFiscalRecorder::STATUS_FAILED => [],
                    self::providerReceiptHolds($payment) => [self::PROBLEM_PROVIDER_RECEIPT],
                    default => [self::PROBLEM_REJECTED],
                },
                'receipt_uuid' => $receipt->uuid,
            ]);
    }

    /**
     * For the reconciliation (OfdReconciliation), a read only: whether issueSale() would write a sale receipt for this
     * paid payment now — it is of this route, has none under its key, and the order's sale is not on another receipt
     * already (a provider's, or ours for another payment that is still paid: one sale — one receipt).
     */
    public function owesSale(Payment $payment, Order $order): bool
    {
        if (!MarketplaceFiscalRoute::isOfd($order) || (int) $payment->store_id !== (int) $order->store_id || (int) $payment->order_id !== (int) $order->id
            || in_array($payment->provider, self::NEVER, true) || $payment->paid_at === null || $payment->status !== PaymentStatus::PAID) {
            return false;
        }
        $key = self::saleKey((int) $payment->id);
        $receipts = $this->saleReceipts($order)->get();

        return !$receipts->contains(fn (FiscalReceipt $receipt) => $receipt->idempotency_key === $key)
            && !$this->alreadyReceipted($order, $payment, $receipts, quiet: true);
    }

    /**
     * Review S3: whether the payment's provider reported a receipt of its own (PaymeWebhookController, SetFiscalData
     * for an order of this route) and the RIZQIM team has not decided yet what that means for ours.
     */
    public static function providerReceiptHolds(Payment $payment): bool
    {
        $fiscal = is_array(($payment->payload ?? [])['fiscal'] ?? null) ? $payment->payload['fiscal'] : [];

        return !empty($fiscal['provider_receipt_reported']) && empty($fiscal['provider_receipt_resolved_at']);
    }

    /**
     * The same question for a sale receipt of ours that is about to be sent (OfdMarketplaceGateway).
     */
    public static function providerReceiptHoldsReceipt(FiscalReceipt $receipt): bool
    {
        if ($receipt->type !== FiscalReceiptType::SALE || $receipt->subject_type !== 'order' || $receipt->subject_id === null) {
            return false;
        }
        $paymentId = self::paymentIdOf((string) $receipt->idempotency_key);
        $payment = $paymentId !== null
            ? Payment::where('store_id', $receipt->store_id)->where('order_id', $receipt->subject_id)->whereKey($paymentId)->first(['id', 'store_id', 'order_id', 'payload'])
            : null;

        return $payment !== null && self::providerReceiptHolds($payment);
    }

    /**
     * Review S2: a payment of a cancelled, rejected or refunded order that stays `paid` because its money goes back
     * by hand in the provider's cabinet (payload.manual_refund_required: Click, Payme). Whether such a payment is
     * given back cannot be seen from here, so its refund receipt is issued only when the RIZQIM team says the money
     * went back ("Qaytarish chekini chiqarish"): the confirmation is kept on the payment and the ordinary refund
     * path issues the receipt for the whole payment (cumulative key: asked twice, one receipt).
     *
     * @return array{receipts: list<FiscalReceipt>, refused: array{0: string, 1: string}|null}
     */
    public function confirmManualRefund(Payment $payment): array
    {
        $order = $payment->order;
        if (!$order instanceof Order || !MarketplaceFiscalRoute::isOfd($order) || (int) $order->store_id !== (int) $payment->store_id) {
            return ['receipts' => [], 'refused' => [self::MANUAL_REFUSED_NOT_OFD, "Bu buyurtmaning chekini RIZQIM chiqarmaydi (yo'li OFD marketpleys emas)."]];
        }
        if (!self::manualRefundOwed($order, $payment)) {
            return ['receipts' => [], 'refused' => [self::MANUAL_REFUSED_NOT_FLAGGED, "Bu to'lov qo'lda qaytariladigan to'lov emas (buyurtma bekor qilinmagan yoki to'lov allaqachon qaytarilgan)."]];
        }
        $sale = $this->saleReceipts($order)->where('driver', OfdMarketplace::DRIVER)->where('status', FiscalReceiptStatus::ISSUED->value)->orderBy('id')->get()
            ->first(fn (FiscalReceipt $receipt) => self::paymentIdOf((string) $receipt->idempotency_key) === (int) $payment->id);
        if ($sale === null) {
            return ['receipts' => [], 'refused' => [self::MANUAL_REFUSED_SALE, "Bu to'lovning sotuv cheki OFD'da ro'yxatdan o'tmagan: qaytarish cheki chiqarilmaydi."]];
        }

        if (empty($payment->payload['fiscal']['manual_refund_confirmed_at'])) {
            $this->recorder->mark($payment, ['manual_refund_confirmed_at' => now()->toIso8601String()]);
        }
        $this->issueRefunds($order);

        return [
            'receipts' => FiscalReceipt::where('store_id', $sale->store_id)->where('original_receipt_id', $sale->id)->where('type', FiscalReceiptType::REFUND->value)
                ->when($sale->created_at !== null, fn (Builder $query) => $query->where('created_at', '>=', $sale->created_at->copy()->subDay()))
                ->orderBy('id')->get()->all(),
            'refused' => null,
        ];
    }

    /**
     * Whether $payment is money of a closed order that goes back by hand (see confirmManualRefund()).
     */
    public static function manualRefundOwed(Order $order, Payment $payment): bool
    {
        return $payment->status === PaymentStatus::PAID
            && !empty(($payment->payload ?? [])['manual_refund_required'])
            && in_array($order->status, self::CLOSED_ORDER_STATUSES, true);
    }

    private function issueRefundOf(Order $order, FiscalReceipt $sale, int $paymentId): ?FiscalReceipt
    {
        return DB::transaction(function () use ($order, $sale, $paymentId) {
            // The refunds of one sale, one at a time: "given back so far" and "covered so far" are read together
            FiscalReceiptLock::acquireRefundsOf((int) $sale->id);

            $payments = Payment::where('store_id', $order->store_id)->where('order_id', $order->id)->orderBy('id')->get();
            $payment = $payments->firstWhere('id', $paymentId);
            if (!$payment instanceof Payment) {
                return null;
            }

            $saleTotal = Money::of($sale->total);
            $refunded = Money::min($saleTotal, $this->refundedOf($order, $payment, $payments));
            if (!$refunded->isPositive()) {
                return null;
            }

            // Every refund receipt of the sale, whatever its status (a failed one is retried, never replaced)
            $earlier = FiscalReceipt::where('store_id', $sale->store_id)
                ->where('original_receipt_id', $sale->id)
                ->where('type', FiscalReceiptType::REFUND->value)
                ->when($sale->created_at !== null, fn (Builder $query) => $query->where('created_at', '>=', $sale->created_at->copy()->subDay()))
                ->orderBy('id')
                ->get();
            $covered = Money::sum(...$earlier->map(fn (FiscalReceipt $receipt) => Money::of($receipt->total))->all());
            $amount = $refunded->minus($covered);
            if (!$amount->isPositive()) {
                return null;
            }

            try {
                $saleLines = $sale->toDocument()->lines;
                $lines = OfdRefundLines::forAmount(
                    $saleLines,
                    $amount,
                    $earlier->map(fn (FiscalReceipt $receipt) => $receipt->toDocument()->lines)->values()->all(),
                    self::deliveryLineOf($order, $saleLines),
                    $this->refundedFor($order, $paymentId, $covered, $refunded),
                );
                $result = $this->fiscal->issueWith(new FiscalDocument(
                    type: FiscalReceiptType::REFUND,
                    storeId: (int) $sale->store_id,
                    branchId: $sale->branch_id !== null ? (int) $sale->branch_id : null,
                    deviceId: null,
                    // Position by position as the sale's (a line nothing falls on stays, with 0: OfdRefundLines)
                    lines: $lines,
                    payments: [new FiscalPayment(FiscalPaymentForm::CARD, $amount, transactionId: $payment->provider_transaction_id)],
                    total: $amount,
                    idempotencyKey: self::refundKey($sale->uuid, $refunded->toTiyin()),
                    originalReceiptUuid: $sale->uuid,
                    subjectType: 'order',
                    subjectId: (int) $order->id,
                ), OfdMarketplace::DRIVER);
            } catch (FiscalException | \InvalidArgumentException $e) {
                $this->invalid($payment, $e, ['refund_status' => OnlineFiscalRecorder::STATUS_FAILED]);

                return null;
            }

            return FiscalReceipt::where('store_id', $sale->store_id)->where('uuid', $result->receiptUuid)->first();
        });
    }

    /**
     * The index of the delivery's line on a sale receipt: the last one, of the fee the customer paid
     * (OnlineFiscalReceipt::linesWithDelivery). Null when the order had no fee or the receipt's last line is not it.
     *
     * @param  list<\App\Domain\Fiscal\FiscalLine>  $lines
     */
    private static function deliveryLineOf(Order $order, array $lines): ?int
    {
        $fee = CommissionPolicy::feeOf($order);
        $last = array_key_last($lines);

        return $last !== null && $last > 0 && $fee->isPositive() && $lines[$last]->amount->equals($fee) ? $last : null;
    }

    /**
     * What the money between $covered (on the earlier refund receipts) and $refunded was given back for: receipts cover
     * the approved requests in their order, so this one is for the part of each that lies between the two.
     *
     * @return array{goods?: Money, delivery_fee?: Money}
     */
    private function refundedFor(Order $order, int $paymentId, Money $covered, Money $refunded): array
    {
        $for = [];
        $at = Money::zero();
        $approved = RefundRequestService::approvedRequests([(int) $order->id])->where('store_id', $order->store_id)->get();
        foreach (RefundRequestService::partsOf($approved, $paymentId) as $part) {
            $end = $at->plus($part['amount']);
            $here = Money::min($refunded, $end)->minus(Money::max($covered, $at));
            if ($part['kind'] !== null && $here->isPositive()) {
                $for[$part['kind']] = ($for[$part['kind']] ?? Money::zero())->plus($here);
            }
            $at = $end;
        }

        return $for;
    }

    /**
     * What was given back of this payment so far: all of it once the payment is `refunded` (a provider's cancel, the
     * order's own refund), else the shares approved refund requests put on it (execution.allocations).
     *
     * @param  Collection<int, Payment>  $payments  the order's payments
     */
    private function refundedOf(Order $order, Payment $payment, Collection $payments): Money
    {
        if ($payment->status === PaymentStatus::REFUNDED) {
            return Money::of($payment->amount);
        }
        if ($payment->status !== PaymentStatus::PAID) {
            return Money::zero();
        }
        // Review S2: given back by hand in the provider's cabinet, as the RIZQIM team confirmed: all of it
        if (self::manualRefundOwed($order, $payment) && !empty($payment->payload['fiscal']['manual_refund_confirmed_at'])) {
            return Money::of($payment->amount);
        }

        $balance = RefundRequestService::balanceOf($payments, RefundRequestService::approvedRequests([(int) $order->id])->where('store_id', $order->store_id)->get());

        return $balance['allocated'][(int) $payment->id] ?? Money::zero();
    }

    /**
     * Whether the order's sale is on a receipt already that is not this payment's own: one a payment provider
     * registered, or one of ours for another payment that is still paid.
     *
     * @param  Collection<int, FiscalReceipt>  $others  the order's sale receipts under any other key
     */
    private function alreadyReceipted(Order $order, Payment $payment, Collection $others, bool $quiet = false): bool
    {
        foreach ($others as $other) {
            if ($other->driver === 'external') {
                $quiet || Log::error('OFD marketplace receipt not issued: a payment provider already registered a receipt for this order', [
                    'order_id' => $order->id, 'store_id' => $order->store_id, 'payment_id' => $payment->id, 'receipt' => $other->uuid, 'provider' => $other->provider,
                ]);

                return true;
            }
            if ($other->driver !== OfdMarketplace::DRIVER || $other->status === FiscalReceiptStatus::FAILED) {
                continue;
            }
            $otherPaymentId = self::paymentIdOf($other->idempotency_key);
            if ($otherPaymentId === (int) $payment->id) {
                // This payment's own receipt, built again by the team: never a second one beside it
                return true;
            }
            $stillPaid = $otherPaymentId !== null && Payment::where('store_id', $order->store_id)->where('order_id', $order->id)
                ->whereKey($otherPaymentId)->where('status', PaymentStatus::PAID->value)->exists();
            if ($stillPaid) {
                $quiet || Log::error('OFD marketplace receipt not issued: the order already has a sale receipt for another payment that is still paid', [
                    'order_id' => $order->id, 'store_id' => $order->store_id, 'payment_id' => $payment->id, 'receipt' => $other->uuid,
                ]);

                return true;
            }
        }

        return false;
    }

    /**
     * The order's sale receipts (any driver), of the order's own store, read from the order's month on (fiscal_receipts
     * is partitioned by month: a receipt is never older than its order).
     *
     * @return Builder<FiscalReceipt>
     */
    private function saleReceipts(Order $order): Builder
    {
        return FiscalReceipt::query()
            ->where('store_id', $order->store_id)
            ->forSubject('order', (int) $order->id)
            ->where('type', FiscalReceiptType::SALE->value)
            ->when($order->created_at !== null, fn (Builder $query) => $query->where('created_at', '>=', $order->created_at->copy()->subDay()));
    }

    /**
     * @param  array<string, mixed>  $marks
     */
    private function invalid(Payment $payment, \Throwable $e, array $marks): void
    {
        Log::error('OFD marketplace receipt could not be written: ' . $e->getMessage(), [
            'order_id' => $payment->order_id, 'store_id' => $payment->store_id, 'payment_id' => $payment->id,
        ]);
        $this->recorder->mark($payment, ['provider' => self::PROVIDER] + $marks + self::forceMark());
    }

    /**
     * payload.fiscal.non_fiscal of a receipt state written before any receipt row exists: whether a receipt issued in
     * the configured environment would have legal force. The customer's view never shows the state of one that would
     * not (an emulator or test receipt), also after the environment is switched to production.
     *
     * @return array{non_fiscal: bool}
     */
    private static function forceMark(): array
    {
        return ['non_fiscal' => !OfdMarketplace::isFiscal(OfdMarketplace::environment())];
    }
}
