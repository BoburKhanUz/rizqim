<?php

namespace Tests\Feature\PosSync;

use App\Domain\Pos\Orders\PosOrderService;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * L review F7: a dish nobody had sent yet was moved to another table while the device was offline. Its "send" for the old
 * table sent nothing and answered "done": the waiter thought it was cooking. It says where the dish is now, as a void or
 * "served" of it does.
 */
class PosSyncSendMovedLineTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    private Order $order;

    private Order $other;

    /** @var list<array<string, mixed>> */
    private array $lines;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        $table = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 5', 'kind' => 'table', 'seats' => 4]);
        $this->lines = [$this->line($this->shashlik, '2'), $this->line($this->tea, '1')];
        $this->order = $this->opened((int) $table->id, $this->lines);
        $this->other = $this->opened((int) $this->room->id, [$this->line($this->tea, '1')]);
    }

    /** @param  list<array<string, mixed>>  $items */
    private function opened(int $tableId, array $items): Order
    {
        $id = (string) Str::uuid();
        $this->sync([$this->op('order.open', ['order' => $id, 'channel' => 'pos_hall', 'table_id' => $tableId, 'guests_count' => 2, 'items' => $items, 'send' => false], null, 60)])->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        return Order::where('external_id', $id)->sole();
    }

    private function move(int $line): OrderItem
    {
        $item = OrderItem::where('client_line_id', $this->lines[$line]['line_id'])->sole();

        return app(PosOrderService::class)->moveItem($this->order->refresh(), (int) $this->order->version, $this->owner, (int) $item->id, null, $this->other, null)['item'];
    }

    /** @return array<string, mixed> */
    private function send(?array $lines): array
    {
        return $this->sync([$this->op('order.send', ['order' => $this->order->uuid] + ($lines === null ? [] : ['lines' => $lines]))])->assertOk()->json('data.results.0');
    }

    public function test_a_send_of_nothing_but_a_moved_dish_is_not_done(): void
    {
        $item = $this->move(0);

        $result = $this->send([$this->lines[0]['line_id']]);

        $this->assertSame(['rejected', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertStringContainsString($this->room->name, (string) json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertNull($item->refresh()->sent_at);
        // By the server's id too
        $this->assertSame('line_moved', $this->send([(int) $item->id])['reason']);
    }

    public function test_the_other_dishes_go_and_the_moved_one_is_named(): void
    {
        $item = $this->move(0);

        $result = $this->send([$this->lines[0]['line_id'], $this->lines[1]['line_id']]);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertStringContainsString($this->room->name, (string) json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertNotNull(OrderItem::where('client_line_id', $this->lines[1]['line_id'])->sole()->sent_at);
        $this->assertNull($item->refresh()->sent_at);
    }

    public function test_a_send_of_everything_that_finds_the_dish_gone_says_so(): void
    {
        $this->sync([$this->op('order.send', ['order' => $this->order->uuid, 'lines' => [$this->lines[1]['line_id']]])])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->move(0);

        $this->assertSame(['rejected', 'line_moved'], [($result = $this->send(null))['status'], $result['reason']]);
    }

    public function test_a_moved_dish_that_was_sent_at_its_new_table_needs_nothing(): void
    {
        $item = $this->move(0);
        app(PosOrderService::class)->send($this->other->refresh(), (int) $this->other->version, $this->owner, [(int) $item->id]);

        $this->assertSame('applied', $this->send([$this->lines[0]['line_id']])['status']);
        $this->assertSame('applied', $this->send(null)['status']);
    }
}
