<?php

namespace Tests\Feature\PosQueue;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Feature\PosTakeaway\PosTakeawayFixtures;
use Tests\TestCase;

/**
 * Audit (wave X, LOW): the kitchen tickets of a hall order at a table vanished when the table was paid early. The
 * payment closes the order (`delivered`), and the close marked every line still cooking `ready`, so the cooks lost
 * dishes the guests were still waiting for.
 *
 * Now: a line of a paid table order that was sent and not bumped stays as it is; the ticket stays on the kitchen
 * display (also `include_ready`, the expo and "all" views) until its lines are bumped or voided, online and for a
 * payment taken offline. Its life ends with the business day it was paid in, and never earlier than
 * orders.kitchen_board.closed_counter_minutes after the payment (a table paid just before the day start).
 */
class KdsPaidTableOrderTest extends TestCase
{
    use PosTakeawayFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A restaurant: tables, no queue numbers
        $this->setUpPosTakeaway('restoran');
    }

    public function test_a_table_paid_early_keeps_its_cooking_lines_on_the_board_until_they_are_bumped(): void
    {
        $uuid = $this->paidTable();
        $order = Order::where('uuid', $uuid)->firstOrFail();
        $this->assertSame('delivered', $order->status->value);
        $this->assertNotNull($order->closed_at);
        $this->assertNull($order->getAttribute('pickup_status'));

        // Both lines are still to cook
        $this->assertSame(['sent', 'sent'], $this->lineStatuses($uuid));
        $this->assertSame([$uuid], $this->board());
        $this->assertSame([$uuid], $this->board('?include_ready=1'));

        // One bumped: the other keeps the ticket; the bump undone: still there
        $this->kitchenLine($uuid, 'Shashlik', 'ready');
        $this->assertSame([$uuid], $this->board());
        $this->kitchenLine($uuid, 'Shashlik', 'recall');
        $this->assertSame(['sent', 'sent'], $this->lineStatuses($uuid));

        // Both bumped: the ticket is done and leaves both lists; the order stays closed
        $this->kitchenLine($uuid, 'Shashlik', 'ready');
        $this->kitchenLine($uuid, "Sho'rva", 'ready');
        $this->assertSame([], $this->board());
        $this->assertSame([], $this->board('?include_ready=1'));
        $this->assertSame('delivered', Order::where('uuid', $uuid)->value('status')->value);

        // A mistaken last bump can still be undone (the line was bumped after the payment)
        $this->kitchenLine($uuid, "Sho'rva", 'recall');
        $this->assertSame([$uuid], $this->board());
    }

    public function test_a_voided_line_of_a_paid_table_leaves_the_board(): void
    {
        $uuid = $this->paidTable();
        OrderItem::where('order_id', Order::where('uuid', $uuid)->value('id'))
            ->get()->each(fn (OrderItem $item) => $item->forceFill(['kitchen_status' => 'void', 'voided_at' => now()])->save());

        $this->assertSame([], $this->board());
    }

    public function test_lines_already_ready_and_lines_never_sent_are_untouched_by_the_payment(): void
    {
        $opened = $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'items' => [
            ['variant_id' => $this->shashlik->uuid, 'quantity' => 2],
        ], 'send' => true])->assertCreated();
        $uuid = (string) $opened->json('data.uuid');
        $this->bumpAll($uuid);
        $this->payAll($uuid, (int) Order::where('uuid', $uuid)->value('version'));

        $this->assertSame(['ready'], $this->lineStatuses($uuid));
        $this->assertSame([], $this->board());
    }

    public function test_the_ticket_ends_with_the_business_day_but_not_before_the_window(): void
    {
        // 18:00 in Tashkent; the business day ends at 05:00 (11 hours later)
        $uuid = $this->paidTable();

        Carbon::setTestNow(now()->addHours(10)->addMinutes(59));
        $this->assertSame([$uuid], $this->board(), 'still the business day it was paid in');
        // A bump is still taken
        $this->kitchenLine($uuid, 'Shashlik', 'ready');

        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame([], $this->board(), 'the next business day started: the forgotten line is gone');
        $this->assertSame([], $this->board('?include_ready=1'));
        // The line is closed for the kitchen: no bump after its life
        $item = OrderItem::where('order_id', Order::where('uuid', $uuid)->value('id'))->where('product_name', "Sho'rva")->firstOrFail();
        $this->withBearer(null);
        $this->actingAs($this->cook, 'sanctum')->postJson("/api/v1/staff/orders/{$uuid}/items/{$item->id}/ready")->assertStatus(422);
        $this->app['auth']->forgetGuards();
    }

    public function test_a_table_paid_just_before_the_day_start_stays_for_the_window(): void
    {
        // 04:50 in Tashkent on the 23rd: ten minutes before the day start
        Carbon::setTestNow(Carbon::parse('2026-10-22 23:50:00', 'UTC'));
        $uuid = $this->paidTable();

        Carbon::setTestNow(now()->addMinutes(30));
        $this->assertSame([$uuid], $this->board(), 'a new business day, but paid 30 minutes ago');
        Carbon::setTestNow(now()->addMinutes(209));
        $this->assertSame([$uuid], $this->board());
        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame([], $this->board());
    }

    public function test_the_conditional_get_stops_validating_when_the_ticket_leaves_by_the_clock(): void
    {
        $uuid = $this->paidTable();

        $first = $this->poll();
        $this->assertSame([$uuid], $first->json('data.*.uuid'));
        $etag = (string) $first->headers->get('ETag');
        $this->assertNotSame('', $etag);

        // Nothing changed (the waiting clock runs on the display): a 304
        Carbon::setTestNow(now()->addSeconds(60));
        $this->poll($etag)->assertStatus(304);

        // The business day ended with no write anywhere: the same tag must not validate, the ticket is gone
        Carbon::setTestNow(now()->addHours(11));
        $late = $this->poll($etag)->assertOk();
        $this->assertSame([], $late->json('data.*.uuid'));
    }

    private function poll(?string $etag = null): \Illuminate\Testing\TestResponse
    {
        $this->withBearer(null);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        if ($etag !== null) {
            $this->withHeader('If-None-Match', $etag);
        }

        return $this->actingAs($this->cook, 'sanctum')->getJson('/api/v1/staff/kitchen/tickets');
    }

    public function test_a_table_paid_offline_and_synced_later_keeps_its_cooking_lines(): void
    {
        $order = (string) Str::uuid();
        $bill = (string) Str::uuid();
        $this->sync([
            $this->op('order.open', [
                'order' => $order, 'local_number' => 'K1-001', 'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2,
                'items' => [$this->line($this->shashlik, '2')], 'send' => true, 'menu_taken_at' => now()->subHour()->toJSON(),
            ], null, 30),
        ])->assertOk();
        $total = (string) (int) Order::where('external_id', $order)->value('total_price');
        $this->sync([
            $this->op('bill.create', ['order' => $order, 'bill' => $bill, 'expected_total' => $total], null, 20),
            $this->op('bill.pay', ['order' => $order, 'bill' => $bill, 'shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => $total]]], null, 19),
            $this->op('order.close', ['order' => $order], null, 18),
        ])->assertOk();

        $row = Order::where('external_id', $order)->firstOrFail();
        $this->assertSame('delivered', $row->status->value);
        $this->assertNotNull($row->closed_at);
        $this->assertSame(['sent'], $this->lineStatuses((string) $row->uuid));
        $this->assertSame([(string) $row->uuid], $this->board());

        // The bump a kitchen display made over the LAN after the payment arrives later still: taken, the ticket is done
        $line = (int) OrderItem::where('order_id', $row->id)->value('id');
        $kds = $this->pairTerminal($this->owner, $this->branch, \App\Enums\DeviceType::KDS);
        $this->pinSession($kds, $this->cook);
        $bumped = $this->sync([$this->op('kitchen.bump', ['order' => $order, 'line' => $line], $this->cook, 5) + ['origin_device' => (string) $kds['device']->uuid]])->assertOk();
        $this->assertSame('applied', $bumped->json('data.results.0.status'), json_encode($bumped->json('data.results.0')));
        $this->assertSame(['ready'], $this->lineStatuses((string) $row->uuid));
        $this->assertSame([], $this->board());
    }

    private function paidTable(): string
    {
        $opened = $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'items' => [
            ['variant_id' => $this->shashlik->uuid, 'quantity' => 2],
            ['variant_id' => $this->soup->uuid, 'quantity' => 1],
        ], 'send' => true])->assertCreated();
        $uuid = (string) $opened->json('data.uuid');
        $this->payAll($uuid, (int) $opened->json('data.version'));
        $this->assertNotNull(Order::where('uuid', $uuid)->value('closed_at'));

        return $uuid;
    }

    /**
     * @return list<string>
     */
    private function lineStatuses(string $uuid): array
    {
        return OrderItem::where('order_id', Order::where('uuid', $uuid)->value('id'))->orderBy('id')->get()
            ->map(fn (OrderItem $item) => $item->kitchen_status->value)->all();
    }

    private function kitchenLine(string $uuid, string $name, string $action): void
    {
        $item = OrderItem::where('order_id', Order::where('uuid', $uuid)->value('id'))->where('product_name', $name)->firstOrFail();
        $this->withBearer(null);
        $this->actingAs($this->cook, 'sanctum')->postJson("/api/v1/staff/orders/{$uuid}/items/{$item->id}/{$action}")->assertOk();
        $this->app['auth']->forgetGuards();
    }

    /**
     * @return list<string>
     */
    private function board(string $query = ''): array
    {
        $this->withBearer(null);
        $uuids = $this->actingAs($this->cook, 'sanctum')->getJson('/api/v1/staff/kitchen/tickets' . $query)->assertOk()->json('data.*.uuid');
        $this->app['auth']->forgetGuards();

        return $uuids;
    }
}
