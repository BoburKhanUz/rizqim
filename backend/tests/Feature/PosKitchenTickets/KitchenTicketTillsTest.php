<?php

namespace Tests\Feature\PosKitchenTickets;

use App\Domain\Pos\Takeaway\ScheduledPickup;
use App\Enums\DeviceApp;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Which till answers for a ticket (LR review): a till paired without a branch prints for nobody (C6), and a ticket taken by
 * a till that died, was revoked or was replaced is told to the others and printed only when somebody decides it (C3). When
 * it is too late to print by itself is counted from the time the food is due (C8).
 */
class KitchenTicketTillsTest extends TestCase
{
    use KitchenTicketFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPaperKitchen();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_till_paired_without_a_branch_is_nobodys_printing_till(): void
    {
        $wide = $this->pairTerminal($this->owner, null);
        $wide['device']->forceFill(['app' => DeviceApp::CASHIER->value])->save();
        $this->printingTill($wide['device']); // chosen before it was refused

        // The branch's own till prints instead, and the bootstrap says so
        $this->waitersOrder();
        $boot = $this->tillAs('GET', '/pos/bootstrap')->assertOk();
        $boot->assertJsonPath('data.kitchen_output.stations.0.till.uuid', (string) $this->till['device']->uuid)
            ->assertJsonPath('data.branch.pos_settings.printing_device_id', null);
        $this->assertCount(2, $this->tickets());
        $this->assertSame([], $this->tickets($wide));
    }

    public function test_a_printer_on_the_cable_of_a_till_without_a_branch_has_no_till_and_the_others_are_told(): void
    {
        $wide = $this->pairTerminal($this->owner, null);
        $this->grillPrinter->forceFill(['connection' => 'usb', 'device_id' => $wide['device']->id])->save();

        $this->waitersOrder();
        $this->tillAs('GET', '/pos/bootstrap')->assertOk()->assertJsonPath('data.kitchen_output.stations.0.till', null);
        $this->assertCount(1, $this->tickets());
        Carbon::setTestNow(now()->addMinutes(3));
        $missed = $this->tickets(null, 'missed');
        $this->assertSame([$this->grill->id], array_column($missed, 'station_id'));
        $this->assertNull($missed[0]['target_device']);
        $this->assertSame(2, DB::table('pos_kitchen_ticket_requests')->count());
    }

    /** The till takes every ticket meant for it, and nothing comes of it. */
    private function takeAll(): void
    {
        foreach ($this->tickets() as $ticket) {
            $this->terminal('POST', "/{$ticket['request_id']}/claim")->assertOk()->assertJsonPath('data.claimed', true);
        }
    }

    public function test_a_till_that_died_after_taking_a_ticket_is_heard_of_within_two_minutes(): void
    {
        $second = $this->pairTerminal($this->owner, $this->branch);
        $this->waitersOrder();
        $this->takeAll();

        // A till that prints as usual is given the time to
        Carbon::setTestNow(now()->addSeconds(45));
        $this->assertSame([], $this->tickets($second, 'missed'));

        // The other till reads its list every minute
        Carbon::setTestNow(now()->addSeconds(20));
        $missed = $this->tickets($second, 'missed');
        $this->assertCount(2, $missed);
        $this->assertSame((string) $this->till['device']->uuid, $missed[0]['taken_device']);
        $this->assertSame($this->till['device']->name, $missed[0]['taken_name']);
        $this->assertSame([], $this->tickets($second), 'nothing comes out a second time by itself');
        $this->assertCount(2, $this->tickets(), 'the till that took them still prints them when it comes back');

        // By itself no till takes it over (a list read before the outage); the cashier's decision does
        $uri = "/{$missed[0]['request_id']}/claim";
        $this->terminal('POST', $uri, $second)->assertOk()->assertJsonPath('data.claimed', false);
        $this->withBearer($second['token'])->postJson("/api/v1/pos/kitchen-tickets{$uri}", ['take_over' => true])->assertOk()->assertJsonPath('data.claimed', true);

        // The slow till is not given it any more, not even as its own when the second one is slow too
        $this->assertCount(1, $this->tickets());
        $this->terminal('POST', $uri)->assertJsonPath('data.claimed', false);
        Carbon::setTestNow(now()->addSeconds(65));
        $this->assertSame([(string) $second['device']->uuid], array_column($this->tickets(null, 'missed'), 'taken_device'));
        $this->terminal('POST', "/{$missed[0]['request_id']}/printed", $second)->assertOk();
        $this->assertSame([], $this->tickets(null, 'missed'));
    }

    public function test_nobody_takes_a_ticket_over_from_a_till_that_took_it_a_moment_ago(): void
    {
        $second = $this->pairTerminal($this->owner, $this->branch);
        $this->waitersOrder();
        $ids = array_column($this->tickets(), 'request_id');
        $this->takeAll();
        Carbon::setTestNow(now()->addSeconds(30));
        $this->withBearer($second['token'])->postJson("/api/v1/pos/kitchen-tickets/{$ids[0]}/claim", ['take_over' => true])->assertOk()->assertJsonPath('data.claimed', false);
    }

    public function test_a_ticket_taken_by_a_till_since_revoked_or_moved_is_told_to_the_new_one_at_once(): void
    {
        $this->waitersOrder();
        $this->takeAll();
        $new = $this->pairTerminal($this->owner, $this->branch);
        $this->printingTill($new['device']);
        $this->till['device']->forceFill(['revoked_at' => now()])->save();

        // It may be on paper already: said, not printed by itself
        $this->assertSame([], $this->tickets($new));
        $missed = $this->tickets($new, 'missed');
        $this->assertCount(2, $missed);
        $this->withBearer($new['token'])->postJson("/api/v1/pos/kitchen-tickets/{$missed[0]['request_id']}/claim", ['take_over' => true])->assertOk()->assertJsonPath('data.claimed', true);

        $this->till['device']->forceFill(['revoked_at' => null, 'branch_id' => $this->otherBranch->id])->save();
        $this->assertCount(1, $this->tickets($new, 'missed'));
    }

    public function test_the_first_pickup_of_the_day_prints_when_the_till_is_switched_on_after_its_kitchen_time(): void
    {
        // For 9:00 tomorrow, 40 minutes to cook: asked for at 8:20, while the till is still off
        $order = $this->onlineOrder();
        $order->forceFill(['pickup_at' => '2026-10-23 04:00:00', 'kitchen_fire_at' => '2026-10-23 03:20:00'])->save();
        app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, null);
        Carbon::setTestNow('2026-10-23 03:20:30');
        $this->assertSame(1, app(ScheduledPickup::class)->fireDue());

        Carbon::setTestNow('2026-10-23 03:45:00');
        $this->assertCount(1, $this->tickets());
        // The guest is at the counter and the food is not cooked: still by itself
        Carbon::setTestNow('2026-10-23 04:10:00');
        [$ticket] = $this->tickets();
        // Long past it, a cashier decides, three hours counted from then
        Carbon::setTestNow('2026-10-23 04:21:00');
        $this->assertSame([], $this->tickets());
        Carbon::setTestNow('2026-10-23 06:50:00');
        $this->assertSame([$ticket['request_id']], array_column($this->tickets(null, 'missed'), 'request_id'));
        Carbon::setTestNow('2026-10-23 07:01:00');
        $this->assertSame([], $this->tickets(null, 'missed'));
    }

    public function test_a_dish_with_its_own_time_prints_until_it_is_due(): void
    {
        $order = $this->waitersOrder(['items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2']]]);
        OrderItem::where('order_id', $order->id)->update(['due_at' => now()->addMinutes(50)]);
        Carbon::setTestNow(now()->addMinutes(45));
        $this->assertCount(1, $this->tickets());
    }

    public function test_the_poll_reads_no_more_orders_than_it_returns_and_counts_only_what_there_is_to_print(): void
    {
        for ($i = 0; $i < 30; $i++) {
            app(OrderStatusService::class)->transition($this->onlineOrder(), OrderStatus::ACCEPTED, null);
        }
        // The oldest are not to be printed any more: they take no place in the list
        $oldest = Order::orderBy('id')->limit(5)->get();
        OrderItem::whereIn('order_id', $oldest->take(2)->pluck('id'))->update(['kitchen_status' => 'served']);
        Order::whereKey($oldest->skip(2)->pluck('id'))->update(['status' => OrderStatus::CANCELED->value]);
        // A new one behind them all, for this very moment
        Carbon::setTestNow(now()->addMinutes(30));
        app(OrderStatusService::class)->transition($this->onlineOrder(), OrderStatus::ACCEPTED, null);

        $read = 0;
        Order::retrieved(function () use (&$read) {
            $read++;
        });
        $data = $this->terminal('GET', '')->assertOk()->json('data');
        $this->assertCount(1, $data['requests']);
        $this->assertCount(20, $data['missed']);
        $this->assertSame((string) Order::orderBy('id')->skip(5)->first()->uuid, $data['missed'][0]['order']['uuid']);
        $this->assertSame(22, $read, 'twenty one listed, and the one asked for above');
    }
}
