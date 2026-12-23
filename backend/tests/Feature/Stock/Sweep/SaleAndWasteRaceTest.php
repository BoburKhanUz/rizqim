<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\Sweep\CookedVoids;
use App\Enums\StockMovementKind;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave S (review nit, "double row"): one plate must never leave the store room twice, as `sale` AND as `waste`.
 *
 * The sale pass of the cost sweep filtered `voided_at IS NULL` only when it READ its candidates. The interleaving:
 *   1. a sweep reads a paid, sent line (not voided);
 *   2. a refund-and-cancel commits: the line is voided, cooked, not restocked;
 *   3. a stock count is approved: CookedVoids::unsettled posts the plate as `waste` (the ledger has no `sale` row);
 *   4. the sweep of step 1 takes the ledger lock and posts the `sale` rows and the cost row.
 * Under the ledger lock the sale posting now skips a line that has a `waste` row (no cost row either: a voided line
 * is never costed), and the waste posting skips a line that has a `sale` row (it did already).
 *
 * Deterministic: the other party's writes run from a query listener, at the exact point between the sweep's read
 * and its write (one connection, so "committed meanwhile" is "written before the next statement").
 */
class SaleAndWasteRaceTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // Go'sht 100 000 so'm/kg; a Cheeseburger takes 150 g + 1 bun. The clock: the 14th, 12:00 UTC
        $this->setUpCostedMenu();
        $this->at('2026-12-14 07:00:00');
        $this->stockIn($this->meat, '10', '900000');
        // The cooked-void pass is live for the store from here
        $this->at('2026-12-14 07:30:00');
        $this->sweep();
    }

    /** Two burgers sent at 11:50 and paid at 11:58; no sweep has seen them. */
    private function paidLine(): OrderItem
    {
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id, [
            'fire_mode' => 'now', 'sent_at' => '2026-12-14 11:50:00',
        ]]], '2026-12-14 11:58:00');

        return $line;
    }

    /** A refund-and-cancel: the line is voided now, it was cooked. */
    private function cancel(OrderItem $line): void
    {
        $line->forceFill(['voided_at' => Carbon::now('UTC'), 'void_restock' => false, 'kitchen_status' => 'void', 'void_reason' => 'mijoz ketdi'])->saveQuietly();
    }

    /**
     * Runs $between once, right after the first executed statement whose SQL contains $marker.
     */
    private function afterFirst(string $marker, callable $between): void
    {
        $done = false;
        DB::listen(function (QueryExecuted $query) use ($marker, $between, &$done) {
            if (!$done && str_contains($query->sql, $marker)) {
                $done = true;
                $between();
            }
        });
    }

    public function test_a_sale_is_not_posted_for_a_line_that_became_waste_between_the_sweeps_read_and_its_write(): void
    {
        $line = $this->paidLine();
        $this->at('2026-12-14 12:00:00');

        $interleaved = false;
        // Right after the sweep has read its candidates (the paid bills' lines): the cancel, then the count approval's
        // cooked-void posting, both committed before the sweep writes
        $this->afterFirst('from "order_bills" as "b"', function () use ($line, &$interleaved) {
            $this->cancel($line);
            $this->assertSame(2, app(CookedVoids::class)->unsettled((int) $this->store->id, CarbonImmutable::now('UTC')));
            $interleaved = true;
        });
        $done = $this->sweep();

        $this->assertTrue($interleaved);
        // The plate left once, as waste; the sweep wrote neither `sale` rows nor a cost row for the voided line
        $waste = [$this->meat->id => ['-0.300000', '90000.0000'], $this->bun->id => ['-2.000000', '2000.0000']];
        $this->assertSame($waste, $this->moves($line, StockMovementKind::WASTE));
        $this->assertSame([], $this->moves($line));
        $this->assertSame(0, OrderItemCost::where('order_item_id', $line->id)->count());
        $this->assertSame(0, $done['lines']);
        $this->assertSame(0, app(CostSweeper::class)->stock()['movements']);
        $this->assertSame('9.700000', $this->onHand($this->meat));
        $this->assertSame('-2.000000', $this->onHand($this->bun));

        // Nothing changes afterwards: the five-minute runs, the nightly repair, another approval's pass
        foreach (['2026-12-14 12:05:00', '2026-12-14 12:10:00'] as $moment) {
            $this->at($moment);
            $this->sweep();
        }
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame(0, app(CookedVoids::class)->unsettled((int) $this->store->id));
        $this->assertSame($waste, $this->moves($line, StockMovementKind::WASTE));
        $this->assertSame([], $this->moves($line));
        $this->assertSame(0, OrderItemCost::where('order_item_id', $line->id)->count());
        $this->assertSame('9.700000', $this->onHand($this->meat));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_the_other_lines_of_the_batch_are_costed_and_deducted_as_ever(): void
    {
        $line = $this->paidLine();
        [, [$other]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '4', '200000', $this->variant->id]], '2026-12-14 11:59:00');
        $this->at('2026-12-14 12:00:00');

        $this->afterFirst('from "order_bills" as "b"', function () use ($line) {
            $this->cancel($line);
            app(CookedVoids::class)->unsettled((int) $this->store->id, CarbonImmutable::now('UTC'));
        });
        $done = $this->sweep();

        $this->assertSame([1, 1], [$done['lines'], $done['costed']]);
        $this->assertSame([$this->meat->id => ['-0.600000', '90000.0000'], $this->bun->id => ['-4.000000', '2000.0000']], $this->moves($other));
        $this->assertSame(['costed', '15500.0000', '0.00', '62000.00'], $this->costOf($other));
        $this->assertSame([], $this->moves($line));
        $this->assertNull($this->costOf($line));
        // 10 - 0.3 (waste) - 0.6 (sale)
        $this->assertSame('9.100000', $this->onHand($this->meat));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_waste_is_not_posted_for_a_line_whose_sale_was_posted_between_the_voids_read_and_its_write(): void
    {
        $line = $this->paidLine();
        $this->at('2026-12-14 12:00:00');
        // Cancelled before any sweep: the cooked-void pass will read it as a candidate (no ledger row yet)
        $this->cancel($line);

        $interleaved = false;
        // Right after the pass has read its candidates: a sweep that had read the line while it was still unvoided
        // takes the lock first and posts its `sale` rows and its cost row
        $this->afterFirst('"oi"."void_restock"', function () use ($line, &$interleaved) {
            $voidedAt = $line->refresh()->voided_at;
            $line->forceFill(['voided_at' => null])->saveQuietly();
            $this->sweep();
            $line->forceFill(['voided_at' => $voidedAt])->saveQuietly();
            $interleaved = true;
        });
        $written = app(CookedVoids::class)->unsettled((int) $this->store->id, CarbonImmutable::now('UTC'));

        $this->assertTrue($interleaved);
        $this->assertSame(0, $written);
        // The plate left once, as the sale it was read as; the waste posting stood back
        $this->assertSame([$this->meat->id => ['-0.300000', '90000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->moves($line));
        $this->assertSame([], $this->moves($line, StockMovementKind::WASTE));
        $this->assertSame(1, OrderItemCost::where('order_item_id', $line->id)->count());
        $this->assertSame('9.700000', $this->onHand($this->meat));

        foreach (['2026-12-14 12:05:00', '2026-12-14 12:10:00'] as $moment) {
            $this->at($moment);
            $this->sweep();
        }
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([], $this->moves($line, StockMovementKind::WASTE));
        $this->assertSame('9.700000', $this->onHand($this->meat));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }
}
