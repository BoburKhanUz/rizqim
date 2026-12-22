<?php

namespace Tests\Feature\Costing\Api;

use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosHallFixtures;
use Tests\TestCase;

/**
 * A1 leak guard (design 4, owner decision 22.12.2026): what a dish costs is the owner's business. In a store whose
 * whole menu is costed (prices, recipes of dishes, variants, a modifier and a prepared ingredient, costed sold lines),
 * NO answer the cashier, the waiter, the cook, a till, the customer or a guest of the Mini App gets carries a cost:
 * neither a key that names one (cost, margin, recipe, food cost, an ingredient's price, the supplier note) nor one of
 * the figures themselves (the fixture's prices and costs are numbers that appear nowhere else). The same holds for the
 * menu endpoints of a manager who was not granted costs.view. The owner's costing pages are the positive control: the
 * same scan does find the keys and the figures there.
 */
class CostLeakGuardTest extends TestCase
{
    use RefreshDatabase;
    use PosHallFixtures;
    use CostingApiFixtures;

    /** So'm per kg of meat: 100 g cost 8 391.75, the figure no other field of the fixture has */
    private const MEAT_PRICE = '83917.4625';

    /** Digit runs of the meat price, of the costs made from it, and the supplier note */
    private const SECRETS = ['83917', '8391.7', '4195.8', '6713.3', 'MAXFIY-TAMINOTCHI'];

    private const COST_KEY = '/(^|_)(cost|costs|costing|margin|margins|recipe|recipes|profit|supplier|base_unit|price_since|price_missing|ingredient_price|ingredient_prices)(_|$)/i';

    private Modifier $extraMeat;

    /** @var list<string> the endpoints scanned, for the count at the end */
    private array $scanned = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosHall();
        // The ingredient stop-list is on (its endpoint is one of the scanned ones)
        $this->branch->forceFill(['pos_settings' => PosSettings::withFormat($this->branch->pos_settings, FormatProfile::CHOYXONA, ['ingredient_stoplist' => true])])->save();

        // Osh is sold by the kilogram without a qozon in this test
        $this->plov->product->update(['batch_tracked' => false]);

        $meat = $this->ingredient("Go'sht", 'kg', self::MEAT_PRICE);
        $meat->forceFill(['supplier_note' => 'MAXFIY-TAMINOTCHI'])->save();
        $marinade = $this->ingredient('Marinad', 'kg', null, 'prepared');
        $this->saveRecipe(RecipeTarget::INGREDIENT, $marinade->id, [[$meat, 1, 'kg']]);

        // Every dish of the hall menu and the Mini App's burger is costed: 100 g, 50 g or 80 g of the meat
        $this->saveRecipe(RecipeTarget::VARIANT, $this->shashlik->id, [[$meat, 100, 'g']]);
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']]);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->tea->product_id, [[$marinade, 50, 'g']]);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->plov->product_id, [[$meat, 80, 'g']]);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->bread->product_id, [[$meat, 100, 'g']]);
        $group = $this->makeGroup("Qo'shimchalar", ["Qo'shimcha go'sht" => 12000], [], [], $this->shashlik->product);
        $this->product->modifierGroups()->attach($group->id);
        $this->extraMeat = $this->modifier($group, "Qo'shimcha go'sht");
        $this->saveRecipe(RecipeTarget::MODIFIER, $this->extraMeat->id, [[$meat, 50, 'g']]);
        $meat->products()->attach($this->shashlik->product_id, ['is_critical' => true]);
    }

    /**
     * Sold lines get their cost rows (as the sweeper writes them), so that an order's payload has something to leak.
     */
    private function costLines(Order $order): void
    {
        if (!Schema::hasTable('order_item_costs')) {
            return;
        }
        foreach (OrderItem::where('order_id', $order->id)->get() as $item) {
            OrderItemCost::query()->updateOrCreate(['order_item_id' => $item->id], [
                'order_id' => $order->id, 'store_id' => $order->store_id, 'branch_id' => $order->branch_id, 'product_variant_id' => $item->product_variant_id,
                'sold_at' => now(), 'quantity' => $item->quantity, 'unit_cost' => '8391.7463', 'modifiers_cost' => '4195.87', 'cost_total' => '8391.75',
                'status' => OrderItemCost::COSTED, 'cost_source' => OrderItemCost::SOURCE_RECIPE_PRICE, 'computed_at' => now(),
            ]);
        }
    }

    /**
     * @return list<string> what the scan finds in the answer: cost keys and secret figures, with their paths
     */
    private function findings(TestResponse $response): array
    {
        $found = [];
        // Random UUIDs can contain a secret digit run by chance: scan with them removed.
        $scrub = fn (string $text): string => (string) preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '', $text);
        $walk = function (mixed $node, string $path) use (&$walk, &$found, $scrub): void {
            if (is_array($node)) {
                foreach ($node as $key => $value) {
                    if (is_string($key) && preg_match(self::COST_KEY, $key) === 1) {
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

    private function assertClean(string $label, TestResponse $response): TestResponse
    {
        $this->assertContains($response->getStatusCode(), [200, 201], "{$label}: {$response->getContent()}");
        $this->assertSame([], $this->findings($response), "{$label} shows a cost");
        $this->scanned[] = $label;

        return $response;
    }

    private function asUser(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1{$uri}", $data);
    }

    public function test_the_scan_finds_the_costs_on_the_owners_pages(): void
    {
        foreach (['/owner/costing/menu', '/owner/costing/ingredients', "/owner/costing/recipes/variant/{$this->shashlik->id}"] as $uri) {
            $found = implode("\n", $this->findings($this->asUser($this->owner, 'GET', $uri)->assertOk()));
            $this->assertStringContainsString('key ', $found, $uri);
            $this->assertStringContainsString('value ', $found, $uri);
        }
    }

    public function test_no_guest_or_customer_answer_of_the_mini_app_shows_a_cost(): void
    {
        // Not signed in: nothing at all
        $this->app['auth']->forgetGuards();
        $this->assertSame(401, $this->getJson("/api/v1/catalog?store_id={$this->store->id}")->getStatusCode());
        $this->assertClean('customer GET /catalog/availability', $this->asUser($this->customer, 'GET', "/catalog/availability?store_id={$this->store->id}&branch_id={$this->branch->id}"));
        $this->assertClean('customer GET /stores', $this->asUser($this->customer, 'GET', '/stores'));

        $placed = $this->assertClean('customer POST /orders', $this->order([[
            'variant_id' => $this->variant->uuid, 'quantity' => 2, 'modifiers' => [['id' => $this->extraMeat->uuid, 'quantity' => 1]],
        ]]));
        $order = Order::where('uuid', $placed->json('data.order_uuid'))->firstOrFail();
        $this->costLines($order);

        $this->assertClean('customer GET /catalog', $this->asUser($this->customer, 'GET', "/catalog?store_id={$this->store->id}"));
        $this->assertClean('customer GET /orders', $this->asUser($this->customer, 'GET', '/orders'));
        $this->assertClean('customer GET /notifications', $this->asUser($this->customer, 'GET', '/notifications'));

        // The store's staff see the order, not what it cost
        $this->assertClean('manager GET /staff/orders', $this->asUser($this->manager, 'GET', '/staff/orders'));
        $this->assertClean('manager GET /staff/orders/{uuid}', $this->asUser($this->manager, 'GET', "/staff/orders/{$order->uuid}"));

        foreach (['/owner/costing/menu', '/owner/costing/ingredients', '/owner/reports/profit'] as $uri) {
            $this->assertContains($this->asUser($this->customer, 'GET', $uri)->getStatusCode(), [403, 404], $uri);
        }
        $this->assertCount(8, $this->scanned);
    }

    public function test_no_till_waiter_cashier_or_kitchen_answer_shows_a_cost(): void
    {
        // Two tills: a terminal holds one PIN session at a time
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $waiter = $this->pinSession($terminal, $this->waiter);
        $cashier = $this->pinSession($this->pairTerminal($this->owner, $this->branch), $this->cashier, '5926');
        $cook = $this->makeCook($this->branch);
        $branch = "branch_id={$this->branch->id}";

        // The waiter opens a table: a piece dish with a costed modifier, tea, and osh by the kilogram
        $opened = $this->assertClean('waiter POST /pos/orders', $this->openPos($waiter, $this->table, 2, ['items' => [
            $this->line($this->shashlik, 2, ['modifiers' => [['id' => $this->extraMeat->uuid, 'quantity' => 1]]]),
            $this->line($this->tea, 1),
            $this->line($this->plov, '1.5'),
        ], 'send' => true]));
        $order = Order::where('uuid', $opened->json('data.uuid'))->firstOrFail();
        $this->assertSame(3, OrderItem::where('order_id', $order->id)->whereNull('voided_at')->count());
        $this->costLines($order);

        foreach (['waiter' => $waiter, 'cashier' => $cashier] as $who => $session) {
            $this->assertClean("{$who} GET /pos/bootstrap", $this->pos($session, 'GET', "/pos/bootstrap?{$branch}"));
            $this->assertClean("{$who} GET /pos/catalog", $this->pos($session, 'GET', "/pos/catalog?{$branch}"));
            $this->assertClean("{$who} GET /pos/orders", $this->pos($session, 'GET', "/pos/orders?{$branch}"));
            $this->assertClean("{$who} GET /pos/orders/{uuid}", $this->pos($session, 'GET', "/pos/orders/{$order->uuid}"));
            $this->assertClean("{$who} GET /pos/floor", $this->pos($session, 'GET', "/pos/floor?{$branch}"));
            $this->assertClean("{$who} GET /me/permissions", $this->pos($session, 'GET', '/me/permissions'));
            $this->assertClean("{$who} GET /owner/ingredients", $this->pos($session, 'GET', "/owner/ingredients?{$branch}"));
            foreach (['/owner/costing/menu', '/owner/costing/ingredients', "/owner/costing/recipes/variant/{$this->shashlik->id}", '/owner/reports/profit'] as $uri) {
                $this->assertContains($this->pos($session, 'GET', $uri)->getStatusCode(), [401, 403, 404], "{$who} {$uri}");
            }
        }

        // The bill and its print payload
        $this->assertClean('cashier POST /pos/orders/{uuid}/bills', $this->pos($cashier, 'POST', "/pos/orders/{$order->uuid}/bills", ['version' => (int) $order->refresh()->version, 'mode' => 'single']));
        $this->assertClean('cashier GET /pos/orders/{uuid}/bills', $this->pos($cashier, 'GET', "/pos/orders/{$order->uuid}/bills"));
        $this->assertClean('cashier GET /pos/orders/{uuid} (billed)', $this->pos($cashier, 'GET', "/pos/orders/{$order->uuid}"));

        // The till itself (terminal token), the kitchen, and the order lists of the store's staff
        $this->assertClean('till GET /terminal', $this->bearerJson('GET', '/api/v1/terminal', $terminal['token']));
        $this->assertClean('till GET /terminal/staff', $this->bearerJson('GET', '/api/v1/terminal/staff', $terminal['token']));
        $this->assertClean('cook GET /staff/kitchen/tickets', $this->asUser($cook, 'GET', "/staff/kitchen/tickets?{$branch}"));
        $this->assertClean('cook GET /staff/orders', $this->asUser($cook, 'GET', '/staff/orders'));
        $this->assertClean('cashier GET /staff/orders', $this->asUser($this->cashier, 'GET', '/staff/orders'));
        $this->assertClean('waiter GET /staff/orders/{uuid}', $this->asUser($this->waiter, 'GET', "/staff/orders/{$order->uuid}"));

        $this->assertGreaterThanOrEqual(24, count($this->scanned));
    }

    public function test_a_manager_without_costs_view_reads_the_menu_but_no_cost(): void
    {
        $this->assertFalse(app(\App\Services\Auth\PermissionService::class)->allows($this->manager, Permission::COSTS_VIEW));
        $storeWide = $this->makeStaff(UserRole::MANAGER);
        $branch = "branch_id={$this->branch->id}";

        foreach ([
            '/owner/products', '/owner/categories', '/owner/modifier-groups', "/owner/stop-list?{$branch}",
            "/owner/ingredients?{$branch}", "/owner/reports/top-products?from=2026-12-01&to=2026-12-22", "/pos/catalog?{$branch}", "/pos/bootstrap?{$branch}",
        ] as $uri) {
            $this->assertClean("manager GET {$uri}", $this->asUser($storeWide, 'GET', $uri));
        }
        foreach (['/owner/costing/menu', '/owner/costing/ingredients', "/owner/costing/recipes/variant/{$this->shashlik->id}", '/owner/reports/profit'] as $uri) {
            $this->assertContains($this->asUser($storeWide, 'GET', $uri)->getStatusCode(), [403, 404], $uri);
        }
        $this->assertCount(8, $this->scanned);
    }

    public function test_the_classes_that_build_those_answers_do_not_read_the_costing_code(): void
    {
        // The presenters and bootstrap sections of the till, the catalogue and the order payloads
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
            foreach (['Domain\\Pos\\Costing', 'OrderItemCost', 'IngredientPrice', 'RecipeLine', 'unit_cost', 'cost_total', 'supplier_note', 'food_cost'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $source, str_replace(app_path(), 'app', $file) . " reads {$forbidden}");
            }
        }
    }
}
