<?php

namespace Tests\Feature\Statement;

use App\Enums\StoreTransactionType;
use App\Models\Order;
use App\Models\PayoutRequest;
use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Services\Finance\Billing\CommissionStats;
use App\Services\Finance\Reports\Statement\StatementLine;
use App\Services\Finance\Reports\Statement\StatementSummaryRow;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T2: the statement against the figures other parts of the system already answer from the same ledgers — the
 * commission of a billing month (CommissionStats, the 50 % discount rule), the payout requests' own split, and the
 * totals of the orders whose money was booked.
 */
class StatementCrossCheckTest extends TestCase
{
    use RefreshDatabase;
    use StatementFixtures;

    private Store $store;

    /** @var array<string, Order> */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->moveTo('2026-09-01 09:00');
        $this->store = $this->v2Store('Solishtirma');

        // September: four orders (cash and online), one refunded in September, one in part in September
        $this->moveTo('2026-09-04 12:00');
        $this->orders['a'] = $this->cashOrder($this->store, '250000.00', '25000.00');
        $this->moveTo('2026-09-08 12:00');
        $this->orders['b'] = $this->onlineOrder($this->store, 'click', '333333.33', '41666.67');
        $this->moveTo('2026-09-15 12:00');
        $this->orders['c'] = $this->onlineOrder($this->store, 'payme', '120000.00', '12000.00');
        $this->moveTo('2026-09-20 12:00');
        $this->orders['d'] = $this->cashOrder($this->store, '80000.00', '8000.00');
        $this->legacyReferralRow($this->store);
        $this->moveTo('2026-09-22 12:00');
        $this->refundFully($this->orders['d']);
        $this->moveTo('2026-09-25 12:00');
        $this->refundPart($this->orders['b'], '111111.11', '111111.11');
        $this->moveTo('2026-09-27 12:00');
        $this->completedPayout($this->store, '90000.00');

        // October: September's order c is refunded; new orders; a payout while the store owes an old referral reward
        // (5 000 netted, 5 000 to the card)
        $this->moveTo('2026-10-03 12:00');
        $this->refundFully($this->orders['c']);
        $this->moveTo('2026-10-06 12:00');
        $this->orders['e'] = $this->cashOrder($this->store, '900000.00', '135000.00');
        $this->moveTo('2026-10-09 12:00');
        $this->orders['f'] = $this->onlineOrder($this->store, 'keshbek', '70000.00', '7000.00');
        $this->moveTo('2026-10-12 12:00');
        $this->legacyReferralRow($this->store);
        $this->moveTo('2026-10-14 12:00');
        $this->completedPayout($this->store, '10000.00');
        $this->moveTo('2026-10-16 12:00');
        $this->orders['g'] = $this->cashOrder($this->store, '400000.00', '60000.00');
        $this->moveTo('2026-10-20 12:00');
        $this->payout($this->store, '5000.00');
        $this->moveTo('2026-11-10 12:00');
    }

    public function test_the_months_commission_is_what_the_billing_discount_rule_counts(): void
    {
        $stats = app(CommissionStats::class);
        $september = $this->statement($this->store, '2026-09-01', '2026-09-30');
        $october = $this->statement($this->store, '2026-10-01', '2026-10-31');
        $this->assertSame('Asia/Tashkent', $september->period['timezone']);

        // What September's rows charged, less what was given back in September: only September's orders were refunded then
        $charged = Money::of($september->summaryAmount(StatementSummaryRow::COMMISSION))->negated();
        $returnedInMonth = Money::of($september->summaryAmount(StatementSummaryRow::COMMISSION_RETURNED));
        $this->assertSame('86666.67', $charged->toString()); // a 25 000 + b 41 666.67 + c 12 000 + d 8 000
        $this->assertSame('21888.89', $returnedInMonth->toString()); // d 8 000 + a third of b's 41 666.67
        // CommissionStats also takes off what was given back later for September's orders (c, refunded in October)
        $returnedLater = Money::of(StoreTransaction::where('order_id', $this->orders['c']->id)->where('type', StoreTransactionType::REFUND->value)->where('amount', '<', 0)->sum('amount'))->abs()
            ->plus(StoreWalletTransaction::where('order_id', $this->orders['c']->id)->where('type', StoreTransactionType::REFUND->value)->where('amount', '>', 0)->sum('amount'));
        $this->assertSame('12000.00', $returnedLater->toString());
        $this->assertSame(
            $stats->inMonth((int) $this->store->id, '2026-09')->toString(),
            $charged->minus($returnedInMonth)->minus($returnedLater)->toString(),
        );

        // October gave back only September's commission (c), none of its own: its own month is the commission line
        $this->assertSame($returnedLater->toString(), $october->summaryAmount(StatementSummaryRow::COMMISSION_RETURNED));
        $this->assertSame(
            $stats->inMonth((int) $this->store->id, '2026-10')->toString(),
            Money::of($october->summaryAmount(StatementSummaryRow::COMMISSION))->negated()->toString(),
        );
        $this->assertSame('202000.00', $stats->inMonth((int) $this->store->id, '2026-10')->toString()); // 135 000 + 7 000 + 60 000

        $this->assertSame('52777.78', $stats->inMonth((int) $this->store->id, '2026-09')->toString());

        // The legacy referral reward is never commission, in either
        $this->assertSame('-5000.00', $september->summaryAmount(StatementSummaryRow::REFERRAL_LEGACY));
    }

    public function test_payout_lines_are_the_payout_requests_own_split(): void
    {
        foreach ([['2026-09-01', '2026-09-30'], ['2026-10-01', '2026-10-31'], ['2026-09-01', '2026-10-31']] as [$from, $to]) {
            $statement = $this->statement($this->store, $from, $to);
            $completed = PayoutRequest::where('store_id', $this->store->id)->where('status', 'completed')
                ->where('processed_at', '>=', $this->at("{$from} 00:00"))->where('processed_at', '<', $this->at("{$to} 00:00")->addDay());

            $this->assertGreaterThan(0, (clone $completed)->count());
            $netted = Money::of((string) (clone $completed)->sum('netted_amount'));
            $transferred = Money::of((string) (clone $completed)->sum('transferred_amount'));
            $this->assertSame($transferred->negated()->toString(), $statement->summaryAmount(StatementSummaryRow::PAYOUTS), "{$from}..{$to}");
            $this->assertSame($netted->toString(), $statement->summaryAmount(StatementSummaryRow::PAYOUT_NETTING), "{$from}..{$to}");
            $this->assertSame($netted->negated()->toString(), $statement->line(StatementLine::WALLET_PAYOUT_NETTING));
            $this->assertSame($netted->negated()->toString(), $statement->line(StatementLine::DEBT_PAYOUT_NETTING));
            // Card part + netted part = what the owner asked for
            $this->assertSame(
                Money::of((string) (clone $completed)->sum('amount'))->toString(),
                Money::of($statement->summaryAmount(StatementSummaryRow::PAYOUTS))->negated()->plus($statement->summaryAmount(StatementSummaryRow::PAYOUT_NETTING))->toString(),
            );
        }

        // October's payout really netted something (the store owed commission), so both parts are proven
        $october = $this->statement($this->store, '2026-10-01', '2026-10-31');
        $this->assertTrue(Money::of($october->summaryAmount(StatementSummaryRow::PAYOUT_NETTING))->isPositive());
        $this->assertTrue(Money::of($october->summaryAmount(StatementSummaryRow::PAYOUTS))->isNegative());
    }

    public function test_collected_by_platform_is_the_total_of_the_orders_whose_money_was_booked(): void
    {
        foreach ([['2026-09-01', '2026-09-30'], ['2026-10-01', '2026-10-31'], ['2026-09-01', '2026-11-30']] as [$from, $to]) {
            $start = $this->at("{$from} 00:00");
            $end = $this->at("{$to} 00:00")->addDay();
            // The orders with a settlement row or a debt payoff row booked in the period (LedgerService::hasSettlement)
            $booked = DB::table('store_wallet_transactions')->where('store_id', $this->store->id)->where('type', 'settlement')
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)->pluck('order_id')
                ->merge(DB::table('store_transactions')->where('store_id', $this->store->id)->where('type', 'topup')->whereNotNull('order_id')
                    ->where('created_at', '>=', $start)->where('created_at', '<', $end)->pluck('order_id'))
                ->unique();
            $totals = Money::of((string) DB::table('orders')->whereIn('id', $booked)->sum('total_price'));

            $this->assertTrue($totals->isPositive());
            $this->assertSame($totals->toString(), $this->statement($this->store, $from, $to)->summaryAmount(StatementSummaryRow::COLLECTED_BY_PLATFORM), "{$from}..{$to}");
        }

        // September: b 333 333.33 + c 120 000; October: f 70 000
        $this->assertSame('453333.33', $this->statement($this->store, '2026-09-01', '2026-09-30')->summaryAmount(StatementSummaryRow::COLLECTED_BY_PLATFORM));
        $this->assertSame('70000.00', $this->statement($this->store, '2026-10-01', '2026-10-31')->summaryAmount(StatementSummaryRow::COLLECTED_BY_PLATFORM));
    }
}
