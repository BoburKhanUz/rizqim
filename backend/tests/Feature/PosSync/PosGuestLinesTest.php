<?php

namespace Tests\Feature\PosSync;

use App\Models\AutoGuestItem;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Audit (wave X, LOW): the guests' automatic "choy-non" lines (AutoGuestItem) were added twice when the guest count
 * went 4 -> 2 -> 4 (the change of the count decided). Since order_items.auto_guest (2027_01_05_100430) a change of
 * the count adds only what the order's automatic lines do not hold yet. This pins it for unsent, sent and voided
 * lines, for an order opened offline, and for two devices.
 */
class PosGuestLinesTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        AutoGuestItem::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_variant_id' => $this->tea->id,
            'quantity_per_guest' => '1', 'is_active' => true, 'sort_order' => 1,
        ]);
    }

    public function test_guests_leaving_and_coming_back_get_no_second_tea(): void
    {
        $uuid = $this->open(4);
        $this->assertSame(['4.000'], $this->tea($uuid));

        $this->guests($uuid, 2);
        $this->assertSame(['4.000'], $this->tea($uuid), 'guests leaving take nothing off');
        $this->guests($uuid, 4);
        $this->assertSame(['4.000'], $this->tea($uuid), '4 -> 2 -> 4 adds nothing');

        // Again and again: still nothing
        $this->guests($uuid, 1);
        $this->guests($uuid, 4);
        $this->assertSame(['4.000'], $this->tea($uuid));

        // Two more guests than ever: two more teas, as a new line
        $this->guests($uuid, 6);
        $this->assertSame(['4.000', '2.000'], $this->tea($uuid));
        $this->guests($uuid, 3);
        $this->guests($uuid, 6);
        $this->assertSame(['4.000', '2.000'], $this->tea($uuid));
    }

    public function test_lines_already_sent_to_the_kitchen_count_too(): void
    {
        $uuid = $this->open(4);
        $this->tillAs('POST', "/pos/orders/{$uuid}/send", ['version' => $this->version($uuid)])->assertSuccessful();
        $this->assertNotNull(OrderItem::where('order_id', $this->id($uuid))->value('sent_at'));

        $this->guests($uuid, 2);
        $this->guests($uuid, 4);
        $this->assertSame(['4.000'], $this->tea($uuid));
        $this->guests($uuid, 5);
        $this->assertSame(['4.000', '1.000'], $this->tea($uuid));
    }

    public function test_a_voided_tea_is_not_given_again_when_the_guests_come_back(): void
    {
        $uuid = $this->open(4);
        $item = OrderItem::where('order_id', $this->id($uuid))->firstOrFail();
        $this->tillAs('POST', "/pos/orders/{$uuid}/items/{$item->id}/void", ['version' => $this->version($uuid)])->assertSuccessful();
        $this->assertSame('void', $item->refresh()->kitchen_status->value);

        // The guests said no once: leaving and coming back does not bring the tea back
        $this->guests($uuid, 2);
        $this->guests($uuid, 4);
        $this->assertSame(1, OrderItem::where('order_id', $this->id($uuid))->count());

        // New guests still get theirs (the voided four stay voided)
        $this->guests($uuid, 6);
        $this->assertSame(['2.000'], $this->tea($uuid));
    }

    public function test_an_order_opened_offline_is_treated_the_same(): void
    {
        $order = (string) Str::uuid();
        $this->sync([$this->op('order.open', [
            'order' => $order, 'local_number' => 'K1-001', 'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 4,
            'items' => [$this->line($this->shashlik, '2')], 'menu_taken_at' => now()->subHour()->toJSON(),
        ])])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $uuid = (string) Order::where('external_id', $order)->value('uuid');
        $this->assertSame(['4.000'], $this->tea($uuid));

        $this->guests($uuid, 2);
        $this->guests($uuid, 4);
        $this->assertSame(['4.000'], $this->tea($uuid));
    }

    public function test_two_devices_changing_the_count_never_double_the_tea(): void
    {
        $uuid = $this->open(4);
        $till2 = $this->pairTerminal($this->owner, $this->branch);
        $waiterToken = $this->pinSession($till2, $this->waiter, '7302');
        $version = $this->version($uuid);

        // Both devices hold the same version: the till lowers the count, the waiter's phone raises it back
        $this->tillAs('POST', "/pos/orders/{$uuid}/guests", ['version' => $version, 'guests_count' => 2])->assertSuccessful();
        $this->tillAs('POST', "/pos/orders/{$uuid}/guests", ['version' => $version, 'guests_count' => 4], $waiterToken)->assertStatus(409);
        $this->assertSame(['4.000'], $this->tea($uuid));

        // The phone refetches and sends its change again; the till repeats the same number after it
        $this->tillAs('POST', "/pos/orders/{$uuid}/guests", ['version' => $this->version($uuid), 'guests_count' => 4], $waiterToken)->assertSuccessful();
        $this->tillAs('POST', "/pos/orders/{$uuid}/guests", ['version' => $this->version($uuid), 'guests_count' => 4])->assertSuccessful();
        $this->assertSame(['4.000'], $this->tea($uuid));
    }

    public function test_the_same_request_sent_twice_adds_the_tea_once(): void
    {
        $uuid = $this->open(2);
        $key = (string) Str::uuid();
        $body = ['version' => $this->version($uuid), 'guests_count' => 5];
        foreach ([1, 2] as $ignored) {
            $this->withBearer($this->cashierToken)->withHeader('Idempotency-Key', $key)
                ->json('POST', "/api/v1/pos/orders/{$uuid}/guests", $body)->assertSuccessful();
        }
        $this->assertSame(['2.000', '3.000'], $this->tea($uuid));
    }

    private function open(int $guests): string
    {
        return (string) $this->tillAs('POST', '/pos/orders', ['channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => $guests])
            ->assertCreated()->json('data.uuid');
    }

    private function guests(string $uuid, int $guests): void
    {
        $this->tillAs('POST', "/pos/orders/{$uuid}/guests", ['version' => $this->version($uuid), 'guests_count' => $guests])->assertSuccessful();
        $this->assertSame($guests, (int) Order::where('uuid', $uuid)->value('guests_count'));
    }

    private function id(string $uuid): int
    {
        return (int) Order::where('uuid', $uuid)->value('id');
    }

    private function version(string $uuid): int
    {
        return (int) Order::where('uuid', $uuid)->value('version');
    }

    /**
     * The quantities of the order's live tea lines, in order.
     *
     * @return list<string>
     */
    private function tea(string $uuid): array
    {
        return OrderItem::where('order_id', $this->id($uuid))->where('product_variant_id', $this->tea->id)
            ->where('kitchen_status', '!=', 'void')->orderBy('id')->get()
            ->map(fn (OrderItem $item) => number_format((float) $item->getRawOriginal('quantity'), 3, '.', ''))->all();
    }
}
