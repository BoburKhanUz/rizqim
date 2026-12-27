<?php

namespace Tests\Feature\PosSync;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosSyncOperation;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave X round 2 (audit au3 H3, the offline side): `order.send` from the till's queue when one of the lines is a
 * booking's pre-order line flagged at "Keldi" (`unavailable_reason`) that still cannot be taken. Online the send is
 * refused whole (422 `item_unavailable`: the waiter is there to decide). In a batch nobody is there: the other lines
 * go to the kitchen, the refused line stays held with its reason, and the operation is a visible sync error
 * (`conflict`, reason `item_unavailable`) for the manager, never a lost send.
 */
class PosSyncSendUnavailableLineTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
    }

    /**
     * An order opened from the queue (nothing sent) whose tea line is a flagged pre-order line the stock cannot give.
     *
     * @return array{order: string, shashlik: OrderItem, tea: OrderItem}
     */
    private function orderWithFlaggedLine(): array
    {
        $order = (string) Str::uuid();
        $lines = [$this->line($this->shashlik, '2'), $this->line($this->tea, '1')];
        $this->sync([$this->op('order.open', ['order' => $order, 'local_number' => 'K1-001', 'channel' => 'pos_takeaway', 'items' => $lines, 'send' => false, 'menu_taken_at' => now()->subHour()->toJSON()], null, 30)])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $stored = Order::where('external_id', $order)->firstOrFail();
        $tea = OrderItem::where('order_id', $stored->id)->where('client_line_id', $lines[1]['line_id'])->firstOrFail();
        // As PosLineBuilder::addHeld leaves a line it could not take: nothing taken, the reason on it
        $tea->forceFill(['unavailable_reason' => "Sotuvda yo'q", 'stock_taken' => null])->save();
        ProductVariant::whereKey($this->tea->id)->update(['stock' => 0]);

        return ['order' => $order, 'shashlik' => OrderItem::where('order_id', $stored->id)->where('client_line_id', $lines[0]['line_id'])->firstOrFail(), 'tea' => $tea];
    }

    public function test_the_other_lines_go_to_the_kitchen_and_the_refused_line_is_a_sync_error(): void
    {
        ['order' => $order, 'shashlik' => $shashlik, 'tea' => $tea] = $this->orderWithFlaggedLine();

        $op = $this->op('order.send', ['order' => $order]);
        $result = $this->sync([$op])->assertOk()->json('data.results.0');

        $this->assertSame('conflict', $result['status']);
        $this->assertSame('item_unavailable', $result['reason']);
        $this->assertNotNull($shashlik->refresh()->sent_at);
        $this->assertSame('sent', $shashlik->kitchen_status->value);
        $this->assertNull($tea->refresh()->sent_at);
        $this->assertSame('pending', $tea->kitchen_status->value);
        $this->assertNotNull($tea->unavailable_reason);
        $this->assertSame(0, (int) ProductVariant::whereKey($this->tea->id)->value('stock'));

        $flag = collect($result['refs']['flags'])->firstWhere('flag', 'item_unavailable');
        $this->assertSame((int) $tea->id, $flag['item_id']);
        $this->assertSame('Choy', $flag['name']);
        $this->assertSame([(int) $shashlik->id], $result['refs']['sent']);

        // The manager sees it among the sync errors, and on the order
        $stored = PosSyncOperation::where('op_id', $op['op_id'])->sole();
        $this->assertSame('conflict', (string) $stored->getRawOriginal('status'));
        $this->assertStringContainsString('Choy', (string) $stored->error);
        $this->assertContains('item_unavailable', array_column((array) Order::where('external_id', $order)->firstOrFail()->sync_flags, 'flag'));
        $this->assertContains($op['op_id'], array_column($this->tillAs('GET', '/pos/sync/errors')->assertOk()->json('data.errors'), 'op_id'));

        // Sent again by the till (the answer was lost): the same answer, nothing sent twice
        $this->sync([$op])->assertOk()->assertJsonPath('data.results.0.status', 'conflict');
    }

    public function test_a_send_of_the_refused_line_alone_is_a_sync_error_not_a_lost_operation(): void
    {
        ['order' => $order, 'shashlik' => $shashlik, 'tea' => $tea] = $this->orderWithFlaggedLine();

        $result = $this->sync([$this->op('order.send', ['order' => $order, 'lines' => [$tea->client_line_id]])])->assertOk()->json('data.results.0');
        $this->assertSame('conflict', $result['status']);
        $this->assertSame('item_unavailable', $result['reason']);
        $this->assertSame([], $result['refs']['sent']);
        $this->assertNull($tea->refresh()->sent_at);
        $this->assertNull($shashlik->refresh()->sent_at);

        // Back in stock: the next send takes it
        ProductVariant::whereKey($this->tea->id)->update(['stock' => 10]);
        $this->sync([$this->op('order.send', ['order' => $order])])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertNotNull($tea->refresh()->sent_at);
        $this->assertNull($tea->unavailable_reason);
        $this->assertNotNull($shashlik->refresh()->sent_at);
    }

    public function test_online_the_send_is_still_refused_whole(): void
    {
        ['order' => $order, 'shashlik' => $shashlik, 'tea' => $tea] = $this->orderWithFlaggedLine();
        $stored = Order::where('external_id', $order)->firstOrFail();

        $this->tillAs('POST', "/pos/orders/{$stored->uuid}/send", ['version' => $stored->version])
            ->assertStatus(422)->assertJsonPath('data.reason', 'item_unavailable')->assertJsonPath('data.item_id', (int) $tea->id);
        $this->assertNull($shashlik->refresh()->sent_at);
    }
}
