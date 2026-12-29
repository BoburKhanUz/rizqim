<?php

namespace Tests\Feature\PosFastFood;

use App\Domain\Pos\Orders\PosOrderService;
use App\Models\DiningTable;
use App\Models\Hall;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Quantity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review L (LH 7): a combo moved to another table takes its kitchen lines along, each in its own state; a part of it is
 * a combo of its own.
 */
class ComboMoveTest extends TestCase
{
    use ComboFixtures;
    use RefreshDatabase;

    public function test_a_combo_moves_with_its_parts_whole_or_in_part(): void
    {
        $this->setUpCombo();
        $this->makeCombo();
        $hall = Hall::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'Zal', 'sort_order' => 1]);
        [$first, $second, $third] = array_map(fn (string $name) => DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $hall->id, 'name' => $name, 'kind' => 'table']), ['Stol 1', 'Stol 2', 'Stol 3']);
        $response = $this->tillAs('POST', '/pos/orders', [
            'branch_id' => $this->branch->id, 'channel' => 'pos_hall', 'table_id' => $first->id, 'guests_count' => 2, 'send' => true,
            'items' => [$this->comboLine([['option_id' => $this->option($this->lavash)], ['option_id' => $this->option($this->pepsi)]], 3), ['variant_id' => $this->ayran->uuid, 'quantity' => 1]],
        ])->assertCreated();
        $source = Order::where('uuid', $response->json('data.uuid'))->firstOrFail();
        $combo = OrderItem::where('order_id', $source->id)->whereNotNull('combo_parts')->firstOrFail();
        [$lavash, $pepsi] = $combo->comboChildren()->get()->all();
        // The pepsi stands ready, the lavash is still cooking
        $pepsi->forceFill(['kitchen_status' => 'ready', 'ready_at' => now()])->save();
        $orders = app(PosOrderService::class);

        $part = $orders->moveItem($source, (int) $source->refresh()->version, $this->cashier, (int) $combo->id, Quantity::of(1), null, $second);

        $moved = $part['item'];
        $children = $moved->comboChildren()->get();
        $this->assertSame([['Lavash', 1, 'sent'], ['Pepsi', 1, 'ready']], $children->map(fn (OrderItem $child) => [$child->product_name, (int) $child->quantity, $child->kitchen_status->value])->all());
        $this->assertSame([(int) $part['target']->id], $children->pluck('order_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $this->assertSame($children->pluck('id')->map(fn ($id) => (int) $id)->all(), array_column($moved->fresh()->combo_parts, 'item_id'));
        $this->assertSame([(int) $lavash->id, (int) $pepsi->id], $children->pluck('split_from_id')->all());
        $this->assertSame([2, 2], $combo->comboChildren()->get()->map(fn (OrderItem $child) => (int) $child->quantity)->all());
        $this->assertSame('sent', $moved->fresh()->kitchen_status->value);
        $this->assertEquals($combo->refresh()->total_price, 2 * (float) $moved->total_price);

        // The rest whole: the same lines, the same ids
        $orders->moveItem($source, (int) $source->refresh()->version, $this->cashier, (int) $combo->id, null, null, $third);
        $this->assertSame([(int) $lavash->id, (int) $pepsi->id], $combo->comboChildren()->get()->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['Stol 1', 'Stol 1'], $combo->comboChildren()->get()->pluck('moved_from')->all());
        $this->assertSame([(int) $combo->refresh()->order_id], $combo->comboChildren()->get()->pluck('order_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $this->assertNotSame((int) $source->id, (int) $combo->order_id);
    }
}
