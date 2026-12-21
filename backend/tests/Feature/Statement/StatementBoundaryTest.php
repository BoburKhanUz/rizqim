<?php

namespace Tests\Feature\Statement;

use App\Models\Store;
use App\Models\StoreWalletTransaction;
use App\Services\Finance\Reports\Statement\StatementLine;
use App\Services\Finance\Reports\Statement\StatementSummaryRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T2: where a period begins and ends — the store's local midnight compared in UTC —, empty periods, the open period,
 * a payout whose rows fall on both sides of a boundary, the query budget and the indexes.
 */
class StatementBoundaryTest extends TestCase
{
    use RefreshDatabase;
    use StatementFixtures;

    public function test_the_last_second_of_a_day_and_the_first_of_the_next_fall_in_different_periods(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Yarim tun');

        // 23:59:59 Tashkent on 30 September is 18:59:59 UTC; 00:00:00 on 1 October is 19:00:00 UTC
        $this->moveTo('2026-09-30 23:59:59');
        $this->assertSame('2026-09-30 18:59:59', now()->utc()->format('Y-m-d H:i:s'));
        $this->cashOrder($store, '100000.00', '10000.00');
        $this->moveTo('2026-10-01 00:00:00');
        $this->assertSame('2026-09-30 19:00:00', now()->utc()->format('Y-m-d H:i:s'));
        $this->cashOrder($store, '200000.00', '20000.00');
        $this->moveTo('2026-10-20 12:00');

        $september = $this->statement($store, '2026-09-01', '2026-09-30');
        $october = $this->statement($store, '2026-10-01', '2026-10-31');
        $this->assertSame(['0.00', '10000.00', 1], [$september->accounts['debt']['opening'], $september->accounts['debt']['closing'], $september->accounts['debt']['rows_count']]);
        $this->assertSame(['10000.00', '30000.00', 1], [$october->accounts['debt']['opening'], $october->accounts['debt']['closing'], $october->accounts['debt']['rows_count']]);

        // One day each
        $this->assertSame('10000.00', $this->statement($store, '2026-09-30', '2026-09-30')->line(StatementLine::DEBT_COMMISSION));
        $this->assertSame('20000.00', $this->statement($store, '2026-10-01', '2026-10-01')->line(StatementLine::DEBT_COMMISSION));
        $this->assertSame(0, $this->statement($store, '2026-09-29', '2026-09-29')->accounts['debt']['rows_count']);
    }

    public function test_the_day_is_the_stores_own_timezone(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $tashkent = $this->v2Store('Toshkent');
        $samarkand = $this->v2Store('Samarqand', ['timezone' => 'Asia/Samarkand']);
        $bishkek = $this->v2Store('Bishkek', ['timezone' => 'Asia/Bishkek']);
        $broken = $this->v2Store('Xato mintaqa', ['timezone' => 'Mars/Olympus']);

        // 18:30 UTC on 30 September: 23:30 in Tashkent and Samarkand (UTC+5), already 00:30 on 1 October in Bishkek (UTC+6)
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-30 18:30:00', 'UTC'));
        foreach ([$tashkent, $samarkand, $bishkek, $broken] as $store) {
            $this->cashOrder($store, '100000.00', '10000.00');
        }
        $this->moveTo('2026-10-20 12:00');

        foreach ([[$tashkent, 'Asia/Tashkent', 1, 0], [$samarkand, 'Asia/Samarkand', 1, 0], [$bishkek, 'Asia/Bishkek', 0, 1], [$broken, 'Asia/Tashkent', 1, 0]] as [$store, $timezone, $inSeptember, $inOctober]) {
            $september = $this->statement($store, '2026-09-01', '2026-09-30');
            $october = $this->statement($store, '2026-10-01', '2026-10-31');
            $this->assertSame($timezone, $september->period['timezone'], $store->name);
            $this->assertSame($inSeptember, $september->accounts['debt']['rows_count'], $store->name);
            $this->assertSame($inOctober, $october->accounts['debt']['rows_count'], $store->name);
            // Either way the two months join: September closes where October opens
            $this->assertSame($september->accounts['debt']['closing'], $october->accounts['debt']['opening'], $store->name);
            $this->assertSame('10000.00', $october->accounts['debt']['closing'], $store->name);
        }
    }

    public function test_empty_periods_before_between_and_after_the_rows(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store("Bo'sh davr");
        $never = $this->v2Store('Hech narsa');
        $this->moveTo('2026-09-10 12:00');
        $this->onlineOrder($store, 'click', '100000.00', '10000.00');
        $this->moveTo('2026-11-10 12:00');
        $this->cashOrder($store, '50000.00', '5000.00');
        $this->moveTo('2026-12-05 12:00');

        // Before the first row: nothing had moved yet
        $before = $this->statement($store, '2026-08-01', '2026-08-31');
        $this->assertStatementProvesItself($before);
        foreach (['wallet', 'debt'] as $account) {
            $this->assertSame(['0.00', '0.00', '0.00', 0], [$before->accounts[$account]['opening'], $before->accounts[$account]['movement'], $before->accounts[$account]['closing'], $before->accounts[$account]['rows_count']]);
        }
        $this->assertSame(['opening' => '0.00', 'closing' => '0.00', 'change' => '0.00'], $before->net);
        $this->assertCount(7, $before->toArray()['accounts']['wallet']['lines'], 'every line is listed, zeros included');
        $this->assertCount(10, $before->toArray()['accounts']['debt']['lines']);
        $this->assertCount(11, $before->toArray()['summary']);

        // Between the rows: the balances stand still (90 000 on the wallet after the order of September)
        $between = $this->statement($store, '2026-10-01', '2026-10-31');
        $this->assertStatementProvesItself($between);
        $this->assertSame(['90000.00', '0.00', '90000.00', 0], [$between->accounts['wallet']['opening'], $between->accounts['wallet']['movement'], $between->accounts['wallet']['closing'], $between->accounts['wallet']['rows_count']]);
        $this->assertSame(0, $between->info['delivered_count']);

        // After the last row, and a store that never had one
        $after = $this->statement($store, '2026-11-20', '2026-11-30');
        $this->assertStatementProvesItself($after, $store->fresh());
        $this->assertSame('85000.00', $after->accounts['wallet']['closing']);
        $empty = $this->statement($never, '2026-09-01', '2026-11-30');
        $this->assertStatementProvesItself($empty, $never->fresh());
        $this->assertSame('0.00', $empty->net['closing']);
    }

    public function test_a_period_that_has_not_ended_is_open_and_ends_at_the_balance_now(): void
    {
        $this->moveTo('2026-10-01 09:00');
        $store = $this->v2Store('Ochiq davr');
        $this->moveTo('2026-10-14 12:00');
        $this->onlineOrder($store, 'payme', '100000.00', '10000.00');

        // Today is the 15th, 23:59:59: a period ending today is still open; one ending yesterday is closed
        $this->moveTo('2026-10-15 23:59:59');
        $this->assertTrue($this->statement($store, '2026-10-01', '2026-10-15')->period['is_open']);
        $this->assertTrue($this->statement($store, '2026-10-01', '2026-10-31')->period['is_open']);
        $this->assertFalse($this->statement($store, '2026-10-01', '2026-10-14')->period['is_open']);
        // Ten minutes of grace after midnight (a row of 23:59:59 may still be committing), then it is closed
        $this->moveTo('2026-10-16 00:00:00');
        $this->assertTrue($this->statement($store, '2026-10-01', '2026-10-15')->period['is_open']);
        $this->moveTo('2026-10-16 00:10:00');
        $this->assertFalse($this->statement($store, '2026-10-01', '2026-10-15')->period['is_open']);
        $this->moveTo('2026-10-16 00:00:00');

        $open = $this->statement($store, '2026-10-01', '2026-10-31');
        $this->assertSame($store->fresh()->wallet_balance, $open->accounts['wallet']['closing']);
        $this->assertSame('2026-10-15T19:00:00+00:00', $open->period['generated_at']);
        $this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-31'], array_intersect_key($open->period, ['from' => 1, 'to' => 1]));
    }

    /**
     * A payout's rows are written in one transaction; when it runs over the store's midnight the debt rows (written
     * first) can land in one period and the wallet rows in the next. Each period still proves itself, the transfer's
     * two halves show in net_effect, and the two periods together net to zero again.
     */
    public function test_a_payout_whose_rows_fall_on_both_sides_of_midnight(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store('Chegara');
        $this->moveTo('2026-09-10 12:00');
        $this->onlineOrder($store, 'click', '500000.00', '0.00');
        $this->legacyReferralRow($store, '40000.00');
        $this->moveTo('2026-09-30 23:59:59');
        $payout = $this->completedPayout($store, '100000.00');
        $this->assertSame(['40000.00', '60000.00'], [$payout->netted_amount, $payout->transferred_amount]);
        // The wallet rows were written a moment later, after midnight
        StoreWalletTransaction::where('payout_request_id', $payout->id)->update(['created_at' => $this->at('2026-10-01 00:00:01'), 'updated_at' => $this->at('2026-10-01 00:00:01')]);
        $this->moveTo('2026-10-20 12:00');

        $september = $this->statement($store, '2026-09-01', '2026-09-30');
        $october = $this->statement($store, '2026-10-01', '2026-10-31');
        $both = $this->statement($store, '2026-09-01', '2026-10-31');
        foreach ([$september, $october, $both] as $statement) {
            $this->assertStatementProvesItself($statement);
        }

        $transfer = fn ($statement) => collect($statement->toArray()['summary'])->firstWhere('key', StatementSummaryRow::PAYOUT_NETTING->value);
        // September: the debt was paid (shown as 40 000), the wallet had not gone down yet
        $this->assertSame(['-40000.00', '0.00'], [$september->line(StatementLine::DEBT_PAYOUT_NETTING), $september->line(StatementLine::WALLET_PAYOUT_NETTING)]);
        $this->assertSame(['amount' => '40000.00', 'net_effect' => '40000.00'], array_intersect_key($transfer($september), ['amount' => 1, 'net_effect' => 1]));
        // October: the wallet side
        $this->assertSame(['0.00', '-40000.00'], [$october->line(StatementLine::DEBT_PAYOUT_NETTING), $october->line(StatementLine::WALLET_PAYOUT_NETTING)]);
        $this->assertSame(['amount' => '0.00', 'net_effect' => '-40000.00'], array_intersect_key($transfer($october), ['amount' => 1, 'net_effect' => 1]));
        $this->assertSame('-60000.00', $october->summaryAmount(StatementSummaryRow::PAYOUTS));
        // Together: a transfer, no effect on the net position
        $this->assertSame(['amount' => '40000.00', 'net_effect' => '0.00'], array_intersect_key($transfer($both), ['amount' => 1, 'net_effect' => 1]));
        $this->assertSame($both->net['change'], \App\Support\Money::of($september->net['change'])->plus($october->net['change'])->toString());
    }

    public function test_a_statement_is_three_queries_and_the_ledgers_are_read_in_one(): void
    {
        $this->moveTo('2026-09-01 09:00');
        $store = $this->v2Store("So'rovlar");
        $this->moveTo('2026-09-10 12:00');
        $this->onlineOrder($store, 'click', '100000.00', '10000.00');
        $this->completedPayout($store, '10000.00');
        $this->moveTo('2026-09-20 12:00');
        $store = $store->fresh();

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $this->statements()->build($store, '2026-09-01', '2026-09-30');

        $this->assertLessThanOrEqual(4, count($queries), implode("\n---\n", $queries));
        $this->assertCount(3, $queries, 'the ledgers and the store in one statement, then the two information reads');
        $ledgerReads = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'store_wallet_transactions') || str_contains($sql, 'store_transactions')));
        $this->assertCount(1, $ledgerReads, 'both ledgers come from one snapshot');
        $this->assertStringContainsString('FROM stores WHERE id = ?', $ledgerReads[0]);
        // Never by the tenant scope alone: every read of a ledger names the store
        foreach (['store_wallet_transactions', 'store_transactions'] as $table) {
            $this->assertSame(substr_count($ledgerReads[0], "FROM {$table}"), substr_count($ledgerReads[0], "WHERE {$table}.store_id = ?"), $table);
        }
        // The netted part of a payout is read from the store's own payout requests
        $this->assertStringContainsString('pr.store_id = store_wallet_transactions.store_id', $ledgerReads[0]);
    }

    public function test_the_period_reads_use_the_new_indexes(): void
    {
        foreach (['store_transactions', 'store_wallet_transactions'] as $table) {
            $index = "{$table}_store_period_index";
            $definition = DB::selectOne('SELECT i.indisvalid AS valid, pg_get_indexdef(i.indexrelid) AS definition FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ?', [$index]);
            $this->assertNotNull($definition, "{$index} exists");
            $this->assertTrue((bool) $definition->valid);
            $this->assertStringContainsString('(store_id, created_at, id)', $definition->definition);

            // The table is tiny in a test, so the planner is told not to scan it whole: the index must be usable
            DB::statement('SET LOCAL enable_seqscan = off');
            DB::statement('SET LOCAL enable_bitmapscan = off');
            $range = collect(DB::select("EXPLAIN SELECT id, amount FROM {$table} WHERE store_id = 1 AND created_at >= '2026-09-01' AND created_at < '2026-10-01'"))->pluck('QUERY PLAN')->implode("\n");
            $this->assertStringContainsString("using {$index}", $range);
            $previous = collect(DB::select("EXPLAIN SELECT balance_after FROM {$table} WHERE store_id = 1 AND created_at < '2026-09-01' ORDER BY created_at DESC, id DESC LIMIT 1"))->pluck('QUERY PLAN')->implode("\n");
            $this->assertStringContainsString("Index Scan Backward using {$index}", $previous);
            $this->assertStringNotContainsString('Sort', $previous, 'the last row before a period is one step back in the index');
        }
    }
}
