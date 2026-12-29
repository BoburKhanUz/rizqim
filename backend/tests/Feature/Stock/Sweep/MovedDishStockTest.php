<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Orders\PosOrderService;
use App\Enums\OrderChannel;
use App\Models\DiningTable;
use App\Models\Hall;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Quantity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Review L (LH 7): a dish moved in part to another table and both bills paid takes from the store room, and costs, what
 * the dish took and cost in one piece: nothing twice, nothing lost, no waste line.
 */
class MovedDishStockTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    public function test_the_two_halves_of_a_moved_dish_take_what_the_whole_took(): void
    {
        $this->openShift();
        $hall = Hall::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'Zal', 'sort_order' => 1]);
        [$first, $second] = array_map(fn (string $name) => DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $hall->id, 'name' => $name, 'kind' => 'table']), ['Stol 1', 'Stol 2']);
        $orders = app(PosOrderService::class);
        $source = $orders->openOrder($this->branch, OrderChannel::POS_HALL, $first, 2, null, null, $this->cashier);
        $item = OrderItem::create(['order_id' => $source->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 3, 'unit_price' => '30000', 'total_price' => '90000', 'round_no' => 1, 'fire_mode' => 'now', 'kitchen_status' => 'ready', 'sent_at' => now(), 'ready_at' => now()]);
        app(\App\Domain\Pos\Orders\PosChargesCalculator::class)->recalculate($source);

        $moved = $orders->moveItem($source, (int) $source->version, $this->cashier, (int) $item->id, Quantity::of(1), null, $second);

        foreach ([$moved['source'], $moved['target']] as $order) {
            /** @var Order $order */
            $bill = $this->bill($order->refresh())->assertCreated()->json('data.bills.0') ?? $this->fail('no bill');
            $this->pay($bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->assertSuccessful();
        }
        $this->sweepStock();

        $lines = [(int) $item->id, (int) $moved['item']->id];
        // Three burgers: 450 g and 3 buns, 51 000 so'm
        $taken = DB::table('stock_movements')->whereIn('source_id', $lines)->where('source_type', 'order_item')->where('kind', 'sale')->groupBy('ingredient_id')->orderBy('ingredient_id')->selectRaw('ingredient_id, sum(quantity) as q')->pluck('q', 'ingredient_id');
        $this->assertEquals([$this->meat->id => -0.45, $this->bun->id => -3.0], $taken->map(fn ($q) => (float) $q)->all());
        $this->assertEquals(51000, (float) DB::table('order_item_costs')->whereIn('order_item_id', $lines)->sum('cost_total'));
        $this->assertSame(0, DB::table('stock_movements')->where('kind', 'waste')->count());
    }
}
