<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Recipes;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Domain\Pos\Stock\Control\StockThresholds;
use App\Domain\Pos\Stock\Control\StockWriteoffs;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Domain\Realtime\RevisionHooks;
use App\Enums\RecipeTarget;
use App\Jobs\CostSoldLines;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\StockReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use ReflectionProperty;
use Tests\Feature\PosSync\PosSyncFixtures;
use Tests\TestCase;

/**
 * A3 (F2, design 1 goal 5, tests G): stock control never rides on the till. One journey through the API — an offline
 * sale synced (open, bill, pay, close), an order opened and sent at the till, a sent line voided with a manager's
 * approval, the bill, the cash payment that closes the order, and a refund — runs the very same statements whether
 * the store has thresholds, a posted count, write-offs, cooked-void waste and a sweep cursor or has none of them; no
 * statement names an A3 table and no A3 row changes. (The classes of the sale path are scanned for the A3 names in
 * Tests\Feature\Costing\Sweep\SalePathUntouchedTest.)
 */
class SalePathStockControlTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    /** A statement of the till never names one of these */
    private const OFF_THE_TILL = '/stock_counts|stock_count_lines|stock_writeoffs|stock_thresholds|stock_sweep_cursors|stock_movements|ingredient_stocks|stock_receipts|order_item_costs|owner_report_settings|"recipes"|recipe_lines|ingredient_prices|"ingredients"/';

    private Ingredient $meat;

    private int $journeys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        // A recipe for the shashlik (150 g of meat a skewer), written a day ago: the store is one the sweeper serves
        Carbon::setTestNow(Carbon::parse('2026-10-21 06:00:00', 'UTC'));
        $this->meat = Ingredient::create(['store_id' => $this->store->id, 'name' => "Go'sht", 'base_unit' => 'kg', 'kind' => 'raw']);
        app(IngredientPrices::class)->set($this->meat, '100000');
        app(Recipes::class)->save((int) $this->store->id, RecipeTarget::VARIANT, (int) $this->shashlik->id, [
            'yield_quantity' => 1, 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => 150, 'unit' => 'g', 'loss_percent' => null]],
        ], 0, $this->owner);
        Carbon::setTestNow(Carbon::parse('2026-10-22 13:00:00', 'UTC'));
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
     * The journey. Returns the statements it ran.
     *
     * @return list<string>
     */
    private function journey(): array
    {
        $n = ++$this->journeys;
        $this->pinRevisionMemo();
        $sql = [];
        DB::listen(function ($query) use (&$sql) {
            // Eager loads write their integer keys into the statement: the ids differ from journey to journey
            $sql[] = (string) preg_replace('/ in \([0-9, ]+\)/', ' in (#)', $query->sql);
        });

        // 1. Sync: a walk-in sale made offline (open and send, bill, cash, close)
        $sale = $this->walkInSale(sprintf('K1-%03d', $n));
        $synced = $this->sync($sale['ops'])->assertOk();
        foreach (range(0, 3) as $i) {
            $synced->assertJsonPath("data.results.{$i}.status", 'applied');
        }

        // 2. Create: an order at the till with two lines, sent to the kitchen
        $opened = $this->tillAs('POST', '/pos/orders', [
            'branch_id' => $this->branch->id, 'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'send' => true,
            'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => 4], ['variant_id' => $this->tea->uuid, 'quantity' => 1]],
        ])->assertCreated();
        $order = Order::where('uuid', $opened->json('data.uuid'))->firstOrFail();
        $tea = OrderItem::where('order_id', $order->id)->where('product_variant_id', $this->tea->id)->firstOrFail();
        $this->assertNotNull($tea->sent_at);

        // 3. Void: the sent tea, with a manager's approval (it was not poured yet: restock)
        $token = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'orders.void_item', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/items/{$tea->id}/void", [
            'version' => (int) $order->refresh()->version, 'reason' => 'Mehmon bekor qildi', 'approval_token' => $token, 'restock' => true,
        ])->assertOk();

        // 4. Pay and close: the bill, cash for all of it
        $bill = $this->tillAs('POST', "/pos/orders/{$order->uuid}/bills", ['version' => (int) $order->refresh()->version, 'mode' => 'single'])->assertCreated();
        $billUuid = (string) $bill->json('data.bills.0.uuid');
        $total = (string) OrderBill::where('uuid', $billUuid)->value('total');
        $this->tillAs('POST', "/pos/bills/{$billUuid}/payments", ['tenders' => [['tender' => 'cash', 'amount' => $total]]])->assertOk()->assertJsonPath('data.order.status', 'delivered');
        $this->assertNotNull($order->refresh()->closed_at);

        // 5. Refund: a part of it, by the manager
        $payment = Payment::where('order_id', $order->id)->sole();
        $refundToken = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '18000', 'reason' => 'Sovuq keldi', 'shift_uuid' => $this->shift->uuid, 'approval_token' => $refundToken])->assertCreated();

        DB::getEventDispatcher()->forget(\Illuminate\Database\Events\QueryExecuted::class);

        return $sql;
    }

    /** What stock control and the ledger hold, row for row. */
    private function stockControl(): string
    {
        $tables = ['stock_thresholds' => 'ingredient_id', 'stock_counts' => 'id', 'stock_count_lines' => 'id', 'stock_writeoffs' => 'id', 'stock_sweep_cursors' => 'store_id', 'stock_movements' => 'id', 'ingredient_stocks' => 'ingredient_id', 'stock_receipts' => 'id', 'order_item_costs' => 'order_item_id'];
        $rows = [];
        foreach ($tables as $table => $key) {
            $rows[$table] = DB::table($table)->orderBy($key)->get()->all();
        }

        return (string) json_encode($rows);
    }

    /** Everything A3 keeps, for this branch: a stock-in, a threshold, a write-off, a posted count, cooked-void waste and the cursor. */
    private function stockControlRows(): void
    {
        $storeId = (int) $this->store->id;
        $receipt = StockReceipt::create(['store_id' => $storeId, 'branch_id' => $this->branch->id, 'total_amount' => '900000', 'idempotency_key' => (string) Str::uuid(), 'received_at' => now(), 'created_by' => $this->owner->id]);
        $ledger = app(StockLedger::class);
        $ledger->locked($storeId, fn () => $ledger->post($storeId, [StockPosting::in((int) $this->branch->id, (int) $this->meat->id, '10', '900000', (int) $receipt->id, now()->subHours(3), 0, (int) $this->owner->id)]));

        app(StockThresholds::class)->set($this->branch, [['ingredient_id' => $this->meat->id, 'min_quantity' => '50', 'unit' => 'kg']], $this->owner);
        app(StockWriteoffs::class)->create($this->branch, ['reason' => 'spoiled', 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '0.5', 'unit' => 'kg']]], (string) Str::uuid(), $this->owner);
        $counts = app(StockCounts::class);
        $count = $counts->open($this->branch, null, (string) Str::uuid(), $this->manager)['count'];
        $counts->setLines($count, [['ingredient_id' => $this->meat->id, 'quantity' => '9', 'unit' => 'kg']], $this->manager);
        $counts->post($counts->submit($count->refresh(), $this->manager)->refresh(), $this->owner);

        // The sweep: the journeys' sold lines are deducted, and a line that was cooked and voided unpaid is waste.
        // The first walk only makes the store's cursor row (A3's go-live for it): here it was made an hour ago
        app(CostSweeper::class)->sweep($storeId);
        DB::table('stock_sweep_cursors')->where('store_id', $storeId)->update(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        $open = Order::create([
            'store_id' => $storeId, 'branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'status' => 'accepted', 'order_type' => 'dine_in', 'channel' => 'pos_takeaway',
            'payment_method' => 'cash', 'payment_owner' => 'STORE', 'commission_amount' => 0, 'version' => 1,
        ]);
        $cooked = OrderItem::create(['order_id' => $open->id, 'product_variant_id' => $this->shashlik->id, 'product_name' => 'Shashlik', 'quantity' => 2, 'unit' => 'piece', 'unit_price' => '18000', 'total_price' => '36000']);
        $cooked->forceFill(['fire_mode' => 'now', 'sent_at' => now()->subMinutes(30), 'voided_at' => now()->subMinutes(20), 'kitchen_status' => 'void', 'void_reason' => 'mijoz ketdi'])->saveQuietly();
        app(CostSweeper::class)->sweep($storeId);

        $this->assertSame(1, DB::table('stock_sweep_cursors')->where('store_id', $storeId)->count());
        $this->assertSame(1, DB::table('stock_movements')->where('kind', 'waste')->where('source_type', 'order_item')->where('source_id', $cooked->id)->count());
        $this->assertSame(1, DB::table('stock_movements')->where('kind', 'adjust')->count());
        $this->assertGreaterThan(0, DB::table('stock_movements')->where('kind', 'sale')->count());
    }

    public function test_the_till_runs_the_same_statements_with_and_without_stock_control_rows(): void
    {
        Queue::fake([CostSoldLines::class]);
        // Warm the caches a first journey fills, then compare like with like
        $this->journey();

        $plain = $this->journey();
        $this->assertGreaterThan(150, count($plain));
        foreach ($plain as $statement) {
            $this->assertDoesNotMatchRegularExpression(self::OFF_THE_TILL, $statement);
        }
        $this->assertSame(0, DB::table('stock_movements')->count() + DB::table('stock_thresholds')->count() + DB::table('stock_counts')->count() + DB::table('stock_writeoffs')->count() + DB::table('stock_sweep_cursors')->count());

        $this->stockControlRows();
        $before = $this->stockControl();

        $withControl = $this->journey();

        $this->assertSame($plain, $withControl, 'the till runs the same statements whatever stock control holds');
        $this->assertSame($before, $this->stockControl(), 'the till changes nothing of stock control or the ledger');
        Queue::assertNotPushed(CostSoldLines::class);
    }
}
