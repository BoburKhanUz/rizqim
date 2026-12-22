<?php

namespace Tests\Feature\Costing\Domain;

use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * A1: the three migrations (2026_12_29_1001xx): the one-time mapping of the stop-list's free-text unit, running them
 * again and rolling them back. DDL: these tests run as the schema owner where the roles are split.
 */
class CostingSchemaTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    private const INGREDIENTS = 'migrations/2026_12_29_100100_add_costing_columns_to_ingredients_table.php';

    private const PRICES = 'migrations/2026_12_29_100110_create_ingredient_prices_table.php';

    private const RECIPES = 'migrations/2026_12_29_100120_create_recipes_tables.php';

    private const PRICES_POLICY = 'migrations/2026_12_29_100400_put_ingredient_prices_under_the_tenant_policy.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    #[AsSchemaOwner]
    public function test_the_ingredient_columns_come_and_go_and_the_old_unit_is_mapped_once(): void
    {
        $recipes = require database_path(self::RECIPES);
        $prices = require database_path(self::PRICES);
        $ingredients = require database_path(self::INGREDIENTS);
        $recipes->down();
        $prices->down();
        $ingredients->down();
        $this->assertFalse(Schema::hasColumn('ingredients', 'base_unit'));
        $this->assertFalse(Schema::hasTable('recipes'));

        // The stop-list's rows as they were before A1
        $id = fn (?string $unit) => DB::table('ingredients')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $this->store->id, 'name' => 'I ' . uniqid(), 'unit' => $unit, 'created_at' => now(), 'updated_at' => now()]);
        $rows = ['kg' => $id('kg'), 'KG.' => $id(' KG. '), 'litr' => $id('litr'), 'l' => $id('l'), 'dona' => $id('Dona'), 'ta' => $id('ta'), 'quti' => $id('quti'), 'g' => $id('g'), 'none' => $id(null)];

        $policy = require database_path(self::PRICES_POLICY);
        $ingredients->up();
        $prices->up();
        $recipes->up();
        $policy->up();
        // Again: nothing to do, no error
        $ingredients->up();
        $prices->up();
        $recipes->up();
        $policy->up();

        $mapped = DB::table('ingredients')->whereIn('id', $rows)->pluck('base_unit', 'id');
        $this->assertSame(
            ['kg' => 'kg', 'KG.' => 'kg', 'litr' => 'l', 'l' => 'l', 'dona' => 'piece', 'ta' => 'piece', 'quti' => null, 'g' => null, 'none' => null],
            array_map(fn (int $row) => $mapped[$row], $rows),
        );
        $this->assertSame(['raw'], DB::table('ingredients')->whereIn('id', $rows)->distinct()->pluck('kind')->all());
        $this->assertSame(0, DB::table('ingredients')->whereNotNull('archived_at')->count());
        $this->assertSame(' KG. ', DB::table('ingredients')->where('id', $rows['KG.'])->value('unit'), 'the free-text unit is left as it was');

        // The schema is whole again: a recipe can be written
        $meat = Ingredient::findOrFail($rows['kg']);
        $this->prices()->set($meat, '95000');
        $this->assertSame(1, $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']])->version_no);

        // And the checks are in place
        foreach ([['kind' => 'cooked'], ['base_unit' => 'g']] as $bad) {
            try {
                DB::transaction(fn () => DB::table('ingredients')->where('id', $rows['none'])->update($bad));
                $this->fail('accepted: ' . json_encode($bad));
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertSame('23514', (string) $e->getCode());
            }
        }
    }

    /**
     * Security review S3: the migration that puts the price journal under the tenant policy. Down and up again, and
     * up twice; the keys that would delete or blank a row of the journal become NO ACTION with it.
     */
    #[AsSchemaOwner]
    public function test_the_price_journal_goes_under_the_tenant_policy_and_back(): void
    {
        $state = fn (): array => [
            (bool) DB::scalar("SELECT relrowsecurity AND NOT relforcerowsecurity FROM pg_class WHERE oid = 'ingredient_prices'::regclass"),
            collect(DB::select("SELECT polname, polpermissive, polcmd, polroles::text AS roles, polwithcheck IS NULL AS no_check, pg_get_expr(polqual, polrelid) AS expr FROM pg_policy WHERE polrelid = 'ingredient_prices'::regclass"))
                ->map(fn (object $p) => [$p->polname, $p->polpermissive, $p->polcmd, $p->roles, $p->no_check, preg_replace('/\\s|\\(|\\)|::text/', '', strtolower($p->expr))])->all(),
            collect(DB::select("SELECT conname, confdeltype, convalidated FROM pg_constraint WHERE conrelid = 'ingredient_prices'::regclass AND contype = 'f' ORDER BY conname"))
                ->mapWithKeys(fn (object $c) => [$c->conname => $c->confdeltype . ($c->convalidated ? '' : ' (not validated)')])->all(),
        ];
        $expression = preg_replace('/\\s|\\(|\\)|::text/', '', strtolower(\App\Support\Tenancy\TenantRls::POLICY));
        $under = [true, [['tenant', true, '*', '{0}', true, $expression]], ['ingredient_prices_created_by_foreign' => 'a', 'ingredient_prices_ingredient_id_foreign' => 'a', 'ingredient_prices_store_id_foreign' => 'a']];
        $this->assertContains('ingredient_prices', \App\Support\Tenancy\TenantRls::TABLES);
        $this->assertSame($under, $state(), 'as migrated');

        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $migration = require database_path(self::PRICES_POLICY);

        $migration->down();
        $migration->down(); // and again
        $this->assertSame([false, [], ['ingredient_prices_created_by_foreign' => 'n', 'ingredient_prices_ingredient_id_foreign' => 'a', 'ingredient_prices_store_id_foreign' => 'c']], $state(), 'as 2026_12_29_100110 created it');

        $migration->up();
        $migration->up(); // and again: nothing to do, no error
        $this->assertSame($under, $state());
        // The rows are as they were
        $this->assertSame('95000.0000', $this->prices()->current($meat)->price);
    }

    #[AsSchemaOwner]
    public function test_deleting_a_store_takes_its_costing_with_it(): void
    {
        // Rows written without the services: a store that has audit lines cannot be deleted at all (audit_logs is
        // append-only and holds on to its store), which is not this test's subject
        $doomed = $this->makeStore('Doomed');
        $productId = DB::table('products')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $doomed->id, 'category_id' => $this->product->category_id, 'name' => 'Taom', 'slug' => 'taom-doomed', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $variantId = DB::table('product_variants')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'product_id' => $productId, 'price' => 1000, 'stock' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $meat = Ingredient::create(['store_id' => $doomed->id, 'name' => "Go'sht", 'base_unit' => 'kg']);
        $sauce = Ingredient::create(['store_id' => $doomed->id, 'name' => 'Sous', 'base_unit' => 'l', 'kind' => 'prepared']);
        \App\Models\IngredientPrice::create(['store_id' => $doomed->id, 'ingredient_id' => $meat->id, 'price' => '95000', 'effective_from' => now()]);
        foreach ([['ingredient_id', $sauce->id, $meat->id], ['product_variant_id', $variantId, $sauce->id], ['product_id', $productId, $meat->id]] as [$column, $target, $ingredient]) {
            $recipe = \App\Models\Recipe::create(['store_id' => $doomed->id, $column => $target, 'version_no' => 1, 'valid_from' => now(), 'yield_quantity' => 1, 'yield_unit' => 'piece']);
            \App\Models\RecipeLine::create(['store_id' => $doomed->id, 'recipe_id' => $recipe->id, 'ingredient_id' => $ingredient, 'quantity' => 1, 'unit' => $ingredient === $sauce->id ? 'l' : 'kg']);
        }
        $mine = $this->ingredient('Meniki', 'kg', '1');
        $this->assertSame(0, DB::table('audit_logs')->where('store_id', $doomed->id)->count());

        // The price journal is under the tenant policy (security review S3): like every such table it holds on to its
        // store, so a store with a price is not deleted from under it
        DB::table('store_availability_events')->where('store_id', $doomed->id)->delete();
        try {
            DB::transaction(fn () => DB::table('stores')->where('id', $doomed->id)->delete());
            $this->fail('a store with prices was deleted');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('23503', (string) $e->getCode());
            $this->assertStringContainsString('ingredient_prices_store_id_foreign', $e->getMessage());
        }

        // The keys between the costing tables (NO ACTION) do not stand in the way of the store's own cascade (the store's
        // availability journal and its price journal, tables under the tenant policy, hold on to it: cleared first)
        DB::table('ingredient_prices')->where('store_id', $doomed->id)->delete();
        DB::table('stores')->where('id', $doomed->id)->delete();

        $this->assertSame(0, DB::table('recipes')->where('store_id', $doomed->id)->count());
        $this->assertSame(0, DB::table('ingredient_prices')->where('store_id', $doomed->id)->count());
        $this->assertSame(0, DB::table('ingredients')->where('store_id', $doomed->id)->count());
        $this->assertSame(0, DB::table('recipe_lines')->whereIn('ingredient_id', [$meat->id, $sauce->id])->count());
        $this->assertSame('1.0000', $this->prices()->current($mine)->price);
    }
}
