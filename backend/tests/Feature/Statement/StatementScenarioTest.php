<?php

namespace Tests\Feature\Statement;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PayoutRequest;
use App\Models\Store;
use App\Models\StoreTopupRequest;
use App\Services\Finance\Adjustments\AdjustmentKind;
use App\Services\Finance\Reports\Statement\StatementAccount;
use App\Services\Finance\Reports\Statement\StatementSummaryRow;
use App\Services\Finance\SettlementRecoveryService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * T2: one store, three months (August's and September's subscription billed on 1 October), every kind of money
 * movement through the real writers, and the statement of each month and of the whole quarter to the tiyin. The
 * expected figures are worked out by hand in the comments, from the ledger rules (docs/BILLING.md), not read back
 * from the code.
 */
class StatementScenarioTest extends TestCase
{
    use RefreshDatabase;
    use StatementFixtures;

    private Store $store;

    /** @var array<string, Order> */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutTrials();
        $this->moveTo('2026-08-01 00:00');
        $this->store = $this->v2Store('Akt Cafe');
        $this->billing()->assignPlan($this->store, $this->v2('start'), false, null, $this->at('2026-08-01 00:00'));

        $this->september();
        $this->october();
        $this->november();
        $this->moveTo('2026-12-05 12:00');
    }

    private function september(): void
    {
        // A: cash, 200 000, commission 20 000. The wallet is empty: debt +20 000.                       w 0, d 20 000
        $this->moveTo('2026-09-02 10:00');
        $this->orders['A'] = $this->cashOrder($this->store, '200000.00', '20000.00');

        // B: Payme to RIZQIM, 300 000, commission 30 000: debt +30 000 (50 000); the money pays the debt first
        // (one row, 50 000 of commission debt), 250 000 reaches the wallet.                           w 250 000, d 0
        $this->moveTo('2026-09-03 12:00');
        $this->orders['B'] = $this->onlineOrder($this->store, 'payme', '300000.00', '30000.00');

        // C: cash, 100 000, commission 10 000, now from the wallet.                                    w 240 000
        $this->moveTo('2026-09-05 09:00');
        $this->orders['C'] = $this->cashOrder($this->store, '100000.00', '10000.00');

        // D: Click with a promo code: 120 000 of dishes − 20 000 discount = 100 000 paid; commission 10 000 of the
        // discounted total, from the wallet (230 000); the 100 000 to the wallet.                     w 330 000
        $this->moveTo('2026-09-10 14:00');
        $this->orders['D'] = $this->onlineOrder($this->store, 'click', '100000.00', '10000.00');
        $this->orders['D']->forceFill(['discount' => '20000.00', 'delivery_price' => '15000.00'])->saveQuietly();

        // POS: a till order on a 0 % channel books nothing; one with a rate books its commission.     w 327 000
        $this->moveTo('2026-09-12 13:00');
        $this->cashOrder($this->store, '45000.00', '0.00', ['channel' => 'pos_hall']);
        $this->cashOrder($this->store, '30000.00', '3000.00', ['channel' => 'pos_hall']);

        // E: paid with keshbek, 60 000, commission 6 000 (321 000); the store gets it in full.        w 381 000
        $this->moveTo('2026-09-15 19:30');
        $this->orders['E'] = $this->onlineOrder($this->store, 'keshbek', '60000.00', '6000.00');

        // A payout of 100 000: no debt, all of it to the card. One still pending, one rejected: no rows.  w 281 000
        $this->moveTo('2026-09-20 11:00');
        $this->completedPayout($this->store, '100000.00');
        $this->payout($this->store, '20000.00');
        PayoutRequest::create(['store_id' => $this->store->id, 'amount' => '30000.00', 'card_number' => '8600123456789012', 'status' => 'rejected']);

        // C refunded in full: its 10 000 commission goes back to the wallet it came from.             w 291 000
        $this->moveTo('2026-09-25 16:00');
        $this->refundFully($this->orders['C']);

        // A correction: 290 000 booked on the wallet by mistake is taken off.                         w 1 000
        $this->moveTo('2026-09-28 10:00');
        $this->adjust($this->store, AdjustmentKind::WALLET_DEBIT, '290000.00');

        // F: ten seconds before midnight, cash 50 000, commission 5 000: 1 000 from the wallet, 4 000 debt.  w 0, d 4 000
        $this->moveTo('2026-09-30 23:59:50');
        $this->orders['F'] = $this->cashOrder($this->store, '50000.00', '5000.00');
    }

    private function october(): void
    {
        // The billing run of 1 October invoices August and September: 2 × 149 000.                    d 302 000
        $this->moveTo('2026-10-01 00:15');
        $this->billing()->run(now());

        // G: Click 400 000 of a referred customer, commission 40 000 (342 000). The money pays the two invoices
        // (149 000 each) and the 44 000 commission debt, 58 000 reaches the wallet. RIZQIM pays the referrer 5 000:
        // a referral_bonus row that moves nothing.                                                    w 58 000, d 0
        $this->moveTo('2026-10-02 12:00');
        $this->orders['G'] = $this->onlineOrder($this->store, 'click', '400000.00', '40000.00', $this->referredCustomer());

        // B (September's) refunded in full: commission 30 000 off the debt (−30 000); the 50 000 it paid of the debt is
        // owed again (+50 000); of the 250 000 settlement the wallet holds 58 000, the other 192 000 becomes debt.
        //                                                                                             w 0, d 212 000
        $this->moveTo('2026-10-05 10:00');
        $this->refundFully($this->orders['B']);

        // The owner tops up 100 000 through Click.                                                    d 112 000
        $this->moveTo('2026-10-07 09:00');
        $this->ledger()->creditTopup(StoreTopupRequest::create(['store_id' => $this->store->id, 'amount' => '100000.00', 'provider' => 'click', 'status' => 'paid']), 'Click');

        // H: Click 500 000, commission 50 000 (162 000), all of the debt paid, 338 000 to the wallet. w 338 000, d 0
        $this->moveTo('2026-10-10 18:00');
        $this->orders['H'] = $this->onlineOrder($this->store, 'click', '500000.00', '50000.00');

        // H refunded in two parts. 200 000 of 500 000 (40 %): commission −20 000, payoff +64 800 (40 % of 162 000),
        // settlement −135 200 (40 % of 338 000).                                                      w 202 800, d 44 800
        $this->moveTo('2026-10-12 10:00');
        $this->refundPart($this->orders['H'], '200000.00', '200000.00');
        // The other 300 000: the rest of each — commission −30 000, payoff +97 200, settlement −202 800.  w 0, d 112 000
        $this->moveTo('2026-10-13 10:00');
        $this->refundPart($this->orders['H'], '300000.00', '500000.00');

        // G refunded in full: commission −40 000, commission debt payoff +44 000, the two invoices unpaid again
        // (+149 000 each), the 58 000 settlement the wallet no longer holds +58 000; the bonus is taken back (a
        // referral_bonus row of −5 000 that moves nothing).                                            d 472 000
        $this->moveTo('2026-10-15 15:00');
        $this->refundFully($this->orders['G']);

        // A referral reward the store was charged in the old days.                                    d 477 000
        $this->moveTo('2026-10-20 12:00');
        $this->legacyReferralRow($this->store);

        // All five manual adjustments: debt +7 000, −2 000, a payment of 150 000 (−150 000); wallet +400 000, −50 000.
        //                                                                                             w 350 000, d 332 000
        $this->moveTo('2026-10-25 11:00');
        $this->adjust($this->store, AdjustmentKind::DEBT_CHARGE, '7000.00');
        $this->adjust($this->store, AdjustmentKind::DEBT_CREDIT, '2000.00');
        $this->adjust($this->store, AdjustmentKind::DEBT_PAYMENT, '150000.00');
        $this->adjust($this->store, AdjustmentKind::WALLET_CREDIT, '400000.00');
        $this->adjust($this->store, AdjustmentKind::WALLET_DEBIT, '50000.00');

        // A payout of 340 000: the debt of 332 000 is netted, 8 000 goes to the card.                 w 10 000, d 0
        $this->moveTo('2026-10-28 17:00');
        $this->completedPayout($this->store, '340000.00');
    }

    private function november(): void
    {
        // October's invoice ...                                                                       d 149 000
        $this->moveTo('2026-11-01 00:15');
        $this->billing()->run(now());
        // ... is voided two days later.                                                               d 0
        $this->moveTo('2026-11-03 10:00');
        $invoice = collect($this->invoicesOf($this->store))->last();
        $this->billing()->voidInvoice($invoice, null, 'Xato hisoblangan');

        // I: Payme 80 000, commission 8 000. Its booking failed at delivery and is retried an hour later: commission
        // from the wallet (2 000), the 80 000 to the wallet.                                          w 82 000
        $this->moveTo('2026-11-05 12:00');
        $order = $this->platformOrder($this->store, 'payme', '80000.00', '8000.00');
        $order->forceFill(['settlement_failed_at' => now(), 'settlement_error' => 'deadlock'])->saveQuietly();
        $this->moveTo('2026-11-05 13:00');
        $this->assertTrue(app(SettlementRecoveryService::class)->retry((int) $order->id));
        $this->orders['I'] = $order->refresh();

        // J: cash 30 000, commission 3 000 from the wallet.                                           w 79 000
        $this->moveTo('2026-11-10 20:00');
        $this->orders['J'] = $this->cashOrder($this->store, '30000.00', '3000.00');
    }

    public function test_september_to_the_tiyin(): void
    {
        $statement = $this->statement($this->store, '2026-09-01', '2026-09-30');
        $this->assertStatementProvesItself($statement);

        $wallet = $statement->accounts['wallet'];
        $this->assertSame(['0.00', '0.00', '0.00'], [$wallet['opening'], $wallet['movement'], $wallet['closing']]);
        $this->assertSame([
            'wallet_collected' => '410000.00 x3',            // B 250 000 + D 100 000 + E 60 000
            'wallet_commission' => '-30000.00 x5',           // C 10 000, D 10 000, POS 3 000, E 6 000, F 1 000
            'wallet_commission_returned' => '10000.00 x1',   // C refunded
            'wallet_payouts' => '-100000.00 x1',
            'wallet_adjustments' => '-290000.00 x1',
        ], $this->movedLines($statement, StatementAccount::WALLET));

        $debt = $statement->accounts['debt'];
        $this->assertSame(['0.00', '4000.00', '4000.00'], [$debt['opening'], $debt['movement'], $debt['closing']]);
        $this->assertSame([
            'debt_commission' => '54000.00 x3',              // A 20 000 + B 30 000 + F 4 000
            'debt_collected_netting' => '-50000.00 x1',      // B's money paid the debt first
        ], $this->movedLines($statement, StatementAccount::DEBT));

        // What RIZQIM collected is the three orders' totals: 300 000 + 100 000 + 60 000
        $this->assertSame('460000.00', $statement->summaryAmount(StatementSummaryRow::COLLECTED_BY_PLATFORM));
        $this->assertSame('-84000.00', $statement->summaryAmount(StatementSummaryRow::COMMISSION));
        $this->assertSame('10000.00', $statement->summaryAmount(StatementSummaryRow::COMMISSION_RETURNED));
        $this->assertSame('-100000.00', $statement->summaryAmount(StatementSummaryRow::PAYOUTS));
        $this->assertSame('-290000.00', $statement->summaryAmount(StatementSummaryRow::ADJUSTMENTS));
        $this->assertSame(['opening' => '0.00', 'closing' => '-4000.00', 'change' => '-4000.00'], $statement->net);
        $this->assertSame(['amount' => '0.00', 'count' => 0], $statement->referralBonus);
        $this->assertFalse($statement->period['is_open']);
        $this->assertSame('Asia/Tashkent', $statement->period['timezone']);
    }

    public function test_october_to_the_tiyin(): void
    {
        $statement = $this->statement($this->store, '2026-10-01', '2026-10-31');
        $this->assertStatementProvesItself($statement);

        $wallet = $statement->accounts['wallet'];
        $this->assertSame(['0.00', '10000.00', '10000.00'], [$wallet['opening'], $wallet['movement'], $wallet['closing']]);
        $this->assertSame([
            'wallet_collected' => '396000.00 x2',            // G 58 000 + H 338 000
            'wallet_refund_clawback' => '-396000.00 x3',     // B 58 000, H 135 200 + 202 800
            'wallet_payout_netting' => '-332000.00 x1',
            'wallet_payouts' => '-8000.00 x1',
            'wallet_adjustments' => '350000.00 x2',
        ], $this->movedLines($statement, StatementAccount::WALLET));

        $debt = $statement->accounts['debt'];
        $this->assertSame(['4000.00', '-4000.00', '0.00'], [$debt['opening'], $debt['movement'], $debt['closing']]);
        $moved = $this->movedLines($statement, StatementAccount::DEBT);
        // How a payment is split over invoices and commission debt is NettingService's business: the sum is the statement's
        $this->assertSame('-145000.00', $statement->line(\App\Services\Finance\Reports\Statement\StatementLine::DEBT_ADJUSTMENTS));
        $this->assertSame('-332000.00', $statement->line(\App\Services\Finance\Reports\Statement\StatementLine::DEBT_PAYOUT_NETTING));
        unset($moved['debt_adjustments'], $moved['debt_payout_netting']);
        $this->assertSame([
            'debt_commission' => '90000.00 x2',              // G 40 000 + H 50 000
            'debt_referral_legacy' => '5000.00 x1',
            'debt_commission_returned' => '-120000.00 x4',   // B 30 000, H 20 000 + 30 000, G 40 000
            // B 50 000 + 192 000; H 64 800 + 97 200; G 44 000 + 149 000 + 149 000 + 58 000
            'debt_refund_clawback' => '804000.00 x8',
            'debt_collected_netting' => '-504000.00 x4',     // G 149 000 + 149 000 + 44 000; H 162 000
            'debt_store_topups' => '-100000.00 x1',
            'debt_subscriptions' => '298000.00 x2',
        ], $moved);

        // 400 000 (G) + 500 000 (H): everything customers paid RIZQIM for the store in October
        $this->assertSame('900000.00', $statement->summaryAmount(StatementSummaryRow::COLLECTED_BY_PLATFORM));
        $this->assertSame('-90000.00', $statement->summaryAmount(StatementSummaryRow::COMMISSION));
        $this->assertSame('120000.00', $statement->summaryAmount(StatementSummaryRow::COMMISSION_RETURNED));
        // B 300 000 + H 500 000 + G 400 000 taken back
        $this->assertSame('-1200000.00', $statement->summaryAmount(StatementSummaryRow::REFUND_CLAWBACK));
        $this->assertSame('-5000.00', $statement->summaryAmount(StatementSummaryRow::REFERRAL_LEGACY));
        $this->assertSame('-298000.00', $statement->summaryAmount(StatementSummaryRow::SUBSCRIPTIONS));
        $this->assertSame('0.00', $statement->summaryAmount(StatementSummaryRow::SUBSCRIPTION_VOIDS));
        $this->assertSame('100000.00', $statement->summaryAmount(StatementSummaryRow::STORE_TOPUPS));
        $this->assertSame('332000.00', $statement->summaryAmount(StatementSummaryRow::PAYOUT_NETTING));
        $this->assertSame('-8000.00', $statement->summaryAmount(StatementSummaryRow::PAYOUTS));
        // Wallet +350 000, debt −145 000: both in the store's favour
        $this->assertSame('495000.00', $statement->summaryAmount(StatementSummaryRow::ADJUSTMENTS));
        $this->assertSame(['opening' => '-4000.00', 'closing' => '10000.00', 'change' => '14000.00'], $statement->net);

        // The platform's referral bonus and its clawback: shown to RIZQIM only, never a line of the store
        $this->assertSame(['amount' => '0.00', 'count' => 2], $statement->referralBonus);
        $this->assertArrayNotHasKey('platform', $statement->toArray());
        $this->assertSame($statement->accounts['debt']['rows_count'] - 2, $statement->toArray()['accounts']['debt']['rows_count']);
        $this->assertSame(['referral_bonus' => ['amount' => '0.00', 'count' => 2]], $statement->toArray(true)['platform']);
    }

    public function test_november_and_the_whole_quarter(): void
    {
        $november = $this->statement($this->store, '2026-11-01', '2026-11-30');
        $this->assertStatementProvesItself($november, $this->store->fresh());
        $this->assertSame([
            'wallet_collected' => '80000.00 x1',             // I, booked on the retry
            'wallet_commission' => '-11000.00 x2',           // I 8 000 + J 3 000
        ], $this->movedLines($november, StatementAccount::WALLET));
        $this->assertSame([
            'debt_subscriptions' => '149000.00 x1',
            'debt_subscription_voids' => '-149000.00 x1',
        ], $this->movedLines($november, StatementAccount::DEBT));
        $this->assertSame(['10000.00', '79000.00'], [$november->accounts['wallet']['opening'], $november->accounts['wallet']['closing']]);
        $this->assertSame(['0.00', '0.00'], [$november->accounts['debt']['opening'], $november->accounts['debt']['closing']]);
        $this->assertSame('149000.00', $november->summaryAmount(StatementSummaryRow::SUBSCRIPTION_VOIDS));
        $this->assertSame('-149000.00', $november->summaryAmount(StatementSummaryRow::SUBSCRIPTIONS));

        // The quarter is the three months added up, line by line (I7), and ends at the store's balances (I6)
        $quarter = $this->statement($this->store, '2026-09-01', '2026-11-30');
        $this->assertStatementProvesItself($quarter, $this->store->fresh());
        $months = [$this->statement($this->store, '2026-09-01', '2026-09-30'), $this->statement($this->store, '2026-10-01', '2026-10-31'), $november];
        foreach (\App\Services\Finance\Reports\Statement\StatementLine::cases() as $line) {
            $sum = Money::zero();
            $count = 0;
            foreach ($months as $month) {
                $sum = $sum->plus($month->line($line));
                $count += $month->lineCount($line);
            }
            $this->assertSame($sum->toString(), $quarter->line($line), $line->value);
            $this->assertSame($count, $quarter->lineCount($line), $line->value);
        }
        $this->assertSame(['79000.00', '0.00'], [$this->store->fresh()->wallet_balance, $this->store->fresh()->debt_balance]);
        $this->assertSame(['0.00', '79000.00'], [$quarter->accounts['wallet']['opening'], $quarter->accounts['wallet']['closing']]);
        $this->assertSame('1440000.00', $quarter->summaryAmount(StatementSummaryRow::COLLECTED_BY_PLATFORM)); // 460 000 + 900 000 + 80 000
        $this->assertSame(['opening' => '0.00', 'closing' => '79000.00', 'change' => '79000.00'], $quarter->net);

        // LedgerService::availableForPayout from the statement's closing wallet: − pending 20 000 − the reserve
        $this->store->forceFill(['min_payout_reserve' => '50000.00'])->save();
        $this->assertSame('9000.00', $this->ledger()->availableForPayout($this->store->fresh())->toString());
        $this->assertSame('9000.00', Money::max(Money::zero(), Money::of($quarter->accounts['wallet']['closing'])->minus('20000')->minus('50000'))->toString());
    }

    public function test_the_information_block_counts_orders_by_the_day_they_were_placed(): void
    {
        // September's delivered orders: A 200 000, B 300 000 (refunded in October), D 100 000, POS 45 000 + 30 000,
        // E 60 000, F 50 000; C was refunded in September and is no longer delivered
        $info = $this->statement($this->store, '2026-09-01', '2026-09-30')->info;
        $this->assertSame(6, $info['delivered_count']);
        $this->assertSame('485000.00', $info['revenue']);
        $this->assertSame('160000.00', $info['platform_collected']); // D + E (B is refunded now)
        $this->assertSame('325000.00', $info['store_collected']);
        $this->assertSame([
            ['method' => 'click', 'collected_by' => 'platform', 'count' => 1, 'amount' => '100000.00'],
            ['method' => 'keshbek', 'collected_by' => 'platform', 'count' => 1, 'amount' => '60000.00'],
            ['method' => 'cash', 'collected_by' => 'store', 'count' => 4, 'amount' => '325000.00'],
        ], $info['by_method']);
        $this->assertSame('20000.00', $info['discounts']);
        $this->assertSame('15000.00', $info['delivery_fees']);
        $this->assertSame('0.00', $info['partially_refunded']);
        // H's two parts were approved in October
        $this->assertSame('500000.00', $this->statement($this->store, '2026-10-01', '2026-10-31')->info['partially_refunded']);
        $this->assertSame(OrderStatus::REFUNDED, $this->orders['B']->fresh()->status);
    }
}
