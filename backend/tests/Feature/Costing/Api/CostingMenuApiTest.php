<?php

namespace Tests\Feature\Costing\Api;

use App\Enums\RecipeTarget;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Combo;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A1: GET /owner/costing/menu (the margin table) and POST /owner/costing/menu/what-if ("Nima bo'lsa").
 */
class CostingMenuApiTest extends TestCase
{
    use RefreshDatabase;
    use CostingApiFixtures;

    private Ingredient $meat;

    private Ingredient $rice;

    private Product $lavash;

    private ProductVariant $small;

    private ProductVariant $large;

    private ProductVariant $steak;

    private ProductVariant $osh;

    private ProductVariant $water;

    private Category $drinks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->drinks = Category::create(['name' => 'Ichimliklar', 'slug' => 'ichimlik-' . Str::random(5), 'is_active' => true]);

        // Cheeseburger 50 000: its own variant recipe, 150 g of meat = 14 250
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 150, 'g']]);
        // Lavash: one dish recipe (100 g = 9 500) shared by two variants at different prices
        $this->lavash = $this->makeProduct('Lavash');
        $this->small = $this->makeVariant($this->lavash, '30000', ['name' => 'Kichik']);
        $this->large = $this->makeVariant($this->lavash, '40000', ['name' => 'Katta']);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->lavash->id, [[$this->meat, 100, 'g']]);
        // Steak 10 000 with 200 g of meat = 19 000: sold at a loss
        $this->steak = $this->makeVariant($this->makeProduct('Steak'), '10000', ['name' => 'Porsiya']);
        $this->saveRecipe(RecipeTarget::VARIANT, $this->steak->id, [[$this->meat, 200, 'g']]);
        // Osh: rice has no price yet
        $this->osh = $this->makeVariant($this->makeProduct('Osh'), '35000', ['name' => 'Porsiya']);
        $this->saveRecipe(RecipeTarget::VARIANT, $this->osh->id, [[$this->meat, 100, 'g'], [$this->rice, 150, 'g']]);
        // Water: no recipe
        $this->water = $this->makeVariant($this->makeProduct('Suv', ['category_id' => $this->drinks->id]), '3000', ['name' => '0.5 l']);
    }

    /**
     * @return array<string, mixed>
     */
    private function menu(string $query = ''): array
    {
        return $this->costing('GET', '/menu' . $query)->assertOk()->json('data');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function byVariant(array $rows): array
    {
        return array_column($rows, null, 'variant_id');
    }

    public function test_the_table_shows_every_dish_on_sale_with_its_figures(): void
    {
        // Not on sale, deleted, or a combo: no row
        $this->makeVariant($this->makeProduct('Yashirin', ['status' => 'inactive']), '9000');
        $this->makeVariant($this->lavash, '50000', ['name' => 'Eski', 'is_active' => false]);
        $this->makeVariant($this->lavash, '60000', ['name' => "O'chirilgan"])->delete();
        $combo = $this->makeProduct('Kombo');
        $this->makeVariant($combo, '45000');
        Combo::create(['store_id' => $this->store->id, 'product_id' => $combo->id, 'is_active' => true]);
        // Another store's dish with a recipe
        $other = $this->makeStore('Other Store');
        $theirs = Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona taom', 'slug' => 'begona-' . Str::random(5), 'status' => 'active']);
        $theirVariant = $this->makeVariant($theirs, '77000');
        $theirMeat = $this->ingredient("Begona go'sht", 'kg', '77777', 'raw', $other);
        $this->recipes()->save($other->id, RecipeTarget::VARIANT, $theirVariant->id, ['lines' => [['ingredient_id' => $theirMeat->id, 'quantity' => 100, 'unit' => 'g']]], 0);

        $menu = $this->menu();
        $this->assertSame(['rows', 'modifiers', 'summary', 'missing_ingredients', 'generated_at'], array_keys($menu));
        $rows = $this->byVariant($menu['rows']);
        $this->assertEqualsCanonicalizing([$this->variant->id, $this->small->id, $this->large->id, $this->steak->id, $this->osh->id, $this->water->id], array_keys($rows));

        $burger = $rows[$this->variant->id];
        $this->assertSame([
            'product_id', 'product_name', 'category_id', 'category_name', 'variant_id', 'variant_name', 'unit', 'price', 'status', 'unit_cost',
            'food_cost_percent', 'margin', 'margin_percent', 'loss_making', 'missing', 'inherited', 'recipe_target', 'recipe_target_id', 'version_no', 'shared_recipe_warning',
        ], array_keys($burger));
        $this->assertSame(
            ['Cheeseburger', 'Burgers', 'Regular', 'piece', '50000.00', 'ok', '14250.00', '28.5', '35750.00', '71.5', false, [], false, 'variant', $this->variant->id, 1, false],
            array_values(array_diff_key($burger, array_flip(['product_id', 'category_id', 'variant_id']))),
        );

        // Two variants of one dish recipe: both inherit, and their different prices are flagged
        $this->assertSame(['ok', '9500.00', '31.7', '20500.00', true, 'product', $this->lavash->id, true], [$rows[$this->small->id]['status'], $rows[$this->small->id]['unit_cost'], $rows[$this->small->id]['food_cost_percent'], $rows[$this->small->id]['margin'], $rows[$this->small->id]['inherited'], $rows[$this->small->id]['recipe_target'], $rows[$this->small->id]['recipe_target_id'], $rows[$this->small->id]['shared_recipe_warning']]);
        $this->assertSame(['23.8', '30500.00', '76.3', true], [$rows[$this->large->id]['food_cost_percent'], $rows[$this->large->id]['margin'], $rows[$this->large->id]['margin_percent'], $rows[$this->large->id]['shared_recipe_warning']]);

        $this->assertSame(['ok', '19000.00', '190.0', '-9000.00', '-90.0', true], [$rows[$this->steak->id]['status'], $rows[$this->steak->id]['unit_cost'], $rows[$this->steak->id]['food_cost_percent'], $rows[$this->steak->id]['margin'], $rows[$this->steak->id]['margin_percent'], $rows[$this->steak->id]['loss_making']]);
        // A recipe with an unpriced line: no figure is shown as the dish's cost
        $this->assertSame(['price_missing', null, null, null, null, false, [$this->rice->id], 'variant'], [$rows[$this->osh->id]['status'], $rows[$this->osh->id]['unit_cost'], $rows[$this->osh->id]['food_cost_percent'], $rows[$this->osh->id]['margin'], $rows[$this->osh->id]['margin_percent'], $rows[$this->osh->id]['loss_making'], $rows[$this->osh->id]['missing'], $rows[$this->osh->id]['recipe_target']]);
        $this->assertSame(['no_recipe', null, null, null, null, '3000.00', 'Ichimliklar'], [$rows[$this->water->id]['status'], $rows[$this->water->id]['unit_cost'], $rows[$this->water->id]['recipe_target'], $rows[$this->water->id]['recipe_target_id'], $rows[$this->water->id]['version_no'], $rows[$this->water->id]['price'], $rows[$this->water->id]['category_name']]);

        // (28.5 + 31.7 + 23.8 + 190.0) / 4 = 68.5
        $this->assertSame(['dishes' => 6, 'with_recipe' => 5, 'no_recipe' => 1, 'price_missing' => 1, 'loss_making' => 1, 'avg_food_cost_percent' => '68.5'], $menu['summary']);
        $this->assertSame([['id' => $this->rice->id, 'name' => 'Guruch']], $menu['missing_ingredients']);
        $this->assertSame([], $menu['modifiers']);
        $this->assertStringNotContainsString('Begona', (string) json_encode($menu, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_modifier_with_a_recipe_is_listed_with_what_one_take_costs(): void
    {
        $group = $this->makeGroup("Qo'shimchalar", ["Qo'shimcha go'sht" => 12000, 'Piyozsiz' => 0, 'Achchiq' => 1000]);
        $extra = $this->modifier($group, "Qo'shimcha go'sht");
        $without = $this->modifier($group, 'Piyozsiz');
        $this->saveRecipe(RecipeTarget::MODIFIER, $extra->id, [[$this->meat, 50, 'g']]);
        $this->saveRecipe(RecipeTarget::MODIFIER, $without->id, [[$this->meat, -20, 'g']]);

        $modifiers = array_column($this->menu()['modifiers'], null, 'modifier_id');
        $this->assertEqualsCanonicalizing([$extra->id, $without->id], array_keys($modifiers));
        $this->assertSame(
            ['modifier_id' => $extra->id, 'name' => "Qo'shimcha go'sht", 'group_id' => $group->id, 'group_name' => "Qo'shimchalar", 'price_delta' => '12000.00', 'status' => 'ok', 'unit_cost' => '4750.00', 'margin' => '7250.00', 'missing' => [], 'version_no' => 1],
            $modifiers[$extra->id],
        );
        $this->assertSame(['-1900.00', '1900.00'], [$modifiers[$without->id]['unit_cost'], $modifiers[$without->id]['margin']]);
    }

    public function test_the_rows_are_filtered_and_sorted_and_the_summary_stays_the_stores(): void
    {
        $ids = fn (string $query) => array_column($this->menu($query)['rows'], 'variant_id');

        $this->assertEqualsCanonicalizing([$this->water->id], $ids('?status=no_recipe'));
        $this->assertEqualsCanonicalizing([$this->osh->id], $ids('?status=price_missing'));
        $this->assertEqualsCanonicalizing([$this->steak->id], $ids('?status=loss'));
        $this->assertEqualsCanonicalizing([$this->variant->id, $this->small->id, $this->large->id, $this->steak->id], $ids('?status=ok'));
        $this->assertSame([$this->water->id], $ids("?category_id={$this->drinks->id}"));
        $this->assertSame([], $ids("?category_id={$this->drinks->id}&status=ok"));
        $this->assertSame(6, $this->menu('?status=loss')['summary']['dishes']);

        // Rows without the figure come last, whatever the direction
        $this->assertSame([$this->steak->id, $this->small->id, $this->variant->id, $this->large->id, $this->osh->id, $this->water->id], $ids('?sort=food_cost_percent'));
        $this->assertSame([$this->large->id, $this->variant->id, $this->small->id, $this->steak->id], array_slice($ids('?sort=food_cost_percent&direction=asc'), 0, 4));
        $this->assertSame([$this->steak->id, $this->small->id], array_slice($ids('?sort=margin&direction=asc'), 0, 2));
        $this->assertSame($this->variant->id, $ids('?sort=price')[0]);
        $this->assertSame(array_reverse($ids('')), $ids('?direction=desc'));

        $this->costing('GET', '/menu?status=cheap')->assertStatus(422)->assertJsonValidationErrors('status');
        $this->costing('GET', '/menu?sort=profit')->assertStatus(422)->assertJsonValidationErrors('sort');
    }

    public function test_a_price_or_recipe_write_shows_in_the_cached_table_at_once(): void
    {
        $first = $this->menu();
        $this->assertSame($first['generated_at'], $this->menu()['generated_at'], 'remembered');

        $this->travel(3)->seconds();
        $this->costing('PUT', "/ingredients/{$this->rice->id}/price", ['price' => '14000'])->assertOk();
        $second = $this->menu();
        $this->assertNotSame($first['generated_at'], $second['generated_at']);
        // 100 g meat 9 500 + 150 g rice 2 100
        $this->assertSame(['ok', '11600.00'], [$this->byVariant($second['rows'])[$this->osh->id]['status'], $this->byVariant($second['rows'])[$this->osh->id]['unit_cost']]);
        $this->assertSame(0, $second['summary']['price_missing']);

        $this->costing('PUT', "/recipes/variant/{$this->water->id}", ['expected_version' => 0, 'lines' => [['ingredient_id' => $this->rice->id, 'quantity' => 10, 'unit' => 'g']]])->assertOk();
        $this->assertSame('140.00', $this->byVariant($this->menu()['rows'])[$this->water->id]['unit_cost']);
        $this->costing('DELETE', "/recipes/variant/{$this->water->id}?expected_version=1")->assertOk();
        $this->assertSame('no_recipe', $this->byVariant($this->menu()['rows'])[$this->water->id]['status']);
    }

    public function test_what_if_shows_the_table_at_other_prices_and_stores_nothing(): void
    {
        $prices = IngredientPrice::count();
        $audits = AuditLog::count();

        $result = $this->costing('POST', '/menu/what-if', ['prices' => [
            ['ingredient_id' => $this->meat->id, 'price' => '110000'],
            ['ingredient_id' => $this->rice->id, 'price' => '14000'],
        ]])->assertOk()->json('data');

        $this->assertSame(['prices', 'rows', 'modifiers', 'summary'], array_keys($result));
        $this->assertSame([
            ['ingredient_id' => $this->meat->id, 'name' => "Go'sht", 'base_unit' => 'kg', 'price_now' => '95000.0000', 'price_if' => '110000.0000'],
            ['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'price_now' => null, 'price_if' => '14000.0000'],
        ], $result['prices']);

        $rows = $this->byVariant($result['rows']);
        $burger = $rows[$this->variant->id];
        $this->assertSame([
            'product_id', 'product_name', 'category_id', 'category_name', 'variant_id', 'variant_name', 'unit', 'price', 'inherited', 'recipe_target', 'recipe_target_id', 'version_no',
            'status_now', 'status_if', 'unit_cost_now', 'unit_cost_if', 'food_cost_percent_now', 'food_cost_percent_if', 'margin_now', 'margin_if', 'margin_percent_now', 'margin_percent_if', 'delta', 'affected',
        ], array_keys($burger));
        // 150 g: 14 250 -> 16 500
        $this->assertSame(['ok', 'ok', '14250.00', '16500.00', '28.5', '33.0', '35750.00', '33500.00', '71.5', '67.0', '2250.00', true], array_slice(array_values($burger), 12));
        // Osh becomes computable: 100 g meat 11 000 + 150 g rice 2 100
        $this->assertSame(['price_missing', 'ok', null, '13100.00', null, true], [$rows[$this->osh->id]['status_now'], $rows[$this->osh->id]['status_if'], $rows[$this->osh->id]['unit_cost_now'], $rows[$this->osh->id]['unit_cost_if'], $rows[$this->osh->id]['delta'], $rows[$this->osh->id]['affected']]);
        $this->assertSame(['no_recipe', 'no_recipe', null, false], [$rows[$this->water->id]['status_now'], $rows[$this->water->id]['status_if'], $rows[$this->water->id]['delta'], $rows[$this->water->id]['affected']]);
        $this->assertSame('3000.00', $rows[$this->steak->id]['delta']);

        $this->assertSame(5, $result['summary']['affected']);
        $this->assertSame(1, $result['summary']['now']['price_missing']);
        $this->assertSame(0, $result['summary']['if']['price_missing']);
        $this->assertSame('68.5', $result['summary']['now']['avg_food_cost_percent']);

        // Nothing was stored, nothing audited, and the real table is what it was
        $this->assertSame([$prices, $audits], [IngredientPrice::count(), AuditLog::count()]);
        $this->assertSame('14250.00', $this->byVariant($this->menu()['rows'])[$this->variant->id]['unit_cost']);
    }

    public function test_what_if_takes_only_the_stores_own_raw_ingredients(): void
    {
        $foreign = $this->ingredient('Begona', 'kg', '1', 'raw', $this->makeStore('Other Store'));
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $unitless = $this->ingredient('Ziravor', null);
        $ask = fn (array $prices) => $this->costing('POST', '/menu/what-if', ['prices' => $prices]);

        $ask([['ingredient_id' => $foreign->id, 'price' => '5']])->assertStatus(422)->assertJsonValidationErrors('prices.0.ingredient_id');
        $ask([['ingredient_id' => $this->meat->id, 'price' => '5'], ['ingredient_id' => $sauce->id, 'price' => '5']])->assertStatus(422)->assertJsonValidationErrors('prices.1.ingredient_id');
        $ask([['ingredient_id' => $unitless->id, 'price' => '5']])->assertStatus(422)->assertJsonValidationErrors('prices.0.ingredient_id');
        $ask([['ingredient_id' => $this->meat->id, 'price' => '5'], ['ingredient_id' => $this->meat->id, 'price' => '6']])->assertStatus(422)->assertJsonValidationErrors('prices.1.ingredient_id');
        $ask([['ingredient_id' => $this->meat->id, 'price' => '-5']])->assertStatus(422)->assertJsonValidationErrors('prices.0.price');
        $ask([['ingredient_id' => $this->meat->id, 'price' => '1.23456']])->assertStatus(422)->assertJsonValidationErrors('prices.0.price');
        $ask([])->assertStatus(422)->assertJsonValidationErrors('prices');
        $ask(array_fill(0, 21, ['ingredient_id' => $this->meat->id, 'price' => '5']))->assertStatus(422)->assertJsonValidationErrors('prices');
    }
}
