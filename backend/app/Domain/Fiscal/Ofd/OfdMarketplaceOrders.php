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
use App\Enums\PaymentStatus;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Orders\RefundRequestService;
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
 * else the approved refund requests' shares on it: RefundRequestService::balanceOf) minus what the refund receipts
 * of the sale already cover is issued as one refund receipt under `ofd:{saleUuid}:refund:{cumulativeRefundedTiyin}`.
 * A trigger that comes twice, or late, finds nothing left; the amount never exceeds the sale. Every refund receipt
 * already written counts as covered, whatever its status: a failed one is sent again by hand ("Qayta yuborish"),
 * never replaced by a second receipt for the same money. A refund waits for its sale to be registered: the sale
 * becoming `issued` asks for the refunds again (OfdMarketplaceOrdersServiceProvider).
 *
 * Where the receipt stands is kept on the payment as payload.fiscal, like the providers' receipts
 * (OnlineFiscalRecorder): provider `ofd_marketplace`, status blocked | pending | failed | recorded, problems,
 * receipt_uuid; refund_status and refund_receipt_uuid for the latest refund receipt.
 */
class OfdMarketplaceOrders
{
    /** payload.fiscal.provider of a receipt RIZQIM issues itself */
    public const PROVIDER = OfdMarketplace::DRIVER;

    /** The OFD refused the receipt, or the retries ran out: the RIZQIM team looks at it (the owner cannot fix it) */
    public const PROBLEM_REJECTED = 'ofd_rejected';

    /** The receipt could not be written at all (it does not pass the fiscal core's checks) */
    public const PROBLEM_INVALID = 'ofd_document_invalid';

    /** Online payment methods a marketplace receipt is ever issued for; never the customer's balance, never cash */
    private const NEVER = ['keshbek', 'cash'];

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

        // The route says RIZQIM issues it: the store's own switch going off after checkout changes nothing
        $receipt = $this->receipts->build($order, true, true);
        if (!$receipt->isIssuable()) {
            $this->recorder->blocked($order, self::PROVIDER, $receipt, $payment);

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
            FiscalReceiptStatus::FAILED => OnlineFiscalRecorder::STATUS_FAILED,
        };

        $this->recorder->mark($payment, $refund
            ? ['provider' => self::PROVIDER, 'refund_status' => $status, 'refund_receipt_uuid' => $receipt->uuid]
            : [
                'provider' => self::PROVIDER,
                'status' => $status,
                'problems' => $status === OnlineFiscalRecorder::STATUS_FAILED ? [self::PROBLEM_REJECTED] : [],
                'receipt_uuid' => $receipt->uuid,
            ]);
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
                $lines = OfdRefundLines::forAmount(
                    $sale->toDocument()->lines,
                    $amount,
                    $earlier->map(fn (FiscalReceipt $receipt) => $receipt->toDocument()->lines)->values()->all(),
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

        $balance = RefundRequestService::balanceOf($payments, RefundRequestService::approvedRequests([(int) $order->id])->where('store_id', $order->store_id)->get());

        return $balance['allocated'][(int) $payment->id] ?? Money::zero();
    }

    /**
     * Whether the order's sale is on a receipt already that is not this payment's own: one a payment provider
     * registered, or one of ours for another payment that is still paid.
     *
     * @param  Collection<int, FiscalReceipt>  $others  the order's sale receipts under any other key
     */
    private function alreadyReceipted(Order $order, Payment $payment, Collection $others): bool
    {
        foreach ($others as $other) {
            if ($other->driver === 'external') {
                Log::error('OFD marketplace receipt not issued: a payment provider already registered a receipt for this order', [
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
                Log::error('OFD marketplace receipt not issued: the order already has a sale receipt for another payment that is still paid', [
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
        $this->recorder->mark($payment, ['provider' => self::PROVIDER] + $marks);
    }
}
