<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Costing\CostCalculator;
use App\Enums\CostStatus;
use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A1: the books the calculator reads, loaded from the database (CostBooks): the cost NOW, and the cost at a PAST
 * instant from the recipe version and the prices that were in force then.
 */
class CostBooksTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_the_cost_at_a_past_instant_uses_the_version_and_prices_valid_then(): void
    {
        // 1 Dec: meat 90 000; 3 Dec: recipe v1 (100 g); 5 Dec: meat 100 000; 7 Dec: recipe v2 (150 g, 10 % loss);
        // 9 Dec: meat 120 000; 11 Dec: the recipe is removed; 13 Dec: recipe v3 (200 g)
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));
        $meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->travelTo(Carbon::parse('2026-12-03 08:00:00'));
        $v1 = $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']]);
        $this->travelTo(Carbon::parse('2026-12-05 08:00:00'));
        $this->prices()->set($meat, '100000');
        $this->travelTo(Carbon::parse('2026-12-07 08:00:00'));
        $v2 = $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 150, 'g', 10]], 1);
        $this->travelTo(Carbon::parse('2026-12-09 08:00:00'));
        $this->prices()->set($meat, '120000');
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));
        $this->recipes()->remove($this->store->id, RecipeTarget::VARIANT, $this->variant->id, 2);
        $this->travelTo(Carbon::parse('2026-12-13 08:00:00'));
        $v3 = $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 200, 'g']]);
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));

        $expected = [
            '2026-12-02 12:00:00' => [CostStatus::NO_RECIPE, null, null],
            '2026-12-03 07:59:59' => [CostStatus::NO_RECIPE, null, null],
            '2026-12-03 08:00:00' => [CostStatus::OK, '9000.0000', $v1->id],
            '2026-12-05 07:59:59' => [CostStatus::OK, '9000.0000', $v1->id],
            // The new price, the old version
            '2026-12-05 08:00:00' => [CostStatus::OK, '10000.0000', $v1->id],
            // 150 / 0.9 g x 100 000
            '2026-12-07 08:00:00' => [CostStatus::OK, '16666.6667', $v2->id],
            '2026-12-09 08:00:00' => [CostStatus::OK, '20000.0000', $v2->id],
            '2026-12-11 07:59:59' => [CostStatus::OK, '20000.0000', $v2->id],
            // Removed: sold without a recipe
            '2026-12-11 08:00:00' => [CostStatus::NO_RECIPE, null, null],
            '2026-12-13 08:00:00' => [CostStatus::OK, '24000.0000', $v3->id],
            '2026-12-20 12:00:00' => [CostStatus::OK, '24000.0000', $v3->id],
        ];

        // One instant at a time
        foreach ($expected as $instant => [$status, $cost, $recipeId]) {
            $result = $this->books()->calculator($this->store->id, Carbon::parse($instant))->variant($this->variant->id);
            $this->assertSame([$status, $cost, $recipeId], [$result->status, $result->unitCost(), $result->recipeId], $instant);
        }

        // A whole window in memory (what the sweeper does): the same figures, with a constant number of queries
        DB::enableQueryLog();
        $history = $this->books()->history($this->store->id, Carbon::parse('2026-12-02 00:00:00'), Carbon::parse('2026-12-20 12:00:00'));
        $loaded = count(DB::getQueryLog());
        foreach ($expected as $instant => [$status, $cost, $recipeId]) {
            $result = (new CostCalculator($history->at(Carbon::parse($instant))))->variant($this->variant->id);
            $this->assertSame([$status, $cost, $recipeId], [$result->status, $result->unitCost(), $result->recipeId], "window, {$instant}");
        }
        $this->assertSame($loaded, count(DB::getQueryLog()), 'costing an instant of a loaded window asks the database nothing');
        DB::disableQueryLog();
        // Wave A2: two of them read the branches' moving averages from the stock ledger
        $this->assertLessThanOrEqual(9, $loaded);
        $this->assertTrue($history->hasRecipes());
        $this->assertTrue($history->covers(Carbon::parse('2026-12-10 00:00:00')));
        $this->assertFalse($history->covers(Carbon::parse('2026-12-21 00:00:00')));
        $this->expectException(\OutOfRangeException::class);
        $history->at(Carbon::parse('2026-12-01 00:00:00'));
    }

    public function test_a_narrow_window_still_knows_the_price_and_version_from_before_it(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 08:00:00'));
        $meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']]);
        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
        $this->prices()->set($meat, '100000');
        $this->travelTo(Carbon::parse('2026-12-20 08:00:00'));

        $history = $this->books()->history($this->store->id, Carbon::parse('2026-12-09 00:00:00'), Carbon::parse('2026-12-11 00:00:00'));
        $cost = fn (string $instant) => (new CostCalculator($history->at(Carbon::parse($instant))))->variant($this->variant->id)->unitCost();
        $this->assertSame('9000.0000', $cost('2026-12-09 00:00:00'));
        $this->assertSame('9000.0000', $cost('2026-12-10 07:59:59'));
        $this->assertSame('10000.0000', $cost('2026-12-10 08:00:00'));
        $this->assertSame('10000.0000', $cost('2026-12-11 00:00:00'));
    }

    public function test_the_current_book_reads_variants_modifiers_and_prepared_ingredients_from_the_store(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $oil = $this->ingredient("Yog'", 'l', '21000');
        $onion = $this->ingredient('Piyoz', 'kg', '4000');
        $unpriced = $this->ingredient('Zira', 'kg');
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $this->saveRecipe(RecipeTarget::INGREDIENT, $sauce->id, [[$oil, 1, 'l'], [$onion, 500, 'g']], 0, 2);

        // The dish's recipe serves the variants without their own: Regular (1.000) and a 0.7 portion
        $small = $this->makeVariant($this->product, '30000', ['name' => '0.7', 'batch_consumption' => '0.700']);
        $big = $this->makeVariant($this->product, '70000', ['name' => 'Katta']);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$meat, 100, 'g'], [$sauce, 40, 'ml']]);
        $this->saveRecipe(RecipeTarget::VARIANT, $big->id, [[$meat, 250, 'g']]);

        $weighed = $this->makeVariant($this->makeProduct('Shashlik'), '120000', ['unit' => 'kg', 'quantity_step' => '0.1']);
        $this->saveRecipe(RecipeTarget::VARIANT, $weighed->id, [[$meat, '1.4', 'kg'], [$unpriced, 5, 'g']]);

        $group = $this->makeGroup('G', ['Piyozsiz' => 0, "Qo'shimcha sous" => 3000]);
        $this->saveRecipe(RecipeTarget::MODIFIER, $this->modifier($group, 'Piyozsiz')->id, [[$onion, -20, 'g']]);
        $this->saveRecipe(RecipeTarget::MODIFIER, $this->modifier($group, "Qo'shimcha sous")->id, [[$sauce, 30, 'ml']]);

        $calculator = $this->books()->calculator($this->store->id);

        // Sauce: (21000 + 2000) / 2 = 11500 per litre; the dish: 9500 + 0.04 x 11500 = 9960
        $this->assertSame('11500.0000', $calculator->ingredient($sauce->id)->unitCost());
        $this->assertSame('9960.0000', $calculator->variant($this->variant->id)->unitCost());
        $this->assertSame('6972.0000', $calculator->variant($small->id)->unitCost());
        $this->assertTrue($calculator->variant($small->id)->inherited);
        $this->assertSame('23750.0000', $calculator->variant($big->id)->unitCost());
        $this->assertSame(MenuUnit::KG, $calculator->book()->variant($weighed->id)['unit']);

        // A piece line with both modifiers, twice: 2 x (9960 - 80 + 345)
        $line = $calculator->soldLine($this->variant->id, 2, [['id' => $this->modifier($group, 'Piyozsiz')->id, 'quantity' => 1], ['id' => $this->modifier($group, "Qo'shimcha sous")->id]]);
        $this->assertSame(['ok', '9960.0000', '530.00', '20450.00'], [$line->status->value, $line->unitCost, $line->modifiersCost, $line->costTotal]);

        // The weighed dish lacks a price for one line
        $partial = $calculator->soldLine($weighed->id, '0.350');
        $this->assertSame([CostStatus::PRICE_MISSING, [$unpriced->id], '46550.00'], [$partial->status, $partial->missing, $partial->costTotal]);

        // A deleted variant sold last week is still in the book
        $this->variant->delete();
        $this->assertSame('9960.0000', $this->books()->calculator($this->store->id)->variant($this->variant->id)->unitCost());

        $this->assertTrue($this->books()->storeHasRecipes($this->store->id));
        $other = $this->makeStore('Other');
        $this->assertFalse($this->books()->storeHasRecipes($other->id));
        $this->assertSame([$this->store->id], $this->books()->storesWithRecipes());
        $this->assertFalse($this->books()->current($other->id)->hasRecipes());
    }

    public function test_the_current_book_is_remembered_until_a_price_or_recipe_changes(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']]);
        $books = $this->books();

        $first = $books->current($this->store->id);
        DB::enableQueryLog();
        $this->assertSame($first, $books->current($this->store->id));
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        $this->prices()->set($meat, '100000');
        $this->assertNotSame($first, $books->current($this->store->id));
        $this->assertSame('10000.0000', $books->calculator($this->store->id)->variant($this->variant->id)->unitCost());

        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 200, 'g']], 1);
        $this->assertSame('20000.0000', $books->calculator($this->store->id)->variant($this->variant->id)->unitCost());
    }

    public function test_the_recipe_view_shows_line_costs_now_and_what_each_version_cost_then(): void
    {
        $view = app(\App\Domain\Pos\Costing\RecipeView::class);
        $empty = $view->show($this->store->id, RecipeTarget::VARIANT, $this->variant->id);
        $this->assertSame(['variant', $this->variant->id, 'Cheeseburger (Regular)', 'piece', false, null, null, []], array_values($empty));

        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));
        $meat = $this->ingredient("Go'sht", 'kg', '90000');
        $zira = $this->ingredient('Zira', 'kg');
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']]);
        $this->travelTo(Carbon::parse('2026-12-05 08:00:00'));
        $this->prices()->set($meat, '100000');
        $this->travelTo(Carbon::parse('2026-12-07 08:00:00'));
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 150, 'g', 10], [$zira, 2, 'g']], 1, 1, 'kattaroq');
        $this->travelTo(Carbon::parse('2026-12-09 08:00:00'));
        $this->prices()->set($meat, '120000');

        $shown = $view->show($this->store->id, RecipeTarget::VARIANT, $this->variant->id);
        $recipe = $shown['recipe'];
        $this->assertSame([2, '1.000', 'piece', 'manual', 'kattaroq', '20000.0000', 'price_missing', [$zira->id]], [$recipe['version_no'], $recipe['yield_quantity'], $recipe['yield_unit'], $recipe['source'], $recipe['note'], $recipe['unit_cost'], $recipe['status'], $recipe['missing']]);
        $this->assertSame([
            'name' => "Go'sht", 'base_unit' => 'kg', 'kind' => 'raw', 'archived' => false,
            'ingredient_id' => $meat->id, 'quantity' => '150.000', 'unit' => 'g', 'loss_percent' => '10.00',
            'gross_quantity' => '166.667', 'unit_price' => '120000.0000', 'cost' => '20000.00', 'price_missing' => false,
        ], $recipe['lines'][0]);
        $this->assertSame([null, null, true], [$recipe['lines'][1]['unit_price'], $recipe['lines'][1]['cost'], $recipe['lines'][1]['price_missing']]);
        // Each version at the prices of its first moment: v2 at 100 000 (16 666.67), v1 at 90 000
        $this->assertSame(
            [[2, '16666.6667', 'price_missing', null, 'kattaroq'], [1, '9000.0000', 'ok', Carbon::parse('2026-12-07 08:00:00')->toJSON(), null]],
            array_map(fn (array $version) => [$version['version_no'], $version['unit_cost_then'], $version['status_then'], $version['valid_to'], $version['note']], $shown['versions']),
        );
        $this->assertSame($this->owner->name, $shown['versions'][0]['author']);

        // A variant without its own recipe shows what it costs through its dish
        $small = $this->makeVariant($this->product, '30000', ['name' => '0.7', 'batch_consumption' => '0.700']);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$meat, 100, 'g']]);
        $through = $view->show($this->store->id, RecipeTarget::VARIANT, $small->id);
        $this->assertNull($through['recipe']);
        $this->assertSame(['product_id' => $this->product->id, 'version_no' => 1, 'batch_consumption' => '0.700', 'unit_cost' => '8400.0000', 'status' => 'ok', 'missing' => []], $through['inherited']);

        $this->assertRefused('target_not_found', 404, fn () => $view->show($this->makeStore('Other')->id, RecipeTarget::VARIANT, $this->variant->id));
    }
}
