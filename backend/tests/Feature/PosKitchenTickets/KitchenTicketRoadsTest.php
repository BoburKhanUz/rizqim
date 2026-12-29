<?php

namespace Tests\Feature\PosKitchenTickets;

use App\Domain\Pos\Takeaway\ScheduledPickup;
use App\Enums\OrderStatus;
use App\Events\Broadcast\KitchenTicketRequestedBroadcast;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * L review 2 #1: a kitchen on paper gets the ticket of every order no till printed itself, whichever road it came by
 * (App\Domain\Pos\Kitchen\Tickets), exactly once. The clock: Thursday 22.10.2026 18:00 in Tashkent.
 */
class KitchenTicketRoadsTest extends TestCase
{
    use KitchenTicketFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPaperKitchen();
    }

    public function test_a_waiters_order_is_printed_once_a_ticket_per_station(): void
    {
        Event::fake([KitchenTicketRequestedBroadcast::class]);
        $order = $this->waitersOrder();

        Event::assertDispatched(KitchenTicketRequestedBroadcast::class, fn (KitchenTicketRequestedBroadcast $e) => $e->broadcastWith()['targets'] === [(string) $this->till['device']->uuid]
            && $e->broadcastWith()['order']['uuid'] === (string) $order->uuid);

        $tickets = $this->printAll();
        $this->assertEqualsCanonicalizing([
            ['sent', (int) $this->grill->id, ['Shashlik']],
            ['sent', null, ['Choy']],
        ], array_map(self::says(...), $tickets));
        $this->assertSame('1-xona', $tickets[0]['order']['table']['name']);
        $this->assertSame([], $this->tickets());
        $this->assertSame([], $this->tickets(null, 'missed'));
    }

    public function test_a_second_round_and_a_held_course_sent_from_the_phone_print_only_their_own_lines(): void
    {
        $order = $this->waitersOrder();
        $this->printAll();

        $order = $order->refresh();
        $this->waiterAs('POST', "/pos/orders/{$order->uuid}/rounds", ['version' => $order->version, 'send' => true, 'items' => [['variant_id' => $this->tea->uuid, 'quantity' => '3']]])->assertSuccessful();
        $this->assertSame([['sent', null, ['Choy']]], array_map(self::says(...), $this->printAll()));

        // Held for later: nothing on paper until it is sent
        $order = $order->refresh();
        $this->waiterAs('POST', "/pos/orders/{$order->uuid}/rounds", ['version' => $order->version, 'send' => true, 'fire_mode' => 'hold', 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '1', 'fire_mode' => 'hold']]])->assertSuccessful();
        $this->assertSame([], $this->tickets());
        $held = OrderItem::where('order_id', $order->id)->whereNull('sent_at')->sole();
        $this->waiterAs('POST', "/pos/orders/{$order->uuid}/send", ['version' => $order->refresh()->version, 'item_ids' => [$held->id]])->assertOk();
        $this->assertSame([['sent', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $this->printAll()));
    }

    public function test_what_the_till_sends_itself_is_not_asked_for_again(): void
    {
        $uuid = $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2']], 'send' => true])->assertSuccessful()->json('data.uuid');
        $order = Order::where('uuid', $uuid)->sole();
        $item = OrderItem::where('order_id', $order->id)->sole();
        $this->givePermissionToVoid();
        $this->tillAs('POST', "/pos/orders/{$uuid}/items/{$item->id}/void", ['version' => $order->version, 'reason' => 'Mehmon fikridan qaytdi'])->assertOk();

        $this->assertSame(0, DB::table('pos_kitchen_ticket_requests')->count());
    }

    public function test_the_tills_line_for_a_printer_on_another_tills_cable_goes_to_that_till(): void
    {
        $bar = $this->pairTerminal($this->owner, $this->branch);
        $this->grillPrinter->forceFill(['connection' => 'usb', 'device_id' => $bar['device']->id])->save();
        // Without a general kitchen printer the till has nothing to print the grill's line on
        $this->kitchenPrinter->delete();

        $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2']], 'send' => true])->assertSuccessful();

        $this->assertSame([], $this->tickets());
        $this->assertSame([['sent', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $this->tickets($bar)));
    }

    public function test_an_online_order_accepted_at_the_till_in_the_panel_or_in_telegram_is_printed(): void
    {
        $atTill = $this->onlineOrder();
        $this->tillAs('POST', "/pos/orders/{$atTill->uuid}/accept")->assertOk();
        $tickets = $this->printAll();
        $this->assertSame([['sent', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $tickets));
        $this->assertSame('Onlayn, olib ketish', $tickets[0]['order_label']);
        $this->assertSame('Piyozsiz', $tickets[0]['order_note']);

        $inPanel = $this->onlineOrder();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$inPanel->uuid}/status", ['status' => 'accepted'])->assertOk();
        $this->assertCount(1, $this->printAll());

        // Telegram's button, the partner app and the paid order accepted by itself all go through the one transition
        $byItself = $this->onlineOrder();
        app(OrderStatusService::class)->transition($byItself, OrderStatus::ACCEPTED, null);
        $this->assertCount(1, $this->printAll());

        // Moving on prints nothing again
        app(OrderStatusService::class)->transition($byItself, OrderStatus::PREPARING, null);
        $this->assertSame([], $this->tickets());
    }

    public function test_an_order_for_later_is_printed_at_its_kitchen_time_not_at_its_acceptance(): void
    {
        $order = $this->onlineOrder();
        $order->forceFill(['pickup_at' => '2026-10-22 15:00:00', 'kitchen_fire_at' => '2026-10-22 14:30:00'])->save();
        app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, null);
        $this->assertSame([], $this->tickets());

        Carbon::setTestNow('2026-10-22 14:31:00');
        $this->assertSame(1, app(ScheduledPickup::class)->fireDue());
        $tickets = $this->printAll();
        $this->assertSame([['sent', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $tickets));
        $this->assertNotNull($tickets[0]['order']['pickup']);
    }

    public function test_a_void_from_the_phone_reaches_the_paper_only_after_its_ticket_did(): void
    {
        $this->givePermissionToVoid();
        $order = $this->waitersOrder();
        [$shashlik, $tea] = OrderItem::where('order_id', $order->id)->orderBy('id')->get()->all();

        // Not printed yet: the dish just leaves the ticket, nothing else comes out
        $this->waiterAs('POST', "/pos/orders/{$order->uuid}/items/{$tea->id}/void", ['version' => $order->refresh()->version, 'reason' => 'Xato'])->assertOk();
        $this->assertSame([['sent', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $this->printAll()));

        // On paper: the station gets "O'CHIRILDI"
        $this->waiterAs('POST', "/pos/orders/{$order->uuid}/items/{$shashlik->id}/void", ['version' => $order->refresh()->version, 'reason' => 'Mehmon ketdi'])->assertOk();
        $tickets = $this->printAll();
        $this->assertSame([['void', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $tickets));
        $this->assertSame('Mehmon ketdi', collect($tickets[0]['order']['items'])->firstWhere('id', $shashlik->id)['void_reason']);
    }

    public function test_an_online_order_cancelled_before_it_printed_prints_nothing_and_after_it_a_void(): void
    {
        $early = $this->onlineOrder();
        app(OrderStatusService::class)->transition($early, OrderStatus::ACCEPTED, null);
        [$ticket] = $this->tickets();
        app(OrderStatusService::class)->transition($early, OrderStatus::CANCELED, null, ['cancel_reason' => 'other']);
        // The till read the list a moment before the cancellation: the claim refuses the paper
        $this->terminal('POST', "/{$ticket['request_id']}/claim")->assertOk()->assertJsonPath('data.claimed', false)->assertJsonPath('data.ticket', null);
        $this->assertSame([], $this->tickets());

        $late = $this->onlineOrder();
        app(OrderStatusService::class)->transition($late, OrderStatus::ACCEPTED, null);
        $this->assertCount(1, $this->printAll());
        app(OrderStatusService::class)->transition($late, OrderStatus::CANCELED, null, ['cancel_reason' => 'other']);
        $tickets = $this->printAll();
        $this->assertSame([['void', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $tickets));
        $this->assertSame('Buyurtma bekor qilindi', $tickets[0]['note']);
    }

    /** Review G (G1): paid at the till yesterday, that shift closed, nothing cooked yet; the dish stays that day's sale. */
    public function test_a_pickup_paid_on_a_closed_day_and_cancelled_still_reaches_the_board_the_paper_and_the_stock(): void
    {
        $order = $this->onlineOrder(['payment_method' => 'cash', 'payment_owner' => 'STORE']);
        \App\Models\Payment::create(['order_id' => $order->id, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '18000', 'status' => 'pending']);
        $this->shashlik->forceFill(['stock' => 999])->save();
        $line = OrderItem::where('order_id', $order->id)->sole();
        $line->forceFill(['stock_taken' => '1'])->save();
        app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, null);
        $this->assertCount(1, $this->printAll());
        $bill = $this->tillAs('POST', "/pos/orders/{$order->uuid}/bills", ['version' => (int) $order->refresh()->version, 'mode' => 'single'])->assertCreated()->json('data.bills.0.uuid');
        $this->tillAs('POST', "/pos/bills/{$bill}/payments", ['tenders' => [['tender' => 'cash', 'amount' => '18000']]])->assertOk();
        $this->shift->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        Carbon::setTestNow(now()->addHours(12));

        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'other']);

        $this->assertNull($line->refresh()->voided_at);
        $this->till['device']->forceFill(['last_seen_at' => now()])->save();
        $tickets = $this->printAll();
        $this->assertSame([['void', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $tickets));
        $this->assertSame('Buyurtma bekor qilindi', $tickets[0]['note']);
        $board = collect($this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/staff/kitchen/tickets?canceled_within=10')->assertOk()->json('data'))->keyBy('uuid');
        $this->assertSame('canceled', $board[$order->uuid]['status']);
        $this->assertNotNull($board[$order->uuid]['canceled_at']);
        $this->assertSame(1000.0, (float) $this->shashlik->refresh()->stock);
    }

    public function test_a_moved_table_changes_the_waiting_ticket_or_prints_a_note_after_it(): void
    {
        $table = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 8', 'kind' => 'table', 'seats' => 4]);
        $order = $this->waitersOrder(['items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2']]]);
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/move", ['version' => $order->refresh()->version, 'table_id' => $table->id])->assertOk();
        $tickets = $this->printAll();
        $this->assertCount(1, $tickets);
        $this->assertSame('Stol 8', $tickets[0]['order']['table']['name']);

        // Its paper says "Stol 8": the kitchen hears of the move, whoever made it
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/move", ['version' => $order->refresh()->version, 'table_id' => $this->room->id])->assertOk();
        $tickets = $this->printAll();
        $this->assertSame([['moved', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $tickets));
        $this->assertSame('Stol 8', $tickets[0]['note']);
        $this->assertSame('1-xona', $tickets[0]['order']['table']['name']);

        // Served food needs no paper
        OrderItem::where('order_id', $order->id)->update(['kitchen_status' => 'served']);
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/move", ['version' => $order->refresh()->version, 'table_id' => $table->id])->assertOk();
        $this->assertSame([], $this->tickets());
    }

    public function test_two_tables_joined_print_no_dish_again_and_a_waiting_ticket_follows_its_dishes(): void
    {
        $table = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 8', 'kind' => 'table', 'seats' => 4]);
        $target = $this->waitersOrder(['items' => [['variant_id' => $this->tea->uuid, 'quantity' => '1']]]);
        $printed = $this->waitersOrder(['table_id' => $table->id, 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '1']]]);
        $this->assertCount(2, $this->printAll());
        $order = $printed->refresh();
        $this->waiterAs('POST', "/pos/orders/{$order->uuid}/rounds", ['version' => $order->version, 'send' => true, 'items' => [['variant_id' => $this->tea->uuid, 'quantity' => '3']]])->assertSuccessful();

        $this->tillAs('POST', "/pos/orders/{$target->uuid}/merge", ['version' => $target->refresh()->version, 'source_uuid' => $order->uuid, 'source_version' => $order->refresh()->version])->assertOk();

        $tickets = $this->printAll();
        $this->assertEqualsCanonicalizing([
            ['sent', null, ['Choy']],
            ['moved', (int) $this->grill->id, ['Shashlik']],
        ], array_map(self::says(...), $tickets));
        $this->assertSame([(string) $target->uuid], array_values(array_unique(array_map(fn (array $t) => $t['order']['uuid'], $tickets))));
    }
}
