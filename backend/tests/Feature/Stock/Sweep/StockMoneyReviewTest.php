<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\StockReceipts;
use App\Enums\RecipeTarget;
use App\Enums\StockMovementKind;
use App\Models\Branch;
use App\Models\IngredientPrice;
use App\Models\MenuBatch;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItemCost;
use App\Models\StockReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A2 money review (B1, B2, S1, S2, S4 and the nits): what a voided receipt leaves as the average, which journal rows
 * may outprice a branch's average, what an unpriced first receipt is reported as, how far back the catch-up reaches
 * for qozons, and a qozon started before its recipe. Receipts go through StockReceipts, as the API does.
 */
class StockMoneyReviewTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function receipt(array $lines, ?Branch $branch = null): StockReceipt
    {
        return app(StockReceipts::class)->create($branch ?? $this->branch, ['confirm' => true, 'lines' => $lines], (string) Str::uuid(), $this->owner, true)['receipt'];
    }

    /**
     * @return array{0: string, 1: string|null}|null [quantity, average]
     */
    private function balance(int $ingredientId, ?int $branchId = null): ?array
    {
        $row = DB::table('ingredient_stocks')->where('branch_id', $branchId ?? $this->branch->id)->where('ingredient_id', $ingredientId)->first();

        return $row === null ? null : [(string) $row->quantity, $row->avg_cost === null ? null : (string) $row->avg_cost];
    }

    /**
     * @return array{0: string, 1: string|null} [price, where it comes from]
     */
    private function priceAt(string $utc, int $ingredientId, ?int $branchId): array
    {
        $book = app(CostBooks::class)->at($this->store->id, CarbonImmutable::parse($utc, 'UTC'), $branchId);

        return [(string) $book->price($ingredientId)?->toScale(4), $book->priceSource($ingredientId)];
    }

    private function assertLedgerReplaysExactly(): void
    {
        $this->assertSame(0, $this->artisan('stock:rebuild', ['--store' => $this->store->id, '--check' => true])->run());
    }

    /** B1 (probe P1): a typo receipt on an oversold shelf, voided: the average before it comes back, not the typo. */
    public function test_voiding_a_receipt_on_an_empty_shelf_puts_the_earlier_average_back(): void
    {
        // A correct receipt: 2 kg for 190 000 (95 000 a kg); 3 kg are sold: the shelf is at -1
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '2', 'unit' => 'kg', 'amount' => '190000']]);
        $shift = $this->shiftOn('2026-12-14');
        $this->sold($shift, [['Cheeseburger', '20', '1000000', $this->variant->id]], '2026-12-14 07:00:00');
        $this->at('2026-12-14 07:05:00');
        $this->sweepStock();
        $this->assertSame(['-1.000000', '95000.0000'], $this->balance($this->meat->id));

        // 08:00 a typo: 10 kg for 9 500 000 instead of 950 000
        $this->at('2026-12-14 08:00:00');
        $wrong = $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '9500000']]);
        $this->assertSame(['9.000000', '950000.0000'], $this->balance($this->meat->id));

        // 08:10 voided and not typed again: the formula cannot apply (nothing is left), the average of before is back
        $this->at('2026-12-14 08:10:00');
        app(StockReceipts::class)->void($wrong, 'xato summa', $this->owner);
        $this->assertSame(['-1.000000', '95000.0000'], $this->balance($this->meat->id));
        $this->assertSame('95000.0000', (string) app(IngredientPrices::class)->current($this->meat)->price);
        $void = DB::table('stock_movements')->where('ingredient_id', $this->meat->id)->where('kind', StockMovementKind::IN->value)->orderByDesc('id')->first();
        $this->assertSame(['-10.000000', '-9500000.00', '95000.0000'], [(string) $void->quantity, (string) $void->amount, (string) $void->avg_cost_after]);

        // A sale after the void is costed at 95 000, never at the typo
        [, [$line]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 09:00:00');
        $this->at('2026-12-14 09:05:00');
        $this->sweepStock();
        $this->assertSame(['95000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-14 09:00:00', $this->meat->id, $this->branch->id));
        // 0.150 x 95 000 + 2 000
        $this->assertSame(['costed', '16250.0000', '0.00', '16250.00'], $this->costOf($line));
        // While the typo stood it priced that window, and a look at an instant before it still reads 95 000
        $this->assertSame(['950000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-14 08:05:00', $this->meat->id, $this->branch->id));
        $this->assertSame(['95000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-14 07:30:00', $this->meat->id, $this->branch->id));

        $this->assertLedgerReplaysExactly();
    }

    /** B1: no average before the voided receipt: the journal price the void put back is the average. */
    public function test_voiding_the_first_priced_receipt_falls_back_to_the_restored_journal_price(): void
    {
        // The journal says 100 000 (typed by hand on the 10th). A typo on an empty shelf, then the void
        $this->at('2026-12-14 08:00:00');
        $wrong = $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '9500000']]);
        $this->at('2026-12-14 08:10:00');
        app(StockReceipts::class)->void($wrong, 'xato summa', $this->owner);

        $this->assertSame('100000.0000', (string) app(IngredientPrices::class)->current($this->meat)->price);
        $this->assertSame(['0.000000', '100000.0000'], $this->balance($this->meat->id));
        $this->assertSame('100000.0000', $this->priceAt('2026-12-14 09:00:00', $this->meat->id, $this->branch->id)[0]);
        $this->assertLedgerReplaysExactly();
    }

    /** B1: where something is left, the formula stays (probe P5), and the replay is exact. */
    public function test_voiding_a_receipt_with_stock_left_still_takes_its_money_out_of_the_average(): void
    {
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '500000']]);
        $wrong = $this->receipt([
            ['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '1000000'],
            ['ingredient_id' => $this->meat->id, 'quantity' => '333', 'unit' => 'g', 'amount' => '33333.33'],
            ['ingredient_id' => $this->bun->id, 'quantity' => '7', 'unit' => 'piece'],
        ]);
        $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '34', '1000000', $this->variant->id]], '2026-12-14 07:00:00');
        $this->at('2026-12-14 07:05:00');
        $this->sweepStock();
        $before = $this->balance($this->meat->id);
        $this->at('2026-12-14 08:00:00');
        app(StockReceipts::class)->void($wrong, 'xato', $this->owner);

        // 15.233 kg at the average are worth more than the 1 033 333.33 taken out: (Q x A - a) / (Q - q), twice
        [$quantity, $average] = $this->balance($this->meat->id);
        $this->assertSame('4.900000', $quantity);
        $this->assertNotSame($before[1], $average);
        $this->assertTrue((float) $average > 0 && (float) $average < 75000, (string) $average);
        $this->assertLedgerReplaysExactly();
    }

    /** B2 (probe P2): a receipt of one branch writes the journal, and never outprices another branch's average. */
    public function test_another_branchs_receipt_never_outprices_this_branchs_average(): void
    {
        $other = $this->makeBranch($this->store, 'B filial');
        $third = $this->makeBranch($this->store, 'C filial');
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '900000']], $other);
        $this->at('2026-12-15 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '1000000']]);
        $this->at('2026-12-15 06:30:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '1200000']]);

        // B keeps what it paid; A its own average; a branch that received nothing, and the menu table, the last purchase price
        $this->assertSame(['90000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-16 08:00:00', $this->meat->id, $other->id));
        $this->assertSame(['110000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-16 08:00:00', $this->meat->id, $this->branch->id));
        $this->assertSame(['120000.0000', CostBook::PRICE_JOURNAL], $this->priceAt('2026-12-16 08:00:00', $this->meat->id, $third->id));
        $this->assertSame(['120000.0000', CostBook::PRICE_JOURNAL], $this->priceAt('2026-12-16 08:00:00', $this->meat->id, null));
    }

    /** B2: a price typed by hand after a branch's last receipt still wins there, whatever other branches buy later. */
    public function test_a_hand_typed_price_still_outprices_an_older_average_and_a_later_receipt_elsewhere_does_not_undo_it(): void
    {
        $other = $this->makeBranch($this->store, 'B filial');
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '900000']], $other);
        $this->at('2026-12-15 05:00:00');
        app(IngredientPrices::class)->set($this->meat, '105000', null, $this->owner);
        $this->at('2026-12-15 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '1200000']]);

        $this->assertSame(['90000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-15 04:59:59', $this->meat->id, $other->id));
        $this->assertSame(['105000.0000', CostBook::PRICE_JOURNAL], $this->priceAt('2026-12-15 05:00:00', $this->meat->id, $other->id));
        // A's receipt made the journal 120 000: B stays at the price its owner typed for it
        $this->assertSame(['105000.0000', CostBook::PRICE_JOURNAL], $this->priceAt('2026-12-16 08:00:00', $this->meat->id, $other->id));
        $this->assertSame(['120000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-16 08:00:00', $this->meat->id, $this->branch->id));
        // One window (the sweeper's way) answers the same
        $history = app(CostBooks::class)->history($this->store->id, CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC'), CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
        $this->assertSame('105000.0000', (string) $history->at(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'), $other->id)->price($this->meat->id)?->toScale(4));
        $this->assertSame('90000.0000', (string) $history->at(CarbonImmutable::parse('2026-12-15 04:00:00', 'UTC'), $other->id)->price($this->meat->id)?->toScale(4));
    }

    /** B2 (probe P6): a second ticking inside a receipt never makes its own journal row the later one. */
    public function test_a_receipts_journal_row_and_average_share_one_instant_and_the_average_prices_the_branch(): void
    {
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '900000']]);

        // The next receipt starts at 07:00:00.900 and every look at the clock is 60 ms later (a real clock)
        $start = Carbon::parse('2026-12-14 07:00:00.900000', 'UTC');
        $looks = 0;
        Carbon::setTestNow(function () use ($start, &$looks) {
            return $start->copy()->addMilliseconds(60 * $looks++);
        });
        $receipt = $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg', 'amount' => '1100000']]);
        $this->at('2026-12-14 09:00:00');

        $row = DB::table('stock_movements')->where('source_id', $receipt->id)->where('ingredient_id', $this->meat->id)->first();
        $price = app(IngredientPrices::class)->current($this->meat);
        $this->assertSame(['100000.0000', '110000.0000', IngredientPrice::SOURCE_RECEIPT], [(string) $row->avg_cost_after, (string) $price->price, $price->source]);
        $this->assertSame(Carbon::parse((string) $row->posted_at, 'UTC')->getTimestamp(), $price->effective_from->getTimestamp());
        $this->assertSame(['100000.0000', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-14 09:00:00', $this->meat->id, $this->branch->id));
    }

    /** S1 (probe P7): an opening balance without a price is valued at the journal price and never called an average. */
    public function test_an_unpriced_first_receipt_is_valued_at_the_journal_price_and_reported_as_recipe_price(): void
    {
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '10', 'unit' => 'kg'], ['ingredient_id' => $this->bun->id, 'quantity' => '100', 'unit' => 'piece']]);

        // The balance is valued at the adopted price; no ledger row says it set an average
        $this->assertSame([['10.000000', '100000.0000'], ['100.000000', '2000.0000']], [$this->balance($this->meat->id), $this->balance($this->bun->id)]);
        $this->assertSame(
            [['100000.0000', null, null], ['2000.0000', null, null]],
            DB::table('stock_movements')->orderBy('id')->get()->map(fn (object $row) => [(string) $row->unit_cost, $row->amount, $row->avg_cost_after])->all(),
        );

        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 07:00:00');
        $this->at('2026-12-14 07:05:00');
        $this->sweepStock();
        $this->assertSame(['100000.0000', CostBook::PRICE_JOURNAL], $this->priceAt('2026-12-14 07:00:00', $this->meat->id, $this->branch->id));
        $this->assertSame([CostBook::SOURCE_RECIPE_PRICE, '17000.00'], [OrderItemCost::findOrFail($line->id)->cost_source, (string) OrderItemCost::findOrFail($line->id)->cost_total]);
        $sources = app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-14')['totals']['cost_sources'];
        $this->assertSame([['cost' => '0.00', 'share' => '0.0'], ['cost' => '0.00', 'share' => '0.0'], ['cost' => '17000.00', 'share' => '100.0']], array_values($sources));

        // A priced receipt on top of it weighs with the adopted figure: (9.85 x 100 000 + 180 000) / 11.85
        $this->at('2026-12-14 08:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '2', 'unit' => 'kg', 'amount' => '180000']]);
        $this->assertSame(['11.850000', '98312.2363'], $this->balance($this->meat->id));
        $this->assertSame(['98312.2363', CostBook::PRICE_AVERAGE], $this->priceAt('2026-12-14 08:00:00', $this->meat->id, $this->branch->id));
        $this->assertLedgerReplaysExactly();
    }

    /** S2 (probe P3): the catch-up never deducts the qozons cooked before the store's ledger went live. */
    public function test_the_catch_up_leaves_the_qozons_started_before_the_ledger_went_live(): void
    {
        $osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $this->makeVariant($osh, '40000');
        $this->at('2026-11-01 07:00:00');
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$this->meat, 10, 'kg']], 50);
        $old = [];
        for ($day = 20; $day <= 30; $day++) {
            $old[] = $this->qozon($osh, null, '50', "2026-11-{$day} 07:00:00", ['closed_at' => "2026-11-{$day} 20:00:00"]);
        }
        // Cooked this morning, still open, before the first count of the store room
        $morning = $this->qozon($osh, null, '50', '2026-12-14 07:00:00');

        // Go-live at noon: the owner types what is on the shelf
        $this->at('2026-12-14 12:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '30', 'unit' => 'kg']]);
        $sweeper = app(CostSweeper::class);
        $sweeper->sweep($this->store->id);
        $this->assertSame(0, $sweeper->stock()['batch_postings']);
        $sweeper->sweep($this->store->id, CostSweeper::catchUpSince());
        $this->assertSame(0, $sweeper->stock()['batch_postings']);
        $this->assertSame(['30.000000', '100000.0000'], $this->balance($this->meat->id));
        $this->assertSame([], $this->qozonMoves($morning));

        // A top-up of the morning's qozon is not deducted either: it is not in the ledger at all
        MenuBatch::whereKey($morning->id)->update(['quantity_produced' => '70', 'closed_at' => '2026-12-14 12:30:00']);

        // A qozon started after go-live is deducted as before, by the five-minute run and once
        $after = $this->qozon($osh, null, '50', '2026-12-14 13:00:00');
        $this->at('2026-12-14 13:05:00');
        $sweeper->sweep($this->store->id);
        $this->assertSame(1, $sweeper->stock()['batch_postings']);
        $sweeper->sweep($this->store->id, CostSweeper::catchUpSince());
        $this->assertSame(0, $sweeper->stock()['batch_postings']);
        $this->assertSame([[0, $this->meat->id, '-10.000000', '50.000']], $this->qozonMoves($after));
        $this->assertSame('20.000000', $this->onHand($this->meat));
        foreach ($old as $batch) {
            $this->assertSame([], $this->qozonMoves($batch));
        }
    }

    /** S2: a store whose ledger is still empty: the catch-up reaches no further back than the five-minute run. */
    public function test_the_catch_up_of_a_store_without_a_ledger_row_reaches_only_the_five_minute_window(): void
    {
        $osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $this->at('2026-11-01 07:00:00');
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$this->meat, 10, 'kg']], 50);
        $old = $this->qozon($osh, null, '50', '2026-11-25 07:00:00', ['closed_at' => '2026-11-25 20:00:00']);
        $recent = $this->qozon($osh, null, '50', '2026-12-13 07:00:00', ['closed_at' => '2026-12-13 20:00:00']);
        $this->at('2026-12-14 12:00:00');

        $sweeper = app(CostSweeper::class);
        $sweeper->sweep($this->store->id, CostSweeper::catchUpSince());
        $this->assertSame(1, $sweeper->stock()['batch_postings']);
        $this->assertSame([[], [[0, $this->meat->id, '-10.000000', '50.000']]], [$this->qozonMoves($old), $this->qozonMoves($recent)]);
    }

    /** S4 (probe P4): a qozon started before its dish had a recipe is deducted by the first recipe written after. */
    public function test_a_qozon_started_before_its_recipe_is_deducted_by_the_first_recipe_written_after(): void
    {
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '100', 'unit' => 'kg', 'amount' => '9000000']]);
        $osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $this->makeVariant($osh, '40000');
        $batch = $this->qozon($osh, null, '50', '2026-12-14 07:00:00');
        $this->at('2026-12-14 08:00:00');
        // No recipe yet: nothing can be told
        $this->assertSame(0, $this->sweepStock()['batch_postings']);

        $this->at('2026-12-14 09:00:00');
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$this->meat, 10, 'kg']], 50);
        $this->at('2026-12-14 09:05:00');
        $this->assertSame(1, $this->sweepStock()['batch_postings']);
        $this->assertSame([[0, $this->meat->id, '-10.000000', '50.000']], $this->qozonMoves($batch));
        $row = DB::table('stock_movements')->where('source_id', $batch->id)->where('kind', StockMovementKind::BATCH_OPEN->value)->first();
        // It left when the qozon was started; priced by the book of the recipe's first moment (the branch's average)
        $this->assertSame(['2026-12-14 07:00:00', '90000.0000'], [(string) $row->occurred_at, (string) $row->unit_cost]);

        // The recipe changes, the qozon is topped up: the top-up follows the same first version, as an on-time qozon keeps its own
        $this->at('2026-12-14 10:00:00');
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$this->meat, 20, 'kg']], 50);
        MenuBatch::whereKey($batch->id)->update(['quantity_produced' => '100', 'quantity_left' => '90']);
        $this->at('2026-12-14 10:05:00');
        $this->assertSame(1, $this->sweepStock()['batch_postings']);
        $this->assertSame([1, $this->meat->id, '-10.000000', '100.000'], $this->qozonMoves($batch)[1]);
        $this->assertSame(0, $this->sweepStock()['batch_postings']);
        $this->assertSame('80.000000', $this->onHand($this->meat));
    }

    /** Nit: an online line is in the kitchen from the start (no fire_mode, no sent_at): voided, it gives nothing back. */
    public function test_a_voided_line_without_a_fire_mode_was_in_the_kitchen_and_gives_nothing_back(): void
    {
        $burger = ['Cheeseburger', '1', '50000', $this->variant->id];
        [, [$held, $online]] = $this->sold($this->shiftOn('2026-12-14'), [$burger + [4 => ['fire_mode' => 'hold']], $burger + [4 => ['fire_mode' => null]]], '2026-12-14 08:00:00');
        $this->assertSame(4, $this->sweepStock()['movements']);
        foreach ([$held, $online] as $line) {
            $line->forceFill(['voided_at' => '2026-12-14 12:20:00', 'void_reason' => 'mijoz ketdi'])->saveQuietly();
        }
        $this->at('2026-12-14 12:30:00');

        $this->assertSame(2, $this->sweepStock()['returns']);
        $this->assertSame([2, 0], [count($this->moves($held, StockMovementKind::RETURN)), count($this->moves($online, StockMovementKind::RETURN))]);
    }

    /** Nit: the three parts of the cost are rounded as the cost is: a report wholly at averages shows no journal tiyin. */
    public function test_a_report_wholly_at_averages_has_no_recipe_price_part_left_by_rounding(): void
    {
        // 100 000.4444 a kg and 2 000 a bun: three burgers on one line cost 51 000.20, a third of it 17 000.0667
        $this->at('2026-12-14 06:00:00');
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '9', 'unit' => 'kg', 'amount' => '900004'], ['ingredient_id' => $this->bun->id, 'quantity' => '100', 'unit' => 'piece', 'amount' => '200000']]);
        [$bill, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '3', '150000', $this->variant->id]], '2026-12-14 08:00:00');
        // Billed in thirds, paid on three days
        OrderBillItem::where('bill_id', $bill->id)->update(['quantity' => 1, 'amount' => '50000']);
        foreach ([2 => '2026-12-15', 3 => '2026-12-16'] as $number => $day) {
            $part = OrderBill::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $bill->order_id, 'number' => $number, 'status' => 'paid', 'subtotal' => '50000', 'total' => '50000', 'basis' => 'rest', 'paid_at' => "{$day} 08:00:00", 'shift_id' => $this->shiftOn($day)->id]);
            OrderBillItem::create(['bill_id' => $part->id, 'order_item_id' => $line->id, 'quantity' => 1, 'amount' => '50000', 'discount_amount' => '0']);
        }
        $this->at('2026-12-16 12:00:00');
        $this->sweepStock();
        $this->assertSame([CostBook::SOURCE_LEDGER_AVERAGE, '51000.20'], [OrderItemCost::findOrFail($line->id)->cost_source, (string) OrderItemCost::findOrFail($line->id)->cost_total]);

        // By day each third is rounded on its own (17 000.07 x 3); the parts follow the cost, to the tiyin
        $totals = app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-16', ProfitGroupBy::DAY)['totals'];
        $this->assertSame('51000.21', $totals['cost']);
        $this->assertSame([['cost' => '51000.21', 'share' => '100.0'], ['cost' => '0.00', 'share' => '0.0'], ['cost' => '0.00', 'share' => '0.0']], array_values($totals['cost_sources']));
        $byDish = app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-16')['totals'];
        $this->assertSame(['51000.20', ['cost' => '51000.20', 'share' => '100.0'], ['cost' => '0.00', 'share' => '0.0']], [$byDish['cost'], $byDish['cost_sources']['ledger_average'], $byDish['cost_sources']['recipe_price']]);
    }

    /** Nit: a receipt whose total does not fit the column is a 422 on the form, never a 500. */
    public function test_a_receipt_whose_total_does_not_fit_is_refused_as_a_validation_error(): void
    {
        $lines = [];
        foreach ([$this->meat, $this->bun] as $ingredient) {
            $lines[] = ['ingredient_id' => $ingredient->id, 'quantity' => '100000', 'unit' => $ingredient === $this->meat ? 'kg' : 'piece', 'amount' => '600000000000'];
        }
        try {
            $this->receipt($lines);
            $this->fail('A total above MAX_AMOUNT was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }
        $this->assertSame([0, 0], [StockReceipt::count(), $this->ledgerRows()]);
        // Up to the limit it is a receipt
        $this->receipt([['ingredient_id' => $this->meat->id, 'quantity' => '100000', 'unit' => 'kg', 'amount' => '600000000000'], ['ingredient_id' => $this->bun->id, 'quantity' => '100000', 'unit' => 'piece', 'amount' => '399999999999.99']]);
        $this->assertSame(StockReceipts::MAX_AMOUNT, (string) StockReceipt::firstOrFail()->total_amount);
    }
}
