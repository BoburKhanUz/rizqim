<?php

namespace Tests\Feature\Statement;

use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Services\Finance\LedgerService;
use App\Services\Finance\Payouts\PayoutService;
use App\Services\Finance\Reports\Statement\StatementAccount;
use App\Services\Finance\Reports\Statement\StatementLine;
use App\Services\Finance\Reports\Statement\StatementUnbalanced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T2 review fixes (ledger side): a balance older than the ledger, a debt row whose order is gone, the period cut by
 * row id (clock skew at midnight), the open period's grace, the netted part of a payout read from the payout
 * request, and what finance:statement-check sweeps.
 */
class StatementLedgerReviewTest extends TestCase
{
    use RefreshDatabase;
    use StatementFixtures;

    /**
     * @return list<string> "invariant:account"
     */
    private function refused(Store $store, string $from, string $to): array
    {
        try {
            $this->statement($store, $from, $to);
        } catch (StatementUnbalanced $e) {
            return array_map(fn (array $violation) => $violation['invariant'] . ':' . ($violation['account'] ?? '-'), $e->violations);
        }

        $this->fail("The statement {$from}..{$to} was not refused");
    }

    /**
     * @return list<string>
     */
    private function history(Store $store): array
    {
        return array_map(fn (array $violation) => $violation['invariant'] . ':' . ($violation['account'] ?? '-'), $this->statements()->verifyHistory((int) $store->id));
    }

    // --- L2 ---

    public function test_a_balance_older_than_the_first_ledger_row_is_not_proven(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Eski qarz');
        // A debt of 700.00 set by hand before the ledger knew the store, then a 10 000 commission
        DB::table('stores')->where('id', $store->id)->update(['debt_balance' => '700.00']);
        $this->moveTo('2026-09-10 12:00');
        $this->cashOrder($store->fresh(), '100000.00', '10000.00');
        $row = StoreTransaction::where('store_id', $store->id)->firstOrFail();
        $this->assertSame(['700.00', '10700.00'], [$row->getRawOriginal('balance_before'), $row->getRawOriginal('balance_after')]);
        $this->moveTo('2026-11-20 12:00');

        // The period of the first row, a period before it and the whole history: the 700.00 has no row behind it
        $this->assertSame(['pre_ledger_balance:debt'], $this->refused($store, '2026-09-01', '2026-09-30'));
        $this->assertSame(['pre_ledger_balance:debt'], $this->refused($store, '2026-08-01', '2026-08-31'));
        $this->assertSame(['pre_ledger_balance:debt'], $this->history($store));
        // A later period opens at a balance a row ended at
        $this->assertSame('10700.00', $this->statement($store, '2026-10-01', '2026-10-31')->accounts['debt']['opening']);

        // And with no row at all the hand-set balance is caught as before
        $bare = $this->v2Store('Yozuvsiz');
        DB::table('stores')->where('id', $bare->id)->update(['wallet_balance' => '5.00']);
        $this->assertSame(['live_balance:wallet'], $this->refused($bare, '2026-09-01', '2026-09-30'));
    }

    // --- L3 ---

    public function test_money_collected_by_the_platform_stays_so_when_its_order_is_deleted(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store("O'chirilgan buyurtma");
        $this->moveTo('2026-09-05 12:00');
        $this->legacyReferralRow($store, '50000.00');
        $order = $this->onlineOrder($store, 'click', '300000.00', '30000.00');
        $this->moveTo('2026-09-20 12:00');

        $before = $this->statement($store, '2026-09-01', '2026-09-30');
        $this->assertSame(1, $before->lineCount(StatementLine::DEBT_COLLECTED_NETTING));
        $this->assertSame(0, $before->lineCount(StatementLine::DEBT_STORE_TOPUPS));
        $topup = StoreTransaction::where('store_id', $store->id)->where('type', 'topup')->firstOrFail();
        $this->assertStringContainsString(LedgerService::ORDER_PAYMENT_NOTE . $order->short_code, (string) $topup->notes);

        // What the foreign key does when the order row is deleted (ON DELETE SET NULL)
        DB::table('store_transactions')->where('order_id', $order->id)->update(['order_id' => null]);
        DB::table('store_wallet_transactions')->where('order_id', $order->id)->update(['order_id' => null]);

        $after = $this->statement($store, '2026-09-01', '2026-09-30');
        $this->assertSame($before->toArray(true)['accounts'], $after->toArray(true)['accounts']);
        $this->assertSame($before->toArray(true)['summary'], $after->toArray(true)['summary']);
        $this->assertSame(StatementLine::DEBT_COLLECTED_NETTING, StatementLine::ofRow(StatementAccount::DEBT, DB::table('store_transactions')->where('id', $topup->id)->first()));
    }

    // --- L5 ---

    public function test_clock_skew_at_midnight_does_not_break_either_day(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Soat farqi');
        $this->moveTo('2026-09-30 23:59:58');
        $this->cashOrder($store, '100000.00', '10000.00');
        // A host whose clock is a second ahead books the next row "after midnight"; then the first host books one more
        $this->moveTo('2026-10-01 00:00:00');
        $this->cashOrder($store, '200000.00', '20000.00');
        $this->moveTo('2026-09-30 23:59:59');
        $this->cashOrder($store, '300000.00', '30000.00');
        $this->moveTo('2026-10-02 12:00');
        $this->cashOrder($store, '400000.00', '40000.00');
        $this->moveTo('2026-10-20 12:00');

        // The cut is a row id: everything up to the last row dated before midnight is September's
        $september = $this->statement($store, '2026-09-01', '2026-09-30');
        $october = $this->statement($store, '2026-10-01', '2026-10-31');
        $this->assertStatementProvesItself($september);
        $this->assertStatementProvesItself($october, $store->fresh());
        $this->assertSame(['0.00', '60000.00', 3], [$september->accounts['debt']['opening'], $september->accounts['debt']['closing'], $september->accounts['debt']['rows_count']]);
        $this->assertSame(['60000.00', '100000.00', 1], [$october->accounts['debt']['opening'], $october->accounts['debt']['closing'], $october->accounts['debt']['rows_count']]);
        // Day by day too: every row is in exactly one day, and the days join
        $last = $this->statement($store, '2026-09-30', '2026-09-30');
        $first = $this->statement($store, '2026-10-01', '2026-10-01');
        $this->assertSame([3, 0], [$last->accounts['debt']['rows_count'], $first->accounts['debt']['rows_count']]);
        $this->assertSame($last->accounts['debt']['closing'], $first->accounts['debt']['opening']);
        $this->assertSame([], $this->history($store));

        // The file lists the very rows the figures count
        $rows = iterator_to_array(app(\App\Services\Finance\Reports\Statement\StoreStatementExport::class)->ledgerRows($september, StatementAccount::DEBT, false), false);
        $this->assertCount(3, $rows);
    }

    public function test_a_row_dated_far_from_its_place_in_the_ledger_refuses_the_statement(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Sana xato');
        $this->moveTo('2026-09-10 12:00');
        $this->cashOrder($store, '100000.00', '10000.00');
        $this->moveTo('2026-10-10 12:00');
        $this->cashOrder($store, '200000.00', '20000.00');
        // Booked last, dated three weeks back: far beyond any clock skew
        $this->moveTo('2026-09-20 12:00');
        $this->cashOrder($store, '300000.00', '30000.00');
        $this->moveTo('2026-11-20 12:00');

        // September would hold October's row, October would lose it: neither is shown
        $this->assertSame(['chronology:debt'], $this->refused($store, '2026-09-01', '2026-09-30'));
        $this->assertSame(['chronology:debt'], $this->refused($store, '2026-10-01', '2026-10-31'));
        // The balances themselves are whole: a period that holds all three rows, and one after them, stand
        $this->assertSame(3, $this->statement($store, '2026-09-01', '2026-10-31')->accounts['debt']['rows_count']);
        $this->assertSame('60000.00', $this->statement($store, '2026-11-01', '2026-11-30')->accounts['debt']['opening']);

        // A row with no date at all
        $row = StoreTransaction::where('store_id', $store->id)->orderByDesc('id')->firstOrFail();
        DB::table('store_transactions')->where('id', $row->id)->update(['created_at' => null]);
        $this->assertSame(['chronology:debt'], $this->refused($store, '2026-11-01', '2026-11-30'));
    }

    // --- L6 ---

    public function test_a_period_stays_open_for_ten_minutes_after_its_last_day(): void
    {
        $this->moveTo('2026-10-01 09:00');
        $store = $this->v2Store('Kech yozuv');
        $this->moveTo('2026-10-16 00:09:59');
        $this->assertTrue($this->statement($store, '2026-10-01', '2026-10-15')->period['is_open'], 'a row of 23:59:59 may still be committing');
        $this->moveTo('2026-10-16 00:10:00');
        $this->assertFalse($this->statement($store, '2026-10-01', '2026-10-15')->period['is_open']);
    }

    // --- L7 ---

    public function test_the_netted_note_is_pinned(): void
    {
        $this->assertSame("netted against the store's debt", PayoutService::NETTED_NOTE);
        $this->assertSame('payment for order #', LedgerService::ORDER_PAYMENT_NOTE);
    }

    public function test_the_netted_part_of_a_payout_is_read_from_the_payout_request_not_from_the_note(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Izoh');
        $this->moveTo('2026-09-10 12:00');
        $this->onlineOrder($store, 'click', '500000.00', '0.00');
        $this->legacyReferralRow($store, '40000.00');
        $this->moveTo('2026-09-15 12:00');
        $payout = $this->completedPayout($store, '100000.00');
        $this->assertSame(['40000.00', '60000.00'], [$payout->netted_amount, $payout->transferred_amount]);
        // Somebody rewords both notes (a later release, a hand edit)
        StoreWalletTransaction::where('payout_request_id', $payout->id)->update(['notes' => 'Pul yechish']);
        $this->moveTo('2026-09-20 12:00');

        $statement = $this->statement($store, '2026-09-01', '2026-09-30');
        $this->assertStatementProvesItself($statement, $store->fresh());
        $this->assertSame(['-40000.00', '-60000.00'], [$statement->line(StatementLine::WALLET_PAYOUT_NETTING), $statement->line(StatementLine::WALLET_PAYOUTS)]);
        $this->assertSame('-40000.00', $statement->line(StatementLine::DEBT_PAYOUT_NETTING));

        // The file's rows carry the same lines as the figures
        $labels = array_column(iterator_to_array(app(\App\Services\Finance\Reports\Statement\StoreStatementExport::class)->ledgerRows($statement, StatementAccount::WALLET, false), false), 2);
        $this->assertSame([StatementLine::WALLET_COLLECTED->label(), StatementLine::WALLET_PAYOUT_NETTING->label(), StatementLine::WALLET_PAYOUTS->label()], $labels);
    }

    public function test_a_payout_split_in_two_equal_parts_falls_back_to_the_note(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Teng');
        $this->moveTo('2026-09-10 12:00');
        $this->onlineOrder($store, 'click', '500000.00', '0.00');
        $this->legacyReferralRow($store, '50000.00');
        $payout = $this->completedPayout($store, '100000.00');
        $this->assertSame(['50000.00', '50000.00'], [$payout->netted_amount, $payout->transferred_amount]);
        $this->moveTo('2026-09-20 12:00');

        $statement = $this->statement($store, '2026-09-01', '2026-09-30');
        $this->assertSame(['-50000.00', '-50000.00', 1, 1], [
            $statement->line(StatementLine::WALLET_PAYOUT_NETTING), $statement->line(StatementLine::WALLET_PAYOUTS),
            $statement->lineCount(StatementLine::WALLET_PAYOUT_NETTING), $statement->lineCount(StatementLine::WALLET_PAYOUTS),
        ]);
    }

    // --- L4 ---

    /**
     * @param  array<string, mixed>  $options
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function check(array $options = []): array
    {
        $code = Artisan::call('finance:statement-check', $options + ['--json' => true]);

        return [$code, (array) json_decode(Artisan::output(), true)];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<string> "store:kind:account"
     */
    private function kinds(array $report): array
    {
        $kinds = [];
        foreach ($report['failed'] ?? [] as $store) {
            foreach ($store['findings'] as $finding) {
                $kinds[] = "{$store['store_id']}:{$finding['kind']}:" . ($finding['account'] ?? '-');
            }
        }
        sort($kinds);

        return array_values(array_unique($kinds));
    }

    public function test_the_check_sweeps_every_month_and_names_what_the_whole_history_hides(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Oylar');
        $this->moveTo('2026-09-10 12:00');
        $this->cashOrder($store, '100000.00', '10000.00');
        $this->moveTo('2026-10-10 12:00');
        $this->cashOrder($store, '200000.00', '20000.00');
        $this->moveTo('2026-09-20 12:00');
        $this->cashOrder($store, '300000.00', '30000.00');
        $this->moveTo('2026-11-20 12:00');

        // The whole history is one period: it holds all three rows and proves itself
        $this->assertSame([], $this->history($store));
        [$code, $report] = $this->check(['--months' => '0']);
        $this->assertSame([1, ["{$store->id}:created_at_backwards:debt"]], [$code, $this->kinds($report)]);

        // Month by month (the default) September and October are refused, each named with its month
        [$code, $report] = $this->check();
        $this->assertSame(1, $code);
        $this->assertSame(["{$store->id}:chronology:debt", "{$store->id}:created_at_backwards:debt"], $this->kinds($report));
        $periods = array_values(array_unique(array_column(array_filter($report['failed'][0]['findings'], fn (array $finding) => $finding['kind'] === 'chronology'), 'period')));
        $this->assertSame(['2026-09', '2026-10'], $periods);
        $this->assertSame((int) $store->id, $report['failed'][0]['store_id']);
    }

    public function test_the_check_names_balances_without_rows_pre_ledger_balances_and_undated_rows(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $healthy = $this->v2Store("Sog'lom");
        $bare = $this->v2Store('Yozuvsiz');
        $old = $this->v2Store('Eski qarz');
        $undated = $this->v2Store('Sanasiz');
        DB::table('stores')->where('id', $bare->id)->update(['wallet_balance' => '5.00', 'debt_balance' => '7.00']);
        DB::table('stores')->where('id', $old->id)->update(['debt_balance' => '700.00']);
        $this->moveTo('2026-09-10 12:00');
        foreach ([$healthy, $old, $undated] as $store) {
            $this->cashOrder($store->fresh(), '100000.00', '10000.00');
        }
        DB::table('store_transactions')->where('store_id', $undated->id)->update(['created_at' => null]);
        $this->moveTo('2026-09-20 12:00');
        $rowsBefore = [StoreTransaction::count(), StoreWalletTransaction::count(), DB::table('audit_logs')->count()];

        [$code, $report] = $this->check();
        $this->assertSame(1, $code);
        $this->assertSame(4, $report['checked']);
        $kinds = $this->kinds($report);
        $this->assertContains("{$bare->id}:balance_without_rows:wallet", $kinds);
        $this->assertContains("{$bare->id}:balance_without_rows:debt", $kinds);
        $this->assertContains("{$old->id}:pre_ledger_balance:debt", $kinds);
        $this->assertContains("{$undated->id}:null_created_at:debt", $kinds);
        $this->assertSame([], array_values(array_filter($kinds, fn (string $kind) => str_starts_with($kind, "{$healthy->id}:"))));
        // Reads only
        $this->assertSame($rowsBefore, [StoreTransaction::count(), StoreWalletTransaction::count(), DB::table('audit_logs')->count()]);

        [$code, $report] = $this->check(['--store' => (string) $healthy->id]);
        $this->assertSame([0, true, 1], [$code, $report['ok'], $report['checked']]);
    }
}
