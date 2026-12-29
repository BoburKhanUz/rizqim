<?php

namespace Tests\Feature\PosKitchenTickets;

use App\Enums\DeviceApp;
use App\Enums\OrderStatus;
use App\Models\Device;
use App\Models\KitchenStation;
use App\Models\KitchenStationRoute;
use App\Models\Order;
use App\Models\Printer;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosSync\PosSyncFixtures;

/**
 * A branch whose kitchen works on paper: a grill (shashlik) and a hot kitchen (everything else has no route), a LAN
 * printer each, the till that prints, and a waiter's phone.
 */
trait KitchenTicketFixtures
{
    use PosSyncFixtures;

    /** @var array{device: Device, token: string} */
    protected array $phone;

    protected string $waiterToken;

    protected KitchenStation $grill;

    protected Printer $grillPrinter;

    protected Printer $kitchenPrinter;

    protected function setUpPaperKitchen(): void
    {
        $this->setUpPosSync();
        $this->paperKitchen();
    }

    /** The kitchen of a branch that is set up already. */
    protected function paperKitchen(): void
    {
        $this->till['device']->forceFill(['app' => DeviceApp::CASHIER->value, 'last_seen_at' => now()])->save();
        $this->phone = $this->pairTerminal($this->owner, $this->branch);
        $this->phone['device']->forceFill(['app' => DeviceApp::WAITER->value])->save();
        $this->waiterToken = $this->pinSession($this->phone, $this->waiter, '7391');
        $this->printingTill($this->till['device']);

        $this->grill = KitchenStation::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'Mangal', 'kind' => 'grill', 'sort_order' => 1, 'show_on_kds' => true]);
        KitchenStationRoute::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'station_id' => $this->grill->id, 'product_id' => $this->shashlik->product_id, 'category_id' => null]);
        $this->grillPrinter = $this->printer('Mangal printeri', ['station_id' => $this->grill->id]);
        $this->kitchenPrinter = $this->printer('Oshxona printeri');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function printer(string $name, array $attributes = []): Printer
    {
        return Printer::create(array_merge([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => $name, 'purpose' => 'kitchen',
            'connection' => 'lan', 'host' => '192.168.1.50', 'port' => 9100, 'paper_width' => 80, 'is_active' => true,
        ], $attributes));
    }

    protected function printingTill(?Device $device): void
    {
        $this->branch->refresh();
        $this->branch->forceFill(['pos_settings' => array_merge((array) $this->branch->pos_settings, ['printing_device_id' => $device?->uuid])])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function waiterAs(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->tillAs($method, $uri, $data, $this->waiterToken);
    }

    /**
     * A hall order opened and sent from the waiter's phone: two shashlik (the grill) and a tea (the kitchen).
     *
     * @param  array<string, mixed>  $data
     */
    protected function waitersOrder(array $data = []): Order
    {
        $uuid = $this->waiterAs('POST', '/pos/orders', array_merge([
            'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2,
            'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => '2'], ['variant_id' => $this->tea->uuid, 'quantity' => '1']],
            'send' => true,
        ], $data))->assertSuccessful()->json('data.uuid');

        return Order::where('uuid', $uuid)->sole();
    }

    /**
     * An online order with a shashlik, not accepted yet.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function onlineOrder(array $attributes = []): Order
    {
        $order = $this->makeOrder(OrderStatus::NEW, array_merge([
            'channel' => 'telegram', 'order_type' => 'pickup', 'total_price' => '18000', 'subtotal' => '18000', 'notes' => 'Piyozsiz',
        ], $attributes));
        $order->items()->create([
            'product_variant_id' => $this->shashlik->id, 'product_name' => 'Shashlik', 'variant_name' => 'Six',
            'quantity' => 1, 'unit_price' => '18000', 'total_price' => '18000',
        ]);

        return $order->refresh();
    }

    /**
     * With a terminal's own token, no staff session (the screen may be locked).
     *
     * @param  array{device: Device, token: string}|null  $till
     */
    protected function terminal(string $method, string $uri, ?array $till = null): TestResponse
    {
        $this->withBearer(($till ?? $this->till)['token']);

        return $this->json($method, '/api/v1/pos/kitchen-tickets' . $uri);
    }

    /**
     * @param  array{device: Device, token: string}|null  $till
     * @return list<array<string, mixed>>
     */
    protected function tickets(?array $till = null, string $list = 'requests'): array
    {
        return $this->terminal('GET', '', $till)->assertOk()->json("data.{$list}");
    }

    /**
     * The till takes every ticket meant for it and prints it.
     *
     * @return list<array<string, mixed>> the tickets as printed
     */
    protected function printAll(): array
    {
        $printed = [];
        foreach ($this->tickets() as $ticket) {
            $claim = $this->terminal('POST', "/{$ticket['request_id']}/claim")->assertOk()->json('data');
            if ($claim['claimed']) {
                $printed[] = $claim['ticket'];
                $this->terminal('POST', "/{$ticket['request_id']}/printed")->assertOk();
            }
        }

        return $printed;
    }

    /**
     * What a ticket says: kind, station, the dishes.
     *
     * @param  array<string, mixed>  $ticket
     * @return array{0: string, 1: int|null, 2: list<string>}
     */
    protected static function says(array $ticket): array
    {
        $items = array_filter($ticket['order']['items'], fn (array $item) => in_array($item['id'], $ticket['item_ids'], true));

        return [$ticket['kind'], $ticket['station_id'], array_values(array_map(fn (array $item) => $item['product_name'], $items))];
    }

    protected function givePermissionToVoid(): void
    {
        foreach (['waiter', 'cashier'] as $role) {
            \App\Models\RolePermissionOverride::updateOrCreate(['store_id' => $this->store->id, 'role' => $role, 'permission' => 'orders.void_item'], ['allowed' => true]);
        }
    }

    protected function uuid(): string
    {
        return (string) Str::uuid();
    }
}
