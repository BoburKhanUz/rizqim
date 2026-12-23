<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Costing\OshRecipeImport;
use App\Domain\Realtime\RevisionPostgresConnection;
use App\Enums\CostStatus;
use App\Enums\RecipeTarget;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Models\Store;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A1 tenancy: the costing services inside a tenant request (TenantContext bound to one store) and outside one (a queue
 * worker). Runs in both database roles: with one role, and in the CI job tests-app-role (TENANT_RLS=1), where every
 * transaction of the bound store runs as rizqim_tenant: the costing writes, their audit lines (audit_logs is under the
 * policy) and the advisory lock of a recipe save must all work as that role, and another store's rows stay out of
 * reach through the store scope and the services' own store checks.
 */
class CostingTenancyTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    private Store $other;

    private Product $theirProduct;

    private ProductVariant $theirVariant;

    private Ingredient $theirMeat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();

        // Another store with its own dish, ingredient, price and recipe, written as a console command would
        $this->other = $this->makeStore('Other Store');
        $this->theirProduct = Product::create(['store_id' => $this->other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona taom', 'slug' => 'begona-' . Str::random(5), 'status' => 'active']);
        $this->theirVariant = $this->makeVariant($this->theirProduct, '77000');
        $this->theirMeat = $this->ingredient('Begona go\'sht', 'kg', '77777', 'raw', $this->other);
        app(\App\Domain\Pos\Costing\Recipes::class)->save($this->other->id, RecipeTarget::VARIANT, $this->theirVariant->id, ['lines' => [['ingredient_id' => $this->theirMeat->id, 'quantity' => 100, 'unit' => 'g']]], 0);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function asStore(Store $store, callable $call): mixed
    {
        return app(TenantContext::class)->runAs((int) $store->id, $call);
    }

    public function test_every_costing_write_works_inside_a_tenant_request(): void
    {
        $switched = RevisionPostgresConnection::$tenantTransactions;

        $this->asStore($this->store, function () {
            $meat = $this->costingIngredients()->create($this->store->id, ['name' => "Go'sht", 'base_unit' => 'kg']);
            $onion = $this->costingIngredients()->create($this->store->id, ['name' => 'Piyoz', 'base_unit' => 'kg']);
            $sauce = $this->costingIngredients()->create($this->store->id, ['name' => 'Sous', 'base_unit' => 'l', 'kind' => 'prepared']);
            $this->prices()->set($meat, '95000', null, $this->owner);
            $this->prices()->setMany($this->store->id, [['ingredient_id' => $meat->id, 'price' => '100000'], ['ingredient_id' => $onion->id, 'price' => '4000']], $this->owner);

            $this->saveRecipe(RecipeTarget::INGREDIENT, $sauce->id, [[$onion, 500, 'g']], 0, 2);
            $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']]);
            $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 150, 'g'], [$sauce, 20, 'ml']], 1);
            $second = $this->makeVariant($this->product, '60000');
            $this->recipes()->copy($this->store->id, RecipeTarget::VARIANT, $this->variant->id, [['target' => 'variant', 'id' => $second->id]], false, $this->owner);
            $this->recipes()->remove($this->store->id, RecipeTarget::VARIANT, $second->id, 1, $this->owner);
            app(OshRecipeImport::class)->import($this->store->id, $this->product->id, null, 0, $this->owner);
            $this->costingIngredients()->update($onion, ['supplier_note' => 'bozor']);
            $this->assertFalse($this->costingIngredients()->remove($onion, $this->owner), 'in a recipe: archived');

            // 0.15 x 100000 + 0.02 x (2000 / 2)
            $this->assertSame('15020.0000', $this->books()->calculator($this->store->id)->variant($this->variant->id)->unitCost());
            // Three typed + seven made by the osh import, less the archived onion
            $this->assertCount(9, $this->costingIngredients()->list($this->store->id));
        });

        $this->assertSame(3, IngredientPrice::where('store_id', $this->store->id)->count());
        $this->assertSame(5, Recipe::where('store_id', $this->store->id)->count());
        $this->assertSame(1, Recipe::where('store_id', $this->other->id)->count());
        // The audit lines went into the bound store (audit_logs is under the policy: another store_id would be refused).
        // ingredient.updated: the osh import gives each of the seven ingredients it made its base unit through the
        // costing service, which audits it (security review S5)
        $this->assertSame(
            ['ingredient.archived' => 1, 'ingredient.created' => 10, 'ingredient.price_changed' => 3, 'ingredient.updated' => 11, 'recipe.copied' => 1, 'recipe.removed' => 1, 'recipe.saved' => 5],
            AuditLog::where('store_id', $this->store->id)->where(fn ($query) => $query->where('action', 'like', 'ingredient.%')->orWhere('action', 'like', 'recipe.%'))
                ->selectRaw('action, count(*) AS n')->groupBy('action')->orderBy('action')->pluck('n', 'action')->all(),
        );
        $this->assertSame(0, AuditLog::where('store_id', $this->other->id)->where('action', 'like', 'ingredient.%')->where('id', '>', AuditLog::where('store_id', $this->store->id)->min('id'))->count());

        if (TenantRls::enabled()) {
            $this->assertGreaterThan($switched + 10, RevisionPostgresConnection::$tenantTransactions, 'the writes ran as the tenant role');
        }
    }

    public function test_another_stores_costing_is_out_of_reach_inside_a_tenant_request(): void
    {
        $mine = $this->ingredient("Go'sht", 'kg', '95000');

        $this->asStore($this->store, function () use ($mine) {
            // The store scope: their rows are not there
            $this->assertNull(Ingredient::find($this->theirMeat->id));
            $this->assertSame(0, IngredientPrice::where('ingredient_id', $this->theirMeat->id)->count());
            $this->assertSame(0, Recipe::where('product_variant_id', $this->theirVariant->id)->count());
            $this->assertSame(0, \App\Models\RecipeLine::where('ingredient_id', $this->theirMeat->id)->count());
            $this->assertSame([$mine->id], Ingredient::pluck('id')->all());

            // The services, called with this store: their ids are not found, whatever the target
            $lines = [['ingredient_id' => $mine->id, 'quantity' => 100, 'unit' => 'g']];
            $this->assertRefused('target_not_found', 404, fn () => $this->recipes()->save($this->store->id, RecipeTarget::VARIANT, $this->theirVariant->id, ['lines' => $lines], 0));
            $this->assertRefused('target_not_found', 404, fn () => $this->recipes()->save($this->store->id, RecipeTarget::PRODUCT, $this->theirProduct->id, ['lines' => $lines], 0));
            $this->assertRefused('target_not_found', 404, fn () => $this->recipes()->save($this->store->id, RecipeTarget::INGREDIENT, $this->theirMeat->id, ['lines' => $lines], 0));
            $this->assertRefused('target_not_found', 404, fn () => $this->recipes()->remove($this->store->id, RecipeTarget::VARIANT, $this->theirVariant->id, 1));
            $this->assertRefused('target_not_found', 404, fn () => $this->recipes()->copy($this->store->id, RecipeTarget::VARIANT, $this->theirVariant->id, [['target' => 'variant', 'id' => $this->variant->id]]));
            $this->assertRefused('target_not_found', 404, fn () => app(OshRecipeImport::class)->preview($this->store->id, $this->theirProduct->id));
            // Their ingredient cannot be a line of this store's recipe, nor be priced in a bulk save
            $this->assertInvalid('lines.0.ingredient_id', fn () => $this->recipes()->save($this->store->id, RecipeTarget::VARIANT, $this->variant->id, ['lines' => [['ingredient_id' => $this->theirMeat->id, 'quantity' => 1, 'unit' => 'kg']]], 0));
            $this->assertInvalid('prices.0.ingredient_id', fn () => $this->prices()->setMany($this->store->id, [['ingredient_id' => $this->theirMeat->id, 'price' => '1']]));
            // Copying onto their dish skips it
            $this->recipes()->save($this->store->id, RecipeTarget::VARIANT, $this->variant->id, ['lines' => $lines], 0);
            $copy = $this->recipes()->copy($this->store->id, RecipeTarget::VARIANT, $this->variant->id, [['target' => 'variant', 'id' => $this->theirVariant->id]], true);
            $this->assertSame([[], 'not_found'], [$copy['copied'], $copy['skipped'][0]['reason']]);

            $this->assertNull($this->costingIngredients()->find($this->store->id, $this->theirMeat->id));
            $this->assertNull($this->recipes()->current($this->store->id, RecipeTarget::VARIANT, $this->theirVariant->id));
            $this->assertSame([], $this->recipes()->versions($this->store->id, RecipeTarget::VARIANT, $this->theirVariant->id)->all());
            $this->assertSame(["Go'sht"], array_column($this->costingIngredients()->list($this->store->id), 'name'));

            // This store's book knows nothing of theirs
            $calculator = $this->books()->calculator($this->store->id);
            $this->assertSame(CostStatus::NO_RECIPE, $calculator->variant($this->theirVariant->id)->status);
            $this->assertNull($calculator->book()->ingredient($this->theirMeat->id));
            $this->assertNull($calculator->book()->variant($this->theirVariant->id));
        });

        // Their costing is untouched
        $this->assertSame('77777.0000', $this->prices()->current($this->theirMeat)->price);
        $theirs = Recipe::where('store_id', $this->other->id)->get();
        $this->assertSame([[1, null]], $theirs->map(fn (Recipe $recipe) => [$recipe->version_no, $recipe->valid_to])->all());
    }

    public function test_a_worker_outside_any_request_costs_each_store_by_its_own_book(): void
    {
        $mine = $this->ingredient("Go'sht", 'kg', '95000');
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$mine, 100, 'g']]);

        // No store bound (queue, scheduler): the store is always named in the query
        $this->assertNull(app(TenantContext::class)->storeId());
        $this->assertSame('9500.0000', $this->books()->calculator($this->store->id)->variant($this->variant->id)->unitCost());
        $this->assertSame('7777.7000', $this->books()->calculator($this->other->id)->variant($this->theirVariant->id)->unitCost());
        $this->assertSame(CostStatus::NO_RECIPE, $this->books()->calculator($this->other->id)->variant($this->variant->id)->status);
        $this->assertSame(CostStatus::NO_RECIPE, $this->books()->at($this->store->id, now())->variant($this->theirVariant->id) === null
            ? CostStatus::NO_RECIPE
            : $this->books()->calculator($this->store->id)->variant($this->theirVariant->id)->status);
        $this->assertEqualsCanonicalizing([$this->store->id, $this->other->id], $this->books()->storesWithRecipes());
    }

    public function test_the_costing_tables_go_with_their_store_and_hold_on_to_what_they_name(): void
    {
        // From the migrated schema: a recipe goes with its store (c), and nothing a version or a price names can be
        // deleted from under it (a: NO ACTION, checked after the store's own cascade has run). The price journal is
        // under the tenant policy (security review S3): none of its keys deletes or changes a row (TenantFkActionsTest)
        $actions = collect(DB::select(
            "SELECT t.relname AS child, a.attname AS col, f.relname AS parent, c.confdeltype AS del
               FROM pg_constraint c
               JOIN pg_class t ON t.oid = c.conrelid
               JOIN pg_namespace n ON n.oid = t.relnamespace AND n.nspname = current_schema()
               JOIN pg_class f ON f.oid = c.confrelid
               JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
              WHERE c.contype = 'f' AND array_length(c.conkey, 1) = 1 AND t.relname IN ('ingredient_prices', 'recipes', 'recipe_lines')",
        ))->mapWithKeys(fn (object $key) => ["{$key->child}.{$key->col}" => "{$key->parent}:{$key->del}"])->sortKeys()->all();

        $this->assertSame([
            'ingredient_prices.created_by' => 'users:a',
            'ingredient_prices.ingredient_id' => 'ingredients:a',
            'ingredient_prices.store_id' => 'stores:a',
            'recipe_lines.ingredient_id' => 'ingredients:a',
            'recipe_lines.recipe_id' => 'recipes:c',
            'recipe_lines.store_id' => 'stores:c',
            'recipes.created_by' => 'users:n',
            'recipes.ingredient_id' => 'ingredients:a',
            'recipes.modifier_id' => 'modifiers:a',
            'recipes.product_id' => 'products:a',
            'recipes.product_variant_id' => 'product_variants:a',
            'recipes.store_id' => 'stores:c',
        ], $actions);

        // Wave A2, guarantee S4 (2026_12_30_100150): on top of them, the composite keys that hold a line, its recipe and
        // its ingredient in ONE store; they refuse too and delete nothing (tests/Feature/Stock/Domain/RecipeStoreBindingTest)
        $this->assertSame(
            ['recipe_lines_ingredient_store_foreign' => 'a', 'recipe_lines_recipe_store_foreign' => 'a', 'recipes_ingredient_store_foreign' => 'a'],
            DB::table('pg_constraint')->where('contype', 'f')->whereRaw('array_length(conkey, 1) = 2')
                ->whereRaw("conrelid IN ('recipes'::regclass, 'recipe_lines'::regclass)")->orderBy('conname')->pluck('confdeltype', 'conname')->all(),
        );

        // The price journal is under the tenant policy; the dictionary and the recipes are store settings
        // (TenantRlsInventoryTest::NOT_UNDER_RLS)
        $this->assertSame(['ingredient_prices'], array_values(array_intersect(['ingredients', 'ingredient_prices', 'recipes', 'recipe_lines'], TenantRls::TABLES)));
    }
}
