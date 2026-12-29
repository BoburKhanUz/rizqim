<?php

namespace Tests\Feature\PosSync;

use App\Domain\Pos\Orders\PosOrderService;
use App\Models\AuditLog;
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
    private function back(OrderItem $item, ?string $part = null): OrderItem
    {
        $moved = app(PosOrderService::class)->moveItem($this->other->refresh(), (int) $this->other->version, $this->owner, (int) $item->id, $part === null ? null : Quantity::of($part), $this->order, null)['item'];
        $this->assertSame((int) $this->order->id, (int) $moved->refresh()->order_id);

        return $moved;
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

    /** @return array<string, mixed> */
    private function void(?int $knows, int|string|null $line = null): array
    {
        return $this->sync([$this->op('order.void', ['order' => $this->order->uuid, 'line' => $line ?? $this->lines[0]['line_id']] + ($knows === null ? [] : ['base_version' => $knows]))])->assertOk()->json('data.results.0');
    }

    /** NR2 finding 4: "2 shashlik" is voided; the one that went away and came back as a row of its own is one of the two. */
    public function test_a_void_takes_the_part_that_came_back_too(): void
    {
        $this->shashlik->forceFill(['stock' => 10])->save();
        $this->lines = [$this->line($this->shashlik, '2'), $this->line($this->tea, '1')];
        $free = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 6', 'kind' => 'table', 'seats' => 4]);
        $this->order = $this->opened((int) $free->id, $this->lines);
        $this->assertEquals(8, (float) $this->shashlik->refresh()->stock);
        $knew = (int) $this->order->version;
        $part = $this->move(0, '1');
        $this->back($part);

        $result = $this->void($knew);

        $this->assertSame('applied', $result['status'], (string) json_encode($result));
        $line = OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole();
        $this->assertTrue($line->isVoid());
        $this->assertTrue($part->refresh()->isVoid());
        $this->assertEquals(10, (float) $this->shashlik->refresh()->stock);

        // Asked again (another action of the queue): the stock moves once; the send that follows cooks the tea only
        $version = (int) $this->order->refresh()->version;
        $this->assertSame('applied', $this->void($knew)['status']);
        $this->assertSame($version, (int) $this->order->refresh()->version);
        $this->assertEquals(10, (float) $this->shashlik->refresh()->stock);
        $this->assertSame([(int) OrderItem::where('client_line_id', $this->lines[1]['line_id'])->sole()->id], $this->send(null, $knew)['refs']['sent']);
        $this->assertNull($part->refresh()->sent_at);
    }

    /** What the device knew as a row of its own stays; a device that does not say what it knew is told, nothing more is voided. */
    public function test_a_void_leaves_the_part_the_device_saw_come_back(): void
    {
        $part = $this->move(0, '1');
        $this->back($part);

        $told = $this->void(null, (int) OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole()->id);
        $this->assertSame(['conflict', 'line_moved'], [$told['status'], $told['reason']], (string) json_encode($told));
        $this->assertStringContainsString("'Shashlik'ning bir qismi (1 ta) shu buyurtmada alohida qatorda turibdi", $told['message']);
        $this->assertFalse($part->refresh()->isVoid());

        $this->assertSame('applied', $this->void((int) $this->order->refresh()->version)['status']);
        $this->assertFalse($part->refresh()->isVoid());
    }

    /** The part that came back is with the kitchen already: only a manager voids it, so it is told of. */
    public function test_a_void_tells_of_the_part_that_came_back_and_was_sent(): void
    {
        $knew = (int) $this->order->version;
        $part = $this->move(0, '1');
        $this->back($part);
        app(PosOrderService::class)->send($this->order->refresh(), (int) $this->order->version, $this->owner, [(int) $part->id]);

        $result = $this->void($knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertStringContainsString('oshxonaga yuborilgan', $result['message']);
        $this->assertTrue(OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole()->isVoid());
        $this->assertFalse($part->refresh()->isVoid());
    }

    /** The whole line went away, one of its two came back: that one is voided here, the other is told of. */
    public function test_a_void_of_a_moved_line_takes_the_part_that_came_back(): void
    {
        $knew = (int) $this->order->version;
        $item = $this->move(0);
        $part = $this->back($item, '1');

        $result = $this->void($knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertStringContainsString($this->room->name, $result['message']);
        $this->assertTrue($part->refresh()->isVoid());
        $this->assertFalse($item->refresh()->isVoid());
        $version = (int) $this->order->refresh()->version;
        $this->assertSame(['rejected', 'line_moved'], [($again = $this->void($knew))['status'], $again['reason']]);
        $this->assertSame($version, (int) $this->order->refresh()->version);
    }

    /** NR2 finding 5: the whole line went away and a part of it came back: named, it goes to the kitchen; the rest is told of. */
    public function test_a_line_named_reaches_the_part_of_it_that_came_back(): void
    {
        $knew = (int) $this->order->version;
        $item = $this->move(0);
        $part = $this->back($item, '1');
        $tickets = $this->tickets();

        $result = $this->send([$this->lines[0]['line_id']], $knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertSame([(int) $part->id], $result['refs']['sent']);
        $this->assertStringContainsString($this->room->name, $result['message']);
        $this->assertNotNull($part->refresh()->sent_at);
        $this->assertNull($item->refresh()->sent_at);
        $this->assertSame($tickets + 1, $this->tickets());

        // Again: one ticket, one send; the rest still waits at the other table
        $this->assertSame(['rejected', 'line_moved'], [($again = $this->send([$this->lines[0]['line_id']], $knew))['status'], $again['reason']]);
        $this->assertSame($tickets + 1, $this->tickets());

        // The rest was sent there: nothing is left to tell
        app(PosOrderService::class)->send($this->other->refresh(), (int) $this->other->version, $this->owner, [(int) $item->id]);
        $this->assertSame('applied', $this->send([$this->lines[0]['line_id']], $knew)['status']);
    }

    /** The rest was sent at the other table, a piece waits here: "done" was not true. */
    public function test_a_line_named_whose_rest_was_sent_there_still_sends_the_part_here(): void
    {
        $knew = (int) $this->order->version;
        $item = $this->move(0);
        $part = $this->back($item, '1');
        app(PosOrderService::class)->send($this->other->refresh(), (int) $this->other->version, $this->owner, [(int) $item->id]);

        $result = $this->send([$this->lines[0]['line_id']], $knew);

        $this->assertSame(['applied', [(int) $part->id]], [$result['status'], $result['refs']['sent']], (string) json_encode($result));
        $this->assertNotNull($part->refresh()->sent_at);
    }

    /** A part of the part: 3 pieces, 2 went away, 1 of them came back. */
    public function test_a_part_of_a_part_that_came_back_belongs_to_the_line(): void
    {
        $free = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 6', 'kind' => 'table', 'seats' => 4]);
        $this->lines = [$this->line($this->shashlik, '3'), $this->line($this->tea, '1')];
        $this->order = $this->opened((int) $free->id, $this->lines);
        $knew = (int) $this->order->version;
        $away = $this->move(0, '2');
        $part = $this->back($away, '1');

        $result = $this->void($knew);

        $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
        $this->assertTrue($part->refresh()->isVoid());
        $this->assertFalse($away->refresh()->isVoid());
    }

    /** NR3 3: a part that came back was paid on a bill of its own: the rest of the line is voided, the paid part is told of. */
    public function test_a_void_leaves_the_part_that_came_back_and_was_paid(): void
    {
        $knew = (int) $this->order->version;
        $part = $this->back($this->move(0, '1'));
        [$line, $tea] = array_map(fn (array $line) => OrderItem::where('client_line_id', $line['line_id'])->sole(), $this->lines);
        $bill = $this->tillAs('POST', "/pos/orders/{$this->order->uuid}/bills", ['version' => (int) $this->order->refresh()->version, 'mode' => 'items', 'bills' => [
            ['items' => [['order_item_id' => $part->id, 'quantity' => '1']], 'guests' => 1],
            ['items' => [['order_item_id' => $line->id, 'quantity' => '1'], ['order_item_id' => $tea->id, 'quantity' => '1']]],
        ]])->assertCreated()->json('data.bills.0');
        $this->tillAs('POST', "/pos/bills/{$bill['uuid']}/payments", ['shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => $bill['total']]]])->assertSuccessful();

        foreach ([1, 2] as $_) {
            $result = $this->void($knew);
            $this->assertSame(['conflict', 'line_moved'], [$result['status'], $result['reason']], (string) json_encode($result));
            $this->assertStringContainsString('puli olingan', $result['message']);
            $this->assertTrue($line->refresh()->isVoid());
            $this->assertFalse($part->refresh()->isVoid());
            $this->assertFalse($tea->refresh()->isVoid());
        }
    }

    /** NR3 4: the device saw the part as a row of its own; the line then left and came back once more. The part is not its line. */
    public function test_a_part_the_device_knew_stays_when_its_line_left_and_came_back_again(): void
    {
        $line = $this->move(0);
        $part = $this->back($line, '1');
        $this->back($line);
        $knew = (int) $this->order->refresh()->version; // two rows on the device's screen: 1 and 1
        $this->back($this->move(0));

        $sent = $this->send([$this->lines[0]['line_id']], $knew);
        $this->assertSame([(int) $line->id], $sent['refs']['sent'], (string) json_encode($sent));
        $this->assertNull($part->refresh()->sent_at);
    }

    /** The same for a void: the other row of the screen was not voided by the waiter. */
    public function test_a_void_leaves_the_part_the_device_knew_when_its_line_left_and_came_back_again(): void
    {
        $line = $this->move(0);
        $part = $this->back($line, '1');
        $this->back($line);
        $knew = (int) $this->order->refresh()->version;
        $this->back($this->move(0));

        $this->assertSame('applied', $this->void($knew)['status']);
        $this->assertTrue($line->refresh()->isVoid());
        $this->assertFalse($part->refresh()->isVoid());
    }

    /** A kg dish from the kazan: what came back is voided with the line, its stock is given back once. */
    public function test_a_void_gives_the_stock_of_a_kg_part_back_once(): void
    {
        $free = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 7', 'kind' => 'table', 'seats' => 4]);
        $this->lines = [$this->line($this->plov, '1.5'), $this->line($this->tea, '1')];
        $left = fn () => (string) $this->kazan->refresh()->quantity_left;
        $before = $left();
        $this->order = $this->opened((int) $free->id, $this->lines);
        $knew = (int) $this->order->version;
        $this->assertNotSame($before, $left());
        $this->back($this->move(0, '0.5'));

        foreach ([1, 2] as $_) {
            $this->assertSame('applied', $this->void($knew)['status']);
            $this->assertSame($before, $left());
        }
    }

    /**
     * The device saw the line come to this table from another one (an ordinary "move the dish"). Offline: the line goes to the
     * next table and one of its two pieces comes back. The device voids the line.
     */
    public function test_void_of_a_line_that_had_come_from_another_table_forgets_the_part_that_came_back(): void
    {
        $this->back($this->move(0));                       // the whole line went away and came back, before
        $knew = (int) $this->order->refresh()->version;    // the device has seen that: one row of 2
        $line = $this->move(0);                            // now the device is offline
        $part = $this->back($line, '1');
        $this->back($line);                                // both pieces are here again, as two rows

        $result = $this->void($knew);

        $this->assertTrue($line->refresh()->isVoid());
        $this->assertTrue($part->refresh()->isVoid() || str_contains((string) json_encode($result), 'bir qismi'), (string) json_encode($result));
    }

    /** The same for "send" by name: one of the two dishes is neither cooked nor told of. */
    public function test_send_of_a_line_that_had_come_from_another_table_forgets_the_part_that_came_back(): void
    {
        $this->back($this->move(0));
        $knew = (int) $this->order->refresh()->version;
        $line = $this->move(0);
        $part = $this->back($line, '1');
        $this->back($line);

        $result = $this->send([$this->lines[0]['line_id']], $knew);

        $this->assertNotNull($line->refresh()->sent_at);
        $this->assertNotNull($part->refresh()->sent_at, (string) json_encode($result));
    }

    private function moveTo(OrderItem $item, Order $from, Order $to, ?string $part = null): OrderItem
    {
        $this->assertSame((int) $from->id, (int) $item->refresh()->order_id);

        return app(PosOrderService::class)->moveItem($from->refresh(), (int) $from->version, $this->owner, (int) $item->id, $part === null ? null : Quantity::of($part), $to, null)['item'];
    }

    /**
     * Shashlik of Stol 5: one goes to Stol 7, then the rest to the room. The waiter's device sees the rest in the room
     * and goes offline.
     *
     * @return array{0: OrderItem, 1: OrderItem, 2: Order, 3: int} the line, the one of Stol 7, its order, the version the device knows
     */
    private function oneWentElsewhereBefore(): array
    {
        $table = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 7', 'kind' => 'table', 'seats' => 4]);
        $third = $this->opened((int) $table->id, [$this->line($this->tea, '1')]);
        $line = OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole();
        $part = $this->moveTo($line, $this->order, $third, '1');
        $this->moveTo($line, $this->order, $this->other);

        return [$line, $part, $third, (int) $this->other->refresh()->version];
    }

    /** The line leaves the room and comes back while the device is offline. */
    private function leavesTheRoomAndComesBack(OrderItem $line): void
    {
        $this->moveTo($line, $this->other, $this->order);
        $this->moveTo($line, $this->order, $this->other);
    }

    /** @return array<string, mixed> */
    private function inTheRoom(string $type, OrderItem $line, int $knows): array
    {
        return $this->sync([$this->op($type, ['order' => $this->other->uuid, 'base_version' => $knows] + ($type === 'order.send' ? ['lines' => [(int) $line->id]] : ['line' => (int) $line->id]))])->assertOk()->json('data.results.0');
    }

    /** NR5 1: a dish split off before the device saw the line is another guest's: it came to the room too, and is not voided with the line. */
    public function test_a_void_leaves_the_dish_split_off_before_the_device_saw_the_line(): void
    {
        [$line, $part, $third, $knew] = $this->oneWentElsewhereBefore();
        $this->moveTo($part, $third, $this->other);
        $this->leavesTheRoomAndComesBack($line);

        $result = $this->inTheRoom('order.void', $line, $knew);

        $this->assertSame('applied', $result['status'], (string) json_encode($result));
        $this->assertTrue($line->refresh()->isVoid());
        $this->assertFalse($part->refresh()->isVoid());
    }

    /** The same for a send by name: the other guest's dish does not go to the kitchen. */
    public function test_a_send_leaves_the_dish_split_off_before_the_device_saw_the_line(): void
    {
        [$line, $part, $third, $knew] = $this->oneWentElsewhereBefore();
        $this->moveTo($part, $third, $this->other);
        $this->leavesTheRoomAndComesBack($line);

        $result = $this->inTheRoom('order.send', $line, $knew);

        $this->assertSame(['applied', [(int) $line->id]], [$result['status'], $result['refs']['sent']], (string) json_encode($result));
        $this->assertNull($part->refresh()->sent_at);
    }

    /** It stayed at Stol 7: nothing of the line is missing, so nothing is told. */
    public function test_a_dish_split_off_before_the_device_saw_the_line_is_not_told_of(): void
    {
        [$line, $part, , $knew] = $this->oneWentElsewhereBefore();
        $this->leavesTheRoomAndComesBack($line);

        $sent = $this->inTheRoom('order.send', $line, $knew);

        $this->assertSame(['applied', [(int) $line->id]], [$sent['status'], $sent['refs']['sent']], (string) json_encode($sent));
        $this->assertNull($part->refresh()->sent_at);
    }

    /** The line came to the room by a merge of the two bills, which writes no move of its lines: the same. */
    public function test_a_dish_split_off_before_a_merge_brought_the_line_is_not_voided_with_it(): void
    {
        $table = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 7', 'kind' => 'table', 'seats' => 4]);
        $third = $this->opened((int) $table->id, [$this->line($this->tea, '1')]);
        $line = OrderItem::where('client_line_id', $this->lines[0]['line_id'])->sole();
        $part = $this->moveTo($line, $this->order, $third, '1');
        app(PosOrderService::class)->merge($this->other->refresh(), (int) $this->other->version, $this->order->refresh(), (int) $this->order->version, $this->owner);
        $knew = (int) $this->other->refresh()->version;
        $this->moveTo($part, $third, $this->other);
        $this->moveTo($line, $this->other, $third);
        $this->moveTo($line, $third, $this->other);

        $result = $this->inTheRoom('order.void', $line, $knew);

        $this->assertSame('applied', $result['status'], (string) json_encode($result));
        $this->assertTrue($line->refresh()->isVoid());
        $this->assertFalse($part->refresh()->isVoid());
    }

    /** Of three, one was split off before the device saw the line and one after: only the second goes with the line. */
    public function test_a_void_takes_the_part_split_off_after_and_leaves_the_one_from_before(): void
    {
        $free = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 6', 'kind' => 'table', 'seats' => 4]);
        $this->lines = [$this->line($this->shashlik, '3'), $this->line($this->tea, '1')];
        $this->order = $this->opened((int) $free->id, $this->lines);
        [$line, $before, $third, $knew] = $this->oneWentElsewhereBefore(); // the device sees "2 shashlik" in the room
        $this->moveTo($before, $third, $this->other);
        $this->moveTo($line, $this->other, $this->order);
        $after = $this->moveTo($line, $this->order, $this->other, '1');
        $this->moveTo($line, $this->order, $this->other);

        $result = $this->inTheRoom('order.void', $line, $knew);

        $this->assertSame('applied', $result['status'], (string) json_encode($result));
        $this->assertTrue($line->refresh()->isVoid());
        $this->assertTrue($after->refresh()->isVoid());
        $this->assertFalse($before->refresh()->isVoid());
    }

    /** How many times something of this order went to the kitchen. */
    private function tickets(): int
    {
        return AuditLog::where('action', 'pos.items_sent')->where('model_id', $this->order->id)->count();
    }
}
