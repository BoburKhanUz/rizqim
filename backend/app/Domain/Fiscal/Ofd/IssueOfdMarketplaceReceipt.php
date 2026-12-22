<?php

namespace App\Domain\Fiscal\Ofd;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave F: after an online payment of an `ofd_marketplace` order is committed paid (PaymentPaid), writes RIZQIM's sale
 * receipt for it and asks the OFD (OfdMarketplaceOrders::issueSale → FiscalService::issueWith). On the queue: the
 * provider's webhook never waits for it and a failure here never reaches the payment.
 *
 * The job only gets the receipt written. Registering it is FiscalService's: an OFD that is down, refuses or rejects
 * the certificate leaves the receipt `pending` (retried with backoff and by the fiscal:retry-pending sweep) or
 * `failed` (shown to the RIZQIM team, sent again by hand). The job's own retries are for the write failing (the
 * database, a lock): the same key every time, so never a second receipt. A job that is lost or gives up is brought
 * back by the hourly reconciliation (OfdReconciliation, `ofd:reconcile`).
 */
class IssueOfdMarketplaceReceipt implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public int $paymentId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(OfdMarketplaceOrders $orders): void
    {
        // A soft-deleted order was still paid: its receipt is owed all the same (as the hooks read the route)
        $payment = Payment::with(['order' => fn ($query) => $query->withTrashed(), 'order.store'])->find($this->paymentId);
        if ($payment === null || $payment->order === null) {
            return;
        }

        $orders->issueSale($payment);
    }

    public function failed(?Throwable $e): void
    {
        // Nothing was written. A provider's replay of the payment may queue the job again, but nothing promises one:
        // the hourly `ofd:reconcile` finds a paid payment of this route without a sale receipt and queues it again
        // (OfdReconciliation), and the alert `ofd_marketplace` / missing_receipts names it meanwhile
        Log::error('OFD marketplace sale receipt job gave up: ' . mb_substr((string) $e?->getMessage(), 0, 300), ['payment_id' => $this->paymentId]);
    }
}
