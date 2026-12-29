<?php

namespace Tests\Feature\PosSync;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Review LR F1 offline: half of a split bill was paid before the outage, the till then voids the other half's dish. The
 * order ends on the server too, but not before the till's queue is empty: offline the cashier still sees an open table
 * and may add a dish to it, which must not come to a closed order.
 */
class PosSyncPaidPartEndsTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    private Order $order;

    private OrderItem $unpaid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        $id = (string) Str::uuid();
        $this->sync([$this->op('order.open', ['order' => $id, 'local_number' => 'K1-001', 'channel' => 'pos_takeaway', 'items' => [$this->line($this->shashlik, '2'), $this->line($this->tea, '1')]], null, 60)])->assertOk();
        $this->order = Order::where('external_id', $id)->sole();
        [$shashlik, $this->unpaid] = OrderItem::where('order_id', $this->order->id)->orderBy('id')->get()->all();
        $bills = $this->tillAs('POST', "/pos/orders/{$this->order->uuid}/bills", ['version' => (int) $this->order->version, 'mode' => 'items', 'bills' => [
            ['items' => [['order_item_id' => $shashlik->id, 'quantity' => '2']]],
            ['items' => [['order_item_id' => $this->unpaid->id, 'quantity' => '1']]],
        ]])->assertSuccessful()->json('data.bills');
        $this->tillAs('POST', "/pos/bills/{$bills[0]['uuid']}/payments", ['tenders' => [['tender' => 'cash', 'amount' => $bills[0]['total']]]])->assertOk();
        $this->assertNull($this->order->refresh()->closed_at);
    }

    public function test_the_void_of_the_rest_ends_the_order_when_the_queue_is_empty(): void
    {
        $this->sync([$this->op('order.void', ['order' => $this->order->uuid, 'line' => $this->unpaid->id, 'reason' => 'Mehmon voz kechdi'])], ['queue' => ['size' => 3, 'oldest_at' => now()->toJSON()]])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        // Two more operations wait on the till: one of them may be for this table
        $this->assertNull($this->order->refresh()->closed_at);

        $other = $this->walkInSale('K1-002');
        $this->sync($other['ops'], ['queue' => ['size' => count($other['ops']), 'oldest_at' => now()->toJSON()]])->assertOk();
        $this->assertSame(OrderStatus::DELIVERED, $this->order->refresh()->status);
        $this->assertNotNull($this->order->closed_at);
        $this->assertSame('36000.00', $this->order->total_price);
    }

    public function test_a_dish_added_after_the_void_is_taken(): void
    {
        $this->sync([
            $this->op('order.void', ['order' => $this->order->uuid, 'line' => $this->unpaid->id, 'reason' => 'Xato']),
            $this->op('order.round', ['order' => $this->order->uuid, 'items' => [$this->line($this->tea, '3')], 'send' => true]),
        ])->assertOk()->assertJsonPath('data.results.1.status', 'applied');

        $this->assertNull($this->order->refresh()->closed_at);
        $this->assertSame('51000.00', $this->order->total_price);
    }
}
