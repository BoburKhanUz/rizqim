<?php

namespace Tests\Feature\Stock\Api;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\IngredientStock;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * A2 (owner decisions 1 and 2, 23.12.2026): who reaches the stock pages. stock.view reads, stock.manage also enters
 * and voids receipts; the owner and a manager hold both by default, every other role only by the owner's grant, and
 * unlike the costing pages ANY role may be granted them (a cook, a cashier). A PIN session of a till never, a
 * customer and a guest never, another store never. (What they may SEE there is StockLeakGuardTest.)
 */
class StockPermissionsTest extends TestCase
{
    use RefreshDatabase;
    use AccessFixtures;
    use StockApiFixtures;

    private Ingredient $meat;

    private StockReceipt $receipt;

    private CashMovement $expense;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->expense = $this->expense('meat', '950000');
        $this->receipt = $this->received($this->receive([[$this->meat, '10', 'kg', '950000']], null, ['cash_movement_uuid' => $this->expense->uuid]));
    }

    /**
     * Every stock route with a body the owner's call succeeds with: [method, uri, body, needs stock.manage].
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: bool}>
     */
    private function calls(): array
    {
        $branch = "branch_id={$this->branch->id}";

        return [
            'GET api/v1/owner/stock/balances' => ['GET', "/balances?{$branch}", [], false],
            'GET api/v1/owner/stock/movements' => ['GET', "/movements?{$branch}", [], false],
            'GET api/v1/owner/stock/receipts' => ['GET', "/receipts?{$branch}", [], false],
            'GET api/v1/owner/stock/receipts/{uuid}' => ['GET', "/receipts/{$this->receipt->uuid}", [], false],
            'GET api/v1/owner/stock/purchases' => ['GET', "/purchases?{$branch}", [], true],
            'POST api/v1/owner/stock/receipts' => ['POST', '/receipts', [
                'branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
                'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '2', 'unit' => 'kg', 'amount' => '190000']],
            ], true],
            'POST api/v1/owner/stock/receipts/{uuid}/void' => ['POST', "/receipts/{$this->receipt->uuid}/void", ['reason' => 'Sinov'], true],
        ];
    }

    /**
     * What $user (or a bearer token) gets from every call, each inside a transaction that is rolled back.
     *
     * @return array<string, int>
     */
    private function statuses(User|string|null $user): array
    {
        $statuses = [];
        foreach ($this->calls() as $key => [$method, $uri, $body]) {
            DB::beginTransaction();
            try {
                $this->app['auth']->forgetGuards();
                $this->flushHeaders();
                $request = match (true) {
                    $user === null => $this,
                    is_string($user) => $this->withToken($user),
                    default => $this->actingAs($user, 'sanctum'),
                };
                $statuses[$key] = $request->json($method, "/api/v1/owner/stock{$uri}", $body)->getStatusCode();
            } finally {
                DB::rollBack();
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

    /** @param array<string, int> $statuses */
    private function assertAllowed(array $statuses, string $who): void
    {
        foreach ($statuses as $key => $status) {
            $this->assertContains($status, [200, 201], "{$who}: {$key}");
        }
    }

    public function test_the_calls_cover_every_stock_route(): void
    {
        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/owner/stock')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                // A3's routes (counts, write-offs, thresholds, reports) have their own matrix: StockControlPermissionsTest
                if (isset(StockControlPermissionsTest::ROUTES["{$method} {$route->uri()}"])) {
                    continue;
                }
                // A receipt from a photo (docs/STOCK_PHOTO.md) sends files: its calls are StockImportTest's, the gates are these
                $photo = str_starts_with($route->uri(), 'api/v1/owner/stock/imports');
                if (!$photo) {
                    $routes[] = "{$method} {$route->uri()}";
                }
                $middleware = $route->gatherMiddleware();
                // A signed-in member of a store's staff, bound to the tenant, never a PIN session of a till
                foreach (['auth:sanctum', 'staff.store', 'tenant', 'not-staff-session'] as $required) {
                    $this->assertContains($required, $middleware, "{$method} {$route->uri()}");
                }
                $permission = implode(',', array_filter($middleware, fn ($name) => is_string($name) && str_starts_with($name, 'permission:')));
                $this->assertContains($permission, $photo ? ['permission:stock.manage'] : ['permission:stock.view,stock.manage', 'permission:stock.manage'], "{$method} {$route->uri()}");
                foreach ($middleware as $name) {
                    if ($name === 'billing.unlocked' && $photo && $method === 'POST' && !str_ends_with($route->uri(), '/apply')) {
                        continue; // to have a photo read costs RIZQIM money: the one thing a locked store cannot do here
                    }
                    // Any role the owner granted (no role: gate), on every plan, in every format, also while billing is locked
                    $this->assertFalse(
                        is_string($name) && (str_starts_with($name, 'role:') || str_starts_with($name, 'pos.module') || str_starts_with($name, 'plan.feature') || $name === 'billing.unlocked'),
                        "{$method} {$route->uri()}: {$name}",
                    );
                }
            }
        }
        $this->assertEqualsCanonicalizing($routes, array_keys($this->calls()));

        foreach ($this->calls() as $key => [, , , $manage]) {
            [$verb, $path] = explode(' ', $key, 2);
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === $path && in_array($verb, $route->methods(), true));
            $this->assertSame($manage, in_array('permission:stock.manage', $route->gatherMiddleware(), true), $key);
        }
    }

    public function test_the_defaults_give_stock_to_the_owner_and_the_manager(): void
    {
        foreach (UserRole::cases() as $role) {
            $has = array_values(array_filter(RolePermissions::for($role), fn (Permission $permission) => in_array($permission, Permission::stockReaders(), true)));
            $this->assertCount(in_array($role, [UserRole::OWNER, UserRole::SUPER_ADMIN, UserRole::MANAGER], true) ? 2 : 0, $has, $role->value);
        }
        foreach (RolePermissions::overridableRoles() as $role) {
            $this->assertTrue(Permission::STOCK_VIEW->isGrantableTo($role), $role->value);
            $this->assertTrue(Permission::STOCK_MANAGE->isGrantableTo($role), $role->value);
        }

        $this->assertAllowed($this->statuses($this->owner), 'owner');
        $this->assertAllowed($this->statuses($this->manager), 'branch manager');
        $this->assertAllowed($this->statuses($this->makeStaff(UserRole::MANAGER)), 'store-wide manager');
    }

    public function test_every_other_role_is_refused_until_the_owner_grants_it(): void
    {
        foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK, UserRole::HOSTESS, UserRole::COURIER] as $role) {
            $bound = $this->makeStaff($role, $this->branch);
            $storeWide = $this->makeStaff($role);
            $elsewhere = $this->makeStaff($role, $this->otherBranch);

            foreach ([$bound, $storeWide, $elsewhere] as $user) {
                $this->assertSame($this->expect(403, 403), $this->statuses($user), $role->value);
            }
            $this->app['auth']->forgetGuards();
            $this->assertStringNotContainsString('stock.', (string) $this->actingAs($bound, 'sanctum')->getJson('/api/v1/me/permissions')->assertOk()->getContent());

            // stock.view: reads only
            $this->grant($role, Permission::STOCK_VIEW);
            foreach ([$bound, $storeWide] as $user) {
                $this->assertSame($this->expect(200, 403), $this->statuses($user), "{$role->value} with stock.view");
            }
            $this->app['auth']->forgetGuards();
            $this->assertStringContainsString('stock.view', (string) $this->actingAs($bound, 'sanctum')->getJson('/api/v1/me/permissions')->getContent());

            // stock.manage alone: reads with it, enters and voids
            $this->grant($role, Permission::STOCK_VIEW, false);
            $this->grant($role, Permission::STOCK_MANAGE);
            $this->assertAllowed($this->statuses($bound), "{$role->value} with stock.manage");
            $this->assertAllowed($this->statuses($storeWide), "store-wide {$role->value} with stock.manage");
            // Bound to another branch: this branch and its receipt are not theirs
            $this->assertSame($this->expect(403, 403), $this->statuses($elsewhere), "{$role->value} of another branch");

            // Taken away again
            $this->grant($role, Permission::STOCK_MANAGE, false);
            $this->assertSame($this->expect(403, 403), $this->statuses($bound), "{$role->value} after the grant was taken away");
        }

        // The manager's default can be taken away too
        $this->grant(UserRole::MANAGER, Permission::STOCK_VIEW, false);
        $this->grant(UserRole::MANAGER, Permission::STOCK_MANAGE, false);
        $this->assertSame($this->expect(403, 403), $this->statuses($this->manager));
    }

    public function test_a_guest_a_customer_and_a_pin_session_get_nothing(): void
    {
        $this->assertSame($this->expect(401, 401), $this->statuses(null));
        foreach ($this->statuses($this->customer) as $key => $status) {
            $this->assertContains($status, [403, 404], "customer: {$key}");
        }

        // A till: its own token, and a PIN session on it, even the owner's and a granted cook's
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $session = function (User $user, string $pin) use ($terminal): string {
            $this->givePin($user, $pin);

            return (string) $this->bearerJson('POST', "/api/v1/devices/{$terminal['device']->uuid}/staff-session", $terminal['token'], ['user_id' => $user->id, 'pin' => $pin])->assertOk()->json('data.token');
        };
        $tokens = ['terminal' => $terminal['token'], 'owner PIN' => $session($this->owner, '4831'), 'manager PIN' => $session($this->manager, '5926'), 'cook PIN' => $session($cook, '7153')];
        $before = [StockReceipt::count(), StockMovement::count()];
        foreach ($tokens as $who => $token) {
            foreach ($this->calls() as $key => [$method, $uri, $body]) {
                $status = $this->bearerJson($method, "/api/v1/owner/stock{$uri}", $token, $body)->getStatusCode();
                $this->assertContains($status, [401, 403], "{$who}: {$key}");
            }
        }
        $this->assertSame($before, [StockReceipt::count(), StockMovement::count()]);
        $this->assertNull($this->receipt->refresh()->voided_at);
    }

    public function test_another_store_reaches_nothing_of_this_one(): void
    {
        $foreign = $this->makeStore('Begona oshxona');
        $foreignBranch = $this->makeBranch($foreign, 'Begona filial');
        $stranger = $this->makeStaff(UserRole::OWNER, null, $foreign);
        $theirs = $this->ingredient('Sabzi', 'kg', null, 'raw', $foreign);
        $before = [StockReceipt::count(), StockMovement::count(), IngredientStock::count()];

        // This store's branch and receipt do not exist for them
        foreach ($this->statuses($stranger) as $key => $status) {
            $this->assertSame(404, $status, $key);
        }
        // In their own branch: this store's ingredient and expense are refused, their lists show nothing of it
        $this->receive([[$this->meat, '1', 'kg']], $stranger, [], null, $foreignBranch)->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
        $this->receive([[$theirs, '1', 'kg']], $stranger, ['cash_movement_uuid' => $this->expense->uuid], null, $foreignBranch)->assertStatus(422)->assertJsonValidationErrors('cash_movement_uuid');
        $this->assertSame($before, [StockReceipt::count(), StockMovement::count(), IngredientStock::count()]);

        $query = "branch_id={$foreignBranch->id}";
        $this->assertSame(['Sabzi'], array_column($this->stock('GET', "/balances?{$query}", [], $stranger)->assertOk()->json('data.balances'), 'name'));
        $this->assertSame([], $this->stock('GET', "/movements?{$query}", [], $stranger)->assertOk()->json('data.movements'));
        $this->assertSame([], $this->stock('GET', "/movements?{$query}&ingredient_id={$this->meat->id}", [], $stranger)->assertOk()->json('data.movements'));
        $this->assertSame([], $this->stock('GET', "/receipts?{$query}", [], $stranger)->assertOk()->json('data.receipts'));
        $this->assertSame([], $this->stock('GET', "/purchases?{$query}", [], $stranger)->assertOk()->json('data.purchases'));

        // A member of the platform's team is no store's staff
        $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN, 'store_id' => null]);
        foreach ($this->statuses($admin) as $key => $status) {
            $this->assertContains($status, [403, 404], "super admin: {$key}");
        }
        $this->assertTrue(app(PermissionService::class)->has($this->owner, Permission::STOCK_MANAGE));
    }
}
