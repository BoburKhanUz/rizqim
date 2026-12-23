<?php

namespace Tests\Feature\Stock\Sweep;

use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use App\Models\MenuBatch;
use App\Models\OrderItemCost;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A2 (F2, design D4 and 2 "Qozon open"): a batch-tracked dish's ingredients leave the store room when the qozon is
 * filled and topped up — the ledger is brought up to menu_batches.quantity_produced, once — and never per portion: a
 * line served from a qozon deducts only its modifiers.
 */
class StockBatchTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    private Product $osh;

    private ProductVariant $full;

    private ProductVariant $small;

    private Ingredient $rice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $this->full = $this->makeVariant($this->osh, '40000');
        $this->small = $this->makeVariant($this->osh, '30000', ['batch_consumption' => '0.7']);
        // One qozon: 10 kg of meat and 5 kg of rice give 50 portions
        $this->at('2026-12-10 07:00:00');
        $this->rice = $this->ingredient('Guruch', 'kg', '20000');
        $this->recipe(RecipeTarget::PRODUCT, $this->osh->id, [[$this->meat, 10, 'kg'], [$this->rice, 5, 'kg']], 50);
        $this->at('2026-12-14 12:00:00');
    }

    public function test_a_qozon_is_deducted_when_opened_and_topped_up_and_never_twice(): void
    {
        $batch = $this->qozon($this->osh, null, '50', '2026-12-14 07:00:00');

        $this->assertSame(['movements' => 0, 'batch_postings' => 2, 'returns' => 0], $this->sweepStock());
        $this->assertSame([[0, $this->meat->id, '-10.000000', '50.000'], [0, $this->rice->id, '-5.000000', '50.000']], $this->qozonMoves($batch));
        $row = DB::table('stock_movements')->where('source_id', $batch->id)->where('ingredient_id', $this->meat->id)->first();
        // It left when the qozon was started, at the price of that moment
        $this->assertSame(['batch_open', 'menu_batch', $this->branch->id, '2026-12-14 07:00:00', '2026-12-14 12:00:00', '100000.0000'], [
            $row->kind, $row->source_type, (int) $row->branch_id, (string) $row->occurred_at, (string) $row->posted_at, (string) $row->unit_cost,
        ]);

        // Nothing new was produced: nothing is posted, however often the sweeper runs
        $this->at('2026-12-14 12:05:00');
        $this->assertSame(0, $this->sweepStock()['batch_postings']);
        $this->assertSame(2, $this->ledgerRows());

        // A top-up of 30 portions: only the difference leaves
        MenuBatch::whereKey($batch->id)->update(['quantity_produced' => '80', 'quantity_left' => '60']);
        $this->assertSame(2, $this->sweepStock()['batch_postings']);
        $this->assertSame([1, $this->meat->id, '-6.000000', '80.000'], $this->qozonMoves($batch)[2]);
        $this->assertSame([1, $this->rice->id, '-3.000000', '80.000'], $this->qozonMoves($batch)[3]);
        $this->assertSame(0, $this->sweepStock()['batch_postings']);

        // The recipe changes afterwards: a later top-up still follows the recipe the qozon was started with
        $this->at('2026-12-14 12:10:00');
        $this->recipe(RecipeTarget::PRODUCT, $this->osh->id, [[$this->meat, 20, 'kg']], 50);
        MenuBatch::whereKey($batch->id)->update(['quantity_produced' => '100']);
        // Selling, writing off and closing move nothing
        MenuBatch::whereKey($batch->id)->update(['quantity_left' => '0', 'written_off_quantity' => '5', 'closed_at' => '2026-12-14 12:09:00']);
        $this->assertSame(2, $this->sweepStock()['batch_postings']);
        $this->assertSame([[2, $this->meat->id, '-4.000000', '100.000'], [2, $this->rice->id, '-2.000000', '100.000']], array_slice($this->qozonMoves($batch), 4));
        $this->assertSame(0, $this->sweepStock()['batch_postings']);
        $this->assertSame(['-20.000000', '-10.000000', 6], [$this->onHand($this->meat), $this->onHand($this->rice), $this->ledgerRows()]);
    }

    public function test_a_variant_qozon_an_old_open_one_and_one_without_a_recipe(): void
    {
        // The store's ledger has been live since the 10th (money review S2: nothing started before that is posted)
        $this->at('2026-12-10 07:30:00');
        $this->stockIn($this->rice, '100', null);
        $this->at('2026-12-14 12:00:00');
        $beforeLive = $this->qozon($this->makeProduct('Lag\'mon', ['batch_tracked' => true]), null, '10', '2026-12-10 07:00:00');
        // A qozon of the small portion alone: 10 x 0.7 of a portion
        $ofVariant = $this->qozon($this->osh, $this->small, '10', '2026-12-14 07:00:00');
        // Started long before the sweeper's window and still open: posted; closed back then: left alone
        $stillOpen = $this->qozon($this->osh, $this->full, '5', '2026-12-10 08:00:00');
        $closedLongAgo = $this->qozon($this->osh, null, '20', '2026-12-10 08:00:00', ['closed_at' => '2026-12-10 20:00:00']);
        $soup = $this->makeProduct('Mastava', ['batch_tracked' => true]);
        // A qozon of a dish nobody wrote a recipe for: nothing to post
        $noRecipe = $this->qozon($this->makeProduct('Sho\'rva', ['batch_tracked' => true]), null, '30', '2026-12-14 07:00:00');
        // The soup gets its recipe only now: a qozon started before it follows the first recipe written after (S4)
        $this->recipe(RecipeTarget::PRODUCT, $soup->id, [[$this->meat, 4, 'kg']], 20);
        $before = $this->qozon($soup, null, '20', '2026-12-14 07:00:00');
        // And a dish with a recipe today, cooked before the ledger knew the store: never posted
        $this->recipe(RecipeTarget::PRODUCT, $beforeLive->product_id, [[$this->meat, 1, 'kg']], 10);

        $this->assertSame(5, $this->sweepStock()['batch_postings']);
        $this->assertSame([[0, $this->meat->id, '-1.400000', '10.000'], [0, $this->rice->id, '-0.700000', '10.000']], $this->qozonMoves($ofVariant));
        $this->assertSame([[0, $this->meat->id, '-1.000000', '5.000'], [0, $this->rice->id, '-0.500000', '5.000']], $this->qozonMoves($stillOpen));
        $this->assertSame([[0, $this->meat->id, '-4.000000', '20.000']], $this->qozonMoves($before));
        foreach ([$closedLongAgo, $noRecipe, $beforeLive] as $batch) {
            $this->assertSame([], $this->qozonMoves($batch));
        }
        $this->assertSame(0, $this->sweepStock()['batch_postings']);
    }

    public function test_a_line_served_from_a_qozon_deducts_only_its_modifiers(): void
    {
        $group = $this->makeGroup("Qo'shimcha", ["Qo'shimcha go'sht" => '10000'], [], [], $this->osh);
        $extra = $this->modifier($group, "Qo'shimcha go'sht");
        $this->at('2026-12-10 07:30:00');
        $this->recipe(RecipeTarget::MODIFIER, $extra->id, [[$this->meat, 50, 'g']]);
        $this->at('2026-12-14 12:00:00');
        $batch = $this->qozon($this->osh, null, '50', '2026-12-14 07:00:00');

        [, [$fromQozon, $oversold, $burger, $set]] = $this->sold($this->shiftOn('2026-12-14'), [
            ['Osh', '3', '150000', $this->full->id, ['batch_id' => $batch->id, 'modifiers' => [['id' => $extra->id, 'quantity' => 1]]]],
            // Sold beyond what the qozon held (no batch on the line): the dish is batch-tracked all the same
            ['Osh', '2', '60000', $this->small->id],
            ['Cheeseburger', '1', '50000', $this->variant->id],
            // A daily set with a qozon dish in it: only the burger leaves
            ['Kompleks', '2', '90000', $this->makeVariant($this->makeProduct('Kompleks'), '45000')->id, ['set_parts' => [
                ['variant_id' => $this->full->id, 'quantity' => '1'], ['variant_id' => $this->variant->id, 'quantity' => '1'],
            ]]],
        ], '2026-12-14 08:00:00');

        $this->assertSame(['movements' => 5, 'batch_postings' => 2, 'returns' => 0], $this->sweepStock());
        // 3 x 50 g of extra meat; the portions themselves left with the qozon
        $this->assertSame([$this->meat->id => ['-0.150000', '100000.0000']], $this->moves($fromQozon));
        $this->assertSame([], $this->moves($oversold));
        $this->assertSame([$this->meat->id => ['-0.150000', '100000.0000'], $this->bun->id => ['-1.000000', '2000.0000']], $this->moves($burger));
        $this->assertSame([$this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->moves($set));
        // The qozon 10 kg, the modifiers 0.15, the burger 0.15, the set's burgers 0.3; the rice only with the qozon
        $this->assertSame(['-10.600000', '-5.000000'], [$this->onHand($this->meat), $this->onHand($this->rice)]);

        // The portions are costed as before (A1): (1 000 000 + 100 000) / 50 = 22 000 a portion
        $this->assertSame(['costed', '22000.0000', '15000.00', '81000.00'], $this->costOf($fromQozon));
        $this->assertSame(['costed', '15400.0000', '0.00', '30800.00'], $this->costOf($oversold));
        $this->assertSame('recipe_price', OrderItemCost::findOrFail($fromQozon->id)->cost_source);
    }

    public function test_a_qozon_portion_is_costed_by_the_average_although_it_deducts_nothing(): void
    {
        $this->at('2026-12-13 06:00:00');
        $this->stockIn($this->meat, '20', '1600000');
        $this->stockIn($this->rice, '10', '150000');
        $batch = $this->qozon($this->osh, null, '50', '2026-12-14 07:00:00');
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Osh', '1', '40000', $this->full->id, ['batch_id' => $batch->id]]], '2026-12-14 08:00:00');
        $this->at('2026-12-14 12:00:00');
        $this->sweepStock();

        // (10 x 80 000 + 5 x 15 000) / 50
        $this->assertSame(['costed', '17500.0000', '0.00', '17500.00'], $this->costOf($line));
        $this->assertSame('ledger_average', OrderItemCost::findOrFail($line->id)->cost_source);
        $this->assertSame([], $this->moves($line));
        // The qozon took its ingredients at the average of its start
        $this->assertSame('80000.0000', (string) DB::table('stock_movements')->where('source_id', $batch->id)->where('ingredient_id', $this->meat->id)->value('unit_cost'));
        $this->assertSame(['10.000000', '5.000000'], [$this->onHand($this->meat), $this->onHand($this->rice)]);
    }
}
