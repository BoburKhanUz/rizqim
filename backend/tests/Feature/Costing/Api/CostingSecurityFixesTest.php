<?php

namespace Tests\Feature\Costing\Api;

use App\Domain\Pos\Costing\OshRecipeImport;
use App\Enums\MenuUnit;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\Recipe;
use App\Models\RolePermissionOverride;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * A1, the fixes of the security review (22.12.2026):
 * B1 a cost permission is granted to a manager only, never to the floor roles;
 * S1 the costing WRITES are the whole store's: a manager bound to one branch reads, but does not write;
 * S2 the profit report asks for a cost permission alone, bound to a branch or not;
 * S5 the osh import sets a base unit through the costing service (lock check, audit);
 * N1 /me/permissions for an account whose role is not loaded; N3 the bulk price save locks in id order;
 * N4 the costing patterns end at the end of the text, not before a trailing line break.
 */
class CostingSecurityFixesTest extends TestCase
{
    use RefreshDatabase;
    use AccessFixtures;
    use CostingApiFixtures;

    private Ingredient $meat;

    private Ingredient $spare;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->spare = $this->ingredient('Tuz', 'kg');
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$this->meat, 100, 'g']]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(User $user, string $method, string $uri, array $data = []): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1{$uri}", $data);
    }

    // --- B1 ---------------------------------------------------------------------------------------------------------

    public function test_a_cost_permission_is_granted_to_a_manager_only(): void
    {
        $service = app(PermissionService::class);
        $floor = array_values(array_filter(RolePermissions::overridableRoles(), fn (UserRole $role) => $role !== UserRole::MANAGER));
        $this->assertCount(5, $floor);

        foreach (Permission::costReaders() as $permission) {
            $this->assertTrue($permission->isGrantableTo(UserRole::MANAGER));
            foreach ($floor as $role) {
                $this->assertFalse($permission->isGrantableTo($role), "{$permission->value} to {$role->value}");

                // The service refuses it, whoever calls
                try {
                    $service->setOverride($this->store, $role, $permission, true, $this->owner);
                    $this->fail("{$permission->value} was granted to {$role->value}");
                } catch (\InvalidArgumentException $e) {
                    $this->assertStringContainsString($permission->value, $e->getMessage());
                }

                // And the permission screen's endpoint answers 422 in Uzbek
                $this->api($this->owner, 'PUT', '/owner/permissions', ['role' => $role->value, 'permission' => $permission->value, 'allowed' => true])
                    ->assertStatus(422)
                    ->assertJsonPath('message', "Tannarx va foyda ruxsati faqat menejerga beriladi: kassir, ofitsiant, oshpaz, hostes va kuryer tannarxni ko'rmaydi.");
            }
        }
        $this->assertSame(0, RolePermissionOverride::count());
        $this->assertSame(0, AuditLog::where('action', 'permissions.changed')->count());

        // Taking it away or putting the default back is never refused (a row left by an older build can be cleared)
        RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => 'cashier', 'permission' => 'costs.view', 'allowed' => true]);
        $this->api($this->owner, 'PUT', '/owner/permissions', ['role' => 'cashier', 'permission' => 'costs.view', 'allowed' => false])->assertOk()->assertJsonPath('data.allowed', false);
        $this->api($this->owner, 'PUT', '/owner/permissions', ['role' => 'waiter', 'permission' => 'costs.manage', 'allowed' => null])->assertOk()->assertJsonPath('data.allowed', false);
        $this->assertSame(0, RolePermissionOverride::count());

        // A manager is granted either one, as before
        $this->api($this->owner, 'PUT', '/owner/permissions', ['role' => 'manager', 'permission' => 'costs.view', 'allowed' => true])->assertOk()->assertJsonPath('data.allowed', true);
        $this->api($this->owner, 'PUT', '/owner/permissions', ['role' => 'manager', 'permission' => 'costs.manage', 'allowed' => true])->assertOk()->assertJsonPath('data.allowed', true);
        // Any other grantable permission still goes to a floor role
        $this->api($this->owner, 'PUT', '/owner/permissions', ['role' => 'cashier', 'permission' => 'reports.view', 'allowed' => true])->assertOk()->assertJsonPath('data.allowed', true);
    }

    public function test_the_permission_screen_is_told_which_roles_a_permission_may_be_granted_to(): void
    {
        $permissions = collect($this->api($this->owner, 'GET', '/owner/permissions')->assertOk()->json('data.permissions'))->keyBy('key');
        $all = array_map(fn (UserRole $role) => $role->value, RolePermissions::overridableRoles());

        $this->assertSame(['manager'], $permissions['costs.view']['grantable_roles']);
        $this->assertSame(['manager'], $permissions['costs.manage']['grantable_roles']);
        $this->assertTrue($permissions['costs.view']['grantable']);
        // Every other grantable permission: every editable role; an owner-only one: nobody
        $this->assertSame($all, $permissions['reports.view']['grantable_roles']);
        $this->assertSame($all, $permissions['orders.discount']['grantable_roles']);
        $this->assertSame([], $permissions['settings.manage']['grantable_roles']);
        $this->assertFalse($permissions['settings.manage']['grantable']);
        foreach ($permissions as $key => $permission) {
            $this->assertSame(['key', 'label', 'grantable', 'grantable_roles'], array_keys($permission), $key);
            $this->assertSame($permission['grantable'], $permission['grantable_roles'] !== [], $key);
        }
    }

    // --- S1 ---------------------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> every costing route that writes
     */
    private function writes(): array
    {
        $line = [['ingredient_id' => $this->meat->id, 'quantity' => 120, 'unit' => 'g']];

        return [
            'POST api/v1/owner/costing/ingredients' => ['POST', '/ingredients', ['name' => 'Yangi', 'base_unit' => 'kg']],
            'POST api/v1/owner/costing/ingredients/prices' => ['POST', '/ingredients/prices', ['prices' => [['ingredient_id' => $this->meat->id, 'price' => '96000']]]],
            'PATCH api/v1/owner/costing/ingredients/{id}' => ['PATCH', "/ingredients/{$this->spare->id}", ['supplier_note' => 'Bozor']],
            'DELETE api/v1/owner/costing/ingredients/{id}' => ['DELETE', "/ingredients/{$this->spare->id}", []],
            'POST api/v1/owner/costing/ingredients/{id}/restore' => ['POST', "/ingredients/{$this->meat->id}/restore", []],
            'PUT api/v1/owner/costing/ingredients/{id}/price' => ['PUT', "/ingredients/{$this->meat->id}/price", ['price' => '97000']],
            'POST api/v1/owner/costing/recipes/copy' => ['POST', '/recipes/copy', ['from' => ['target' => 'product', 'id' => $this->product->id], 'to' => [['target' => 'variant', 'id' => $this->variant->id]]]],
            'POST api/v1/owner/costing/recipes/import-osh' => ['POST', '/recipes/import-osh', ['product_id' => $this->product->id, 'expected_version' => 1]],
            'PUT api/v1/owner/costing/recipes/{target}/{id}' => ['PUT', "/recipes/product/{$this->product->id}", ['expected_version' => 1, 'lines' => $line]],
            'DELETE api/v1/owner/costing/recipes/{target}/{id}' => ['DELETE', "/recipes/product/{$this->product->id}?expected_version=1", []],
        ];
    }

    /** @return list<int> what the store's costing holds */
    private function books(): array
    {
        return [Ingredient::count(), Ingredient::whereNotNull('archived_at')->count(), IngredientPrice::count(), Recipe::count(), Recipe::whereNull('valid_to')->count()];
    }

    public function test_the_costing_writes_are_the_whole_stores_a_branch_manager_only_reads(): void
    {
        // Every route behind costs.manage alone is in the list
        $routes = [];
        foreach (\Illuminate\Support\Facades\Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/owner/costing') && in_array('permission:costs.manage', $route->gatherMiddleware(), true)) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $routes[] = "{$method} {$route->uri()}";
                }
            }
        }
        $this->assertEqualsCanonicalizing($routes, array_keys($this->writes()));

        $this->grant(UserRole::MANAGER, Permission::COSTS_MANAGE);
        $bound = $this->manager;
        $this->assertNotNull($bound->branch_id);
        $before = $this->books();
        $audits = AuditLog::count();

        foreach ($this->writes() as $key => [$method, $uri, $body]) {
            $this->api($bound, $method, "/owner/costing{$uri}", $body)
                ->assertStatus(403)
                ->assertJsonPath('data.reason', 'store_wide_only')
                ->assertJsonPath('message', "Masalliq narxi va retseptlar butun restoran uchun: ularni faqat restoran egasi yoki butun restoran menejeri o'zgartiradi.");
        }
        $this->assertSame($before, $this->books());
        $this->assertSame($audits, AuditLog::count());

        // Reading stays theirs: the menu's margins, the pickers, a recipe, "Nima bo'lsa", the osh preview
        $this->api($bound, 'GET', '/owner/costing/ingredients')->assertOk();
        $this->api($bound, 'GET', "/owner/costing/ingredients/{$this->meat->id}/prices")->assertOk();
        $this->api($bound, 'GET', '/owner/costing/menu')->assertOk();
        $this->api($bound, 'GET', '/owner/costing/targets?type=variant')->assertOk();
        $this->api($bound, 'GET', "/owner/costing/recipes/product/{$this->product->id}")->assertOk();
        $this->api($bound, 'POST', '/owner/costing/menu/what-if', ['prices' => [['ingredient_id' => $this->meat->id, 'price' => '110000']]])->assertOk();
        $this->api($bound, 'POST', '/owner/costing/recipes/import-osh/preview', ['product_id' => $this->product->id])->assertOk();
        $this->assertSame($before, $this->books());

        // A store-wide manager with the same grant, and the owner, write (each call rolled back)
        foreach ([$this->makeStaff(UserRole::MANAGER), $this->owner] as $user) {
            foreach ($this->writes() as $key => [$method, $uri, $body]) {
                DB::beginTransaction();
                try {
                    $this->assertContains($this->api($user, $method, "/owner/costing{$uri}", $body)->getStatusCode(), [200, 201], "{$user->role->value}: {$key}");
                } finally {
                    DB::rollBack();
                }
            }
        }
    }

    // --- S2 ---------------------------------------------------------------------------------------------------------

    public function test_the_profit_report_needs_a_cost_permission_only_bound_to_a_branch_or_not(): void
    {
        $uri = '/owner/reports/profit?from=2026-12-14&to=2026-12-15';
        $bound = $this->manager;
        $storeWide = $this->makeStaff(UserRole::MANAGER);

        foreach ([Permission::COSTS_VIEW, Permission::COSTS_MANAGE] as $permission) {
            RolePermissionOverride::query()->get()->each->delete();
            // The owner took reports.view away from managers: nobody reads the profit without a cost permission
            $this->grant(UserRole::MANAGER, Permission::REPORTS_VIEW, false);
            $this->api($bound, 'GET', $uri)->assertForbidden();
            $this->api($storeWide, 'GET', $uri)->assertForbidden();

            // With the cost permission alone both read it: the bound one their branch, the other the store
            $this->grant(UserRole::MANAGER, $permission);
            $this->assertFalse(app(PermissionService::class)->has($bound, Permission::REPORTS_VIEW));
            $this->api($storeWide, 'GET', $uri)->assertOk()->assertJsonPath('data.branch_id', null);
            $this->api($bound, 'GET', $uri)->assertOk()->assertJsonPath('data.branch_id', $this->branch->id);
            $this->api($bound, 'GET', $uri . '&branch_id=' . $this->branch->id)->assertOk();
            // Never another branch, and the reports behind reports.view stay closed
            $this->api($bound, 'GET', $uri . '&branch_id=' . $this->otherBranch->id)->assertForbidden();
            $this->api($bound, 'GET', '/owner/reports/day?date=2026-12-14')->assertForbidden();
        }

        // reports.view without a cost permission opens nothing here
        RolePermissionOverride::query()->get()->each->delete();
        $this->api($bound, 'GET', $uri)->assertForbidden();
        $this->api($storeWide, 'GET', $uri)->assertForbidden();
    }

    // --- S5 ---------------------------------------------------------------------------------------------------------

    public function test_the_osh_import_sets_a_base_unit_through_the_costing_service(): void
    {
        // An old stop-list ingredient that the calculator names: no base unit yet
        $bare = Ingredient::create(['store_id' => $this->store->id, 'name' => 'sabzi', 'unit' => null, 'base_unit' => null, 'kind' => 'raw']);
        $this->actingAs($this->owner, 'sanctum');

        app(OshRecipeImport::class)->import($this->store->id, $this->product->id, null, 1, $this->owner);

        $bare->refresh();
        $this->assertSame(MenuUnit::KG, $bare->base_unit);
        // As the costing screen does it: the stop-list's free-text unit follows, and the change is in the audit log
        $this->assertSame('kg', $bare->unit);
        $audit = AuditLog::where('action', 'ingredient.updated')->where('model_id', $bare->id)->get();
        $this->assertCount(1, $audit);
        $this->assertNull($audit[0]->before['base_unit']);
        $this->assertSame('kg', $audit[0]->after['base_unit']);
    }

    // --- N1 ---------------------------------------------------------------------------------------------------------

    public function test_me_permissions_answers_an_account_whose_role_is_not_loaded(): void
    {
        // Created without a role: the column's default (customer) is in the database, not on this object
        $this->assertNull($this->customer->role);

        $this->api($this->customer, 'GET', '/me/permissions')->assertOk()->assertJsonPath('data.role', null)->assertJsonPath('data.permissions', []);
        $this->api($this->customer->fresh(), 'GET', '/me/permissions')->assertOk()->assertJsonPath('data.role', 'customer');
    }

    // --- N3 ---------------------------------------------------------------------------------------------------------

    public function test_the_bulk_price_save_locks_the_ingredients_in_id_order(): void
    {
        $a = $this->ingredient('Sabzi', 'kg');
        $b = $this->ingredient('Piyoz', 'kg');
        $c = $this->ingredient('Guruch', 'kg');
        $this->assertTrue($a->id < $b->id && $b->id < $c->id);

        $locked = [];
        DB::listen(function ($query) use (&$locked) {
            if (str_contains($query->sql, 'for update') && str_contains($query->sql, '"ingredients"')) {
                $locked[] = (int) end($query->bindings);
            }
        });

        // Two tills sending the same list in opposite orders must take the row locks in one order
        $result = $this->prices()->setMany($this->store->id, [
            ['ingredient_id' => $c->id, 'price' => '18000'],
            ['ingredient_id' => $a->id, 'price' => '4000'],
            ['ingredient_id' => $b->id, 'price' => '3000'],
        ], $this->owner);

        $this->assertSame([$a->id, $b->id, $c->id], $locked);
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], $result['changed']);
        $this->assertSame(['4000.0000', '3000.0000', '18000.0000'], array_map(fn (Ingredient $i) => (string) $this->prices()->current($i)?->price, [$a, $b, $c]));

        // A refused row is still named by its place in the request
        $this->assertInvalid('prices.0.price', fn () => $this->prices()->setMany($this->store->id, [
            ['ingredient_id' => $c->id, 'price' => '-1'],
            ['ingredient_id' => $a->id, 'price' => '4100'],
        ], $this->owner));
        $this->assertInvalid('prices.1.ingredient_id', fn () => $this->prices()->setMany($this->store->id, [
            ['ingredient_id' => $c->id, 'price' => '19000'],
            ['ingredient_id' => 999999, 'price' => '1'],
        ], $this->owner));
        $this->assertSame('4000.0000', (string) $this->prices()->current($a)?->price);
    }

    // --- N4 ---------------------------------------------------------------------------------------------------------

    public function test_no_costing_pattern_ends_before_a_trailing_line_break(): void
    {
        // In PCRE `$` also matches before a final "\n": "5\n" would pass as a number. `\z` is the end of the text
        $found = [];
        $files = Finder::create()->files()->name('*.php')->in([app_path('Domain/Pos/Costing'), app_path('Http/Controllers/Api/V1/Management/Costing')]);
        foreach ($files as $file) {
            foreach (explode("\n", $file->getContents()) as $n => $line) {
                if (preg_match('~/\^[^\'"]*\$/[a-zA-Z]*[\'"]~', $line) === 1) {
                    $found[] = $file->getRelativePathname() . ':' . ($n + 1);
                }
            }
        }
        $this->assertSame([], $found);

        foreach (['5', '5.1234', '0'] as $ok) {
            $this->assertSame(1, preg_match('/^\d{1,10}(\.\d{1,4})?\z/', $ok));
        }
        $this->assertSame(0, preg_match('/^\d{1,10}(\.\d{1,4})?\z/', "5\n"));
    }
}
