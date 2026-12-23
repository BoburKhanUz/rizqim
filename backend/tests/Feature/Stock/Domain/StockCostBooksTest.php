<?php

namespace Tests\Feature\Stock\Domain;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Stock\AverageCost;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\StockReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Costing\Domain\CostingFixtures;
use Tests\TestCase;

/**
 * A2 (decision D6): the book of a BRANCH prices a raw ingredient at the later of the branch's moving average (the
 * stock ledger) and the journal price; a tie goes to the average. A book without a branch is what it was in A1.
 */
class StockCostBooksTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    private Ingredient $meat;

    private Ingredient $rice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    /**
     * A stock-in as the API does it (StockReceipts::create): the ledger row, and for a priced line the journal row
     * with source `receipt`, in one instant.
     */
    private function receive(int $branchId, Ingredient $ingredient, string $quantity, ?string $amount): void
    {
        $now = now();
        $receipt = StockReceipt::create(['store_id' => $this->store->id, 'branch_id' => $branchId, 'idempotency_key' => (string) Str::uuid(), 'received_at' => $now]);
        app(StockLedger::class)->locked($this->store->id, fn () => app(StockLedger::class)->post($this->store->id, [StockPosting::in($branchId, $ingredient->id, $quantity, $amount, $receipt->id, $now)], $now));
        if ($amount !== null) {
            $this->prices()->set($ingredient, AverageCost::unitPrice($amount, $quantity), "Kirim №{$receipt->id}", $this->owner, 'price', IngredientPrice::SOURCE_RECEIPT, $now);
        }
    }

    /**
     * 09:00 journal: meat 90 000, rice 18 000; recipe: 100 g of meat, 200 g of rice
     * 10:00 the branch receives 10 kg of meat for 950 000 (average 95 000; the journal says 95 000, source receipt)
     * 10:30 a line is sold and deducted (no average is set by it)
     * 11:00 the owner types a price by hand: 99 000
     * 12:00 a receipt: 5 kg for 500 000, which also writes the journal (100 000) in the same second
     * 13:00 the receipt of 12:00 is voided
     */
    private function story(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 09:00:00'));
        $this->meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->rice = $this->ingredient('Guruch', 'kg', '18000');
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 100, 'g'], [$this->rice, 200, 'g']]);

        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $this->receive($this->branch->id, $this->meat, '10', '950000');

        $this->travelTo(Carbon::parse('2026-12-20 10:30:00'));
        app(StockLedger::class)->locked($this->store->id, fn () => app(StockLedger::class)->post($this->store->id, [StockPosting::sale($this->branch->id, $this->meat->id, '1', 1, now(), '95000')]));

        $this->travelTo(Carbon::parse('2026-12-20 11:00:00'));
        $this->prices()->set($this->meat, '99000');

        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $this->receive($this->branch->id, $this->meat, '5', '500000');
        $this->assertSame([IngredientPrice::SOURCE_RECEIPT, '100000.0000'], [$this->prices()->current($this->meat)->source, (string) $this->prices()->current($this->meat)->price]);

        $this->travelTo(Carbon::parse('2026-12-20 13:00:00'));
        $row = DB::table('stock_movements')->where('kind', 'in')->orderByDesc('id')->first();
        app(StockLedger::class)->locked($this->store->id, fn () => app(StockLedger::class)->post($this->store->id, [StockPosting::voidIn(\App\Models\StockMovement::findOrFail($row->id), 1)]));

        $this->travelTo(Carbon::parse('2026-12-20 18:00:00'));
    }

    /** instant => [meat's price in the branch, where it comes from, the variant's unit cost, the line's cost source] */
    private const EXPECTED = [
        '2026-12-20 09:00:00' => ['90000.0000', CostBook::PRICE_JOURNAL, '12600.0000', CostBook::SOURCE_RECIPE_PRICE],
        '2026-12-20 09:59:59' => ['90000.0000', CostBook::PRICE_JOURNAL, '12600.0000', CostBook::SOURCE_RECIPE_PRICE],
        // The receipt: the average is in force from the second it was posted. Rice was never received: mixed
        '2026-12-20 10:00:00' => ['95000.0000', CostBook::PRICE_AVERAGE, '13100.0000', CostBook::SOURCE_MIXED],
        '2026-12-20 10:59:59' => ['95000.0000', CostBook::PRICE_AVERAGE, '13100.0000', CostBook::SOURCE_MIXED],
        // A price typed later than the last receipt wins until the next one
        '2026-12-20 11:00:00' => ['99000.0000', CostBook::PRICE_JOURNAL, '13500.0000', CostBook::SOURCE_RECIPE_PRICE],
        '2026-12-20 11:59:59' => ['99000.0000', CostBook::PRICE_JOURNAL, '13500.0000', CostBook::SOURCE_RECIPE_PRICE],
        // The same second holds a journal row (100 000) and an average (9 x 95 000 + 500 000 over 14): the average
        // (a receipt's journal row never competes with the branch's average at all: money review B2)
        '2026-12-20 12:00:00' => ['96785.7143', CostBook::PRICE_AVERAGE, '13278.5714', CostBook::SOURCE_MIXED],
        // The void put the average back: (14 x 96 785.7143 - 500 000) / 9
        '2026-12-20 13:00:00' => ['95000.0000', CostBook::PRICE_AVERAGE, '13100.0000', CostBook::SOURCE_MIXED],
        '2026-12-20 18:00:00' => ['95000.0000', CostBook::PRICE_AVERAGE, '13100.0000', CostBook::SOURCE_MIXED],
    ];

    public function test_a_branch_book_takes_the_later_of_the_average_and_the_journal_price(): void
    {
        $this->story();

        // One instant at a time, and all of them from one window (the sweeper's way): the same answers
        $history = $this->books()->history($this->store->id, Carbon::parse('2026-12-20 09:00:00'), Carbon::parse('2026-12-20 18:00:00'));
        foreach (self::EXPECTED as $instant => [$price, $source, $unitCost, $costSource]) {
            foreach (['at' => $this->books()->at($this->store->id, Carbon::parse($instant), $this->branch->id), 'history' => $history->at(Carbon::parse($instant), $this->branch->id)] as $how => $book) {
                $this->assertSame(
                    [$price, $source, CostBook::PRICE_JOURNAL, $costSource],
                    [(string) $book->price($this->meat->id)->toScale(4), $book->priceSource($this->meat->id), $book->priceSource($this->rice->id), $book->costSource([$this->meat->id, $this->rice->id])],
                    "{$instant} ({$how})",
                );
            }
            $this->assertSame($unitCost, $this->books()->calculator($this->store->id, Carbon::parse($instant), $this->branch->id)->variant($this->variant->id)->unitCost(), $instant);
        }
        $this->assertSame(CostBook::SOURCE_LEDGER_AVERAGE, $history->at(Carbon::parse('2026-12-20 18:00:00'), $this->branch->id)->costSource([$this->meat->id]));
    }

    public function test_without_a_branch_and_in_another_branch_the_book_is_the_journals(): void
    {
        $this->story();

        $journal = [
            '2026-12-20 09:00:00' => '90000.0000', '2026-12-20 10:00:00' => '95000.0000', '2026-12-20 11:00:00' => '99000.0000',
            '2026-12-20 12:00:00' => '100000.0000', '2026-12-20 18:00:00' => '100000.0000',
        ];
        $history = $this->books()->history($this->store->id, Carbon::parse('2026-12-20 09:00:00'), Carbon::parse('2026-12-20 18:00:00'));
        foreach ($journal as $instant => $price) {
            foreach ([null, $this->otherBranch->id, 987654] as $branchId) {
                $book = $history->at(Carbon::parse($instant), $branchId);
                $this->assertSame([$price, CostBook::PRICE_JOURNAL], [(string) $book->price($this->meat->id)->toScale(4), $book->priceSource($this->meat->id)], $instant . ' / ' . json_encode($branchId));
                $this->assertSame($price, (string) $this->books()->at($this->store->id, Carbon::parse($instant), $branchId)->price($this->meat->id)->toScale(4));
            }
        }
        // The owner's pages (menu table, what-if, the recipe editor) read current(): the last purchase price
        $this->assertSame('100000.0000', (string) $this->books()->current($this->store->id)->price($this->meat->id)->toScale(4));
        $this->assertSame('13600.0000', $this->books()->calculator($this->store->id)->variant($this->variant->id)->unitCost());
        $this->assertSame('13100.0000', $this->books()->calculator($this->store->id, null, $this->branch->id)->variant($this->variant->id)->unitCost());

        // The other branch buys the same meat dearer: its own average, its own cost. Its receipt writes the journal
        // (120 000, the last purchase price) and that row never outprices the first branch's own average (B2)
        $this->travelTo(Carbon::parse('2026-12-20 19:00:00'));
        $this->receive($this->otherBranch->id, $this->meat, '4', '480000');
        $this->travelTo(Carbon::parse('2026-12-20 20:00:00'));
        $this->assertSame('120000.0000', (string) $this->prices()->current($this->meat)->price);
        foreach (['2026-12-20 19:00:00', '2026-12-20 20:00:00'] as $instant) {
            $this->assertSame('120000.0000', (string) $this->books()->at($this->store->id, Carbon::parse($instant), $this->otherBranch->id)->price($this->meat->id)->toScale(4));
            $mine = $this->books()->at($this->store->id, Carbon::parse($instant), $this->branch->id);
            $this->assertSame(['95000.0000', CostBook::PRICE_AVERAGE], [(string) $mine->price($this->meat->id)->toScale(4), $mine->priceSource($this->meat->id)], $instant);
        }
        // A price typed by hand after that is the later figure for both
        $this->prices()->set($this->meat, '125000');
        foreach ([$this->branch->id, $this->otherBranch->id] as $branchId) {
            $this->assertSame('125000.0000', (string) $this->books()->at($this->store->id, now(), $branchId)->price($this->meat->id)->toScale(4));
        }
    }

    public function test_a_late_look_at_a_past_instant_reads_what_an_on_time_look_read(): void
    {
        $this->story();
        $before = [];
        foreach (array_keys(self::EXPECTED) as $instant) {
            $before[$instant] = (string) $this->books()->at($this->store->id, Carbon::parse($instant), $this->branch->id)->price($this->meat->id);
        }

        // Days later: more receipts, a new typed price, sales
        $this->travelTo(Carbon::parse('2026-12-23 09:00:00'));
        $this->receive($this->branch->id, $this->meat, '20', '2400000');
        $this->prices()->set($this->meat, '130000');
        $this->travelTo(Carbon::parse('2026-12-24 09:00:00'));
        $this->receive($this->branch->id, $this->meat, '1', '140000');

        foreach ($before as $instant => $price) {
            $this->assertSame($price, (string) $this->books()->at($this->store->id, Carbon::parse($instant), $this->branch->id)->price($this->meat->id), $instant);
        }
    }

    public function test_an_average_never_prices_a_store_that_enters_no_stock_and_an_unpriced_stock_in_sets_none(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 09:00:00'));
        $this->meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->rice = $this->ingredient('Guruch', 'kg');
        // An opening balance without a price, for an ingredient that has a journal price and one that has none
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $this->receive($this->branch->id, $this->meat, '10', null);
        $this->receive($this->branch->id, $this->rice, '10', null);

        $book = $this->books()->at($this->store->id, now(), $this->branch->id);
        $this->assertSame([CostBook::PRICE_JOURNAL, null], [$book->priceSource($this->meat->id), $book->priceSource($this->rice->id)]);
        $this->assertSame(0, DB::table('stock_movements')->whereNotNull('avg_cost_after')->count());
        $this->assertEquals($this->books()->at($this->store->id, now()), $book);
    }
}
