<?php

namespace Tests\Feature\Costing\Api;

use App\Domain\Pos\Reports\AccountingExport;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\Recipe;
use App\Models\RolePermissionOverride;
use App\Models\User;
use App\Services\Auth\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * A1 (owner decision 22.12.2026): costs are the owner's. Every /owner/costing route answers the owner; a manager only
 * after the owner granted costs.view (reading) or costs.manage (reading and writing); a cashier, waiter, cook, hostess
 * or courier never, even with a grant; a PIN session of a till never; a customer and a guest never.
 */
class CostingPermissionsTest extends TestCase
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
     * Every costing route with a body the owner's call succeeds with: [method, uri, body, writes].
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: bool}>
     */
    private function calls(): array
    {
        $line = [['ingredient_id' => $this->meat->id, 'quantity' => 120, 'unit' => 'g']];

        return [
            'GET api/v1/owner/costing/ingredients' => ['GET', '/ingredients', [], false],
            'GET api/v1/owner/costing/ingredients/{id}/prices' => ['GET', "/ingredients/{$this->meat->id}/prices", [], false],
            'GET api/v1/owner/costing/recipes/{target}/{id}' => ['GET', "/recipes/product/{$this->product->id}", [], false],
            'GET api/v1/owner/costing/menu' => ['GET', '/menu', [], false],
            'GET api/v1/owner/costing/targets' => ['GET', '/targets?type=variant', [], false],
            'POST api/v1/owner/costing/menu/what-if' => ['POST', '/menu/what-if', ['prices' => [['ingredient_id' => $this->meat->id, 'price' => '110000']]], false],
            'POST api/v1/owner/costing/recipes/import-osh/preview' => ['POST', '/recipes/import-osh/preview', ['product_id' => $this->product->id], false],
            'POST api/v1/owner/costing/ingredients' => ['POST', '/ingredients', ['name' => 'Yangi', 'base_unit' => 'kg'], true],
            'POST api/v1/owner/costing/ingredients/prices' => ['POST', '/ingredients/prices', ['prices' => [['ingredient_id' => $this->meat->id, 'price' => '96000']]], true],
            'PATCH api/v1/owner/costing/ingredients/{id}' => ['PATCH', "/ingredients/{$this->spare->id}", ['supplier_note' => 'Bozor'], true],
            'DELETE api/v1/owner/costing/ingredients/{id}' => ['DELETE', "/ingredients/{$this->spare->id}", [], true],
            'POST api/v1/owner/costing/ingredients/{id}/restore' => ['POST', "/ingredients/{$this->meat->id}/restore", [], true],
            'PUT api/v1/owner/costing/ingredients/{id}/price' => ['PUT', "/ingredients/{$this->meat->id}/price", ['price' => '97000'], true],
            'POST api/v1/owner/costing/recipes/copy' => ['POST', '/recipes/copy', ['from' => ['target' => 'product', 'id' => $this->product->id], 'to' => [['target' => 'variant', 'id' => $this->variant->id]]], true],
            'POST api/v1/owner/costing/recipes/import-osh' => ['POST', '/recipes/import-osh', ['product_id' => $this->product->id, 'expected_version' => 1], true],
            'PUT api/v1/owner/costing/recipes/{target}/{id}' => ['PUT', "/recipes/product/{$this->product->id}", ['expected_version' => 1, 'lines' => $line], true],
            'DELETE api/v1/owner/costing/recipes/{target}/{id}' => ['DELETE', "/recipes/product/{$this->product->id}?expected_version=1", [], true],
        ];
    }

    /**
     * What $user gets from every call, each inside a transaction that is rolled back (no call sees another's writes).
     *
     * @return array<string, int>
     */
    private function statuses(?User $user): array
    {
        $statuses = [];
        foreach ($this->calls() as $key => [$method, $uri, $body]) {
            \Illuminate\Support\Facades\DB::beginTransaction();
            try {
                $this->app['auth']->forgetGuards();
                $request = $user === null ? $this : $this->actingAs($user, 'sanctum');
                $statuses[$key] = $request->json($method, "/api/v1/owner/costing{$uri}", $body)->getStatusCode();
            } finally {
                \Illuminate\Support\Facades\DB::rollBack();
            }
        }

        return $statuses;
    }

    /**
     * @return array<string, int>
     */
    private function expect(int $reads, int $writes): array
    {
        return array_map(fn (array $call) => $call[3] ? $writes : $reads, $this->calls());
    }

    public function test_the_calls_cover_every_costing_route(): void
    {
        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/owner/costing')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $routes[] = "{$method} {$route->uri()}";
                    $middleware = $route->gatherMiddleware();
                    // The web panel only, the store's owner or manager only, and a costs.* permission on top
                    foreach (['auth:sanctum', 'staff.store', 'tenant', 'not-staff-session', 'role:owner,manager'] as $required) {
                        $this->assertContains($required, $middleware, "{$method} {$route->uri()}");
                    }
                    $permission = implode(',', array_filter($middleware, fn ($name) => is_string($name) && str_starts_with($name, 'permission:')));
                    $this->assertContains($permission, ['permission:costs.view,costs.manage', 'permission:costs.manage'], "{$method} {$route->uri()}");
                    // On every plan, in every format, also while the subscription is locked
                    foreach ($middleware as $name) {
                        $this->assertFalse(is_string($name) && (str_starts_with($name, 'pos.module') || str_starts_with($name, 'plan.feature') || $name === 'billing.unlocked'), "{$method} {$route->uri()}: {$name}");
                    }
                }
            }
        }
        $this->assertEqualsCanonicalizing($routes, array_keys($this->calls()));

        // Writing is costs.manage alone, on every route that writes
        foreach ($this->calls() as $key => [$method, $uri, $body, $writes]) {
            [$verb, $path] = explode(' ', $key, 2);
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === $path && in_array($verb, $route->methods(), true));
            $this->assertSame($writes, in_array('permission:costs.manage', $route->gatherMiddleware(), true), $key);
        }
    }

    public function test_the_defaults_give_costs_to_the_owner_only(): void
    {
        foreach (UserRole::cases() as $role) {
            $has = array_filter(RolePermissions::for($role), fn (Permission $permission) => in_array($permission, Permission::costReaders(), true));
            $this->assertCount(in_array($role, [UserRole::OWNER, UserRole::SUPER_ADMIN], true) ? 2 : 0, $has, $role->value);
        }
        $this->assertTrue(Permission::COSTS_VIEW->isGrantable());
        $this->assertTrue(Permission::COSTS_MANAGE->isGrantable());
    }

    public function test_the_owner_may_do_everything(): void
    {
        foreach ($this->statuses($this->owner) as $key => $status) {
            $this->assertContains($status, [200, 201], $key);
        }
    }

    public function test_a_manager_is_refused_until_the_owner_grants_a_costs_permission(): void
    {
        $storeWide = $this->makeStaff(UserRole::MANAGER);
        foreach ([$this->manager, $storeWide] as $manager) {
            $this->assertSame($this->expect(403, 403), $this->statuses($manager));
        }
        $permissions = $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/me/permissions')->assertOk()->getContent();
        $this->assertStringNotContainsString('costs.', (string) $permissions);

        // costs.view: reading only
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);
        foreach ([$this->manager, $storeWide] as $manager) {
            $this->assertSame($this->expect(200, 403), $this->statuses($manager));
        }
        $this->app['auth']->forgetGuards();
        $this->assertStringContainsString('costs.view', (string) $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/me/permissions')->getContent());

        // costs.manage alone: writing, and reading with it. The books are the whole store's: the manager bound to
        // one branch still only reads (403 store_wide_only, CostingSecurityFixesTest)
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW, false);
        $this->grant(UserRole::MANAGER, Permission::COSTS_MANAGE);
        foreach ($this->statuses($storeWide) as $key => $status) {
            $this->assertContains($status, [200, 201], $key);
        }
        $this->assertSame($this->expect(200, 403), $this->statuses($this->manager));

        // Taken away again
        $this->grant(UserRole::MANAGER, Permission::COSTS_MANAGE, false);
        $this->assertSame($this->expect(403, 403), $this->statuses($this->manager));
    }

    /** The header row of "Sotuv" in the accountant's workbook as $user downloads it. */
    private function exportHeader(User $user): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $response = $this->actingAs($user, 'sanctum')->get('/api/v1/owner/reports/accounting-export?from=2026-12-14&to=2026-12-14')->assertOk();
        $reader = new Reader();
        $reader->open($response->baseResponse->getFile()->getPathname());
        $header = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() === 'Sotuv') {
                foreach ($sheet->getRowIterator() as $row) {
                    $header = $row->toArray();
                    break;
                }
            }
        }
        $reader->close();

        return $header;
    }

    private function profitStatus(User $user): int
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->getJson('/api/v1/owner/reports/profit?from=2026-12-14&to=2026-12-15')->getStatusCode();
    }

    public function test_the_floor_staff_never_see_costs_even_with_a_grant(): void
    {
        $staff = [];
        foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK, UserRole::HOSTESS, UserRole::COURIER] as $role) {
            // One bound to a branch and one store-wide of every role
            $staff["{$role->value} (branch)"] = $this->makeStaff($role, $this->branch);
            $staff["{$role->value} (store-wide)"] = $this->makeStaff($role);
        }
        foreach ($staff as $who => $user) {
            $this->assertSame($this->expect(403, 403), $this->statuses($user), $who);
            $this->assertSame(403, $this->profitStatus($user), "{$who}: profit");
        }

        // An override that should never have been made (the service refuses it now: a row left by an older build, or
        // written past the service) changes nothing for them. reports.view is a grant the owner may really make: it
        // opens the accountant's workbook, without the cost columns
        foreach (RolePermissions::overridableRoles() as $role) {
            if ($role !== UserRole::MANAGER) {
                foreach ([Permission::COSTS_VIEW, Permission::COSTS_MANAGE] as $permission) {
                    RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => $role->value, 'permission' => $permission->value, 'allowed' => true]);
                }
                $this->grant($role, Permission::REPORTS_VIEW);
            }
        }
        foreach ($staff as $who => $user) {
            $this->assertSame($this->expect(403, 403), $this->statuses($user), "{$who} with a grant");
            // B1: the profit report and the workbook's cost columns are the owner's and a granted manager's only
            $this->assertSame(403, $this->profitStatus($user), "{$who} with a grant: profit");
            $this->assertSame(AccountingExport::SALES_HEADERS, $this->exportHeader($user), "{$who} with a grant: the workbook");
        }

        // The control: the same store, the same day, the owner and a granted manager get the cost columns and the report
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);
        foreach ([$this->owner, $this->manager, $this->makeStaff(UserRole::MANAGER)] as $user) {
            $this->assertSame(200, $this->profitStatus($user));
            $this->assertSame([...AccountingExport::SALES_HEADERS, ...AccountingExport::COST_HEADERS], $this->exportHeader($user));
        }
    }

    public function test_a_customer_a_guest_and_another_stores_owner_get_nothing(): void
    {
        $this->assertSame($this->expect(401, 401), $this->statuses(null));
        foreach ($this->statuses($this->customer) as $key => $status) {
            $this->assertContains($status, [403, 404], $key);
        }

        // Another store's owner reaches the routes, but never this store's records
        $other = $this->makeStore('Other Store');
        $stranger = $this->makeStaff(UserRole::OWNER, null, $other);
        $before = [IngredientPrice::count(), Recipe::count(), Ingredient::where('store_id', $this->store->id)->count()];
        $statuses = $this->statuses($stranger);
        foreach (['GET api/v1/owner/costing/ingredients/{id}/prices', 'GET api/v1/owner/costing/recipes/{target}/{id}', 'PATCH api/v1/owner/costing/ingredients/{id}', 'DELETE api/v1/owner/costing/ingredients/{id}',
            'PUT api/v1/owner/costing/ingredients/{id}/price', 'PUT api/v1/owner/costing/recipes/{target}/{id}', 'DELETE api/v1/owner/costing/recipes/{target}/{id}',
            'POST api/v1/owner/costing/recipes/import-osh', 'POST api/v1/owner/costing/recipes/import-osh/preview', 'POST api/v1/owner/costing/ingredients/{id}/restore'] as $key) {
            $this->assertSame(404, $statuses[$key], $key);
        }
        $this->assertSame(422, $statuses['POST api/v1/owner/costing/ingredients/prices']);
        $this->assertSame(422, $statuses['POST api/v1/owner/costing/menu/what-if']);
        $this->assertSame(422, $statuses['POST api/v1/owner/costing/recipes/copy']);
        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->costing('GET', '/ingredients', [], $stranger)->assertOk()->json('data.ingredients'));
        $this->assertSame([], $this->costing('GET', '/menu', [], $stranger)->assertOk()->json('data.rows'));
        $this->assertSame($before, [IngredientPrice::count(), Recipe::count(), Ingredient::where('store_id', $this->store->id)->count()]);
    }

    /**
     * @param  array{device: \App\Models\Device, token: string}  $terminal
     */
    private function pinSession(array $terminal, User $user, string $pin): string
    {
        $this->givePin($user, $pin);

        return (string) $this->bearerJson('POST', "/api/v1/devices/{$terminal['device']->uuid}/staff-session", $terminal['token'], ['user_id' => $user->id, 'pin' => $pin])
            ->assertOk()->json('data.token');
    }

    public function test_a_pin_session_of_a_till_is_refused_even_for_the_owner(): void
    {
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $session = $this->pinSession($terminal, $this->owner, '4831');
        $this->grant(UserRole::MANAGER, Permission::COSTS_MANAGE);
        $managerSession = $this->pinSession($terminal, $this->manager, '5926');

        foreach ([$session, $managerSession, $terminal['token']] as $token) {
            foreach ($this->calls() as $key => [$method, $uri, $body]) {
                $status = $this->bearerJson($method, "/api/v1/owner/costing{$uri}", $token, $body)->getStatusCode();
                $this->assertContains($status, [401, 403], $key);
            }
        }
        $this->assertSame(1, Recipe::count());
        $this->assertSame(1, IngredientPrice::count());
    }
}
