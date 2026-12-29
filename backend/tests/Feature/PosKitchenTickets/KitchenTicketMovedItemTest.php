<?php

namespace Tests\Feature\PosKitchenTickets;

use App\Enums\DeviceApp;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * One dish goes to another table (PosOrderService::moveItem) in a kitchen that works on paper: the stations that have its
 * ticket get a short one that says from where to where; a ticket still waiting follows the dish and says the new table.
 */
class KitchenTicketMovedItemTest extends TestCase
{
    use KitchenTicketFixtures;
    use RefreshDatabase;

    /** @var array<string, DiningTable> */
    private array $tables = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPaperKitchen();
        foreach (['Stol 8', 'Stol 9'] as $name) {
            $this->tables[$name] = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => $name, 'kind' => 'table', 'seats' => 4]);
        }
    }

    public function test_a_dish_on_paper_is_told_to_its_station_once(): void
    {
        $order = $this->waitersOrder();
        $this->assertCount(2, $this->printAll());
        $data = ['version' => (int) $order->refresh()->version, 'quantity' => '1', 'to_table_id' => $this->tables['Stol 8']->id];
        $key = $this->uuid();
        $id = $this->moveDish($order, $data, $key)->assertOk()->json('data.item_id');

        // The answer was lost and the phone asked again
        $this->moveDish($order, $data, $key)->assertOk();
        $tickets = $this->printAll();
        $this->assertSame([['moved', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $tickets));
        $this->assertSame([$id], $tickets[0]['item_ids']);
        $this->assertSame(['1-xona', 'Stol 8'], [$tickets[0]['note'], $tickets[0]['order']['table']['name']]);
        // What moved, not what the line was; the till heads it "KO'CHIRILDI" by where the line itself came from
        $this->assertEquals([1, '1-xona'], [$tickets[0]['order']['items'][0]['quantity'], $tickets[0]['order']['items'][0]['moved_from']]);
        $this->assertSame([], $this->tickets());
    }

    public function test_the_till_that_moved_it_prints_it_and_a_restart_in_between_loses_nothing(): void
    {
        $second = $this->pairTerminal($this->owner, $this->branch);
        $second['device']->forceFill(['app' => DeviceApp::CASHIER->value])->save();
        $this->printingTill($second['device']);
        $order = $this->waitersOrder();
        DB::table('pos_kitchen_ticket_requests')->update(['taken_at' => now(), 'printed_at' => now()]);

        $this->tillAs('POST', "/pos/orders/{$order->uuid}/items/{$this->dish($order)->id}/move", ['version' => (int) $order->refresh()->version, 'to_table_id' => $this->tables['Stol 8']->id])->assertOk();
        $this->assertSame([], $this->tickets($second));
        $this->assertSame([['moved', (int) $this->grill->id, ['Shashlik']]], array_map(self::says(...), $this->tickets()));

        // It died before the paper: the others are told, and who had it
        $this->travel(3)->minutes();
        $this->assertSame([(string) $this->till['device']->uuid], array_column($this->tickets($second, 'missed'), 'taken_device'));
        $this->assertCount(1, $this->printAll());

        // A printer on the other till's cable is not one it reaches
        $this->kitchenPrinter->delete();
        $this->grillPrinter->forceFill(['connection' => 'usb', 'device_id' => $second['device']->id])->save();
        $target = Order::where('table_id', $this->tables['Stol 8']->id)->sole();
        $this->waiterAs('POST', "/pos/orders/{$target->uuid}/rounds", ['version' => (int) $target->version, 'items' => [['variant_id' => $this->tea->uuid, 'quantity' => '1']], 'send' => false])->assertSuccessful();
        $this->tillAs('POST', "/pos/orders/{$target->uuid}/items/{$this->dish($target)->id}/move", ['version' => (int) $target->refresh()->version, 'to_order_uuid' => $order->uuid])->assertOk();
        $this->assertSame([], $this->tickets());
        $this->assertSame(['Stol 8'], array_column($this->tickets($second), 'note'));
    }

    public function test_a_dish_not_sent_or_served_prints_nothing_and_one_on_the_pass_does(): void
    {
        $draft = $this->waitersOrder(['send' => false]);
        $this->moveDish($draft, ['to_table_id' => $this->tables['Stol 8']->id])->assertOk();
        $this->assertSame([], $this->tickets());
        $eight = ['to_order_uuid' => Order::where('table_id', $this->tables['Stol 8']->id)->sole()->uuid];

        foreach (['served' => [], 'ready' => [['moved', (int) $this->grill->id, ['Shashlik']]]] as $status => $says) {
            $order = $this->waitersOrder(['table_id' => $this->tables['Stol 9']->id]);
            $this->printAll();
            $this->dish($order)->forceFill(['kitchen_status' => $status])->save();
            $this->moveDish($order, $eight)->assertOk();
            $this->assertSame($says, array_map(self::says(...), $this->tickets()), $status);
            Order::whereKey($order->id)->update(['status' => 'canceled']);
        }

        // Nobody prints it: said to those who have no printer
        $this->travel(3)->minutes();
        $this->waiterAs('GET', '/pos/kitchen-tickets/silent')->assertOk()->assertJsonPath('data.silent', true);
    }

    public function test_a_dish_whose_ticket_still_waits_is_cooked_for_the_new_table_once(): void
    {
        $order = $this->waitersOrder(['items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2'], ['variant_id' => $this->tea->uuid, 'quantity' => '1']]]);
        $asked = DB::table('pos_kitchen_ticket_requests')->where('station_id', $this->grill->id)->sole();
        $this->travel(5)->minutes();
        $dish = $this->dish($order);
        $id = $this->moveDish($order, ['quantity' => '1', 'to_table_id' => $this->tables['Stol 8']->id])->assertOk()->json('data.item_id');
        $this->assertEqualsCanonicalizing([['sent', (int) $dish->id, 1, '1-xona'], ['sent', $id, 1, 'Stol 8']], $this->grillLines());
        // As old as it was, and still the ticket of the same request
        $this->assertSame([$asked->created_at], DB::table('pos_kitchen_ticket_requests')->where('station_id', $this->grill->id)->distinct()->pluck('created_at')->all());
        $this->assertSame([$asked->source_key], DB::table('pos_kitchen_ticket_requests')->where('station_id', $this->grill->id)->distinct()->pluck('source_key')->all());

        // The rest goes too: both are cooked for that table, nothing for the first
        $this->moveDish($order, ['to_order_uuid' => Order::where('table_id', $this->tables['Stol 8']->id)->sole()->uuid])->assertOk();
        $this->assertEqualsCanonicalizing([['sent', (int) $dish->id, 1, 'Stol 8'], ['sent', $id, 1, 'Stol 8']], $this->grillLines());
        $this->printAll();
        $this->assertSame([], $this->tickets());
    }

    public function test_a_ticket_another_till_holds_stays_and_the_move_is_told_after_it(): void
    {
        $order = $this->waitersOrder(['items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '1'], ['variant_id' => $this->shashlik->uuid, 'quantity' => '2', 'note' => 'Piyozsiz'], ['variant_id' => $this->tea->uuid, 'quantity' => '1']]]);
        $grill = array_values(array_filter($this->tickets(), fn (array $ticket) => $ticket['station_id'] === (int) $this->grill->id))[0];
        $this->terminal('POST', "/{$grill['request_id']}/claim")->assertOk()->assertJsonPath('data.claimed', true);
        $eight = ['to_table_id' => $this->tables['Stol 8']->id];
        foreach ([1, 2] as $n) {
            // Out of paper, say: what it holds is not taken from it, or its job would be dropped and nothing cooked
            $this->moveDish($order, $eight)->assertOk();
            $this->assertContains($grill['request_id'], array_column($this->tickets(), 'request_id'));
            $this->assertCount($n, array_filter($this->tickets(), fn (array $ticket) => $ticket['kind'] === 'moved'));
            $eight = ['to_order_uuid' => Order::where('table_id', $this->tables['Stol 8']->id)->sole()->uuid];
        }
    }

    public function test_a_waiting_note_says_where_the_paper_says_the_dish_goes(): void
    {
        $order = $this->waitersOrder();
        $this->printAll();
        $dish = $this->dish($order);
        $this->moveDish($order, ['to_table_id' => $this->tables['Stol 8']->id])->assertOk();
        $eight = Order::where('table_id', $this->tables['Stol 8']->id)->sole();
        $nine = $this->waitersOrder(['table_id' => $this->tables['Stol 9']->id, 'items' => [['variant_id' => $this->tea->uuid, 'quantity' => '1']]]);
        $this->moveDish($eight, ['to_order_uuid' => $nine->uuid])->assertOk();
        $this->assertSame([['moved', (int) $dish->id, 2, 'Stol 9']], $this->grillLines());
        $this->assertContains('1-xona', array_column($this->tickets(), 'note'));

        // Back where the paper says: nothing to tell
        $this->moveDish($nine, ['to_order_uuid' => $order->uuid])->assertOk();
        $this->assertSame([], $this->grillLines());
    }

    private function dish(Order $order): OrderItem
    {
        return OrderItem::where('order_id', $order->id)->where('product_variant_id', $this->shashlik->id)->orderBy('id')->firstOrFail();
    }

    /**
     * The order's first shashlik, moved at the waiter's phone.
     *
     * @param  array<string, mixed>  $data
     */
    private function moveDish(Order $order, array $data, ?string $key = null): TestResponse
    {
        $item = OrderItem::where('product_variant_id', $this->shashlik->id)->where('order_id', $order->id)->orderBy('id')->value('id');
        $this->withBearer($this->waiterToken);
        $this->withHeader('Idempotency-Key', $key ?? $this->uuid());

        return $this->json('POST', "/api/v1/pos/orders/{$order->uuid}/items/{$item}/move", $data + ['version' => (int) $order->refresh()->version]);
    }

    /**
     * What the grill is still to print: kind, line, quantity, table.
     *
     * @return list<array{0: string, 1: int, 2: int, 3: string}>
     */
    private function grillLines(): array
    {
        $lines = [];
        foreach ($this->tickets() as $ticket) {
            foreach ($ticket['order']['items'] as $item) {
                if ($ticket['station_id'] === (int) $this->grill->id && in_array($item['id'], $ticket['item_ids'], true)) {
                    $lines[] = [$ticket['kind'], $item['id'], (int) $item['quantity'], $ticket['order']['table']['name']];
                }
            }
        }

        return $lines;
    }
}
