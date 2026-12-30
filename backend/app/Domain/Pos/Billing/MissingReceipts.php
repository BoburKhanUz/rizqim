<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Models\OrderBill;
use App\Models\PosRefund;
use App\Support\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Covered bills (CoveredOrders) and refunds that have no fiscal receipt at all: our own check refused the document before
 * the provider was asked (a dish without MXIK), or the process ended between the money and the question. The fiscal
 * layer retries receipts, and there is none to retry; the shift that would have asked again is closed over them
 * (ShiftService::close, `accept_unreceipted`). So they are asked for here (`pos:ask-missing-receipts`), through the same
 * road as the till's own retry, and RIZQIM is told of one that stays so for a day (FiscalFailuresCheck).
 *
 * A bill whose refund waits for the sale's receipt (`waiting_sale`) is looked at again too: the answer may have come, or
 * the provider can now say that it does not hold the sale (BillFiscalizer::settleGivenBack). What needs no receipt any
 * more (`withdrawn`), and a refund of a sale marked by hand, are never asked for.
 *
 * One that has a receipt, whatever its state, is not this class's: the fiscal sweep and the ways out of a refusal are.
 * With the ways out off nothing is asked and nothing is told.
 */
final class MissingReceipts
{
    /** One bill or refund is asked for once in this many hours: what our own check refused waits for a person. */
    public const ASK_EVERY_HOURS = 3;

    /** One touched within these minutes is left to the till, which asks by itself after every payment and refund. */
    public const LEAVE_MINUTES = 10;

    public const LOCK = 'pos:missing-receipts';

    private const LOCK_SECONDS = 1800;

    public function __construct(
        private readonly BillFiscalizer $fiscalizer,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Asks for at most $limit missing receipts and returns how many were asked for. One sweep at a time. A till that
     * retries the same bill in the same second gets the same receipt: its key is the bill's, one row is written under
     * the key's lock and one attempt holds its lease (FiscalService).
     */
    public function sweep(int $limit = 100): int
    {
        if (!RefusedWaysOut::on()) {
            return 0;
        }

        return (int) Cache::lock(self::LOCK, self::LOCK_SECONDS)->get(function () use ($limit) {
            $before = now()->subMinutes(self::LEAVE_MINUTES);
            $asked = 0;
            foreach (self::bills()->where('order_bills.updated_at', '<=', $before)->lazyById(200, 'order_bills.id', 'id') as $bill) {
                if ($asked >= $limit) {
                    return $asked;
                }
                $asked += $this->ask('bill', (int) $bill->id, (int) $bill->store_id, fn () => $this->fiscalizer->issue($bill));
            }
            foreach (self::refunds()->where('pos_refunds.updated_at', '<=', $before)->lazyById(200, 'pos_refunds.id', 'id') as $refund) {
                if ($asked >= $limit) {
                    return $asked;
                }
                $asked += $this->ask('refund', (int) $refund->id, (int) $refund->store_id, fn () => $this->fiscalizer->issueRefund($refund));
            }
            foreach (self::givenBack()->where('order_bills.updated_at', '<=', $before)->lazyById(200, 'order_bills.id', 'id') as $bill) {
                if ($asked >= $limit) {
                    return $asked;
                }
                $asked += $this->ask('given-back', (int) $bill->id, (int) $bill->store_id, fn () => $this->fiscalizer->settleGivenBack($bill));
            }

            return $asked;
        });
    }

    /**
     * Those without a receipt since before $since, by store, the most first.
     *
     * @return list<array{store_id: int, bills: int, refunds: int}>
     */
    public function since(DateTimeInterface $since): array
    {
        if (!RefusedWaysOut::on()) {
            return [];
        }
        $stores = [];
        $bills = self::bills()
            // Since its money was all in: the last payment put onto it
            ->whereNotExists(fn ($payments) => $payments->selectRaw('1')->from('payments')->whereColumn('payments.bill_id', 'order_bills.id')->where('payments.updated_at', '>', $since));
        $refunds = self::refunds()->where('pos_refunds.created_at', '<=', $since);
        foreach (['bills' => $bills, 'refunds' => $refunds] as $kind => $query) {
            foreach ($query->toBase()->groupBy('store_id')->selectRaw('store_id, count(*) as n')->get() as $row) {
                $stores[(int) $row->store_id] = [$kind => (int) $row->n] + ($stores[(int) $row->store_id] ?? []);
            }
        }
        $rows = [];
        foreach ($stores as $storeId => $counts) {
            $rows[] = ['store_id' => $storeId, 'bills' => $counts['bills'] ?? 0, 'refunds' => $counts['refunds'] ?? 0];
        }
        usort($rows, fn (array $a, array $b) => [$b['bills'] + $b['refunds'], $a['store_id']] <=> [$a['bills'] + $a['refunds'], $b['store_id']]);

        return $rows;
    }

    /**
     * Covered bills without a receipt. The literal conditions are those of the partial index order_bills_unreceipted_index.
     *
     * @return Builder<OrderBill>
     */
    private static function bills(): Builder
    {
        return OrderBill::query()
            ->whereRaw("order_bills.status in ('open', 'printed') and order_bills.fiscal_status in ('pending', 'failed') and order_bills.fiscal_receipt_uuid is null")
            ->tap(CoveredOrders::waiting(...));
    }

    /**
     * Refunds of a bill without their receipt, but for those that are due none (pos_refunds_unreceipted_index).
     *
     * @return Builder<PosRefund>
     */
    private static function refunds(): Builder
    {
        return PosRefund::query()
            ->whereRaw("pos_refunds.fiscal_receipt_uuid is null and pos_refunds.bill_id is not null and coalesce(pos_refunds.fiscal_status, 'pending') in ('pending', 'failed')");
    }

    /**
     * Bills with a refund that waits for the sale's receipt (pos_refunds_waiting_sale_index).
     *
     * @return Builder<OrderBill>
     */
    private static function givenBack(): Builder
    {
        return OrderBill::query()->whereIn('order_bills.id', PosRefund::query()->whereRaw("pos_refunds.fiscal_status = 'waiting_sale'")->select('bill_id'));
    }

    /**
     * Asks, bound to the store as its till's own request is, unless it was asked for a short while ago. One that fails
     * never holds up the others.
     */
    private function ask(string $kind, int $id, int $storeId, callable $ask): int
    {
        if (!Cache::add("pos:missing-receipts:{$kind}:{$id}", 1, now()->addHours(self::ASK_EVERY_HOURS))) {
            return 0;
        }
        try {
            $this->tenant->runAs($storeId, $ask);
        } catch (Throwable $e) {
            report($e);
        }

        return 1;
    }
}
