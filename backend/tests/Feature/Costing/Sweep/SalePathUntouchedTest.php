<?php

namespace Tests\Feature\Costing\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Realtime\RevisionHooks;
use App\Enums\RecipeTarget;
use App\Jobs\CostSoldLines;
use App\Models\IngredientPrice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\Recipe;
use App\Models\RecipeLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * A1 (F3, design D5 and 3.2): costing never rides on the till. A real sale through the API — bill, cash, receipt,
 * close — runs the same statements whether the store has recipes or not, reads no costing table, writes no cost row
 * and queues no costing job; and no class of the sale, payment, close, receipt or sync path names the costing code.
 *
 * A2 (ombor daftari, design 5): the same for the stock ledger. A sale in a store that keeps stock runs the very same
 * statements, names none of the stock tables and moves nothing; only the sweeper deducts.
 *
 * A3 (nazorat, design 1 goal 5, tests G): the same for stock control. The class scan refuses the A3 names; the journey
 * with A3 rows present (order create, void, pay, close, refund, sync) is in
 * Tests\Feature\Stock\Sweep\SalePathStockControlTest.
 */
class SalePathUntouchedTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    /** The sale, payment, close, receipt and sync path (relative to app/). */
    private const SALE_PATH = [
        'Domain/Pos/Orders', 'Domain/Pos/Billing', 'Domain/Pos/Sync', 'Domain/Pos/Shifts', 'Domain/Pos/Kitchen', 'Domain/Pos/Menu',
        'Domain/Pos/QrPayments', 'Domain/Pos/Takeaway', 'Domain/Pos/Hall', 'Domain/Pos/Tips', 'Domain/Pos/Vouchers', 'Domain/Pos/Accounts',
        'Domain/Pos/Lan', 'Domain/Pos/Display', 'Domain/Fiscal', 'Actions',
        'Http/Controllers/Api/V1/Pos', 'Http/Controllers/Api/V1/PosBilling', 'Http/Controllers/Api/V1/PosHall',
        'Http/Controllers/Api/V1/Order', 'Http/Controllers/Api/V1/Payment', 'Http/Middleware', 'Listeners', 'Events',
        'Models/Order.php', 'Models/OrderItem.php', 'Models/OrderBill.php', 'Models/OrderBillItem.php', 'Models/Payment.php', 'Models/PosShift.php',
        'Services/Order/OrderStatusService.php',
    ];

    private const COSTING = '/Pos\\\\Costing|OrderItemCost|CostSoldLines|order_item_costs|costing:sweep/';

    /** A2: nor the stock ledger (design 5: the sale path gains zero statements) */
    private const STOCK = '/Pos\\\\Stock|StockLedger|StockMovement|IngredientStock|StockReceipt|stock_movements|ingredient_stocks|stock_receipts|stock:rebuild/';

    /**
     * A3: nor stock control (design 1, goal 5): counts, write-offs, thresholds, the low-stock read, the nightly stock
     * message and the cooked-void sweep with its cursor. (`Pos\\Stock` above already covers the namespace; the names
     * are listed so that a model or a table reached another way is caught too.)
     */
    private const STOCK_CONTROL = '/Stock\\\\Control|Stock\\\\Sweep|StockCount|StockWriteoff|StockThreshold|StockSweepCursor|StockNote|LowStock|CookedVoids|stock_counts|stock_count_lines|stock_writeoffs|stock_thresholds|stock_sweep_cursors|include_low_stock/';

    /** A statement of a sale never names one of these tables */
    private const OFF_THE_TILL = '/order_item_costs|"recipes"|recipe_lines|ingredient_prices|"ingredients"|stock_movements|ingredient_stocks|stock_receipts|stock_counts|stock_count_lines|stock_writeoffs|stock_thresholds|stock_sweep_cursors|owner_report_settings/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    /**
     * RevisionHooks remembers parent rows for two seconds of wall clock, so a slow run would read one of them again:
     * each measured run starts with a fresh instance whose memo cannot age.
     */
    private function pinRevisionMemo(): void
    {
        app()->forgetInstance(RevisionHooks::class);
        (new ReflectionProperty(RevisionHooks::class, 'parentsAt'))->setValue(app(RevisionHooks::class), PHP_FLOAT_MAX);
    }

    /**
     * One sale of two burgers through the API: bill, cash payment (the receipt is issued and the order closes).
     * Returns the statements it ran and the sold line.
     *
     * @return array{0: list<string>, 1: OrderItem}
     */
    private function saleThroughTheTill(): array
    {
        $order = $this->posOrder([]);
        $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']);
        $order->forceFill(['subtotal' => '100000', 'total_price' => '100000'])->save();

        $this->pinRevisionMemo();
        $sql = [];
        DB::listen(function ($query) use (&$sql) {
            $sql[] = $query->sql;
        });
        $bill = $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $this->pay($bill, [['tender' => 'cash', 'amount' => '100000']])->assertOk()->assertJsonPath('data.order.status', 'delivered');
        DB::getEventDispatcher()->forget(\Illuminate\Database\Events\QueryExecuted::class);

        $this->assertNotNull(Order::findOrFail($order->id)->closed_at);

        return [$sql, $line];
    }

    public function test_a_sale_reads_and_writes_nothing_of_costing_and_queues_no_costing_job(): void
    {
        Queue::fake();
        $this->at(now()->toDateTimeString());
        $this->openShift();
        // Warm the caches a first sale fills, then compare like with like
        $this->saleThroughTheTill();

        [$withRecipes, $line] = $this->saleThroughTheTill();
        $this->assertNotEmpty($withRecipes);
        foreach ($withRecipes as $statement) {
            $this->assertDoesNotMatchRegularExpression(self::OFF_THE_TILL, $statement);
        }
        Queue::assertNotPushed(CostSoldLines::class);
        $this->assertSame(0, OrderItemCost::count(), 'a sale writes no cost row');

        // A2: the same sale in a store that keeps stock (a receipt, balances, an average): statement for statement
        // the same, and the ledger is not touched
        $this->stockIn($this->meat, '10', '900000');
        $this->stockIn($this->bun, '100', '150000');
        $ledger = fn () => [DB::table('stock_movements')->count(), DB::table('ingredient_stocks')->orderBy('ingredient_id')->pluck('quantity')->all(), DB::table('stock_receipts')->count()];
        $stocked = $ledger();
        $this->assertSame([2, ['10.000000', '100.000000'], 2], $stocked);
        [$withStock, $stockedLine] = $this->saleThroughTheTill();
        $this->assertSame($withRecipes, $withStock);
        $this->assertSame($stocked, $ledger(), 'a sale moves no stock');
        Queue::assertNotPushed(CostSoldLines::class);

        // The same sale in a store without any recipe or price: statement for statement the same
        RecipeLine::query()->delete();
        Recipe::query()->delete();
        IngredientPrice::query()->delete();
        [$withoutRecipes] = $this->saleThroughTheTill();
        $this->assertSame($withoutRecipes, $withRecipes);
        Queue::assertNotPushed(CostSoldLines::class);
        $this->assertSame(0, OrderItemCost::count());
        $this->assertSame($stocked, $ledger());

        // The four sales were sold lines all along: only the sweeper gives them a row and takes their ingredients
        // (the store needs a recipe again to be swept at all)
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 100, 'g']]);
        $this->assertSame(4, app(CostSweeper::class)->sweep($this->store->id)['lines']);
        $this->assertNotNull($this->costOf($line));
        $this->assertNotNull($this->costOf($stockedLine));
        // The clock stands still in this test, so the recipe written just now was in force for all four sales:
        // 4 x 2 burgers x 100 g of meat leave the store room, in the sweep and nowhere else
        $this->assertSame([6, ['9.200000', '100.000000'], 2], $ledger());
    }

    public function test_no_class_of_the_sale_path_names_the_costing_code(): void
    {
        $base = app_path();
        $checked = 0;
        $offenders = [];
        foreach (self::SALE_PATH as $path) {
            $full = "{$base}/{$path}";
            $this->assertTrue(file_exists($full), "the sale path {$path} is gone: update the list");
            $files = is_dir($full)
                ? array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS)), false), fn ($file) => $file->getExtension() === 'php')
                : [new \SplFileInfo($full)];
            foreach ($files as $file) {
                $checked++;
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match(self::COSTING, $code) === 1 || preg_match(self::STOCK, $code) === 1 || preg_match(self::STOCK_CONTROL, $code) === 1) {
                    $offenders[] = substr($file->getPathname(), strlen($base) + 1);
                }
            }
        }

        $this->assertGreaterThan(150, $checked);
        $this->assertSame([], $offenders, 'Costing, the stock ledger and stock control must stay off the sale path (A1 design D5, A2 design 5, A3 design 1): ' . implode(', ', $offenders));
        // The named entry points of the design are in the scan
        foreach (['Domain/Pos/Orders/PosLineBuilder.php', 'Domain/Pos/Orders/PosOrderService.php', 'Actions/Order/CreateOrderAction.php', 'Domain/Pos/Sync/PosSyncApplier.php', 'Domain/Pos/Billing/PaymentService.php', 'Domain/Pos/Billing/OrderCloser.php'] as $entry) {
            $this->assertFileExists("{$base}/{$entry}");
        }
    }
}
