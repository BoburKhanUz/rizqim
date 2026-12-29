<?php

namespace Tests\Feature\PosKitchenTickets;

use App\Domain\Pos\Contracts\KitchenStationResolver;
use App\Domain\Pos\Setup\KitchenStationRouter;
use App\Models\KitchenStation;
use App\Models\KitchenStationRoute;
use App\Models\Printer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\PosFastFood\ComboFixtures;
use Tests\TestCase;

/**
 * LR review C1: a combo, whose parts cook at their own stations, and a dish without a station reach the paper in a kitchen
 * where every station has its own printer and there is no general one; where nothing prints such a dish it is said.
 */
class KitchenTicketStationsTest extends TestCase
{
    use ComboFixtures;
    use KitchenTicketFixtures;
    use RefreshDatabase;

    private KitchenStation $bar;

    private Printer $barPrinter;

    /** The grill cooks the lavash and the shashlik, the bar pours the Pepsi, a printer each; the tea has no station. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCombo();
        $this->app->instance(KitchenStationResolver::class, new KitchenStationRouter());
        $this->makeCombo();
        $this->app['auth']->forgetGuards();
        $this->paperKitchen();
        $this->kitchenPrinter->delete();
        $this->bar = KitchenStation::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'Bar', 'kind' => 'kitchen', 'sort_order' => 2, 'show_on_kds' => true]);
        $this->barPrinter = $this->printer('Bar printeri', ['station_id' => $this->bar->id]);
        $this->route($this->grill, $this->lavash->product_id);
        $this->route($this->bar, $this->pepsi->product_id);
    }

    private function route(KitchenStation $station, int $productId): void
    {
        KitchenStationRoute::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'station_id' => $station->id, 'product_id' => $productId, 'category_id' => null]);
    }

    /**
     * @param  list<array<string, mixed>>  $tickets
     * @return list<array{0: string, 1: int|null}>
     */
    private static function stations(array $tickets): array
    {
        return array_map(fn (array $ticket) => [$ticket['kind'], $ticket['station_id']], $tickets);
    }

    public function test_a_waiters_combo_is_printed_at_every_station_that_cooks_a_part_of_it(): void
    {
        $order = $this->waitersOrder(['items' => [$this->comboLine()]]);
        $tickets = $this->printAll();

        $this->assertSame([['sent', (int) $this->grill->id], ['sent', (int) $this->bar->id]], self::stations($tickets));
        $line = $tickets[0]['order']['items'][0];
        $this->assertNull($line['station_id']);
        $this->assertSame([$line['id']], $tickets[1]['item_ids']);
        // The till prints each station's own parts
        $this->assertSame(['Lavash' => (int) $this->grill->id, 'Pepsi' => (int) $this->bar->id], array_column($line['combo_parts'], 'station_id', 'name'));

        // Moved while it cooks: a note to both
        $table = \App\Models\DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 9', 'kind' => 'table', 'seats' => 4]);
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/move", ['version' => (int) $order->refresh()->version, 'table_id' => $table->id])->assertOk();
        $this->assertSame([['moved', (int) $this->grill->id], ['moved', (int) $this->bar->id]], self::stations($this->printAll()));
    }

    public function test_a_combo_moved_to_another_table_is_told_to_every_station_that_cooks_a_part_of_it(): void
    {
        $order = $this->waitersOrder(['items' => [$this->comboLine([], 2), ['variant_id' => $this->tea->uuid, 'quantity' => '1']]]);
        $tickets = $this->tickets();
        // The grill has its paper, the bar's still waits
        $this->terminal('POST', "/{$tickets[0]['request_id']}/claim")->assertOk();
        $this->terminal('POST', "/{$tickets[0]['request_id']}/printed")->assertOk();
        $table = \App\Models\DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'Stol 9', 'kind' => 'table', 'seats' => 4]);
        $combo = $order->items()->whereNotNull('combo_parts')->sole();
        $id = $this->waiterAs('POST', "/pos/orders/{$order->uuid}/items/{$combo->id}/move", ['version' => (int) $order->refresh()->version, 'quantity' => '1', 'to_table_id' => $table->id])->assertOk()->json('data.item_id');

        $moved = array_values(array_filter($this->printAll(), fn (array $ticket) => $ticket['order']['uuid'] !== (string) $order->uuid));
        $this->assertEqualsCanonicalizing([['moved', (int) $this->grill->id], ['sent', (int) $this->bar->id]], self::stations($moved));
        $this->assertSame([[$id], [$id]], array_column($moved, 'item_ids'));
        $this->assertSame(['Lavash' => (int) $this->grill->id, 'Pepsi' => (int) $this->bar->id], array_column($moved[0]['order']['items'][0]['combo_parts'], 'station_id', 'name'));
    }

    public function test_a_combo_taken_off_is_told_to_the_station_that_has_its_paper(): void
    {
        $this->givePermissionToVoid();
        $order = $this->waitersOrder(['items' => [$this->comboLine()]]);
        [$grill] = $this->tickets();
        $this->terminal('POST', "/{$grill['request_id']}/claim")->assertOk()->assertJsonPath('data.claimed', true);
        $this->terminal('POST', "/{$grill['request_id']}/printed")->assertOk();

        // The bar's ticket was still waiting: it just goes
        $this->waiterAs('POST', "/pos/orders/{$order->uuid}/items/{$order->items()->sole()->id}/void", ['version' => $order->refresh()->version, 'reason' => 'Xato'])->assertOk();
        $this->assertSame([['void', (int) $this->grill->id]], self::stations($this->printAll()));
    }

    public function test_the_tills_own_combo_is_asked_for_only_at_the_printer_it_cannot_reach(): void
    {
        $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_takeaway', 'items' => [$this->comboLine()], 'send' => true])->assertSuccessful();
        $this->assertSame([], $this->tickets());

        $second = $this->pairTerminal($this->owner, $this->branch);
        $this->barPrinter->forceFill(['connection' => 'usb', 'device_id' => $second['device']->id])->save();
        $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_takeaway', 'items' => [$this->comboLine()], 'send' => true])->assertSuccessful();
        $this->assertSame([], $this->tickets());
        $this->assertSame([['sent', (int) $this->bar->id]], self::stations($this->tickets($second)));
    }

    public function test_an_online_combo_is_printed_at_its_stations(): void
    {
        $order = $this->onlineOrder();
        $line = $order->items()->create([
            'product_variant_id' => $this->comboVariant->id, 'product_name' => 'Lavash kombo', 'variant_name' => 'Kombo',
            'quantity' => 1, 'unit_price' => '45000', 'total_price' => '45000', 'combo_parts' => [],
        ]);
        $part = fn (\App\Models\ProductVariant $variant) => ['variant_id' => $variant->id, 'product_id' => $variant->product_id, 'name' => $variant->product->name, 'variant_name' => $variant->name, 'quantity' => 1, 'unit' => 'piece', 'modifiers' => [], 'label' => $variant->product->name];
        app(\App\Domain\Pos\Menu\ComboKitchen::class)->createParts($line->refresh(), [$part($this->lavash), $part($this->pepsi)]);

        $this->tillAs('POST', "/pos/orders/{$order->uuid}/accept")->assertOk();
        $says = array_map(fn (array $ticket) => self::says($ticket), $this->printAll());
        $this->assertSame([['sent', (int) $this->grill->id, ['Shashlik', 'Lavash kombo']], ['sent', (int) $this->bar->id, ['Lavash kombo']]], $says);
    }

    public function test_a_dish_without_a_station_comes_out_of_the_first_stations_printer(): void
    {
        $this->waitersOrder(['items' => [['variant_id' => $this->tea->uuid, 'quantity' => '1']]]);
        [$ticket] = $this->printAll();
        $this->assertSame(['sent', null, [$this->tea->product->name]], self::says($ticket));
        $this->assertSame((int) $this->grillPrinter->id, $ticket['printer_id']);
        // The till is told which one, for what it sends itself
        $this->tillAs('GET', '/pos/bootstrap')->assertOk()
            ->assertJsonPath('data.kitchen_output.stations.2.station_id', null)
            ->assertJsonPath('data.kitchen_output.stations.2.printer', 'Mangal printeri')
            ->assertJsonPath('data.kitchen_output.stations.2.printer_id', (int) $this->grillPrinter->id);

        // Its own sale: printed by itself, unless the printer is on another till's cable
        $sale = ['channel' => 'pos_takeaway', 'items' => [['variant_id' => $this->tea->uuid, 'quantity' => '1']], 'send' => true];
        $this->tillAs('POST', '/pos/orders', $sale)->assertSuccessful();
        $this->assertSame([], $this->tickets());
        $second = $this->pairTerminal($this->owner, $this->branch);
        $this->grillPrinter->forceFill(['connection' => 'usb', 'device_id' => $second['device']->id])->save();
        $this->tillAs('POST', '/pos/orders', $sale)->assertSuccessful();
        $this->assertCount(1, $this->tickets($second));
    }

    public function test_dishes_without_a_station_that_nothing_prints_are_said(): void
    {
        // The bar works without paper: nobody can say whose the tea is
        $this->barPrinter->delete();
        $this->waitersOrder(['items' => [['variant_id' => $this->tea->uuid, 'quantity' => '1']]]);
        $this->assertSame([], $this->tickets());
        $rows = $this->tillAs('GET', '/pos/bootstrap')->assertOk()->json('data.kitchen_output.stations');
        $nobody = ['station_id' => null, 'name' => null, 'screen' => false, 'printer' => null, 'printer_id' => null, 'till' => null];
        $this->assertSame($nobody, end($rows));

        // Every dish has a station: there is nothing to say (a combo is cooked by its parts)
        foreach (\App\Models\Product::query()->where('store_id', $this->store->id)->whereNotIn('id', [$this->shashlik->product_id, $this->lavash->product_id, $this->pepsi->product_id, $this->comboProduct->id])->pluck('id') as $id) {
            $this->route($this->bar, (int) $id);
        }
        $this->assertSame([(int) $this->grill->id, (int) $this->bar->id], array_column($this->tillAs('GET', '/pos/bootstrap')->json('data.kitchen_output.stations'), 'station_id'));
    }
}
