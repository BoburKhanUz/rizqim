<?php

namespace App\Domain\Fiscal\Ofd;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Fiscal\OnlineFiscalRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave F (review of C1/C2): what the event hooks alone cannot promise for RIZQIM's own receipts.
 *
 * A sale receipt is queued by the PaymentPaid hook once (OfdMarketplaceOrdersServiceProvider). A push that failed, a
 * job that ran out of tries, a receipt that was `blocked` and whose cause was fixed since, a second payment of an
 * order that was kept while the first was given back: nothing queues those again. `ofd:reconcile` (hourly) does:
 * every paid payment of an `ofd_marketplace` order of the last `reconcile.days` days that has no sale receipt key
 * (`ofd:{paymentId}:sale` in fiscal_receipt_keys) gets IssueOfdMarketplaceReceipt queued again. The job is the same
 * one the hook queues: the same key, the same guards (one sale — one receipt, a provider's receipt on record, the
 * provider-receipt hold), so asking again can never make a second receipt; a blocked one is simply built again from
 * the order as it is now (no receipt was ever written for it, so the OFD holds no number of it).
 *
 * The same class finds, for the alert `ofd_marketplace` (OfdCertificateCheck) and the team's screen:
 *  - `missing`: such payments that are still without a receipt after a while;
 *  - `manualRefunds`: review S2 — a payment of a cancelled order that stays paid because its money goes back by hand
 *    (Click, Payme: payload.manual_refund_required) while our sale receipt is registered and no refund receipt exists;
 *  - `providerReceipts`: review S3 — payments whose provider reported a receipt of its own.
 *
 * Platform reads over every store (a scheduled command, the alert evaluator: no tenant). Reads only, apart from the
 * queue push; nothing here is on the path of a payment or a refund.
 */
class OfdReconciliation
{
    /** A payment younger than this is still the hook's and the job's own retries' business */
    public const GRACE_MINUTES = 15;

    /** How long the alert waits before it names a payment without a receipt (one reconciliation run had its chance) */
    public const ALERT_AFTER_MINUTES = 120;

    /** The alert's own figures are computed at most this often (the rules are evaluated every minute) */
    private const SUMMARY_SECONDS = 300;

    private const SUMMARY_KEY = 'ofd-marketplace:reconciliation-summary';

    /** How far back the manual-refund and provider-receipt findings look */
    private const FINDINGS_DAYS = 60;

    public function __construct(private readonly OfdMarketplaceOrders $orders) {}

    public static function days(): int
    {
        return max(1, min(60, (int) config('fiscal.ofd_marketplace.reconcile.days', 7)));
    }

    /**
     * Queues the sale receipt again for every payment that should have one and has none. Returns what it found.
     *
     * @return array{found: int, queued: int, held: int, blocked: int, payment_ids: list<int>}
     */
    public function run(bool $dryRun = false, int $limit = 500): array
    {
        $result = ['found' => 0, 'queued' => 0, 'held' => 0, 'blocked' => 0, 'payment_ids' => []];

        foreach ($this->missing(self::GRACE_MINUTES, $limit) as $payment) {
            $result['found']++;
            $fiscal = self::fiscalOf($payment);
            if (OfdMarketplaceOrders::providerReceiptHolds($payment)) {
                // Waits for the team's decision (ofd:provider-receipt:resolve): asking again would only hold it again
                $result['held']++;

                continue;
            }
            if (($fiscal['status'] ?? null) === OnlineFiscalRecorder::STATUS_BLOCKED) {
                $result['blocked']++;
            }
            if ($dryRun) {
                $result['payment_ids'][] = (int) $payment->id;

                continue;
            }
            try {
                IssueOfdMarketplaceReceipt::dispatch((int) $payment->id);
                $result['queued']++;
                $result['payment_ids'][] = (int) $payment->id;
            } catch (Throwable $e) {
                // The queue is away: the next run asks again
                Log::error('OFD marketplace reconciliation: the sale receipt could not be queued: ' . mb_substr($e->getMessage(), 0, 300), ['payment_id' => $payment->id]);
            }
        }

        if ($result['queued'] > 0) {
            Log::warning('OFD marketplace reconciliation: sale receipts that were missing are queued again', [
                'queued' => $result['queued'], 'blocked' => $result['blocked'], 'held' => $result['held'], 'payment_ids' => array_slice($result['payment_ids'], 0, 50),
            ]);
        }

        return $result;
    }

    /**
     * Paid online payments of `ofd_marketplace` orders, paid within the reconciliation window and at least
     * $olderThanMinutes ago, for which no sale receipt was ever written. Oldest first.
     *
     * @return Collection<int, Payment>
     */
    public function missing(int $olderThanMinutes = self::GRACE_MINUTES, int $limit = 500): Collection
    {
        return $this->ofdPayments(self::days())
            ->where('payments.paid_at', '<=', now()->subMinutes(max(0, $olderThanMinutes)))
            ->whereNotIn('payments.provider', OfdMarketplaceOrders::NEVER)
            // fiscal_receipt_keys holds every receipt key ever written, whatever the month (a rebuilt receipt's key
            // `…:sale:r{n}` only ever follows the payment's own)
            ->whereNotExists(fn (QueryBuilder $keys) => $keys->selectRaw('1')->from('fiscal_receipt_keys')
                ->whereColumn('fiscal_receipt_keys.store_id', 'payments.store_id')
                ->whereRaw("fiscal_receipt_keys.idempotency_key = 'ofd:' || payments.id || ':sale'"))
            ->orderBy('payments.paid_at')->orderBy('payments.id')
            ->limit(max(1, min(2000, $limit)))
            ->get(['payments.id', 'payments.store_id', 'payments.order_id', 'payments.provider', 'payments.amount', 'payments.status', 'payments.paid_at', 'payments.payload'])
            // One sale — one receipt: a payment whose order is on another receipt already (a provider's, or ours for
            // another payment that is still paid) is owed none, and is neither queued nor counted
            ->filter(function (Payment $payment) {
                $order = Order::withTrashed()->where('store_id', $payment->store_id)->whereKey($payment->order_id)->first();

                return $order !== null && $this->orders->owesSale($payment, $order);
            })
            ->values();
    }

    /**
     * Review S2: payments that stay paid on a closed order because the money goes back by hand, whose sale RIZQIM
     * registered at the OFD and that have no refund receipt yet. Newest first.
     *
     * @return Builder<Payment>
     */
    public function manualRefunds(?int $days = null): Builder
    {
        return $this->ofdPayments($days ?? self::FINDINGS_DAYS, array_map(fn ($status) => $status->value, OfdMarketplaceOrders::CLOSED_ORDER_STATUSES))
            ->where('payments.payload->manual_refund_required', true)
            ->where('payments.payload->fiscal->provider', OfdMarketplaceOrders::PROVIDER)
            ->where('payments.payload->fiscal->status', OnlineFiscalRecorder::STATUS_RECORDED)
            ->whereNull('payments.payload->fiscal->refund_receipt_uuid');
    }

    /**
     * Review S3: paid payments of OFD-route orders whose provider reported a receipt of its own, not yet resolved by
     * the team (ofd:provider-receipt:resolve).
     *
     * @return Builder<Payment>
     */
    public function providerReceipts(?int $days = null): Builder
    {
        return $this->ofdPayments($days ?? self::FINDINGS_DAYS)
            ->where('payments.payload->fiscal->provider_receipt_reported', true)
            ->whereNull('payments.payload->fiscal->provider_receipt_resolved_at')
            // Acknowledged as real (ofd:provider-receipt:resolve --keep-held): ours stays held, nothing left to decide
            ->whereNull('payments.payload->fiscal->provider_receipt_acknowledged_at');
    }

    /**
     * The alert's figures, computed at most every five minutes. Never throws (an alert rule must not fail on it).
     *
     * @return array{missing: list<array{payment_id: int, order_id: int, store_id: int, state: string}>, missing_count: int, manual_refunds: list<array{payment_id: int, order_id: int, store_id: int}>, manual_refund_count: int, provider_receipts: list<array{payment_id: int, order_id: int, store_id: int, held: bool}>, provider_receipt_count: int}
     */
    public function summary(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::SUMMARY_KEY);
        }

        return Cache::remember(self::SUMMARY_KEY, self::SUMMARY_SECONDS, function () {
            $missing = $this->missing(self::ALERT_AFTER_MINUTES, 200)->reject(fn (Payment $payment) => OfdMarketplaceOrders::providerReceiptHolds($payment))->values();
            $manual = $this->manualRefunds();
            $reported = $this->providerReceipts();
            $row = fn (Payment $payment) => ['payment_id' => (int) $payment->id, 'order_id' => (int) $payment->order_id, 'store_id' => (int) $payment->store_id];
            $columns = ['payments.id', 'payments.store_id', 'payments.order_id', 'payments.payload'];

            return [
                'missing' => $missing->take(20)->map(fn (Payment $payment) => $row($payment) + [
                    'state' => (self::fiscalOf($payment)['status'] ?? null) === OnlineFiscalRecorder::STATUS_BLOCKED ? 'blocked' : 'missing',
                ])->all(),
                'missing_count' => $missing->count(),
                'manual_refunds' => (clone $manual)->orderByDesc('payments.id')->limit(20)->get($columns)->map($row)->all(),
                'manual_refund_count' => (clone $manual)->count(),
                'provider_receipts' => (clone $reported)->orderByDesc('payments.id')->limit(20)->get($columns)->map(fn (Payment $payment) => $row($payment) + [
                    'held' => (self::fiscalOf($payment)['status'] ?? null) !== OnlineFiscalRecorder::STATUS_RECORDED,
                ])->all(),
                'provider_receipt_count' => (clone $reported)->count(),
            ];
        });
    }

    /**
     * Paid payments (the partial index payments_paid_at_index) of the last $days days whose order's stored route is
     * `ofd_marketplace` (a soft-deleted order counts: it was paid all the same), of the order's own store.
     *
     * @param  list<string>|null  $orderStatuses
     * @return Builder<Payment>
     */
    private function ofdPayments(int $days, ?array $orderStatuses = null): Builder
    {
        return Payment::query()
            ->where('payments.status', PaymentStatus::PAID->value)
            ->where('payments.paid_at', '>=', now()->subDays($days))
            ->whereNotNull('payments.order_id')
            ->whereExists(fn (QueryBuilder $orders) => $orders->selectRaw('1')->from('orders')
                ->whereColumn('orders.id', 'payments.order_id')
                ->whereColumn('orders.store_id', 'payments.store_id')
                ->where('orders.fiscal_route', MarketplaceFiscalRoute::OFD_MARKETPLACE)
                ->when($orderStatuses !== null, fn (QueryBuilder $query) => $query->whereIn('orders.status', $orderStatuses)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function fiscalOf(Payment $payment): array
    {
        return is_array(($payment->payload ?? [])['fiscal'] ?? null) ? $payment->payload['fiscal'] : [];
    }
}
