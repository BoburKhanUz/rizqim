<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RolePermissionOverride;
use App\Models\StockReceipt;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosHallFixtures;
use Tests\TestCase;

/**
 * A2 leak guard (owner decision 2, 23.12.2026; the stock counterpart of Costing\Api\CostLeakGuardTest): quantities
 * may go to whoever the owner grants stock.view or stock.manage; what was PAID never does. In a store with receipts,
 * sold lines, a voided receipt and a bozorlik expense, no answer of a stock endpoint given to a cook, a cashier, a
 * waiter, a hostess or a courier holding stock.manage, or to a manager without a cost permission, carries a so'm
 * figure: neither a key that names one (cost, amount, value, price, total) nor one of the figures themselves (the
 * fixture's sums are numbers that appear nowhere else), also not in a refusal. The same scan runs over what the till,
 * the waiter, the kitchen and the catalogue answer with the ledger filled. The owner's and a cost-granted manager's
 * answers are the positive control: the same scan does find the keys and the figures there.
 */
class StockLeakGuardTest extends TestCase
{
    use RefreshDatabase;
    use PosHallFixtures;
    use StockApiFixtures;

    /** 7 kg of meat for 587 422.24: 83 917.4629 a kilogram, figures no other field of the fixture has */
    private const MEAT_AMOUNT = '587422.24';

    private const RICE_AMOUNT = '431986.55';

    private const EXPENSE_AMOUNT = '612345.67';

    /**
     * Digit runs of: the sums paid, the unit prices (83917.4629, 17279.462), the balance's value after 1 kg of meat
     * was sold (503504.78), of the rice (426802.71) and of both (930307.49), the expense and what is left of it (24923.43).
     */
    private const SECRETS = ['587422', '431986', '83917', '17279', '503504', '612345', '24923', '426802', '930307'];

    /** A key that names money on a stock answer */
    private const MONEY_KEY = '/(^|_)(cost|costs|amount|amounts|value|price|prices|total|sum|avg|average|paid)(_|$)/i';

    private Ingredient $meat;

    private Ingredient $rice;

    private StockReceipt $receipt;

    private StockReceipt $voided;

    private CashMovement $expense;

    /** @var list<string> the answers scanned, for the count at the end */
    private array $scanned = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosHall();
        $this->plov->product->update(['batch_tracked' => false]);

        $this->meat = $this->ingredient("Go'sht", 'kg');
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->saveRecipe(RecipeTarget::VARIANT, $this->shashlik->id, [[$this->meat, 100, 'g']]);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->plov->product_id, [[$this->rice, 300, 'g'], [$this->meat, 80, 'g']]);

        $this->expense = $this->expense('meat', self::EXPENSE_AMOUNT, null, 'Qassobga');
        $this->receipt = $this->received($this->receive([[$this->meat, '7', 'kg', self::MEAT_AMOUNT]], null, ['cash_movement_uuid' => $this->expense->uuid, 'note' => 'Qassob']));
        $this->voided = $this->received($this->receive([[$this->rice, '25', 'kg', self::RICE_AMOUNT]]));
        $this->stock('POST', "/receipts/{$this->voided->uuid}/void", ['reason' => 'Ikki marta kiritilgan'])->assertOk();
        $this->received($this->receive([[$this->rice, '25', 'kg', self::RICE_AMOUNT]]));
    }

    /** A sold line's rows, as the sweeper posts them. */
    private function sell(int $orderItemId): void
    {
        $ledger = app(StockLedger::class);
        $ledger->locked($this->store->id, fn () => $ledger->post($this->store->id, [
            StockPosting::sale($this->branch->id, $this->meat->id, '1', $orderItemId, now(), '83917.4629'),
            StockPosting::sale($this->branch->id, $this->rice->id, '0.3', $orderItemId, now(), '17279.4620'),
        ]));
    }

    /**
     * @return list<string> what the scan finds: money keys (when $keys) and secret figures, with their paths
     */
    private function findings(TestResponse $response, bool $keys): array
    {
        $found = [];
        // Random UUIDs can contain a secret digit run by chance: scan with them removed
        $scrub = fn (string $text): string => (string) preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '', $text);
        $walk = function (mixed $node, string $path) use (&$walk, &$found, $scrub, $keys): void {
            if (is_array($node)) {
                foreach ($node as $key => $value) {
                    if ($keys && is_string($key) && preg_match(self::MONEY_KEY, $key) === 1) {
                        $found[] = "key {$path}.{$key}";
                    }
                    $walk($value, "{$path}.{$key}");
                }

                return;
            }
            if (is_scalar($node)) {
                foreach (self::SECRETS as $secret) {
                    if (str_contains($scrub((string) $node), $secret)) {
                        $found[] = "value {$path} = {$node}";
                    }
                }
            }
        };
        $walk($response->json(), '');
        foreach (self::SECRETS as $secret) {
            if (str_contains($scrub((string) $response->getContent()), $secret)) {
                $found[] = "body contains {$secret}";
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * @param  list<int>  $statuses
     */
    private function assertClean(string $label, TestResponse $response, array $statuses = [200, 201], bool $keys = true): TestResponse
    {
        $this->assertContains($response->getStatusCode(), $statuses, "{$label}: {$response->getContent()}");
        $this->assertSame([], $this->findings($response, $keys), "{$label} shows money");
        $this->scanned[] = $label;

        return $response;
    }

    private function asUser(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1{$uri}", $data);
    }

    /**
     * Every stock answer $user can get, the refusals included, scanned. The writes are rolled back: the figures the
     * scan looks for stay what the fixture made them.
     */
    private function walkStock(string $who, User $user): void
    {
        $branch = "branch_id={$this->branch->id}";
        $this->assertFalse(app(\App\Domain\Pos\Stock\StockView::class)->seesMoney($user), $who);

        $balances = $this->assertClean("{$who} GET /balances", $this->stock('GET', "/balances?{$branch}", [], $user))->assertJsonPath('data.sees_money', false);
        // The control inside the walk: the quantities ARE there
        $rows = collect($balances->json('data.balances'))->keyBy('name');
        $this->assertSame(['6.000000', '24.700000'], [$rows["Go'sht"]['quantity'], $rows['Guruch']['quantity']], $who);
        $this->assertSame(['ingredient_id', 'name', 'base_unit', 'archived', 'quantity', 'negative', 'moved', 'last_in_at', 'last_movement_at', 'min_quantity', 'low', 'days_left'], array_keys($rows["Go'sht"]), $who);
        $this->assertSame(['count', 'negative'], array_keys($balances->json('data.summary')), $who);
        $this->assertClean("{$who} GET /balances?only=negative", $this->stock('GET', "/balances?{$branch}&only=negative", [], $user));

        $movements = $this->assertClean("{$who} GET /movements", $this->stock('GET', "/movements?{$branch}", [], $user));
        $this->assertCount(6, $movements->json('data.movements'), $who);
        $this->assertClean("{$who} GET /movements?ingredient_id", $this->stock('GET', "/movements?{$branch}&ingredient_id={$this->meat->id}&per_page=1", [], $user));
        $receipts = $this->assertClean("{$who} GET /receipts", $this->stock('GET', "/receipts?{$branch}", [], $user));
        $this->assertCount(3, $receipts->json('data.receipts'), $who);
        $this->assertSame(['ingredient_id', 'name', 'base_unit', 'quantity'], array_keys($receipts->json('data.receipts.0.lines.0')), $who);
        $this->assertClean("{$who} GET /receipts/{uuid}", $this->stock('GET', "/receipts/{$this->receipt->uuid}", [], $user));
        $this->assertClean("{$who} GET /receipts/{uuid} (voided)", $this->stock('GET', "/receipts/{$this->voided->uuid}", [], $user));
        $this->assertClean("{$who} GET /purchases", $this->stock('GET', "/purchases?{$branch}", [], $user))
            ->assertJsonPath('data.purchases.0.uuid', $this->expense->uuid)->assertJsonPath('data.purchases.0.received', true);

        DB::beginTransaction();
        try {
            // They type what they paid and get quantities back: neither their own sum nor anybody's price.
            // A wild sum is not compared with the owner's price (that would let them find it by trying sums) ...
            $line = fn (string $amount) => [[$this->meat, '2', 'kg', $amount]];
            $entered = $this->assertClean("{$who} POST /receipts", $this->receive($line('24'), $user, ['cash_movement_uuid' => $this->expense->uuid]));
            $this->assertStringNotContainsString('"24', (string) $entered->getContent(), $who);
            $entered->assertJsonPath('data.receipt.lines.0.quantity', '2.000000');
            $this->assertClean("{$who} POST /receipts (replayed)", $this->receive($line('24'), $user, [], (string) StockReceipt::orderByDesc('id')->value('idempotency_key')), [200]);
            // ... only with what they entered themselves; and the refusal names the line, not a figure
            $jump = $this->assertClean("{$who} POST /receipts (price_jump)", $this->receive($line('99999990'), $user), [422])->assertJsonPath('data.reason', 'price_jump');
            $this->assertSame(['index', 'ingredient_id', 'name'], array_keys($jump->json('data.lines.0')), $who);
            $this->assertStringNotContainsString('12.0000', (string) $jump->getContent(), $who);
            $this->assertStringNotContainsString('4999', (string) $jump->getContent(), $who);

            $this->assertClean("{$who} POST /receipts (422)", $this->receive([[$this->meat, '1', 'l', '5']], $user), [422]);
            $this->assertClean("{$who} POST /receipts (428)", $this->stock('POST', '/receipts', ['branch_id' => $this->branch->id, 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '1', 'unit' => 'kg']]], $user), [428]);
            $this->assertClean("{$who} POST /receipts/{uuid}/void", $this->stock('POST', "/receipts/{$this->receipt->uuid}/void", ['reason' => 'Sinov'], $user));
            $this->assertClean("{$who} POST /receipts/{uuid}/void (again)", $this->stock('POST', "/receipts/{$this->voided->uuid}/void", ['reason' => 'Sinov'], $user));
            $this->assertClean("{$who} GET /movements (after)", $this->stock('GET', "/movements?{$branch}", [], $user));
            $this->assertClean("{$who} GET /balances (after)", $this->stock('GET', "/balances?{$branch}", [], $user));
        } finally {
            DB::rollBack();
        }

        // What their sign-in says they may do, and the owner's cost pages
        $this->assertClean("{$who} GET /me/permissions", $this->asUser($user, 'GET', '/me/permissions'), [200], false);
        foreach (['/owner/costing/ingredients', "/owner/costing/ingredients/{$this->meat->id}/prices", '/owner/costing/menu', '/owner/reports/profit?from=2026-12-01&to=2026-12-22'] as $uri) {
            $this->assertContains($this->asUser($user, 'GET', $uri)->getStatusCode(), [403, 404], "{$who} {$uri}");
        }
    }

    public function test_the_scan_finds_the_money_on_the_owners_answers(): void
    {
        $this->sell(9001);
        $branch = "branch_id={$this->branch->id}";
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);

        foreach (['owner' => $this->owner, 'manager with costs.view' => $this->manager] as $who => $user) {
            foreach (["/balances?{$branch}", "/movements?{$branch}", "/receipts?{$branch}", "/receipts/{$this->receipt->uuid}", "/purchases?{$branch}"] as $uri) {
                $found = implode("\n", $this->findings($this->stock('GET', $uri, [], $user)->assertOk(), true));
                $this->assertStringContainsString('key ', $found, "{$who} {$uri}");
                $this->assertStringContainsString('value ', $found, "{$who} {$uri}");
            }
        }
        // Each secret is really somewhere on the owner's pages (a figure nobody shows would prove nothing)
        $all = '';
        foreach (["/balances?{$branch}", "/movements?{$branch}", "/receipts?{$branch}", "/purchases?{$branch}"] as $uri) {
            $all .= $this->stock('GET', $uri)->getContent();
        }
        foreach (self::SECRETS as $secret) {
            $this->assertStringContainsString($secret, $all, $secret);
        }
        $this->stock('GET', "/balances?{$branch}")->assertJsonPath('data.sees_money', true)->assertJsonPath('data.summary.value', '930307.49');
        // A jump is explained with figures to those who may see them
        $this->receive([[$this->meat, '1', 'kg', '9']])->assertStatus(422)->assertJsonPath('data.lines.0.current_price', '83917.4629')->assertJsonPath('data.lines.0.new_price', '9.0000');
    }

    public function test_no_floor_role_holding_stock_manage_is_shown_money(): void
    {
        $this->sell(9001);
        $staff = [];
        foreach ([UserRole::COOK, UserRole::CASHIER, UserRole::WAITER, UserRole::HOSTESS, UserRole::COURIER] as $role) {
            $this->grant($role, Permission::STOCK_MANAGE);
            $staff["{$role->value} (branch)"] = $this->makeStaff($role, $this->branch);
            $staff["{$role->value} (store-wide)"] = $this->makeStaff($role);
        }
        foreach ($staff as $who => $user) {
            $this->walkStock($who, $user);
        }

        // A cost override that should never have been made (a row written past the service) changes nothing for them
        foreach (RolePermissions::overridableRoles() as $role) {
            if ($role !== UserRole::MANAGER) {
                foreach (Permission::costReaders() as $permission) {
                    RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => $role->value, 'permission' => $permission->value, 'allowed' => true]);
                }
            }
        }
        PermissionService::forgetStore($this->store->id);
        $this->assertTrue(app(PermissionService::class)->has($staff['cook (branch)'], Permission::COSTS_VIEW));
        $this->walkStock('cook with a cost override row', $staff['cook (branch)']);
        $this->walkStock('cashier with a cost override row', $staff['cashier (store-wide)']);

        $this->assertGreaterThanOrEqual(12 * 18, count($this->scanned));
    }

    public function test_a_cook_with_stock_view_only_reads_quantities(): void
    {
        $this->sell(9001);
        $this->grant(UserRole::COOK, Permission::STOCK_VIEW);
        $cook = $this->makeCook($this->branch);
        $branch = "branch_id={$this->branch->id}";

        foreach (["/balances?{$branch}", "/balances?{$branch}&only=moved", "/movements?{$branch}", "/movements?{$branch}&kind=in", "/receipts?{$branch}", "/receipts?{$branch}&voided=1", "/receipts/{$this->receipt->uuid}", "/receipts/{$this->voided->uuid}"] as $uri) {
            $this->assertClean("cook GET {$uri}", $this->stock('GET', $uri, [], $cook))->assertJsonMissingPath('data.total_amount');
        }
        // What stock.view does not open is refused without a figure
        $this->assertClean('cook GET /purchases', $this->stock('GET', "/purchases?{$branch}", [], $cook), [403]);
        $this->assertClean('cook POST /receipts', $this->receive([[$this->meat, '1', 'kg', '9']], $cook), [403]);
        $this->assertClean('cook POST void', $this->stock('POST', "/receipts/{$this->receipt->uuid}/void", ['reason' => 'Sinov'], $cook), [403]);
        $this->assertCount(11, $this->scanned);
    }

    public function test_a_manager_without_a_cost_permission_enters_receipts_but_sees_no_money(): void
    {
        $this->sell(9001);
        $this->assertFalse(app(PermissionService::class)->has($this->manager, Permission::COSTS_VIEW));
        $this->walkStock('branch manager', $this->manager);
        $this->walkStock('store-wide manager', $this->makeStaff(UserRole::MANAGER));

        // costs.manage alone is a cost permission too
        $this->grant(UserRole::MANAGER, Permission::COSTS_MANAGE);
        $this->stock('GET', "/balances?branch_id={$this->branch->id}", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', true)->assertJsonPath('data.balances.0.avg_cost', '83917.4629');
    }

    public function test_no_till_waiter_kitchen_or_catalogue_answer_shows_what_the_stock_cost(): void
    {
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $waiter = $this->pinSession($terminal, $this->waiter);
        $cashier = $this->pinSession($this->pairTerminal($this->owner, $this->branch), $this->cashier, '5926');
        $cook = $this->makeCook($this->branch);
        // Even granted: a PIN session and the floor's own screens carry no stock money
        foreach ([UserRole::WAITER, UserRole::CASHIER, UserRole::COOK] as $role) {
            $this->grant($role, Permission::STOCK_MANAGE);
        }
        $branch = "branch_id={$this->branch->id}";

        $opened = $this->assertClean('waiter POST /pos/orders', $this->openPos($waiter, $this->table, 2, ['items' => [
            $this->line($this->shashlik, 2), $this->line($this->plov, '1.5'),
        ], 'send' => true]), [200, 201], false);
        $order = Order::where('uuid', $opened->json('data.uuid'))->firstOrFail();
        // The lines' ingredients left the store room (as the sweeper posts them once the bill is paid)
        $this->sell((int) OrderItem::where('order_id', $order->id)->orderBy('id')->value('id'));

        // A3: a threshold, a write-off and an approved count exist too; none of them reaches a floor screen
        $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [['ingredient_id' => $this->meat->id, 'min_quantity' => '100', 'unit' => 'kg']]])->assertOk();
        $this->stock('POST', '/writeoffs', ['branch_id' => $this->branch->id, 'reason' => 'spoiled', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'lines' => [['ingredient_id' => $this->rice->id, 'quantity' => '1', 'unit' => 'kg']]])->assertCreated();
        $counted = (string) $this->stock('POST', '/counts', ['branch_id' => $this->branch->id, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()], $this->manager)->assertCreated()->json('data.count.uuid');
        $this->stock('PUT', "/counts/{$counted}/lines", ['lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '5', 'unit' => 'kg']]], $this->manager)->assertOk();
        $this->stock('POST', "/counts/{$counted}/submit", [], $this->manager)->assertOk();
        $this->stock('POST', "/counts/{$counted}/post")->assertOk();

        $stockKey = '/(^|_)(avg_cost|unit_cost|avg_cost_after|received_amount|remaining_amount|quantity_after|stock_receipt|stock_movement|ingredient_stock|stock_count|stock_writeoff|stock_threshold|days_left|low_count|differing_lines|variance)(_|$)/i';
        $noStockKeys = function (string $label, TestResponse $response) use (&$noStockKeys, $stockKey): void {
            $walk = function (mixed $node, string $path) use (&$walk, $stockKey, $label): void {
                if (is_array($node)) {
                    foreach ($node as $key => $value) {
                        $this->assertFalse(is_string($key) && preg_match($stockKey, $key) === 1, "{$label}: {$path}.{$key}");
                        $walk($value, "{$path}.{$key}");
                    }
                }
            };
            $walk($response->json(), '');
        };
        $clean = function (string $label, TestResponse $response) use ($noStockKeys): void {
            $noStockKeys($label, $this->assertClean($label, $response, [200, 201], false));
        };

        foreach (['waiter' => $waiter, 'cashier' => $cashier] as $who => $session) {
            $clean("{$who} GET /pos/bootstrap", $this->pos($session, 'GET', "/pos/bootstrap?{$branch}"));
            $clean("{$who} GET /pos/catalog", $this->pos($session, 'GET', "/pos/catalog?{$branch}"));
            $clean("{$who} GET /pos/orders", $this->pos($session, 'GET', "/pos/orders?{$branch}"));
            $clean("{$who} GET /pos/orders/{uuid}", $this->pos($session, 'GET', "/pos/orders/{$order->uuid}"));
            $clean("{$who} GET /pos/floor", $this->pos($session, 'GET', "/pos/floor?{$branch}"));
            $clean("{$who} GET /me/permissions", $this->pos($session, 'GET', '/me/permissions'));
            foreach (["/owner/stock/balances?{$branch}", "/owner/stock/movements?{$branch}", "/owner/stock/receipts?{$branch}", "/owner/stock/purchases?{$branch}", "/owner/stock/counts?{$branch}", "/owner/stock/counts/{$counted}", "/owner/stock/counts/{$counted}/review", "/owner/stock/counts/{$counted}/variance", "/owner/stock/writeoffs?{$branch}", "/owner/stock/waste?{$branch}", "/owner/stock/no-recipe?{$branch}"] as $uri) {
                $this->assertContains($this->pos($session, 'GET', $uri)->getStatusCode(), [401, 403], "{$who} {$uri}");
            }
        }
        $clean('cashier POST /pos/orders/{uuid}/bills', $this->pos($cashier, 'POST', "/pos/orders/{$order->uuid}/bills", ['version' => (int) $order->refresh()->version, 'mode' => 'single']));
        $clean('cashier GET /pos/orders/{uuid}/bills', $this->pos($cashier, 'GET', "/pos/orders/{$order->uuid}/bills"));
        $clean('till GET /terminal', $this->bearerJson('GET', '/api/v1/terminal', $terminal['token']));
        $clean('cook GET /staff/kitchen/tickets', $this->asUser($cook, 'GET', "/staff/kitchen/tickets?{$branch}"));
        $clean('cook GET /staff/orders', $this->asUser($cook, 'GET', '/staff/orders'));
        $clean('waiter GET /staff/orders/{uuid}', $this->asUser($this->waiter, 'GET', "/staff/orders/{$order->uuid}"));
        $clean('customer GET /catalog', $this->asUser($this->customer, 'GET', "/catalog?store_id={$this->store->id}"));
        $clean('customer GET /catalog/availability', $this->asUser($this->customer, 'GET', "/catalog/availability?store_id={$this->store->id}&branch_id={$this->branch->id}"));
        $this->assertContains($this->asUser($this->customer, 'GET', "/owner/stock/balances?{$branch}")->getStatusCode(), [403, 404]);

        $this->assertGreaterThanOrEqual(21, count($this->scanned));
    }

    public function test_the_classes_that_build_the_floors_answers_do_not_read_the_stock_code(): void
    {
        $files = array_merge(
            glob(app_path('Domain/Pos/*/*Presenter.php')) ?: [],
            glob(app_path('Domain/Pos/*/*BootstrapSection.php')) ?: [],
            glob(app_path('Http/Controllers/Api/V1/Pos/*.php')) ?: [],
            glob(app_path('Http/Controllers/Api/V1/Catalog/*.php')) ?: [],
            glob(app_path('Http/Controllers/Api/V1/Menu/*.php')) ?: [],
            [
                app_path('Domain/Pos/Setup/PosBootstrap.php'), app_path('Domain/Pos/Setup/MenuVersion.php'), app_path('Services/Catalog/CatalogPresenter.php'),
                app_path('Services/Order/StaffOrderPresenter.php'), app_path('Http/Controllers/Api/V1/Management/IngredientController.php'),
            ],
        );
        $this->assertGreaterThan(40, count($files));
        foreach ($files as $file) {
            $this->assertFileExists($file);
            $source = (string) file_get_contents($file);
            foreach (['Domain\\Pos\\Stock', 'StockMovement', 'IngredientStock', 'StockReceipt', 'stock_movements', 'ingredient_stocks', 'stock_receipts', 'avg_cost', 'StockCount', 'StockWriteoff', 'StockThreshold', 'LowStock', 'stock_counts', 'stock_writeoffs', 'stock_thresholds'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $source, str_replace(app_path(), 'app', $file) . " reads {$forbidden}");
            }
        }

        // And the stock answers themselves put a so'm figure behind one switch only
        $view = (string) file_get_contents(app_path('Domain/Pos/Stock/StockView.php'));
        $this->assertSame(1, substr_count($view, 'Permission::roleMaySeeCosts('));
        foreach (glob(app_path('Http/Controllers/Api/V1/Management/Stock/*Controller.php')) ?: [] as $file) {
            $source = (string) file_get_contents($file);
            $this->assertStringNotContainsString('COSTS_', $source, basename($file));
            $this->assertStringContainsString('seesMoney(', $source, basename($file));
        }
    }
}
