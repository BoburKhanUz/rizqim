<?php

namespace Tests\Feature\AdminFinance;

use App\Services\Finance\Reports\KeshbekDailySeries;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T4 step 18: a run of the daily keshbek series reads the ledgers and the balances in ONE snapshot — a REPEATABLE
 * READ READ ONLY transaction, as the month report (KeshbekLiabilityReportSnapshotTest shows what that buys: a bonus
 * committed between two of the queries is wholly in or wholly out, never in the live sum alone) — and writes
 * afterwards, in a second transaction, under the advisory lock. No RefreshDatabase: the run must own the outermost
 * transaction for SET TRANSACTION to be sent. A dry run: nothing is written, nothing to clean up.
 */
class KeshbekDailySeriesSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
    }

    public function test_a_run_reads_one_read_only_snapshot_and_takes_the_lock_before_it_writes(): void
    {
        // Review P5: a fixed instant, noon in Tashkent — the run and the assertion below each ask for "yesterday", and
        // at the real clock's midnight they got two different days
        $this->travelTo(Carbon::parse('2026-10-06 12:00:00', 'Asia/Tashkent'));
        $rows = DB::table(KeshbekDailySeries::TABLE)->count();
        $seen = [];
        $probing = false;
        DB::listen(function (QueryExecuted $query) use (&$seen, &$probing) {
            if ($probing || str_starts_with($query->sql, 'SHOW ')) {
                return;
            }
            $probing = true;
            $kind = match (true) {
                str_contains($query->sql, 'pg_advisory_xact_lock') => 'lock',
                str_contains($query->sql, '"store_transactions"') => 'ledger',
                str_contains($query->sql, '"payments"') => 'payments',
                str_contains($query->sql, '"users"') => 'balances',
                str_contains($query->sql, '"keshbek_daily_snapshots"') => 'table',
                default => null,
            };
            if ($kind !== null) {
                $seen[] = [$kind, DB::transactionLevel() > 0 ? DB::selectOne('SHOW transaction_isolation')->transaction_isolation : 'none', DB::transactionLevel() > 0 ? DB::selectOne('SHOW transaction_read_only')->transaction_read_only : 'none'];
            }
            $probing = false;
        });

        $done = app(KeshbekDailySeries::class)->refresh(true, null, true);

        $this->assertSame('2026-10-05', $done['to']);
        $this->assertSame('2026-10-05', KeshbekDailySeries::lastClosedDay());
        $this->assertSame($rows, DB::table(KeshbekDailySeries::TABLE)->count(), 'a dry run writes nothing');

        $lockAt = array_search('lock', array_column($seen, 0), true);
        $this->assertNotFalse($lockAt);
        $reads = array_slice($seen, 0, $lockAt);
        // Every source — the ledger, the payments, the balances — is read before the lock, in the one snapshot
        foreach (['ledger', 'payments', 'balances'] as $kind) {
            $this->assertContains($kind, array_column($reads, 0));
        }
        foreach ($reads as [$kind, $isolation, $readOnly]) {
            $this->assertSame(['repeatable read', 'on'], [$isolation, $readOnly], $kind);
        }
        // The write phase: its own transaction (not read only), the stored rows read under the lock, no source read again
        $after = array_slice($seen, $lockAt + 1);
        $this->assertSame(['table'], array_values(array_unique(array_column($after, 0))));
        $this->assertSame('off', $after[0][2]);
    }
}
