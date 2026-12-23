<?php

namespace Tests\Feature\Stock\Sweep;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\PosHallFixtures;
use Tests\TestCase;

/**
 * A3 (supervisor's decision after F2): order_items.void_restock says whether the void of a line gave its stock and
 * portion back. It is written in the very UPDATE that voids the line, on every void path of the till (one line, a
 * whole order, a combo's parts), with the value the audit row calls `restocked`; no statement is added to the path.
 * The cooked-void pass of the stock sweep reads it: a sent line voided with restock was not cooked.
 */
class VoidRestockMarkTest extends TestCase
{
    use PosHallFixtures;
    use RefreshDatabase;

    private int $places = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosHall();
    }

    /** @return array{0: Order, 1: OrderItem} */
    private function opened(bool $send): array
    {
        // A place of its own each time: a table takes one open order
        $place = $this->place($this->hall, 'Stol ' . (100 + ++$this->places), 'table', ['seats' => 4]);
        $order = $this->openedOrder($this->openPos($this->waiter, $place, 4, ['items' => [$this->line($this->shashlik, 2)]] + ($send ? ['send' => true] : [])));

        return [$order, OrderItem::where('order_id', $order->id)->firstOrFail()];
    }

    /** @param  array<string, mixed>  $data */
    private function void(Order $order, OrderItem $item, array $data = []): void
    {
        $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/items/{$item->id}/void", ['version' => (int) $order->refresh()->version] + $data)->assertOk();
    }

    private function mark(OrderItem $item): ?bool
    {
        $value = DB::table('order_items')->where('id', $item->id)->value('void_restock');

        return $value === null ? null : (bool) $value;
    }

    private function audited(OrderItem $item): bool
    {
        $audit = AuditLog::where('action', 'pos.item_voided')->orderByDesc('id')->get()->first(fn (AuditLog $row) => (int) ($row->payload_json['item_id'] ?? 0) === (int) $item->id);
        $this->assertNotNull($audit);

        return (bool) ($audit->payload_json['restocked'] ?? false);
    }

    public function test_a_line_voided_before_it_was_sent_is_marked_restocked(): void
    {
        [$order, $item] = $this->opened(false);
        $this->assertNull($this->mark($item), 'a live line carries no mark');

        $this->void($order, $item);

        $this->assertTrue($this->mark($item));
        $this->assertTrue($this->audited($item));
    }

    public function test_a_sent_line_is_marked_by_what_the_manager_chose_as_the_audit_row_says(): void
    {
        // Sent, voided without a word about restock: it was cooked, nothing goes back
        [$order, $cooked] = $this->opened(true);
        $this->void($order, $cooked, ['reason' => 'Mehmon ketdi']);
        $this->assertFalse($this->mark($cooked));
        $this->assertFalse($this->audited($cooked));

        // Sent, voided with restock: "it was not cooked yet"
        [$order, $caught] = $this->opened(true);
        $this->void($order, $caught, ['reason' => 'Xato kiritildi', 'restock' => true]);
        $this->assertTrue($this->mark($caught));
        $this->assertTrue($this->audited($caught));

        // Sent, restock said to be false
        [$order, $refused] = $this->opened(true);
        $this->void($order, $refused, ['reason' => 'Mehmon ketdi', 'restock' => false]);
        $this->assertFalse($this->mark($refused));
        $this->assertFalse($this->audited($refused));
    }

    public function test_the_mark_rides_on_the_update_that_voids_the_line_and_adds_no_statement(): void
    {
        [$order, $item] = $this->opened(true);
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (str_starts_with($query->sql, 'update "order_items"')) {
                $writes[] = $query->sql;
            }
        });
        $this->void($order, $item, ['reason' => 'Mehmon ketdi']);
        DB::getEventDispatcher()->forget(\Illuminate\Database\Events\QueryExecuted::class);

        $marking = array_values(array_filter($writes, fn (string $sql) => str_contains($sql, '"void_restock"')));
        $this->assertCount(1, $marking);
        $this->assertStringContainsString('"voided_at" = ?', $marking[0]);
        $this->assertStringContainsString('"kitchen_status" = ?', $marking[0]);
        // The void of a sent line without restock writes the line once
        $this->assertCount(1, $writes);
    }

    public function test_a_cancelled_order_marks_its_sent_lines_not_restocked_and_the_others_restocked(): void
    {
        $order = $this->openedOrder($this->openPos($this->waiter, null, 4, ['items' => [$this->line($this->shashlik, 2)], 'send' => true]));
        $sent = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/rounds", ['version' => (int) $order->refresh()->version, 'items' => [$this->line($this->shashlik, 1, ['fire_mode' => 'hold'])]])->assertSuccessful();
        $held = OrderItem::where('order_id', $order->id)->whereNull('sent_at')->firstOrFail();

        $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/cancel", ['version' => (int) $order->refresh()->version, 'reason' => 'Mehmon ketdi'])->assertOk();

        $this->assertFalse($this->mark($sent));
        $this->assertTrue($this->mark($held));
        $audit = AuditLog::where('action', 'pos.order_cancelled')->orderByDesc('id')->firstOrFail();
        $this->assertSame(1, (int) $audit->payload_json['restocked_items']);
    }
}
