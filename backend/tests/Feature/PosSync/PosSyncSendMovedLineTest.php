<?php

namespace Tests\Feature\PosSync;

use App\Domain\Pos\Orders\PosOrderService;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosSyncOperation;
use App\Support\Quantity;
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

    private function move(int $line, ?string $part = null): OrderItem
    {
        $item = OrderItem::where('client_line_id', $this->lines[$line]['line_id'])->sole();

        return app(PosOrderService::class)->moveItem($this->order->refresh(), (int) $this->order->version, $this->owner, (int) $item->id, $part === null ? null : Quantity::of($part), $this->other, null)['item'];
    }

    /** @return array<string, mixed> */
    private function send(?array $lines, ?int $knows = null): array
    {
        return $this->sync([$this->op('order.send', ['order' => $this->order->uuid] + ($lines === null ? [] : ['lines' => $lines]) + ($knows === null ? [] : ['base_version' => $knows]))])->assertOk()->json('data.results.0');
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

    /** The device asked for two and one of them went to another table: the one left is sent, the other is told of. */
    public function test_a_part_that_went_to_another_table_is_named(): void
    {
        $knew = (int) $this->order->version;
        $part = $this->move(0, '1');

        $result = $this->send([$this->lines[0]['line_id']], $knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $error = (string) PosSyncOperation::where('op_id', $result['op_id'])->sole()->error;
        $this->assertStringContainsString('Shashlik', $error);
        $this->assertStringContainsString('bir qismi (1 ta)', $error);
        $this->assertStringContainsString($this->room->name, $error);
        $rest = OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole();
        $this->assertNotNull($rest->sent_at);
        $this->assertSame(1, (int) $rest->quantity);
        $this->assertNull($part->refresh()->sent_at);

        // Asked again: nothing goes twice, and the part is still not called done
        $sentAt = $rest->sent_at;
        $this->assertSame(['rejected', 'line_moved'], [($again = $this->send([(int) $rest->id], $knew))['status'], $again['reason']]);
        $this->assertEquals($sentAt, $rest->refresh()->sent_at);
        $this->assertNull($part->refresh()->sent_at);

        // Sent at its new table: nothing is left to tell
        app(PosOrderService::class)->send($this->other->refresh(), (int) $this->other->version, $this->owner, [(int) $part->id]);
        $this->assertSame('applied', $this->send([(int) $rest->id], $knew)['status']);
    }

    public function test_a_send_of_everything_names_what_went_whole_or_in_part(): void
    {
        $this->move(0, '1');
        $result = $this->send(null);
        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));

        $this->sync([$this->op('order.round', ['order' => $this->order->uuid, 'items' => [$this->lines[] = $this->line($this->tea, '1'), $this->line($this->tea, '1')], 'send' => false])])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $knew = (int) $this->order->refresh()->version;
        $this->move(2);
        $result = $this->send(null, $knew);
        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
    }

    /** A device that knew of the move sent what it had: nothing to tell. */
    public function test_a_move_the_device_knew_of_is_no_news(): void
    {
        $this->move(0, '1');
        $knows = (int) $this->order->refresh()->version;

        $this->assertSame('applied', $this->send([$this->lines[0]['line_id']], $knows)['status']);
        $this->assertSame('applied', $this->send(null, $knows)['status']);
    }

    /** Back at this table through a second move, as another device does it. */
    private function back(OrderItem $item): void
    {
        app(PosOrderService::class)->moveItem($this->other->refresh(), (int) $this->other->version, $this->owner, (int) $item->id, null, $this->order, null);
        $this->assertSame((int) $this->order->id, (int) $item->refresh()->order_id);
    }

    /** Review of N, finding 1: it was sent here and still called "not sent": the cashier would have ordered it again. */
    public function test_a_dish_that_came_back_is_sent_and_not_told_of(): void
    {
        $knew = (int) $this->order->version;
        $item = $this->move(0);
        $this->back($item);

        $result = $this->send(null, $knew);

        $this->assertSame(['applied', null], [$result['status'], $result['reason'] ?? null], (string) json_encode($result));
        $this->assertNotNull($item->refresh()->sent_at);
    }

    public function test_a_part_that_came_back_is_sent_and_not_told_of(): void
    {
        $knew = (int) $this->order->version;
        $part = $this->move(0, '1');
        $this->back($part);

        $result = $this->send(null, $knew);

        $this->assertSame('applied', $result['status'], (string) json_encode($result));
        $this->assertNotNull($part->refresh()->sent_at);
        $this->assertNotNull(OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole()->sent_at);
    }

    /** The device named the whole line, two pieces: the one that came back as a row of its own goes with it, once. */
    public function test_a_part_that_came_back_goes_with_the_line_named(): void
    {
        $knew = (int) $this->order->version;
        $part = $this->move(0, '1');
        $this->back($part);
        $line = OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole();

        $result = $this->send([$this->lines[0]['line_id']], $knew);

        $this->assertSame('applied', $result['status'], (string) json_encode($result));
        $this->assertEqualsCanonicalizing([(int) $line->id, (int) $part->id], $result['refs']['sent']);
        $this->assertNotNull($part->refresh()->sent_at);
        $this->assertNull(OrderItem::where('client_line_id', $this->lines[1]['line_id'])->sole()->sent_at);
        $again = $this->send([$this->lines[0]['line_id']], $knew);
        $this->assertSame(['applied', []], [$again['status'], $again['refs']['sent']]);
    }

    /** @return array<string, mixed> */
    private function sendCourse(int $knows): array
    {
        return $this->sync([$this->op('order.course_send', ['order' => $this->order->uuid, 'course_no' => 2, 'base_version' => $knows])])->assertOk()->json('data.results.0');
    }

    private function holdForCourseTwo(int ...$lines): void
    {
        OrderItem::whereIn('client_line_id', array_map(fn (int $i) => $this->lines[$i]['line_id'], $lines))->update(['fire_mode' => 'hold', 'course_no' => 2]);
    }

    /** Review of N, finding 2: the offline "N-kursni yuborish" answered "done" while a held dish of it waits at another table. */
    public function test_a_course_sends_the_rest_and_names_the_dish_that_moved(): void
    {
        $this->holdForCourseTwo(0, 1);
        $knew = (int) $this->order->refresh()->version;
        $item = $this->move(0);

        $result = $this->sendCourse($knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertStringContainsString("'Shashlik' oshxonaga yuborilmadi", $result['message']);
        $this->assertStringContainsString($this->room->name, $result['message']);
        $this->assertNotNull(OrderItem::where('client_line_id', $this->lines[1]['line_id'])->sole()->sent_at);
        $this->assertNull($item->refresh()->sent_at);

        // Asked again: nothing is held here any more, and the moved dish is still not called done
        $this->assertSame(['rejected', 'line_moved'], [($again = $this->sendCourse($knew))['status'], $again['reason']]);

        // Its course sent at the new table: nothing is left to tell
        app(PosOrderService::class)->sendCourse($this->other->refresh(), (int) $this->other->version, $this->owner, 2);
        $this->assertSame('applied', $this->sendCourse($knew)['status']);
    }

    public function test_a_course_names_the_part_that_moved(): void
    {
        $this->holdForCourseTwo(0);
        $knew = (int) $this->order->refresh()->version;
        $part = $this->move(0, '1');

        $result = $this->sendCourse($knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertStringContainsString('bir qismi (1 ta)', $result['message']);
        $this->assertNotNull(OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole()->sent_at);
        $this->assertNull($part->refresh()->sent_at);
    }

    /** A dish of another course, one the device knew of, and one that came back are no news. */
    public function test_a_course_tells_only_of_its_own_dishes(): void
    {
        $this->holdForCourseTwo(0);
        $knew = (int) $this->order->refresh()->version;
        $this->move(1);
        $this->assertSame('applied', $this->sendCourse($knew)['status']);

        $this->sync([$this->op('order.round', ['order' => $this->order->uuid, 'items' => [$this->lines[] = $this->line($this->tea, '1') + ['course_no' => 2]], 'send' => false])])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->holdForCourseTwo(2);
        $knew = (int) $this->order->refresh()->version;
        $item = $this->move(2);
        $this->assertSame('applied', $this->sendCourse((int) $this->order->refresh()->version)['status']);
        $this->back($item);
        $this->assertSame('applied', $this->sendCourse($knew)['status']);
        $this->assertNotNull($item->refresh()->sent_at);
    }

    /** The void of a line whose part went to another table takes off what is here and says where the part is. */
    public function test_a_void_names_the_part_that_moved(): void
    {
        $knew = (int) $this->order->version;
        $part = $this->move(0, '1');
        $void = fn (int $knows): array => $this->sync([$this->op('order.void', ['order' => $this->order->uuid, 'line' => $this->lines[0]['line_id'], 'base_version' => $knows])])->assertOk()->json('data.results.0');

        $result = $void($knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertStringContainsString("To'liq o'chirilmadi: 'Shashlik'ning bir qismi (1 ta)", $result['message']);
        $this->assertStringContainsString($this->room->name, $result['message']);
        $this->assertTrue(OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole()->isVoid());
        $this->assertFalse($part->refresh()->isVoid());
    }

    public function test_a_void_of_a_part_the_device_knew_of_is_no_news(): void
    {
        $this->move(0, '1');

        $this->sync([$this->op('order.void', ['order' => $this->order->uuid, 'line' => $this->lines[0]['line_id'], 'base_version' => (int) $this->order->refresh()->version])])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
    }
}
