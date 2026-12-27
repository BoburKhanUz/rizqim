<?php

namespace Tests\Feature\PosQueue;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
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
 * payment taken offline. Its life ends orders.kitchen_board.closed_counter_minutes (240) after the payment (review
 * M1: the same window as a closed counter number), counted from the payment's own time when it was taken offline
 * (review M2).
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

    public function test_the_ticket_leaves_when_the_window_after_the_payment_is_over(): void
    {
        // Review M1: the same window as a closed counter number (orders.kitchen_board.closed_counter_minutes, 240), not
        // the rest of the business day
        $uuid = $this->paidTable();

        Carbon::setTestNow(now()->addMinutes(239));
        $this->assertSame([$uuid], $this->board(), 'inside the window');
        // A bump is still taken
        $this->kitchenLine($uuid, 'Shashlik', 'ready');

        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame([], $this->board(), 'the window is over: the forgotten line is gone');
        $this->assertSame([], $this->board('?include_ready=1'));
        // The line is closed for the kitchen: no bump after its life
        $item = OrderItem::where('order_id', Order::where('uuid', $uuid)->value('id'))->where('product_name', "Sho'rva")->firstOrFail();
        $this->withBearer(null);
        $this->actingAs($this->cook, 'sanctum')->postJson("/api/v1/staff/orders/{$uuid}/items/{$item->id}/ready")->assertStatus(422);
        $this->app['auth']->forgetGuards();
    }

    public function test_forgotten_paid_tables_never_push_a_live_order_past_the_cap(): void
    {
        // Review M1: 206 paid tables nobody bumped, opened before the one live order
        $uuid = $this->paidTable();
        $paid = Order::where('uuid', $uuid)->firstOrFail();
        $lines = OrderItem::where('order_id', $paid->id)->get();
        for ($i = 0; $i < 205; $i++) {
            $copy = $paid->replicate(['uuid', 'short_code', 'local_number', 'external_id', 'queue_number']);
            $copy->save();
            $copy->forceFill(['created_at' => $paid->created_at, 'closed_at' => $paid->closed_at])->save();
            foreach ($lines as $line) {
                $line->replicate(['client_line_id'])->forceFill(['order_id' => $copy->id])->save();
            }
        }
        Carbon::setTestNow(now()->addMinutes(5));
        $live = (string) $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_takeaway', 'items' => [
            ['variant_id' => $this->shashlik->uuid, 'quantity' => 1],
        ], 'send' => true])->assertCreated()->json('data.uuid');

        $this->withBearer(null);
        $response = $this->actingAs($this->cook, 'sanctum')->getJson('/api/v1/staff/kitchen/tickets')->assertOk();
        $this->app['auth']->forgetGuards();
        $listed = $response->json('data.*.uuid');
        $this->assertCount(200, $listed);
        $this->assertTrue($response->json('meta.truncated'));
        $this->assertContains($live, $listed, 'the live order is on the board');
        // On the screen still by time: the live order (the newest) is the last
        $this->assertSame($live, end($listed));
    }

    public function test_a_table_opened_days_ago_is_closed_for_the_kitchen_as_before(): void
    {
        // Review minor 3: the board's query only reads orders opened at most OPENED_WITHIN_DAYS before the window; an
        // older one is not kept (its lines become ready with the payment), so the two rules never disagree
        $opened = $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'items' => [
            ['variant_id' => $this->shashlik->uuid, 'quantity' => 2],
        ], 'send' => true])->assertCreated();
        $uuid = (string) $opened->json('data.uuid');
        Order::where('uuid', $uuid)->firstOrFail()->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->payAll($uuid, (int) $opened->json('data.version'));

        $this->assertSame(['ready'], $this->lineStatuses($uuid));
        $this->assertSame([], $this->board());
    }

    public function test_a_paid_table_refunded_and_cancelled_leaves_the_kitchen(): void
    {
        $uuid = $this->paidTable();
        $order = Order::where('uuid', $uuid)->firstOrFail();
        $manager = $this->pinSession($this->till, $this->manager);
        foreach (Payment::where('order_id', $order->id)->get() as $payment) {
            $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => (string) $payment->amount, 'reason' => 'Mehmon ketdi', 'shift_uuid' => $this->shift->uuid], $manager)
                ->assertCreated();
        }
        $this->tillAs('POST', "/pos/orders/{$uuid}/cancel", ['version' => (int) $order->refresh()->version, 'reason' => 'Mehmon ketdi'], $manager)->assertOk();
        $this->assertSame('canceled', $order->refresh()->status->value);

        $this->assertSame([], $this->board());
        $this->assertSame([], $this->board('?include_ready=1'));
        // The display strikes it through as any cancelled order
        $this->assertSame([$uuid], $this->board('?canceled_within=60'));
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->withBearer(null);
        $this->actingAs($this->cook, 'sanctum')->postJson("/api/v1/staff/orders/{$uuid}/items/{$item->id}/ready")->assertStatus(422);
        $this->app['auth']->forgetGuards();
    }

    public function test_the_waiter_cannot_mark_a_line_of_a_paid_table_served(): void
    {
        // (as on any closed order: the line stays `sent` until the kitchen bumps it, then `ready`)
        $uuid = $this->paidTable();
        $order = Order::where('uuid', $uuid)->firstOrFail();
        $item = OrderItem::where('order_id', $order->id)->orderBy('id')->firstOrFail();

        $this->tillAs('POST', "/pos/orders/{$uuid}/items/{$item->id}/served", ['version' => (int) $order->version])
            ->assertStatus(422)->assertJsonPath('data.reason', 'order_closed');
        $this->assertSame(['sent', 'sent'], $this->lineStatuses($uuid));
        $this->assertSame([$uuid], $this->board());
    }

    public function test_a_bump_on_a_paid_table_changes_the_etag(): void
    {
        $uuid = $this->paidTable();
        $first = $this->poll();
        $etag = (string) $first->headers->get('ETag');
        $this->assertSame(0, $first->json('data.0.items_ready'));

        $this->kitchenLine($uuid, 'Shashlik', 'ready');
        $after = $this->poll($etag)->assertOk();
        $this->assertSame(1, $after->json('data.0.items_ready'));
        $this->assertNotSame($etag, (string) $after->headers->get('ETag'));
    }

    public function test_a_table_paid_offline_long_ago_does_not_come_back_as_a_fresh_ticket(): void
    {
        // Review M2: paid at the till three hours ago, synced now: the guests left long ago
        [$row] = $this->offlinePaidTable(190, 180);
        $this->assertSame('delivered', $row->status->value);
        $this->assertSame(['ready'], $this->lineStatuses((string) $row->uuid));
        $this->assertSame([], $this->board());
    }

    public function test_a_table_paid_offline_lately_counts_its_window_and_its_wait_from_the_real_time(): void
    {
        // Opened 50 minutes ago, paid 40 minutes ago, synced now
        [$row] = $this->offlinePaidTable(50, 40);
        $this->assertSame(['sent'], $this->lineStatuses((string) $row->uuid));
        $this->withBearer(null);
        $ticket = $this->actingAs($this->cook, 'sanctum')->getJson('/api/v1/staff/kitchen/tickets')->assertOk()->json('data.0');
        $this->app['auth']->forgetGuards();
        $this->assertSame((string) $row->uuid, $ticket['uuid']);
        $this->assertGreaterThanOrEqual(50 * 60, $ticket['waiting_seconds']);

        // The window runs from the payment (40 minutes before the sync), not from the sync
        Carbon::setTestNow(now()->addMinutes(199));
        $this->assertSame([(string) $row->uuid], $this->board());
        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame([], $this->board());
        $line = (int) OrderItem::where('order_id', $row->id)->value('id');
        $this->withBearer(null);
        $this->actingAs($this->cook, 'sanctum')->postJson("/api/v1/staff/orders/{$row->uuid}/items/{$line}/ready")->assertStatus(422);
        $this->app['auth']->forgetGuards();
    }

    /**
     * A table opened and sent offline $openedAgo minutes ago, paid $paidAgo minutes ago, synced now.
     *
     * @return array{0: Order, 1: string}
     */
    private function offlinePaidTable(int $openedAgo, int $paidAgo): array
    {
        $order = (string) Str::uuid();
        $bill = (string) Str::uuid();
        $this->sync([
            $this->op('order.open', [
                'order' => $order, 'local_number' => 'K1-00'.random_int(2, 9), 'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2,
                'items' => [$this->line($this->shashlik, '2')], 'send' => true, 'menu_taken_at' => now()->subMinutes($openedAgo + 30)->toJSON(),
            ], null, $openedAgo),
        ])->assertOk();
        $total = (string) (int) Order::where('external_id', $order)->value('total_price');
        $this->sync([
            $this->op('bill.create', ['order' => $order, 'bill' => $bill, 'expected_total' => $total], null, $paidAgo + 1),
            $this->op('bill.pay', ['order' => $order, 'bill' => $bill, 'shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => $total]]], null, $paidAgo),
            $this->op('order.close', ['order' => $order], null, $paidAgo),
        ])->assertOk();

        return [Order::where('external_id', $order)->firstOrFail(), $order];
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

        // The window ended with no write anywhere: the same tag must not validate, the ticket is gone
        Carbon::setTestNow(now()->addMinutes(240));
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
