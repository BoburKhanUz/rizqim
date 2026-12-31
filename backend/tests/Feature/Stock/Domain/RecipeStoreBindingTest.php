<?php

namespace Tests\Feature\Stock\Domain;

use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Models\Store;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\Costing\Domain\CostingFixtures;
use Tests\TestCase;

/**
 * A2, guarantee S4 (migration 2026_12_30_100150_bind_recipes_to_their_store): the database itself keeps a recipe, its
 * lines and everything they name inside ONE store, whatever code writes them. Since A2 a recipe line moves stock.
 */
class RecipeStoreBindingTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    private const MIGRATION = 'migrations/2026_12_30_100150_bind_recipes_to_their_store.php';

    private const CONSTRAINTS = [
        'ingredients_id_store_id_unique', 'recipe_lines_ingredient_store_foreign', 'recipe_lines_recipe_store_foreign',
        'recipes_id_store_id_unique', 'recipes_ingredient_store_foreign',
    ];

    private Store $other;

    private Product $theirProduct;

    private ProductVariant $theirVariant;

    private Modifier $theirModifier;

    private Modifier $modifier;

    private Ingredient $meat;

    private Ingredient $sauce;

    private Ingredient $theirMeat;

    private Ingredient $theirSauce;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $this->modifier = $this->modifier($this->makeGroup('Qo\'shimcha', ['Pishloq' => '5000']), 'Pishloq');

        $this->other = $this->makeStore('Other Store');
        $this->theirProduct = Product::create(['store_id' => $this->other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona taom', 'slug' => 'begona-' . Str::random(5), 'status' => 'active']);
        $this->theirVariant = $this->makeVariant($this->theirProduct, '77000');
        $this->theirModifier = \App\Models\ModifierGroup::create(['store_id' => $this->other->id, 'name' => 'Begona'])->modifiers()->create(['name' => 'Begona', 'price_delta' => '1000', 'sort_order' => 0]);
        $this->theirMeat = $this->ingredient("Begona go'sht", 'kg', '77777', 'raw', $this->other);
        $this->theirSauce = $this->ingredient('Begona sous', 'l', null, 'prepared', $this->other);
    }

    /**
     * @param  array<string, mixed>  $target
     */
    private function recipeRow(int $storeId, array $target): int
    {
        return (int) DB::table('recipes')->insertGetId($target + [
            'uuid' => (string) Str::uuid(), 'store_id' => $storeId, 'version_no' => 1, 'valid_from' => now(), 'yield_quantity' => 1, 'yield_unit' => 'piece',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function lineRow(int $storeId, int $recipeId, int $ingredientId): bool
    {
        return DB::table('recipe_lines')->insert(['store_id' => $storeId, 'recipe_id' => $recipeId, 'ingredient_id' => $ingredientId, 'quantity' => '100', 'unit' => 'g']);
    }

    private function assertRefusedBy(string $sqlState, callable $write, string $what): void
    {
        try {
            DB::transaction($write);
            $this->fail("Accepted: {$what}");
        } catch (QueryException $e) {
            $this->assertSame($sqlState, $e->getCode(), $what . ': ' . $e->getMessage());
        }
    }

    public function test_a_recipe_cannot_name_another_stores_dish_variant_modifier_or_prepared_ingredient(): void
    {
        $mine = $this->store->id;
        // The trigger: the three targets that have no store column to key on
        $this->assertRefusedBy('23514', fn () => $this->recipeRow($mine, ['product_id' => $this->theirProduct->id]), 'their dish');
        $this->assertRefusedBy('23514', fn () => $this->recipeRow($mine, ['product_variant_id' => $this->theirVariant->id]), 'their variant');
        $this->assertRefusedBy('23514', fn () => $this->recipeRow($mine, ['modifier_id' => $this->theirModifier->id]), 'their modifier');
        // The composite key: a prepared ingredient
        $this->assertRefusedBy('23503', fn () => $this->recipeRow($mine, ['ingredient_id' => $this->theirSauce->id]), 'their prepared ingredient');
        // And the other way round: my dish under their store
        $this->assertRefusedBy('23514', fn () => $this->recipeRow($this->other->id, ['product_id' => $this->product->id]), 'my dish under their store');
        $this->assertSame(0, Recipe::count());

        // The store's own targets pass, all four
        $ids = [
            $this->recipeRow($mine, ['product_id' => $this->product->id]),
            $this->recipeRow($mine, ['product_variant_id' => $this->variant->id]),
            $this->recipeRow($mine, ['modifier_id' => $this->modifier->id]),
            $this->recipeRow($mine, ['ingredient_id' => $this->sauce->id]),
            $this->recipeRow($this->other->id, ['product_variant_id' => $this->theirVariant->id]),
        ];
        $this->assertSame(5, Recipe::count());

        // A version cannot be moved to another store or another store's target afterwards
        $this->assertRefusedBy('23514', fn () => DB::table('recipes')->where('id', $ids[0])->update(['store_id' => $this->other->id]), 'moved to their store');
        $this->assertRefusedBy('23514', fn () => DB::table('recipes')->where('id', $ids[0])->update(['product_id' => $this->theirProduct->id]), 'moved to their dish');
        $this->assertRefusedBy('23514', fn () => DB::table('recipes')->where('id', $ids[1])->update(['product_variant_id' => $this->theirVariant->id]), 'moved to their variant');
        $this->assertRefusedBy('23503', fn () => DB::table('recipes')->where('id', $ids[3])->update(['ingredient_id' => $this->theirSauce->id]), 'moved to their ingredient');
        // Closing a version is not the trigger's business
        $this->assertSame(1, DB::table('recipes')->where('id', $ids[0])->update(['valid_to' => now(), 'note' => 'yopildi']));
    }

    public function test_a_recipe_line_cannot_cross_stores(): void
    {
        $mine = $this->recipeRow($this->store->id, ['product_variant_id' => $this->variant->id]);
        $theirs = $this->recipeRow($this->other->id, ['product_variant_id' => $this->theirVariant->id]);

        $this->assertRefusedBy('23503', fn () => $this->lineRow($this->store->id, $mine, $this->theirMeat->id), 'their ingredient in my recipe');
        $this->assertRefusedBy('23503', fn () => $this->lineRow($this->other->id, $mine, $this->theirMeat->id), 'their line in my recipe');
        $this->assertRefusedBy('23503', fn () => $this->lineRow($this->store->id, $theirs, $this->meat->id), 'my line in their recipe');
        $this->assertRefusedBy('23503', fn () => $this->lineRow($this->other->id, $theirs, $this->meat->id), 'my ingredient in their recipe');
        $this->assertSame(0, DB::table('recipe_lines')->count());

        $this->assertTrue($this->lineRow($this->store->id, $mine, $this->meat->id));
        $this->assertTrue($this->lineRow($this->other->id, $theirs, $this->theirMeat->id));
        $line = DB::table('recipe_lines')->where('recipe_id', $mine)->value('id');
        $this->assertRefusedBy('23503', fn () => DB::table('recipe_lines')->where('id', $line)->update(['ingredient_id' => $this->theirMeat->id]), 'line moved to their ingredient');
        $this->assertRefusedBy('23503', fn () => DB::table('recipe_lines')->where('id', $line)->update(['store_id' => $this->other->id]), 'line moved to their store');
        // An ingredient in a recipe cannot change store from under it
        $this->assertRefusedBy('23503', fn () => DB::table('ingredients')->where('id', $this->meat->id)->update(['store_id' => $this->other->id]), 'ingredient moved to their store');
    }

    public function test_the_costing_service_and_a_versions_own_cascade_still_work(): void
    {
        $v1 = $this->saveRecipe(RecipeTarget::INGREDIENT, $this->sauce->id, [[$this->meat, 100, 'g']], 0, 2);
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 150, 'g'], [$this->sauce, 20, 'ml']]);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$this->meat, 1, 'kg']], 0, 10);
        $this->saveRecipe(RecipeTarget::MODIFIER, $this->modifier->id, [[$this->meat, 20, 'g']]);
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g']], 1);
        $this->recipes()->remove($this->store->id, RecipeTarget::MODIFIER, $this->modifier->id, 1, $this->owner);
        $this->assertSame(5, Recipe::where('store_id', $this->store->id)->count());

        // A version deleted with its lines (no application code does it; the keys must not stand in the way)
        $this->assertSame(1, DB::table('recipes')->where('id', $v1->id)->delete());
        $this->assertSame(0, DB::table('recipe_lines')->where('recipe_id', $v1->id)->count());
    }

    #[AsSchemaOwner]
    public function test_the_migration_refuses_dirty_data_names_it_and_runs_again_once_it_is_clean(): void
    {
        $constraints = fn () => DB::table('pg_constraint')->whereIn('conname', self::CONSTRAINTS)->where('convalidated', true)->orderBy('conname')->pluck('conname')->all();
        $trigger = fn () => (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = 'recipes'::regclass AND tgname = 'recipes_target_store')");
        $this->assertSame([self::CONSTRAINTS, true], [$constraints(), $trigger()]);

        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $migration->down(); // and again: nothing to do, no error
        $this->assertSame([[], false], [$constraints(), $trigger()]);

        // Rows as only a bug before A2 could have left them: one of each kind
        $clean = $this->recipeRow($this->store->id, ['product_variant_id' => $this->variant->id]);
        $this->lineRow($this->store->id, $clean, $this->meat->id);
        $dirty = [
            'dish' => $this->recipeRow($this->store->id, ['product_id' => $this->theirProduct->id]),
            'variant' => $this->recipeRow($this->store->id, ['product_variant_id' => $this->theirVariant->id]),
            'modifier' => $this->recipeRow($this->store->id, ['modifier_id' => $this->theirModifier->id]),
            'prepared' => $this->recipeRow($this->store->id, ['ingredient_id' => $this->theirSauce->id]),
        ];
        $this->lineRow($this->store->id, $clean, $this->theirMeat->id);
        $foreignLine = (int) DB::table('recipe_lines')->where('ingredient_id', $this->theirMeat->id)->value('id');
        $this->lineRow($this->other->id, $dirty['dish'], $this->theirSauce->id);
        $strayLine = (int) DB::table('recipe_lines')->where('ingredient_id', $this->theirSauce->id)->value('id');

        try {
            $migration->up();
            $this->fail('The migration ran over rows that cross stores.');
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        }
        $this->assertStringContainsString('nothing was changed', $message);
        $this->assertStringContainsString("recipe_lines of another store than their recipe: {$strayLine}", $message);
        $this->assertStringContainsString("recipe_lines naming another store's ingredient: {$foreignLine}", $message);
        $this->assertStringContainsString("recipes of another store's prepared ingredient: {$dirty['prepared']}", $message);
        $this->assertStringContainsString("recipes of another store's dish: {$dirty['dish']}", $message);
        $this->assertStringContainsString("recipes of another store's variant: {$dirty['variant']}", $message);
        $this->assertStringContainsString("recipes of another store's modifier: {$dirty['modifier']}", $message);
        // Nothing was added, nothing was deleted
        $this->assertSame([[], false, 5, 3], [$constraints(), $trigger(), DB::table('recipes')->count(), DB::table('recipe_lines')->count()]);

        // A person corrects the rows; then it runs, and runs again
        DB::table('recipe_lines')->whereIn('id', [$foreignLine, $strayLine])->delete();
        DB::table('recipes')->whereIn('id', $dirty)->delete();
        $migration->up();
        $migration->up();
        $this->assertSame([self::CONSTRAINTS, true, 1, 1], [$constraints(), $trigger(), DB::table('recipes')->count(), DB::table('recipe_lines')->count()]);
        $this->assertRefusedBy('23514', fn () => $this->recipeRow($this->store->id, ['product_id' => $this->theirProduct->id]), 'their dish, after the migration');
        $this->assertRefusedBy('23503', fn () => $this->lineRow($this->store->id, $clean, $this->theirMeat->id), 'their ingredient, after the migration');
    }

    #[AsSchemaOwner]
    public function test_a_key_left_not_validated_by_an_interrupted_run_is_validated_by_the_next(): void
    {
        $migration = require database_path(self::MIGRATION);
        DB::statement('ALTER TABLE recipe_lines DROP CONSTRAINT recipe_lines_ingredient_store_foreign');
        DB::statement('ALTER TABLE recipe_lines ADD CONSTRAINT recipe_lines_ingredient_store_foreign FOREIGN KEY (ingredient_id, store_id) REFERENCES ingredients (id, store_id) NOT VALID');
        $this->assertFalse((bool) DB::table('pg_constraint')->where('conname', 'recipe_lines_ingredient_store_foreign')->value('convalidated'));

        $migration->up();
        $this->assertTrue((bool) DB::table('pg_constraint')->where('conname', 'recipe_lines_ingredient_store_foreign')->value('convalidated'));
    }

    #[AsSchemaOwner]
    public function test_the_stock_tables_come_and_go_with_their_migration(): void
    {
        $migration = require database_path('migrations/2026_12_30_100100_create_stock_ledger_tables.php');
        $state = fn () => [
            DB::table('pg_tables')->where('schemaname', DB::scalar('SELECT current_schema()'))->whereIn('tablename', ['stock_movements', 'ingredient_stocks', 'stock_receipts'])->count(),
            (int) DB::scalar("SELECT count(*) FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid WHERE p.polname = 'tenant' AND c.relrowsecurity AND c.relname IN ('stock_movements', 'ingredient_stocks', 'stock_receipts')"),
            (int) DB::scalar("SELECT count(*) FROM pg_trigger WHERE NOT tgisinternal AND tgname IN ('stock_movements_store_match', 'ingredient_stocks_store_match', 'stock_receipts_store_match', 'stock_movements_append_only')"),
            (int) DB::scalar("SELECT count(*) FROM pg_proc WHERE proname IN ('stock_row_store_match', 'stock_movements_append_only')"),
        ];
        $this->assertSame([3, 3, 4, 2], $state());

        $migration->up(); // again: nothing to do, no error
        $this->assertSame([3, 3, 4, 2], $state());
        // Rolled back in order: the imports from photos came later and name the receipts they made
        $later = require database_path('migrations/2027_01_21_100100_create_stock_import_tables.php');
        $later->down();
        $migration->down();
        $migration->down();
        $this->assertSame([0, 0, 0, 0], $state());
        $migration->up();
        $later->up();
        $this->assertSame([3, 3, 4, 2], $state());

        // The indexes the history and the average lookups rely on
        $this->assertSame(
            ['stock_movements_average_index', 'stock_movements_history_index', 'stock_movements_source_unique'],
            DB::table('pg_indexes')->where('tablename', 'stock_movements')->whereIn('indexname', ['stock_movements_average_index', 'stock_movements_history_index', 'stock_movements_source_unique'])->orderBy('indexname')->pluck('indexname')->all(),
        );
        $this->assertStringContainsString('WHERE (avg_cost_after IS NOT NULL)', (string) DB::table('pg_indexes')->where('indexname', 'stock_movements_average_index')->value('indexdef'));
    }
}
