<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Enums\PaymentStatus;
use App\Events\PaymentPaid;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Wave F (design 5.2): what queues RIZQIM's own receipts for an order whose route is `ofd_marketplace`. Hooks only:
 * each one filters, then queues a job after the commit, inside its own try/catch — a hook can never fail or delay a
 * payment, a cancellation or a refund (a push that fails, Redis down, is logged; the hourly reconciliation
 * `ofd:reconcile` queues a missing sale receipt again, the next refund event and the admin panel bring the rest back).
 *
 *  - PaymentPaid (Click, Payme, Paylov; replays too) → IssueOfdMarketplaceReceipt for the payment;
 *  - a payment becoming `refunded` (a provider's cancel, the order's refund, a refund request spread over it) and a
 *    refund request becoming `approved` → IssueOfdMarketplaceRefund for the order. On the models, not at the call
 *    sites, so no refund path can forget it;
 *  - a receipt of ours changing status → payload.fiscal of its payment follows (the owner's and the customer's view),
 *    and a sale receipt just registered asks for the refunds that were waiting for it.
 *
 * Orders of any other route cost one read of orders.fiscal_route after the commit and nothing else.
 */
class OfdMarketplaceOrdersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(PaymentPaid::class, function (PaymentPaid $event) {
            $payment = $event->payment;
            if (!$payment->order_id) {
                return;
            }
            self::guarded('sale receipt', ['payment_id' => $payment->id, 'order_id' => $payment->order_id], function () use ($payment) {
                if (self::isOfdOrder((int) $payment->order_id)) {
                    // The event is fired after the payment's commit: pushed now, inside this guard
                    IssueOfdMarketplaceReceipt::dispatch((int) $payment->id)->beforeCommit();
                }
            });
        });

        Payment::updated(function (Payment $payment) {
            if ($payment->order_id && $payment->wasChanged('status') && $payment->status === PaymentStatus::REFUNDED) {
                self::refundAfterCommit($payment, (int) $payment->order_id);
            }
        });

        OrderRefundRequest::updated(function (OrderRefundRequest $request) {
            if ($request->wasChanged('status') && $request->status === OrderRefundRequest::APPROVED) {
                self::refundAfterCommit($request, (int) $request->order_id);
            }
        });

        FiscalReceipt::saved(function (FiscalReceipt $receipt) {
            if ($receipt->driver !== OfdMarketplace::DRIVER || $receipt->subject_type !== 'order' || $receipt->subject_id === null
                || !in_array($receipt->type, [FiscalReceiptType::SALE, FiscalReceiptType::REFUND], true)
                || !($receipt->wasRecentlyCreated || $receipt->wasChanged('status'))) {
                return;
            }

            $receiptId = (int) $receipt->id;
            $createdAt = $receipt->created_at;
            $receipt->getConnection()->afterCommit(function () use ($receiptId, $createdAt) {
                self::guarded('payment state', ['receipt_id' => $receiptId], function () use ($receiptId, $createdAt) {
                    // Its own month only (fiscal_receipts is partitioned by created_at)
                    $fresh = FiscalReceipt::whereKey($receiptId)->when($createdAt !== null, fn ($query) => $query->where('created_at', $createdAt))->first();
                    if ($fresh === null) {
                        return;
                    }
                    app(OfdMarketplaceOrders::class)->syncPayment($fresh);
                    // A sale registered only now: the refunds that waited for it
                    if ($fresh->type === FiscalReceiptType::SALE && $fresh->status === FiscalReceiptStatus::ISSUED) {
                        IssueOfdMarketplaceRefund::dispatch((int) $fresh->subject_id)->beforeCommit();
                    }
                });
            });
        });
    }

    /**
     * Queues the order's refund receipts once the change that gave money back is committed (dropped on a rollback).
     */
    private static function refundAfterCommit(Payment|OrderRefundRequest $model, int $orderId): void
    {
        $model->getConnection()->afterCommit(function () use ($orderId) {
            self::guarded('refund receipt', ['order_id' => $orderId], function () use ($orderId) {
                if (self::isOfdOrder($orderId)) {
                    IssueOfdMarketplaceRefund::dispatch($orderId)->beforeCommit();
                }
            });
        });
    }

    private static function isOfdOrder(int $orderId): bool
    {
        return Order::withTrashed()->whereKey($orderId)->value('fiscal_route') === MarketplaceFiscalRoute::OFD_MARKETPLACE;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function guarded(string $what, array $context, \Closure $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            // Money first: the receipt is brought back by ofd:reconcile, the next event or the team; never thrown onward
            Log::error("OFD marketplace {$what} could not be queued: " . mb_substr($e->getMessage(), 0, 300), $context);
        }
    }
}
