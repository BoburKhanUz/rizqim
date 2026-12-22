<?php

namespace Tests\Feature\Costing\Api;

use App\Domain\Pos\Banquet\Ops\BanquetOpsSettings;
use App\Enums\RecipeTarget;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A1: /owner/costing/recipes: the recipe of a dish, a variant, a modifier or a prepared ingredient as versions, the
 * copy, and the import from the osh calculator's norms.
 */
class RecipeApiTest extends TestCase
{
    use RefreshDatabase;
    use CostingApiFixtures;

    private Ingredient $meat;

    private Ingredient $bun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->bun = $this->ingredient('Bulochka', 'piece', '2500');
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $extra
     */
    private function putRecipe(string $target, int $id, array $lines, int $expected = 0, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->costing('PUT', "/recipes/{$target}/{$id}", ['expected_version' => $expected, 'lines' => $lines] + $extra);
    }

    public function test_a_recipe_is_saved_and_read_with_each_lines_cost(): void
    {
        $this->costing('GET', "/recipes/variant/{$this->variant->id}")->assertOk()
            ->assertJsonPath('data.recipe', null)->assertJsonPath('data.inherited', null)->assertJsonPath('data.versions', [])
            ->assertJsonPath('data.target', 'variant')->assertJsonPath('data.target_id', $this->variant->id)->assertJsonPath('data.yield_unit', 'piece');

        $saved = $this->putRecipe('variant', $this->variant->id, [
            ['ingredient_id' => $this->meat->id, 'quantity' => 150, 'unit' => 'g', 'loss_percent' => 15],
            ['ingredient_id' => $this->bun->id, 'quantity' => '1', 'unit' => 'piece'],
        ], 0, ['note' => 'Birinchi'])->assertOk()->assertJsonPath('data.saved', true)->json('data');

        $this->assertSame(['saved', 'target', 'target_id', 'name', 'yield_unit', 'yield_in_batch_units', 'recipe', 'inherited', 'versions'], array_keys($saved));
        $recipe = $saved['recipe'];
        // 150 g / 0.85 = 176.471 g x 95 000 = 16 764.71; + 2 500
        $this->assertSame([1, '1.000', 'piece', 'manual', 'Birinchi', '19264.7059', 'ok', []], [$recipe['version_no'], $recipe['yield_quantity'], $recipe['yield_unit'], $recipe['source'], $recipe['note'], $recipe['unit_cost'], $recipe['status'], $recipe['missing']]);
        $this->assertSame(
            ['name' => "Go'sht", 'base_unit' => 'kg', 'kind' => 'raw', 'archived' => false, 'ingredient_id' => $this->meat->id, 'quantity' => '150.000', 'unit' => 'g', 'loss_percent' => '15.00', 'gross_quantity' => '176.471', 'unit_price' => '95000.0000', 'cost' => '16764.71', 'price_missing' => false],
            $recipe['lines'][0],
        );
        $this->assertSame('2500.00', $recipe['lines'][1]['cost']);
        $this->assertSame([1], array_column($saved['versions'], 'version_no'));
        $this->assertSame(['19264.7059', 'ok', $this->owner->name], [$saved['versions'][0]['unit_cost_then'], $saved['versions'][0]['status_then'], $saved['versions'][0]['author']]);

        $audit = AuditLog::where('store_id', $this->store->id)->where('action', 'recipe.saved')->sole();
        $this->assertSame($this->owner->id, (int) $audit->user_id);
        $this->assertSame(1, $audit->after['version_no']);

        $this->assertSame($recipe, $this->costing('GET', "/recipes/variant/{$this->variant->id}")->assertOk()->json('data.recipe'));
    }

    public function test_every_save_is_a_new_version_and_the_expected_version_guards_it(): void
    {
        $line = fn (int $grams) => [['ingredient_id' => $this->meat->id, 'quantity' => $grams, 'unit' => 'g']];
        $this->putRecipe('product', $this->product->id, $line(100))->assertOk()->assertJsonPath('data.recipe.version_no', 1);

        // The same form again: nothing written
        $this->putRecipe('product', $this->product->id, $line(100), 1)->assertOk()->assertJsonPath('data.saved', false)->assertJsonPath('data.recipe.version_no', 1);
        // A stale form: 409 with the version in force
        $this->putRecipe('product', $this->product->id, $line(120), 0)->assertStatus(409)->assertJsonPath('data.reason', 'version_conflict')->assertJsonPath('data.version', 1);

        $this->travel(5)->seconds();
        $this->putRecipe('product', $this->product->id, $line(120), 1)->assertOk()->assertJsonPath('data.saved', true)
            ->assertJsonPath('data.recipe.version_no', 2)->assertJsonPath('data.recipe.unit_cost', '11400.0000')
            ->assertJsonPath('data.versions.0.version_no', 2)->assertJsonPath('data.versions.1.version_no', 1)
            ->assertJsonPath('data.versions.1.unit_cost_then', '9500.0000');

        $versions = Recipe::where('product_id', $this->product->id)->orderBy('version_no')->get();
        $this->assertCount(2, $versions);
        $this->assertTrue($versions[0]->valid_to->equalTo($versions[1]->valid_from));
        $this->assertNull($versions[1]->valid_to);
        $this->assertCount(1, $this->costing('GET', "/recipes/product/{$this->product->id}?versions=1")->json('data.versions'));

        // The variant has no recipe of its own: it costs what the dish's recipe gives x batch_consumption
        $this->variant->update(['batch_consumption' => '0.700']);
        $this->costing('GET', "/recipes/variant/{$this->variant->id}")->assertOk()->assertJsonPath('data.recipe', null)
            ->assertJsonPath('data.inherited.product_id', $this->product->id)->assertJsonPath('data.inherited.version_no', 2)
            ->assertJsonPath('data.inherited.batch_consumption', '0.700')->assertJsonPath('data.inherited.unit_cost', '7980.0000');
    }

    public function test_the_rules_of_a_recipe_answer_422_on_the_field(): void
    {
        $oil = $this->ingredient("Yog'", 'l', '18000');
        $unitless = $this->ingredient('Ziravor', null);
        $foreign = $this->ingredient('Begona', 'kg', '1', 'raw', $this->makeStore('Other Store'));
        $ok = ['ingredient_id' => $this->meat->id, 'quantity' => 100, 'unit' => 'g'];
        $id = $this->product->id;

        $this->putRecipe('product', $id, [])->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->costing('PUT', "/recipes/product/{$id}", ['lines' => [$ok]])->assertStatus(422)->assertJsonValidationErrors('expected_version');
        $this->putRecipe('product', $id, [['ingredient_id' => $oil->id, 'quantity' => 10, 'unit' => 'g']])->assertStatus(422)->assertJsonValidationErrors('lines.0.unit');
        $this->putRecipe('product', $id, [['ingredient_id' => $oil->id, 'quantity' => 10, 'unit' => 'spoon']])->assertStatus(422)->assertJsonValidationErrors('lines.0.unit');
        $this->putRecipe('product', $id, [$ok, ['ingredient_id' => $this->meat->id, 'quantity' => 5, 'unit' => 'g']])->assertStatus(422)->assertJsonValidationErrors('lines.1.ingredient_id');
        $this->putRecipe('product', $id, [['ingredient_id' => $foreign->id, 'quantity' => 5, 'unit' => 'g']])->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
        $this->putRecipe('product', $id, [['ingredient_id' => $unitless->id, 'quantity' => 5, 'unit' => 'g']])->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
        $this->putRecipe('product', $id, [['ingredient_id' => $this->meat->id, 'quantity' => 0, 'unit' => 'g']])->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');
        $this->putRecipe('product', $id, [['ingredient_id' => $this->meat->id, 'quantity' => '1.2345', 'unit' => 'g']])->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');
        $this->putRecipe('product', $id, [['ingredient_id' => $this->meat->id, 'quantity' => -20, 'unit' => 'g']])->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');
        $this->putRecipe('product', $id, [$ok + ['loss_percent' => 96]])->assertStatus(422)->assertJsonValidationErrors('lines.0.loss_percent');
        $this->putRecipe('product', $id, [$ok], 0, ['yield_quantity' => 0])->assertStatus(422)->assertJsonValidationErrors('yield_quantity');
        $this->assertSame(0, Recipe::count());

        // A modifier's recipe may take something away
        $group = $this->makeGroup('Tanlov', ['Piyozsiz' => 0]);
        $this->putRecipe('modifier', $this->modifier($group, 'Piyozsiz')->id, [['ingredient_id' => $this->meat->id, 'quantity' => -20, 'unit' => 'g']])
            ->assertOk()->assertJsonPath('data.recipe.unit_cost', '-1900.0000')->assertJsonPath('data.yield_unit', 'piece');

        // A recipe of an ingredient: prepared only, raw lines only
        $this->putRecipe('ingredient', $this->meat->id, [['ingredient_id' => $oil->id, 'quantity' => 1, 'unit' => 'l']])->assertStatus(422)->assertJsonValidationErrors('target');
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $base = $this->ingredient('Asos', 'l', null, 'prepared');
        $this->putRecipe('ingredient', $sauce->id, [['ingredient_id' => $base->id, 'quantity' => 1, 'unit' => 'l']])->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
        // 3 l of sauce from 2 l of oil: 12 000 a litre, and a dish that takes 50 ml of it
        $this->putRecipe('ingredient', $sauce->id, [['ingredient_id' => $oil->id, 'quantity' => 2, 'unit' => 'l']], 0, ['yield_quantity' => 3])
            ->assertOk()->assertJsonPath('data.recipe.unit_cost', '12000.0000')->assertJsonPath('data.recipe.yield_unit', 'l');
        $this->putRecipe('product', $id, [['ingredient_id' => $sauce->id, 'quantity' => 50, 'unit' => 'ml']])->assertOk()
            ->assertJsonPath('data.recipe.unit_cost', '600.0000')->assertJsonPath('data.recipe.lines.0.kind', 'prepared');
    }

    public function test_a_recipe_without_a_price_is_shown_as_incomplete(): void
    {
        $rice = $this->ingredient('Guruch', 'kg');
        $this->putRecipe('product', $this->product->id, [
            ['ingredient_id' => $this->meat->id, 'quantity' => 100, 'unit' => 'g'],
            ['ingredient_id' => $rice->id, 'quantity' => 200, 'unit' => 'g'],
        ])->assertOk()->assertJsonPath('data.recipe.status', 'price_missing')->assertJsonPath('data.recipe.missing', [$rice->id])
            ->assertJsonPath('data.recipe.lines.1.price_missing', true)->assertJsonPath('data.recipe.lines.1.cost', null);
    }

    public function test_a_recipe_is_removed_with_the_version_the_caller_saw(): void
    {
        $this->putRecipe('product', $this->product->id, [['ingredient_id' => $this->meat->id, 'quantity' => 100, 'unit' => 'g']])->assertOk();

        $this->costing('DELETE', "/recipes/product/{$this->product->id}")->assertStatus(422)->assertJsonValidationErrors('expected_version');
        $this->costing('DELETE', "/recipes/product/{$this->product->id}?expected_version=7")->assertStatus(409)->assertJsonPath('data.reason', 'version_conflict')->assertJsonPath('data.version', 1);
        $this->costing('DELETE', "/recipes/product/{$this->product->id}?expected_version=1")->assertOk()
            ->assertJsonPath('data.recipe', null)->assertJsonPath('data.versions.0.version_no', 1);
        $this->assertNotNull(Recipe::where('product_id', $this->product->id)->sole()->valid_to);
        $this->assertSame(1, AuditLog::where('store_id', $this->store->id)->where('action', 'recipe.removed')->count());
        $this->costing('DELETE', "/recipes/product/{$this->product->id}?expected_version=1")->assertNotFound()->assertJsonPath('data.reason', 'recipe_not_found');

        // The next save starts from "no recipe" and continues the numbering
        $this->putRecipe('product', $this->product->id, [['ingredient_id' => $this->meat->id, 'quantity' => 90, 'unit' => 'g']])->assertOk()->assertJsonPath('data.recipe.version_no', 2);
    }

    public function test_a_recipe_is_copied_to_other_dishes(): void
    {
        $this->putRecipe('product', $this->product->id, [['ingredient_id' => $this->meat->id, 'quantity' => 100, 'unit' => 'g']], 0, ['yield_quantity' => 2])->assertOk();
        $double = $this->makeProduct('Double burger');
        $busy = $this->makeProduct('Chicken burger');
        $this->putRecipe('product', $busy->id, [['ingredient_id' => $this->bun->id, 'quantity' => 1, 'unit' => 'piece']])->assertOk();
        $theirs = \App\Models\Product::create(['store_id' => $this->makeStore('Other Store')->id, 'category_id' => $this->product->category_id, 'name' => 'Begona', 'slug' => 'begona-x', 'status' => 'active']);

        $from = ['target' => 'product', 'id' => $this->product->id];
        // Another store's target (or an unknown one) refuses the whole request: nothing is copied
        $this->costing('POST', '/recipes/copy', ['from' => $from, 'to' => [
            ['target' => 'product', 'id' => $double->id],
            ['target' => 'product', 'id' => $theirs->id],
            ['target' => 'modifier', 'id' => 999999],
        ]])->assertStatus(422)->assertJsonValidationErrors(['to.1.id', 'to.2.id'])->assertJsonMissingValidationErrors('to.0.id');
        $this->assertSame(0, Recipe::where('product_id', $double->id)->count());

        $result = $this->costing('POST', '/recipes/copy', ['from' => $from, 'to' => [
            ['target' => 'product', 'id' => $double->id],
            ['target' => 'product', 'id' => $busy->id],
            ['target' => 'product', 'id' => $this->product->id],
        ]])->assertOk()->json('data');
        $this->assertSame([['target' => 'product', 'id' => $double->id, 'version_no' => 1]], $result['copied']);
        $this->assertSame(['has_recipe', 'same'], array_column($result['skipped'], 'reason'));
        $this->costing('GET', "/recipes/product/{$double->id}")->assertJsonPath('data.recipe.source', 'copy')->assertJsonPath('data.recipe.yield_quantity', '2.000')->assertJsonPath('data.recipe.unit_cost', '4750.0000');
        $this->assertSame(0, Recipe::where('product_id', $theirs->id)->count());

        $this->costing('POST', '/recipes/copy', ['from' => $from, 'to' => [['target' => 'product', 'id' => $busy->id]], 'replace' => true])
            ->assertOk()->assertJsonPath('data.copied.0.version_no', 2);
        $this->assertSame(2, AuditLog::where('store_id', $this->store->id)->where('action', 'recipe.copied')->count());

        $this->costing('POST', '/recipes/copy', ['from' => ['target' => 'product', 'id' => $theirs->id], 'to' => [['target' => 'product', 'id' => $double->id]]])->assertNotFound()->assertJsonPath('data.reason', 'target_not_found');
        $this->costing('POST', '/recipes/copy', ['from' => ['target' => 'variant', 'id' => $this->variant->id], 'to' => [['target' => 'product', 'id' => $double->id]]])->assertNotFound()->assertJsonPath('data.reason', 'recipe_not_found');
        $this->costing('POST', '/recipes/copy', ['from' => ['target' => 'dish', 'id' => 1], 'to' => []])->assertStatus(422)->assertJsonValidationErrors(['from.target', 'to']);
        $this->costing('POST', '/recipes/copy', ['from' => $from, 'to' => array_fill(0, 51, ['target' => 'product', 'id' => $double->id])])->assertStatus(422)->assertJsonValidationErrors('to');
    }

    public function test_osh_norms_become_a_recipe_and_the_calculator_stays_as_it_was(): void
    {
        $settings = app(BanquetOpsSettings::class);
        $settings->update($this->store->id, ['osh' => ['persons_per_kg' => '8', 'ingredients' => [
            ['key' => 'rice', 'name' => 'Guruch', 'unit' => 'kg', 'per_kg' => '1'],
            ['key' => 'meat', 'name' => "go'sht", 'unit' => 'kg', 'per_kg' => '0.8'],
            ['key' => 'egg', 'name' => 'Tuxum', 'unit' => 'dona', 'per_kg' => '4'],
        ], 'kazans' => [50], 'product_ids' => [$this->product->id]]], null, $this->owner);
        $before = $settings->of($this->store->id);

        $preview = $this->costing('POST', '/recipes/import-osh/preview', ['product_id' => $this->product->id])->assertOk()
            ->assertJsonPath('data.in_calculator', true)->assertJsonPath('data.yield_quantity', '8.000')->assertJsonPath('data.yield_unit', 'piece')
            ->assertJsonPath('data.yield_missing', false)->assertJsonPath('data.current_version', 0)->json('data');
        $lines = collect($preview['lines'])->keyBy('name');
        $this->assertSame([null, false], [$lines['Guruch']['ingredient_id'], $lines['Guruch']['exists']]);
        $this->assertSame([$this->meat->id, true, '0.800', 'kg'], [$lines["go'sht"]['ingredient_id'], $lines["go'sht"]['exists'], $lines["go'sht"]['quantity'], $lines["go'sht"]['unit']]);
        $this->assertSame('piece', $lines['Tuxum']['unit']);
        $this->assertSame(0, Recipe::count());
        $this->assertNull(Ingredient::where('name', 'Guruch')->first());

        $this->costing('POST', '/recipes/import-osh', ['product_id' => $this->product->id, 'expected_version' => 3])->assertStatus(409)->assertJsonPath('data.reason', 'version_conflict');
        $this->costing('POST', '/recipes/import-osh', ['product_id' => $this->product->id, 'expected_version' => 0, 'yield_quantity' => 10])
            ->assertOk()->assertJsonPath('data.saved', true)->assertJsonPath('data.target', 'product')
            ->assertJsonPath('data.recipe.source', 'osh_calculator')->assertJsonPath('data.recipe.yield_quantity', '10.000')
            // Rice and eggs have no price yet
            ->assertJsonPath('data.recipe.status', 'price_missing')->assertJsonCount(3, 'data.recipe.lines');
        $this->assertSame('kg', Ingredient::where('store_id', $this->store->id)->where('name', 'Guruch')->sole()->base_unit->value);
        $this->assertSame($before, $settings->of($this->store->id));
        $this->assertSame(1, AuditLog::where('store_id', $this->store->id)->where('action', 'recipe.saved')->count());

        $this->costing('POST', '/recipes/import-osh/preview', ['product_id' => 999999])->assertNotFound()->assertJsonPath('data.reason', 'target_not_found');
        $this->costing('POST', '/recipes/import-osh', ['expected_version' => 0])->assertStatus(422)->assertJsonValidationErrors('product_id');
    }

    public function test_the_picker_lists_what_a_recipe_can_be_written_for(): void
    {
        $lavash = $this->makeProduct('Lavash', ['status' => 'inactive']);
        $small = $this->makeVariant($lavash, '30000', ['name' => 'Kichik']);
        $large = $this->makeVariant($lavash, '40000', ['name' => 'Katta']);
        $this->makeVariant($lavash, '50000', ['name' => "O'chirilgan"])->delete();
        $this->makeProduct("O'chirilgan taom")->delete();
        $group = $this->makeGroup('Tanlov', ['Piyozsiz' => 0, 'Pishloq' => 3000]);
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $other = $this->makeStore('Other Store');
        $theirs = \App\Models\Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona lavash', 'slug' => 'begona-z', 'status' => 'active']);
        $this->makeVariant($theirs, '77000');
        $this->ingredient('Begona sous', 'l', null, 'prepared', $other);
        $this->putRecipe('product', $lavash->id, [['ingredient_id' => $this->meat->id, 'quantity' => 100, 'unit' => 'g']])->assertOk();
        $this->putRecipe('variant', $large->id, [['ingredient_id' => $this->meat->id, 'quantity' => 150, 'unit' => 'g']])->assertOk();

        // Dishes (the default) with their variants
        $dishes = $this->costing('GET', '/targets')->assertOk()->json('data.targets');
        $this->assertSame(['Cheeseburger', 'Lavash'], array_column($dishes, 'name'));
        $this->assertSame(
            ['target' => 'product', 'id' => $lavash->id, 'name' => 'Lavash', 'category_id' => $lavash->category_id, 'category_name' => 'Burgers', 'group_name' => null, 'price' => null, 'unit' => 'piece', 'is_active' => false, 'has_recipe' => true, 'variants' => [
                ['id' => $small->id, 'name' => 'Kichik', 'price' => '30000.00', 'unit' => 'piece', 'is_active' => true, 'has_recipe' => false],
                ['id' => $large->id, 'name' => 'Katta', 'price' => '40000.00', 'unit' => 'piece', 'is_active' => true, 'has_recipe' => true],
            ]],
            $dishes[1],
        );
        $this->assertFalse($dishes[0]['has_recipe']);
        $this->assertSame(['Lavash'], array_column($this->costing('GET', '/targets?type=product&search=LAVA')->json('data.targets'), 'name'));
        $this->assertCount(1, $this->costing('GET', '/targets?limit=1')->json('data.targets'));

        $variants = $this->costing('GET', '/targets?type=variant')->assertOk()->json('data.targets');
        $this->assertSame(['Cheeseburger (Regular)', 'Lavash (Kichik)', 'Lavash (Katta)'], array_column($variants, 'name'));
        $this->assertSame(['variant', '40000.00', true, false, []], [$variants[2]['target'], $variants[2]['price'], $variants[2]['has_recipe'], $variants[2]['is_active'], $variants[2]['variants']]);
        $this->assertSame(['Lavash (Katta)'], array_column($this->costing('GET', '/targets?type=variant&search=katta')->json('data.targets'), 'name'));

        $modifiers = $this->costing('GET', '/targets?type=modifier')->assertOk()->json('data.targets');
        $this->assertSame([['Piyozsiz', 'Tanlov', '0.00'], ['Pishloq', 'Tanlov', '3000.00']], array_map(fn (array $row) => [$row['name'], $row['group_name'], $row['price']], $modifiers));

        // Prepared ingredients only (the raw ones are /ingredients)
        $prepared = $this->costing('GET', '/targets?type=ingredient')->assertOk()->json('data.targets');
        $this->assertSame([[$sauce->id, 'Sous', 'l', false]], array_map(fn (array $row) => [$row['id'], $row['name'], $row['unit'], $row['has_recipe']], $prepared));

        $this->costing('GET', '/targets?type=combo')->assertStatus(422)->assertJsonValidationErrors('type');
        $this->costing('GET', '/targets?search=%25')->assertOk()->assertJsonPath('data.targets', []);
    }

    public function test_a_manager_with_costs_view_alone_loads_the_picker_without_a_menu_permission(): void
    {
        $this->costing('GET', '/targets', [], $this->manager)->assertForbidden();

        $this->grant(\App\Enums\UserRole::MANAGER, \App\Enums\Permission::COSTS_VIEW);
        $this->grant(\App\Enums\UserRole::MANAGER, \App\Enums\Permission::MENU_VIEW, false);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/owner/products')->assertForbidden();

        foreach (['product', 'variant', 'modifier', 'ingredient'] as $type) {
            $this->costing('GET', "/targets?type={$type}", [], $this->manager)->assertOk();
        }
        $row = $this->costing('GET', '/targets', [], $this->manager)->assertOk()->json('data.targets.0');
        $this->assertSame(['target', 'id', 'name', 'category_id', 'category_name', 'group_name', 'price', 'unit', 'is_active', 'has_recipe', 'variants'], array_keys($row));
        $this->assertSame(['id', 'name', 'price', 'unit', 'is_active', 'has_recipe'], array_keys($row['variants'][0]));
    }

    public function test_another_stores_targets_and_unknown_target_kinds_are_not_found(): void
    {
        $other = $this->makeStore('Other Store');
        $theirs = \App\Models\Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona', 'slug' => 'begona-y', 'status' => 'active']);
        $theirVariant = $this->makeVariant($theirs, '77000');
        $theirMeat = $this->ingredient('Begona go\'sht', 'kg', '77777', 'raw', $other);
        $this->recipes()->save($other->id, RecipeTarget::VARIANT, $theirVariant->id, ['lines' => [['ingredient_id' => $theirMeat->id, 'quantity' => 100, 'unit' => 'g']]], 0);
        $line = [['ingredient_id' => $this->meat->id, 'quantity' => 100, 'unit' => 'g']];

        foreach ([['product', $theirs->id], ['variant', $theirVariant->id], ['ingredient', $theirMeat->id], ['modifier', 999999]] as [$target, $id]) {
            $this->costing('GET', "/recipes/{$target}/{$id}")->assertNotFound()->assertJsonPath('data.reason', 'target_not_found');
            $this->putRecipe($target, $id, $line)->assertNotFound();
            $this->costing('DELETE', "/recipes/{$target}/{$id}?expected_version=1")->assertNotFound();
        }
        $this->costing('GET', "/recipes/combo/{$this->product->id}")->assertNotFound();
        $this->putRecipe('combo', $this->product->id, $line)->assertNotFound();

        $this->assertSame(1, Recipe::where('store_id', $other->id)->count());
        $this->assertNull(Recipe::where('store_id', $other->id)->sole()->valid_to);
        $this->assertSame(0, Recipe::where('store_id', $this->store->id)->count());
    }
}
