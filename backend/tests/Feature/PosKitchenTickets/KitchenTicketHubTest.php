<?php

namespace Tests\Feature\PosKitchenTickets;

use App\Enums\DeviceApp;
use App\Models\BranchLanSettings;
use App\Models\Device;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The start and the end of an outage (LR review C2, C5): the branch's LAN hub is not its printing till, and a request
 * whose answer was lost comes again, online or through the hub: one paper.
 */
class KitchenTicketHubTest extends TestCase
{
    use KitchenTicketFixtures;
    use RefreshDatabase;

    /** @var array{device: Device, token: string} the branch's printing till; $this->till is the hub */
    private array $printing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPaperKitchen();
        $this->printing = $this->pairTerminal($this->owner, $this->branch);
        $this->printing['device']->forceFill(['app' => DeviceApp::CASHIER->value])->save();
        $this->printingTill($this->printing['device']);
        BranchLanSettings::updateOrCreate(['branch_id' => $this->branch->id], ['store_id' => $this->store->id, 'port' => 18480, 'key_id' => 1, 'secret' => base64_encode(random_bytes(32)), 'hub_device_id' => $this->till['device']->id]);
    }

    /**
     * What a waiter's phone sent the hub: two shashlik (the grill) and a tea (the kitchen).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function relay(array $payload = [], ?string $key = null): array
    {
        $op = $this->op('order.open', $payload + [
            'order' => $this->uuid(), 'channel' => 'pos_hall', 'guests_count' => 2,
            'items' => [$this->line($this->shashlik, '2'), $this->line($this->tea, '1')], 'send' => true,
        ], $this->waiter, 1);

        return array_merge($op, $key !== null ? ['op_id' => $key] : []) + ['origin_device' => (string) $this->phone['device']->uuid];
    }

    /** @return list<int|null> the stations the printing till is asked for */
    private function asked(): array
    {
        return array_column($this->tickets($this->printing), 'station_id');
    }

    public function test_what_the_hub_printed_when_it_took_over_is_not_asked_of_the_printing_till(): void
    {
        $op = $this->relay();
        $this->sync([$op], ['printed_tickets' => [['op_id' => $op['op_id'], 'stations' => [$this->grill->id]]]])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertSame([null], $this->asked(), 'the tea did not come out of the hub');

        // Both, and a hub too old to say it: as before
        $op = $this->relay();
        $this->sync([$op], ['printed_tickets' => [['op_id' => strtoupper($op['op_id']), 'stations' => [$this->grill->id, null]]]])->assertOk();
        $this->assertCount(1, $this->asked());
        $this->sync([$this->relay()])->assertOk();
        $this->assertCount(3, $this->asked());
    }

    public function test_a_hub_that_printed_after_an_answer_was_lost_says_so_with_the_repeat(): void
    {
        $op = $this->relay();
        $this->sync([$op])->assertOk();
        $this->assertCount(2, $this->asked());

        // The answer did not reach the hub: it printed the grill's itself and sends the operation again
        $this->sync([$op], ['printed_tickets' => [['op_id' => $op['op_id'], 'stations' => [$this->grill->id]]]])->assertOk()->assertJsonPath('data.results.0.duplicate', true);
        $this->assertSame([null], $this->asked());
        $this->assertSame((int) $this->till['device']->id, (int) DB::table('pos_kitchen_ticket_requests')->where('station_id', $this->grill->id)->value('taken_device_id'));
        $this->assertSame([], $this->tickets(null, 'missed'));
    }

    public function test_a_word_about_printed_tickets_the_server_cannot_read_never_stops_the_queue(): void
    {
        $op = $this->relay();
        $this->sync([$op], ['printed_tickets' => ['?', ['op_id' => 7], ['op_id' => $op['op_id'], 'stations' => 'all'], ['op_id' => $this->uuid(), 'stations' => ['x', [1]]]]])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertCount(2, $this->asked());
    }

    public function test_a_waiters_request_repeated_through_the_hub_with_its_key_is_one_paper(): void
    {
        $key = $this->uuid();
        $external = $this->uuid();
        $this->withBearer($this->waiterToken)->withHeader('Idempotency-Key', $key);
        $body = ['channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'external_id' => $external, 'send' => true,
            'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2'], ['variant_id' => $this->tea->uuid, 'quantity' => '1']]];
        $this->postJson('/api/v1/pos/orders', $body)->assertSuccessful();

        // Repeated online with its key: the same answer, no second request
        $this->withBearer($this->waiterToken)->withHeader('Idempotency-Key', $key)->postJson('/api/v1/pos/orders', $body)->assertSuccessful();
        $tickets = $this->tickets($this->printing);
        $this->assertCount(2, $tickets);
        $this->assertSame([$key, $key], array_column($tickets, 'source_key'), 'a hub that printed it knows the request by its key');

        // The internet dropped: the phone repeats it to the hub, which prints it and says so
        $this->sync([$this->relay(['order' => $external, 'table_id' => $this->room->id, 'printed_on_lan' => true], $key)])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertSame(1, Order::count());
        $this->assertSame([], $this->asked());
    }

    public function test_a_repeat_the_hub_printed_leaves_the_station_it_cannot_reach_to_its_till(): void
    {
        // The only kitchen printer hangs on the printing till's cable
        $this->grillPrinter->forceFill(['connection' => 'usb', 'device_id' => $this->printing['device']->id])->save();
        $this->kitchenPrinter->delete();
        $key = $this->uuid();
        $external = $this->uuid();
        $this->withBearer($this->waiterToken)->withHeader('Idempotency-Key', $key)->postJson('/api/v1/pos/orders', [
            'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'external_id' => $external, 'send' => true,
            'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2'], ['variant_id' => $this->tea->uuid, 'quantity' => '1']],
        ])->assertSuccessful();
        $this->sync([$this->relay(['order' => $external, 'table_id' => $this->room->id, 'printed_on_lan' => true], $key)])->assertOk();
        $this->assertSame([(int) $this->grill->id, null], $this->asked());
    }
}
