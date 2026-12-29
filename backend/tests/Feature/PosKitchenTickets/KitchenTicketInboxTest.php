<?php

namespace Tests\Feature\PosKitchenTickets;

use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * L review 2 #1: what a till reads, takes and confirms (App\Domain\Pos\Kitchen\Tickets\KitchenTicketInbox): the limits
 * after an outage, two tills, a till switched off or replaced, the offline queue and the LAN bridge, a branch without
 * printers. The clock: Thursday 22.10.2026 18:00 in Tashkent.
 */
class KitchenTicketInboxTest extends TestCase
{
    use KitchenTicketFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPaperKitchen();
    }

    /** One shashlik for the grill, from the waiter's phone. */
    private function grillOrder(): Order
    {
        // At the first free place: a table keeps one open order
        $table = \App\Models\DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol ' . (Order::count() + 1), 'kind' => 'table', 'seats' => 4]);

        return $this->waitersOrder(['table_id' => $table->id, 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '1']]]);
    }

    public function test_a_till_that_was_off_for_minutes_prints_and_after_an_hour_only_lists_what_did_not_come_out(): void
    {
        $this->grillOrder();
        Carbon::setTestNow(now()->addMinutes(19));
        $this->assertCount(1, $this->tickets());

        Carbon::setTestNow(now()->addMinutes(41));
        $this->assertSame([], $this->tickets());
        [$missed] = $this->tickets(null, 'missed');
        $this->assertSame('Stol 1', $missed['order']['table']['name']);

        // The cashier prints it by hand: the same claim
        $this->terminal('POST', "/{$missed['request_id']}/claim")->assertOk()->assertJsonPath('data.claimed', true);
        $this->terminal('POST', "/{$missed['request_id']}/printed")->assertOk();
        $this->assertSame([], $this->tickets(null, 'missed'));

        // Or closes it; four hours later nobody is asked any more
        $this->grillOrder();
        $this->grillOrder();
        Carbon::setTestNow(now()->addMinutes(30));
        [$told] = $this->tickets(null, 'missed');
        $this->terminal('POST', "/{$told['request_id']}/dismiss")->assertOk();
        $this->assertCount(1, $this->tickets(null, 'missed'));
        Carbon::setTestNow(now()->addHours(3));
        $this->assertSame([], $this->tickets(null, 'missed'));
        $this->assertSame([], $this->tickets());
    }

    public function test_food_served_before_the_till_came_back_is_on_no_list(): void
    {
        $order = $this->grillOrder();
        OrderItem::where('order_id', $order->id)->update(['kitchen_status' => 'served']);
        $this->assertSame([], $this->tickets());
        Carbon::setTestNow(now()->addHour());
        $this->assertSame([], $this->tickets(null, 'missed'));
    }

    public function test_only_the_printing_till_prints_and_the_other_hears_of_it_when_it_is_silent(): void
    {
        $second = $this->pairTerminal($this->owner, $this->branch);
        $this->grillOrder();
        $this->assertCount(1, $this->tickets());
        $this->assertSame([], $this->tickets($second));
        $this->assertSame([], $this->tickets($second, 'missed'));

        // The printing till does not take it
        Carbon::setTestNow(now()->addMinutes(3));
        [$missed] = $this->tickets($second, 'missed');
        $this->assertSame((string) $this->till['device']->uuid, $missed['target_device']);

        // The cashier prints it there; the printing till, on again, does not
        $this->terminal('POST', "/{$missed['request_id']}/claim", $second)->assertOk()->assertJsonPath('data.claimed', true);
        $this->terminal('POST', "/{$missed['request_id']}/claim")->assertOk()->assertJsonPath('data.claimed', false);
        $this->assertSame([], $this->tickets());
        // Until it says it is on paper the same till gets it again (it was restarted, the paper ran out)
        $this->assertCount(1, $this->tickets($second));
        $this->terminal('POST', "/{$missed['request_id']}/claim", $second)->assertOk()->assertJsonPath('data.claimed', true);
        $this->terminal('POST', "/{$missed['request_id']}/printed", $second)->assertOk();
        $this->terminal('POST', "/{$missed['request_id']}/printed", $second)->assertOk();
        $this->assertSame([], $this->tickets($second));
    }

    public function test_a_replaced_printing_tills_tickets_go_to_the_new_one(): void
    {
        $this->grillOrder();
        $second = $this->pairTerminal($this->owner, $this->branch);
        $this->printingTill($second['device']);

        $this->assertSame([], $this->tickets());
        $this->assertCount(1, $this->tickets($second));

        // The printer moved onto the first till's cable: its own again
        $this->grillPrinter->forceFill(['connection' => 'usb', 'device_id' => $this->till['device']->id])->save();
        $this->assertCount(1, $this->tickets());
        $this->assertSame([], $this->tickets($second));
    }

    public function test_a_branch_without_printers_sees_no_change(): void
    {
        Printer::query()->delete();
        $this->grillOrder();
        $online = $this->onlineOrder();
        $this->tillAs('POST', "/pos/orders/{$online->uuid}/accept")->assertOk();

        $this->assertSame(0, DB::table('pos_kitchen_ticket_requests')->count());
        $this->assertSame([], $this->tickets());
        $this->assertSame([], $this->tickets(null, 'missed'));
    }

    public function test_the_tills_own_offline_sales_are_not_asked_for_and_a_waiters_offline_order_is(): void
    {
        $open = fn (array $line) => ['order' => $this->uuid(), 'channel' => 'pos_hall', 'guests_count' => 2, 'items' => [$line], 'send' => true];

        $this->sync([$this->op('order.open', $open($this->line($this->shashlik, '1')))])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertSame([], $this->tickets());

        // A waiter's phone sends its own queue once it is back online
        $this->sync([$this->op('order.open', $open($this->line($this->shashlik, '1')), $this->waiter)], [], $this->phone['token'])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertCount(1, $this->printAll());

        // Long after: the food was served, nothing comes out
        $this->sync([$this->op('order.open', $open($this->line($this->shashlik, '1')), $this->waiter, 200)], [], $this->phone['token'])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertSame([], $this->tickets());
        $this->assertSame([], $this->tickets(null, 'missed'));
    }

    public function test_a_waiters_order_over_the_lan_is_asked_for_unless_the_hub_printed_it(): void
    {
        $relay = fn (bool $printed) => $this->op('order.open', [
            'order' => $this->uuid(), 'channel' => 'pos_hall', 'guests_count' => 2,
            'items' => [$this->line($this->shashlik, '1')], 'send' => true,
        ] + ($printed ? ['printed_on_lan' => true] : []), $this->waiter, 5) + ['origin_device' => (string) $this->phone['device']->uuid];

        $this->sync([$relay(true)])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertSame([], $this->tickets());

        // An older till, or one that could not print then: asked for, and the op's key tells the hub which one it is
        $op = $relay(false);
        $this->sync([$op])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        [$ticket] = $this->tickets();
        $this->assertSame($op['op_id'], $ticket['source_key']);
        // Sent again after a lost answer: one ticket
        $this->sync([$op])->assertOk();
        $this->assertCount(1, $this->tickets());
    }

    public function test_the_list_is_the_branchs_tills_only(): void
    {
        $this->grillOrder();
        [$ticket] = $this->tickets();
        $elsewhere = $this->pairTerminal($this->owner, \App\Models\Branch::create(['store_id' => $this->store->id, 'name' => 'Chilonzor', 'address' => 'X', 'lat' => 41.3, 'lng' => 69.2]));
        $this->assertSame([], $this->tickets($elsewhere, 'missed'));
        $this->terminal('POST', "/{$ticket['request_id']}/claim", $elsewhere)->assertNotFound()->assertJsonPath('data.reason', 'request_not_found');
        $this->terminal('POST', "/{$ticket['request_id']}/dismiss", $elsewhere)->assertNotFound();

        $kds = $this->pairTerminal($this->owner, $this->branch, DeviceType::KDS);
        $this->terminal('GET', '', $kds)->assertForbidden()->assertJsonPath('data.reason', 'till_required');
    }

    #[\Tests\Concerns\AsSchemaOwner]
    public function test_a_failure_to_ask_for_the_ticket_does_not_stop_the_order(): void
    {
        DB::statement('ALTER TABLE pos_kitchen_ticket_requests RENAME TO pos_kitchen_ticket_requests_gone');
        $order = $this->grillOrder();
        $this->assertNotNull(OrderItem::where('order_id', $order->id)->sole()->sent_at);
        $online = $this->onlineOrder();
        app(OrderStatusService::class)->transition($online, \App\Enums\OrderStatus::ACCEPTED, null);
        $this->assertSame('accepted', $online->refresh()->status->value);
    }

    public function test_the_till_and_the_panel_are_told_where_each_stations_dishes_come_out(): void
    {
        $output = fn (): array => $this->tillAs('GET', '/pos/bootstrap')->assertOk()->json('data.kitchen_output.stations');
        $till = ['uuid' => (string) $this->till['device']->uuid, 'name' => $this->till['device']->name];
        $this->assertSame([
            ['station_id' => (int) $this->grill->id, 'name' => 'Mangal', 'screen' => false, 'printer' => 'Mangal printeri', 'printer_id' => (int) $this->grillPrinter->id, 'till' => $till],
            ['station_id' => null, 'name' => null, 'screen' => false, 'printer' => 'Oshxona printeri', 'printer_id' => (int) $this->kitchenPrinter->id, 'till' => $till],
        ], $output());

        // Neither: said so to both
        Printer::query()->update(['is_active' => false]);
        $nothing = ['screen' => false, 'printer' => null, 'printer_id' => null, 'till' => null];
        $neither = [
            ['station_id' => (int) $this->grill->id, 'name' => 'Mangal'] + $nothing,
            // The tea has no station (LR review C1)
            ['station_id' => null, 'name' => null] + $nothing,
        ];
        $this->assertSame($neither, $output());
        $this->withBearer(null)->actingAs($this->owner, 'sanctum')->getJson("/api/v1/owner/branches/{$this->branch->id}/pos-settings")
            ->assertOk()->assertJsonPath('data.kitchen_output.stations', $neither);

        $this->pairTerminal($this->owner, $this->branch, DeviceType::KDS);
        $this->assertTrue($output()[0]['screen']);
    }

    public function test_a_waiters_phone_chosen_as_the_printing_till_prints_nothing_and_the_till_does(): void
    {
        $this->printingTill($this->phone['device']);
        $this->assertSame(DeviceApp::WAITER, $this->phone['device']->refresh()->app);
        $this->grillOrder();
        $this->assertSame([], $this->tickets($this->phone));
        $this->assertCount(1, $this->tickets());
    }
}
