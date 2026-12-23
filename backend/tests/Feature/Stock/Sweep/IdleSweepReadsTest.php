<?php

namespace Tests\Feature\Stock\Sweep;

use App\Enums\StockMovementKind;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave S (speed, docs/scale/RESULTS_A.md section 6 item 7): what a five-minute run reads for a store that has
 * nothing new. No run is skipped on a hint (there is no signal that cannot miss a late sync, a refund or a void:
 * docs/STOCK.md section 4); the run that finds nothing is made cheap instead, and reads exactly what it read before:
 * - the paid-bill candidates look the cost row up by the bill item, so the planner may probe order_item_costs before
 *   it fetches a line (nothing new: no order_items row is read);
 * - the store's shifts are read once a run (the lines and the returns pass share them);
 * - the store's zone, its branches' day starts and the moment its ledger went live are read only by a run that has
 *   a line to cost or a qozon to post.
 */
class IdleSweepReadsTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->at('2026-12-14 07:00:00');
        $this->stockIn($this->meat, '10', '900000');
        $this->at('2026-12-14 12:00:00');
    }

    /**
     * @return list<string> the SQL of every statement $run executed
     */
    private function statements(callable $run): array
    {
        $sql = [];
        $listening = true;
        DB::listen(function (QueryExecuted $query) use (&$sql, &$listening) {
            if ($listening) {
                $sql[] = $query->sql;
            }
        });
        $run();
        $listening = false;

        return $sql;
    }

    /** @param list<string> $sql */
    private static function having(array $sql, string $needle): int
    {
        return count(array_filter($sql, fn (string $statement) => str_contains($statement, $needle)));
    }

    public function test_a_run_with_nothing_new_reads_the_shifts_once_and_nothing_it_does_not_need(): void
    {
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 11:58:00');
        $this->assertSame(1, $this->sweep()['lines']);
        $this->assertCount(2, $this->moves($line));
        $rows = $this->ledgerRows();

        $this->at('2026-12-14 12:05:00');
        $done = null;
        $sql = $this->statements(function () use (&$done) {
            $done = $this->sweep();
        });

        $this->assertSame([0, 0, false], [$done['lines'], $done['batches'], $done['more']]);
        $this->assertSame($rows, $this->ledgerRows());
        // One read of the shifts for the lines and the returns pass together
        $this->assertSame(1, self::having($sql, 'from "pos_shifts"'));
        $this->assertSame(1, self::having($sql, 'from "branches"'));
        // The cost row is looked up by the bill item: the anti-join can run before order_items is fetched
        $this->assertSame(1, self::having($sql, '"c"."order_item_id" = "bi"."order_item_id"'));
        // Nothing to cost, no qozon behind: the zone, the day starts and the ledger's go-live are not asked for
        $this->assertSame(0, self::having($sql, 'from "stores"'));
        $this->assertSame(0, self::having($sql, '"business_day_starts_at"'));
        $this->assertSame(0, self::having($sql, 'min("posted_at")'));
        // The whole run, without the statement_timeout bookkeeping of a nested read (a run of its own has none)
        $reads = array_values(array_filter($sql, fn (string $statement) => !str_contains($statement, 'statement_timeout')));
        $this->assertLessThanOrEqual(12, count($reads), implode("\n", $reads));
    }

    public function test_the_run_after_it_still_takes_a_new_sale_and_a_return(): void
    {
        [, [$first]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id, ['fire_mode' => 'now']]], '2026-12-14 11:58:00');
        $this->sweep();
        $this->at('2026-12-14 12:05:00');
        $this->sweep();

        // A new sale, and the first line voided before it ever reached the kitchen: both are the next run's
        [, [$second]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '4', '200000', $this->variant->id]], '2026-12-14 12:07:00');
        $first->forceFill(['voided_at' => '2026-12-14 12:08:00'])->saveQuietly();
        $this->at('2026-12-14 12:10:00');
        $stock = $this->sweepStock();

        $this->assertSame(['costed', '15500.0000', '0.00', '62000.00'], $this->costOf($second));
        $this->assertSame([$this->meat->id => ['-0.600000', '90000.0000'], $this->bun->id => ['-4.000000', '2000.0000']], $this->moves($second));
        $this->assertSame(2, $stock['returns']);
        $this->assertSame([$this->meat->id => ['0.300000', '90000.0000'], $this->bun->id => ['2.000000', '2000.0000']], $this->moves($first, StockMovementKind::RETURN));
        // 10 - 0.3 + 0.3 - 0.6
        $this->assertSame('9.400000', $this->onHand($this->meat));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }
}
