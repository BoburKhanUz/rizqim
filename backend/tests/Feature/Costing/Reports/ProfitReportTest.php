<?php

namespace Tests\Feature\Costing\Reports;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Services\Auth\PermissionService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;
use Tests\TestCase;

/**
 * A1 (F3, design 3.3): GET /owner/reports/profit — the sales of the period (paid bills of its shifts + delivered
 * online orders), their recorded cost, the profit of the costed part only, the coverage, the three groupings, the
 * "at today's prices" estimate, and who may read it.
 */
class ProfitReportTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    private ProductVariant $soup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    /**
     * Two business days of sales:
     *   14th, main branch: 2 burgers 100 000 (cost 34 000), tea 15 000 (no recipe), bill discount 5 000
     *   14th, second branch: 1 burger 50 000 (17 000)
     *   15th, main branch: 1 burger 50 000 (17 000), soup 30 000 (an ingredient without a price),
     *         and 1 burger 50 000 sold after the sweeper's last run (pending)
     *   15th, online (delivered, not through the till): 2 burgers 100 000 (34 000), order discount 10 000
     */
    private function sales(): void
    {
        $this->at('2026-12-10 07:00:00');
        $this->soup = $this->makeVariant($this->makeProduct('Mastava'), '30000', ['name' => 'Katta']);
        $this->recipe(RecipeTarget::VARIANT, $this->soup->id, [[$this->meat, 100, 'g'], [$this->ingredient('Guruch', 'kg'), 50, 'g']]);

        $this->at('2026-12-15 12:00:00');
        [$first] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000']], '2026-12-14 08:00:00');
        OrderBill::whereKey($first->id)->update(['discount' => '5000', 'total' => '110000']);
        // As BillSplitter writes it: the bill's discount is the sum of its lines' (here all of it on the burgers)
        OrderBillItem::where('bill_id', $first->id)->orderBy('id')->firstOrFail()->update(['discount_amount' => '5000']);
        $this->sold($this->shiftOn('2026-12-14', $this->otherBranch->id), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 09:00:00');
        $second = $this->shiftOn('2026-12-15');
        $this->sold($second, [['Cheeseburger', '1', '50000', $this->variant->id], ['Mastava', '1', '30000', $this->soup->id, ['variant_name' => 'Katta']]], '2026-12-15 08:00:00');

        $online = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '90000', 'subtotal' => '100000', 'discount' => '10000']);
        // 10:30 UTC is 15:30 in Tashkent: the 15th
        Order::whereKey($online->id)->update(['created_at' => '2026-12-15 10:30:00']);
        $line = OrderItem::create(['order_id' => $online->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']);
        OrderItem::whereKey($line->id)->update(['created_at' => '2026-12-15 10:30:00']);

        $this->sweep();
        // Sold after the sweeper's run: no cost row yet
        $this->sold($second, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-15 11:50:00');
    }

    private function report(string $query = '', $user = null): array
    {
        return $this->ask($user ?? $this->owner, '/owner/reports/profit?from=2026-12-14&to=2026-12-15' . $query)->assertOk()->json('data');
    }

    public function test_the_totals_count_only_costed_lines_and_show_the_coverage(): void
    {
        $this->sales();

        $data = $this->report();

        $this->assertSame(['from' => '2026-12-14', 'to' => '2026-12-15', 'days' => 2, 'timezone' => 'Asia/Tashkent', 'basis' => 'shifts'], $data['period']);
        $this->assertSame(['dish', 'recorded', false, true, null], [$data['group_by'], $data['basis'], $data['estimate'], $data['has_recipes'], $data['branch_id']]);
        // Revenue 395 000; costed: 100 000 + 50 000 + 50 000 + 100 000 = 300 000 with a cost of 6 x 17 000 = 102 000
        $this->assertSame([
            'revenue' => '395000.00',
            'costed_revenue' => '300000.00',
            'uncosted_revenue' => '95000.00',
            'cost' => '102000.00',
            'profit' => '198000.00',
            'food_cost_percent' => '34.0',
            'margin_percent' => '66.0',
            // 300 000 / 395 000
            'coverage_percent' => '75.9',
            'uncosted' => ['no_recipe' => '15000.00', 'price_missing' => '30000.00', 'pending' => '50000.00'],
            // A2: no stock-in in this store, so the whole cost is at the hand-written journal prices
            'cost_sources' => [
                'ledger_average' => ['cost' => '0.00', 'share' => '0.0'],
                'mixed' => ['cost' => '0.00', 'share' => '0.0'],
                'recipe_price' => ['cost' => '102000.00', 'share' => '100.0'],
            ],
            // Discounts are not shown per dish: the part on the costed lines (here all of it) is subtracted once, here
            'discount' => '15000.00',
            'costed_discount' => '15000.00',
            'profit_after_discount' => '183000.00',
        ], $data['totals']);
        $this->assertNotEmpty($data['limits']);

        // The totals are the sum of the rows
        foreach (['revenue', 'costed_revenue', 'uncosted_revenue', 'cost', 'profit'] as $figure) {
            $this->assertSame($data['totals'][$figure], Money::sum(...array_column($data['rows'], $figure))->toString(), $figure);
        }
        $this->assertSame(
            Money::of($data['totals']['uncosted_revenue'])->toString(),
            Money::sum(...array_values($data['totals']['uncosted']))->toString(),
        );
    }

    public function test_rows_by_dish(): void
    {
        $this->sales();

        $rows = collect($this->report()['rows'])->keyBy('name');

        $this->assertSame(['Cheeseburger', 'Mastava', 'Choy'], $rows->keys()->all()); // by revenue
        $burger = $rows['Cheeseburger'];
        $this->assertSame([$this->variant->id, null, 'Burgers', 'piece', '7'], [$burger['product_variant_id'], $burger['variant_name'], $burger['category_name'], $burger['unit'], $burger['quantity']]);
        $this->assertSame(['350000.00', '300000.00', '50000.00', '102000.00', '198000.00', '34.0', '66.0', '85.7'], [
            $burger['revenue'], $burger['costed_revenue'], $burger['uncosted_revenue'], $burger['cost'], $burger['profit'],
            $burger['food_cost_percent'], $burger['margin_percent'], $burger['coverage_percent'],
        ]);
        // No costed line: no cost, no profit, no percent; the revenue is "not covered"
        foreach (['Mastava' => '30000.00', 'Choy' => '15000.00'] as $name => $revenue) {
            $this->assertSame([$revenue, '0.00', $revenue, '0.00', '0.00', null, null, '0.0'], [
                $rows[$name]['revenue'], $rows[$name]['costed_revenue'], $rows[$name]['uncosted_revenue'], $rows[$name]['cost'], $rows[$name]['profit'],
                $rows[$name]['food_cost_percent'], $rows[$name]['margin_percent'], $rows[$name]['coverage_percent'],
            ]);
        }
        $this->assertSame(['Katta', '1', null], [$rows['Mastava']['variant_name'], $rows['Mastava']['quantity'], $rows['Choy']['product_variant_id']]);
    }

    public function test_rows_by_day_and_by_category_and_one_branch(): void
    {
        $this->sales();

        $days = $this->report('&group_by=day')['rows'];
        $this->assertSame(['2026-12-14', '2026-12-15'], array_column($days, 'date'));
        // The 14th: 100 000 + 15 000 + 50 000; cost 51 000 on 150 000
        $this->assertSame(['165000.00', '150000.00', '51000.00', '99000.00', '34.0', '90.9', null], [
            $days[0]['revenue'], $days[0]['costed_revenue'], $days[0]['cost'], $days[0]['profit'], $days[0]['food_cost_percent'], $days[0]['coverage_percent'], $days[0]['quantity'],
        ]);
        // The 15th: the till's 130 000 and the online order's 100 000 (placed 15:30 local)
        $this->assertSame(['230000.00', '150000.00', '51000.00', '65.2'], [$days[1]['revenue'], $days[1]['costed_revenue'], $days[1]['cost'], $days[1]['coverage_percent']]);

        $categories = collect($this->report('&group_by=category')['rows'])->keyBy('name');
        // The soup's dish is in the burgers' category too (the fixture's one category); the tea line has no dish
        $this->assertSame(['Burgers', 'Boshqa'], $categories->keys()->all());
        $this->assertSame(['380000.00', '300000.00', '102000.00'], [$categories['Burgers']['revenue'], $categories['Burgers']['costed_revenue'], $categories['Burgers']['cost']]);
        $this->assertSame(['15000.00', null], [$categories['Boshqa']['revenue'], $categories['Boshqa']['category_id']]);

        // The second branch alone: its one burger (and no online order: that one is the main branch's)
        $branch = $this->report('&branch_id=' . $this->otherBranch->id);
        $this->assertSame([$this->otherBranch->id, '50000.00', '17000.00', '33000.00', '100.0', '0.00'], [
            $branch['branch_id'], $branch['totals']['revenue'], $branch['totals']['cost'], $branch['totals']['profit'], $branch['totals']['coverage_percent'], $branch['totals']['discount'],
        ]);
        // The period is business days: the 14th only
        $this->assertSame('165000.00', $this->ask($this->owner, '/owner/reports/profit?from=2026-12-14&to=2026-12-14')->json('data.totals.revenue'));
    }

    public function test_a_line_billed_in_parts_shares_its_cost(): void
    {
        // Three burgers on one line (cost 51 000), split: one paid on the 14th, two on the 15th
        [$bill, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '3', '150000', $this->variant->id]], '2026-12-14 08:00:00');
        OrderBillItem::where('bill_id', $bill->id)->update(['quantity' => 1, 'amount' => '50000']);
        $rest = OrderBill::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $bill->order_id, 'number' => 2, 'status' => 'paid', 'subtotal' => '100000', 'total' => '100000', 'basis' => 'rest', 'paid_at' => '2026-12-15 08:00:00', 'shift_id' => $this->shiftOn('2026-12-15')->id]);
        OrderBillItem::create(['bill_id' => $rest->id, 'order_item_id' => $line->id, 'quantity' => 2, 'amount' => '100000', 'discount_amount' => '0']);
        $this->at('2026-12-15 12:00:00');
        $this->assertSame(1, $this->sweep()['lines']);
        $this->assertSame('51000.00', $this->costOf($line)[3]);

        $days = $this->report('&group_by=day')['rows'];
        $this->assertSame([['50000.00', '17000.00'], ['100000.00', '34000.00']], array_map(fn (array $day) => [$day['revenue'], $day['cost']], $days));
        $this->assertSame(['150000.00', '51000.00', '3'], [$this->report()['totals']['revenue'], $this->report()['totals']['cost'], $this->report()['rows'][0]['quantity']]);
    }

    public function test_the_estimate_at_todays_prices_covers_the_sales_before_the_recipe(): void
    {
        $this->sales();
        // Today the burger takes 200 g of meat at 120 000: 24 000 + 2 000 = 26 000 a piece
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g'], [$this->bun, 1, 'piece']]);
        app(IngredientPrices::class)->set($this->meat, '120000');

        $data = $this->report('&basis=current');

        $this->assertSame(['current', true, 'Bugungi retsept va narxda (taxminiy)'], [$data['basis'], $data['estimate'], $data['basis_label']]);
        // All seven burgers (the pending one too) x 26 000; the soup still lacks a price, the tea has no recipe
        $this->assertSame(['395000.00', '350000.00', '182000.00', '168000.00', '52.0', '88.6'], [
            $data['totals']['revenue'], $data['totals']['costed_revenue'], $data['totals']['cost'], $data['totals']['profit'], $data['totals']['food_cost_percent'], $data['totals']['coverage_percent'],
        ]);
        $this->assertSame(['no_recipe' => '15000.00', 'price_missing' => '30000.00', 'pending' => '0.00'], $data['totals']['uncosted']);

        // The recorded history is not changed by it
        $this->assertSame('102000.00', $this->report()['totals']['cost']);
        $this->assertSame('182000.00', $this->report('&basis=current&group_by=day')['totals']['cost']);
    }

    public function test_a_store_without_recipes_has_no_coverage(): void
    {
        $other = $this->makeStore('Other Store');
        $owner = $this->makeStaff(UserRole::OWNER, null, $other);
        $this->sales();

        // Another store's owner sees nothing of these sales
        $data = $this->report('', $owner);
        $this->assertSame([false, '0.00', '0.00', null, []], [$data['has_recipes'], $data['totals']['revenue'], $data['totals']['cost'], $data['totals']['coverage_percent'], $data['rows']]);

        // The service's own figures (one decimal, half-up; null without a base)
        $this->assertSame('33.3', ProfitReport::percent(Money::of('1'), Money::of('3')));
        $this->assertSame('66.7', ProfitReport::percent(Money::of('2'), Money::of('3')));
        $this->assertNull(ProfitReport::percent(Money::of('2'), Money::of('0')));
    }

    public function test_who_may_read_it_and_what_is_refused(): void
    {
        $uri = '/owner/reports/profit?from=2026-12-14&to=2026-12-15';
        // Cost is the owner's: a manager has reports.view but not costs.view
        $this->ask($this->manager, $uri)->assertForbidden();
        $this->ask($this->cashier, $uri)->assertForbidden();
        $this->ask($this->waiter, $uri)->assertForbidden();
        $this->ask($this->customer, $uri)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/v1' . $uri)->assertUnauthorized();
        // Never from a staff PIN session on a terminal
        $this->app['auth']->forgetGuards();
        $this->withBearer($this->cashierToken)->getJson('/api/v1' . $uri)->assertForbidden();

        // The owner grants the manager costs.view: their own branch only
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COSTS_VIEW, true, $this->owner);
        $this->sales();
        $data = $this->ask($this->manager->refresh(), $uri)->assertOk()->json('data');
        $this->assertSame([$this->branch->id, '345000.00'], [$data['branch_id'], $data['totals']['revenue']]);
        $this->ask($this->manager, $uri . '&branch_id=' . $this->otherBranch->id)->assertForbidden();

        $this->ask($this->owner, '/owner/reports/profit?from=2026-12-14')->assertStatus(422);
        $this->ask($this->owner, '/owner/reports/profit?from=2026-09-01&to=2026-12-15')->assertStatus(422);
        $this->ask($this->owner, $uri . '&group_by=week')->assertStatus(422);
        $this->ask($this->owner, $uri . '&basis=guess')->assertStatus(422);
        $this->ask($this->owner, $uri . '&branch_id=999999')->assertNotFound();
    }
}
