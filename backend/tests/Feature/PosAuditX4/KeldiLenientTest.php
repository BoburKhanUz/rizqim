<?php

namespace Tests\Feature\PosAuditX4;

use Tests\Feature\MenuFixtures;
use Tests\Feature\StaffOrderFixtures;

use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\MenuFiscalLineBuilder;
use App\Domain\Pos\Billing\ManagerApprovalService;
use App\Domain\Pos\Booking\BookingAdvanceLedger;
use App\Domain\Pos\Accounts\CustomerAccountService;
use App\Domain\Pos\Contracts\AdvanceLedger;
use App\Domain\Pos\Contracts\CustomerAccountLedger;
use App\Domain\Pos\Contracts\KitchenStationResolver;
use App\Domain\Pos\Contracts\ManagerApprovals;
use App\Domain\Pos\Contracts\PosOrderOpener;
use App\Domain\Pos\Orders\PosOrderService;
use App\Domain\Pos\Setup\KitchenStationRouter;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AutoGuestItem;
use App\Models\Booking;
use App\Models\DiningTable;
use App\Models\FiscalReceipt;
use App\Models\Hall;
use App\Models\KitchenStation;
use App\Models\KitchenStationRoute;
use App\Models\MenuBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\RoomTariff;
use App\Models\ServiceFeeSetting;
use App\Models\User;
use App\Services\Telegram\TelegramMessenger;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosBooking\FakeTelegramMessenger;
use Tests\TestCase;

/**
 * Audit au3 H3: "Keldi" always opens the order (POS_SPEC 6.4). A pre-ordered line whose dish cannot be taken when the
 * guests arrive (qozon short or closed, stop list, out of stock) is added held with nothing taken and its reason shown;
 * sending it checks again, as for any line. Real implementations of every POS contract, as the choyxona evening test.
 */
class KeldiLenientTest extends TestCase
{
    use MenuFixtures;
    use RefreshDatabase;
    use StaffOrderFixtures;

    private const MANAGER_PIN = '5926';

    private User $cashier;

    private string $cashierToken;

    private Hall $hall;

    private DiningTable $room;

    private DiningTable $vipRoom;

    private ProductVariant $tea;

    private ProductVariant $bread;

    private ProductVariant $plov;

    private ProductVariant $shashlik;

    private MenuBatch $kazan;

    private KitchenStation $oshStation;

    protected function setUp(): void
    {
        parent::setUp();

        // Thursday 22.10.2026, 18:00 in Tashkent: a weekday
        Carbon::setTestNow(Carbon::parse('2026-10-22 13:00:00', 'UTC'));
        $this->app->instance(TelegramMessenger::class, new FakeTelegramMessenger());

        $this->setUpLifecycleStore();
        $this->cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->givePin($this->manager, self::MANAGER_PIN);

        $this->hall = Hall::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'Asosiy zal', 'sort_order' => 1]);
        $this->room = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => '1-xona', 'kind' => 'room', 'seats' => 10]);
        $this->vipRoom = DiningTable::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'name' => 'VIP', 'kind' => 'room', 'seats' => 20]);
        RoomTariff::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'table_kind' => 'room', 'day_type' => 'weekday', 'price' => '300000']);
        RoomTariff::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'table_kind' => 'room', 'day_type' => 'weekend', 'price' => '400000']);
        ServiceFeeSetting::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $this->hall->id, 'service_charge_percent' => '10', 'place_fee_amount' => '0', 'place_fee_mode' => 'per_person']);

        $this->tea = $this->makeVariant($this->makeProduct('Choy', ['mxik_code' => '10202001005000001']), '5000', ['name' => 'Choynak', 'stock' => 1000]);
        $this->bread = $this->makeVariant($this->makeProduct('Non', ['mxik_code' => '10202001006000001']), '4000', ['name' => 'Dona', 'stock' => 1000]);
        $this->plov = $this->makeVariant($this->makeProduct('Osh', ['batch_tracked' => true, 'mxik_code' => '10202001001000001']), '120000', [
            'name' => 'Choyxona oshi', 'unit' => 'kg', 'unit_label' => 'kg (guruch)', 'quantity_step' => '0.5', 'min_quantity' => '0.5', 'stock' => 1000,
        ]);
        $this->shashlik = $this->makeVariant($this->makeProduct('Shashlik', ['mxik_code' => '10202001007000001']), '18000', ['name' => 'Six', 'stock' => 1000]);
        foreach ([[$this->tea, '0.5'], [$this->bread, '1']] as [$variant, $perGuest]) {
            AutoGuestItem::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_variant_id' => $variant->id, 'quantity_per_guest' => $perGuest]);
        }
        $this->kazan = MenuBatch::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $this->plov->product_id,
            'quantity_produced' => '10', 'quantity_left' => '10', 'started_at' => now(),
        ]);
        $this->oshStation = KitchenStation::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'Osh', 'kind' => 'kitchen']);
        KitchenStationRoute::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'station_id' => $this->oshStation->id, 'product_id' => $this->plov->product_id]);

        $till = $this->pairTerminal($this->owner, $this->branch);
        $this->cashierToken = $this->pinSession($till, $this->cashier);

        // No fakes: every contract is its real implementation
        foreach ([
            FiscalIssuer::class => FiscalService::class,
            FiscalLineBuilder::class => MenuFiscalLineBuilder::class,
            KitchenStationResolver::class => KitchenStationRouter::class,
            PosOrderOpener::class => PosOrderService::class,
            AdvanceLedger::class => BookingAdvanceLedger::class,
            CustomerAccountLedger::class => CustomerAccountService::class,
            ManagerApprovals::class => ManagerApprovalService::class,
        ] as $contract => $implementation) {
            $this->assertInstanceOf($implementation, app($contract), $contract);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function fiscalStore(): void
    {
        $this->store->forceFill([
            'tin' => '301234567',
            'tax_regime' => 'vat',
            'fiscal_settings' => [
                'enabled' => true,
                'driver' => 'sandbox',
                'charges' => ['room_fee' => ['mxik' => '10202002001000001'], 'service_charge' => ['mxik' => '10202002005000001']],
            ],
        ])->save();
    }

    private function nonFiscalStore(): void
    {
        $this->store->forceFill(['tin' => null, 'tax_regime' => null, 'fiscal_settings' => ['enabled' => false]])->save();
        \App\Models\Product::where('store_id', $this->store->id)->update(['mxik_code' => null]);
        // Not even the deposit and credit lines have a code
        config(['fiscal.charges.deposit.mxik' => null, 'fiscal.charges.credit.mxik' => null, 'fiscal.charges.booking_fee.mxik' => null]);
    }

    /**
     * A request from the till: the cashier's PIN session, an Idempotency-Key on every change.
     *
     * @param  array<string, mixed>  $data
     */
    private function till(string $method, string $uri, array $data = []): TestResponse
    {
        $this->withBearer($this->cashierToken);
        if ($method !== 'GET') {
            $this->withHeader('Idempotency-Key', (string) Str::uuid());
        }

        return $this->json($method, '/api/v1' . $uri, $data);
    }

    /**
     * The manager types their PIN on the till: a one-time approval for $permission.
     */
    private function managerApproves(string $permission): string
    {
        return (string) $this->till('POST', '/pos/approvals', ['permission' => $permission, 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])
            ->assertCreated()->json('data.token');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function asOwner(string $method, string $uri, array $data = []): TestResponse
    {
        $this->withBearer(null);

        return $this->actingAs($this->owner, 'sanctum')->withHeader('Idempotency-Key', (string) Str::uuid())->json($method, '/api/v1' . $uri, $data);
    }

    private function sum(iterable $amounts): string
    {
        $sum = Money::zero();
        foreach ($amounts as $amount) {
            $sum = $sum->plus((string) $amount);
        }

        return $sum->toString();
    }

    /**
     * A booking for room 1 with 2 kg of plov and 3 shashlik pre-ordered.
     */
    private function bookingWithPreOrder(): string
    {
        $this->fiscalStore();
        $this->till('POST', '/pos/shifts', ['opening_cash' => '500000'])->assertCreated();
        $booking = (string) $this->till('POST', '/pos/bookings', [
            'dining_table_id' => $this->room->id, 'starts_at' => '2026-10-22T19:00:00+05:00', 'guests_planned' => 4,
            'contact_name' => 'Jamshid aka', 'contact_phone' => '+998901112233', 'confirm' => true,
        ])->assertCreated()->json('data.uuid');
        $this->till('POST', "/pos/bookings/{$booking}/items", ['product_variant_id' => $this->plov->id, 'quantity' => '2', 'due_at' => '2026-10-22T19:30:00+05:00'])->assertCreated();
        $this->till('POST', "/pos/bookings/{$booking}/items", ['product_variant_id' => $this->shashlik->id, 'quantity' => '3'])->assertCreated();
        Carbon::setTestNow(now()->addMinutes(65));

        return $booking;
    }

    /**
     * @return array<string, mixed>  the order "Keldi" opened
     */
    private function arrive(string $booking): array
    {
        $orderUuid = $this->till('POST', "/pos/bookings/{$booking}/arrive", ['guests' => 4])
            ->assertOk()->assertJsonPath('data.booking.status', 'arrived')->json('data.booking.order_uuid');
        $this->assertNotNull($orderUuid);

        return $this->till('GET', "/pos/orders/{$orderUuid}")->assertOk()->json('data');
    }

    public function test_keldi_opens_the_order_when_the_kazan_is_closed_and_the_line_is_flagged_with_nothing_taken(): void
    {
        $booking = $this->bookingWithPreOrder();
        // The qozon ended ("Tugadi") before the guests came; an open one would be sold on past its count
        $this->kazan->forceFill(['closed_at' => now()])->save();

        $order = $this->arrive($booking);
        $lines = collect($order['items'])->keyBy('product_variant_id');
        $plov = $lines[$this->plov->id];
        $this->assertSame('hold', $plov['fire_mode']);
        $this->assertNull($plov['sent_at']);
        $this->assertStringContainsString('tugadi', (string) $plov['unavailable_reason']);
        // The line keeps its menu price, but counts 0 in the order's totals until a send claims it
        $this->assertSame('240000.00', $plov['total_price']);
        // The dish that could be taken is an ordinary held line
        $this->assertNull($lines[$this->shashlik->id]['unavailable_reason']);
        $this->assertSame('997', (string) $this->shashlik->refresh()->stock);

        // Nothing taken for the flagged line: the qozon and the stock are as they were
        $this->assertSame('10.000', $this->kazan->refresh()->quantity_left);
        $this->assertSame('1000', (string) $this->plov->refresh()->stock);
        $item = OrderItem::findOrFail($plov['id']);
        $this->assertNull($item->batch_id);
        $this->assertNull($item->stock_taken);

        // Sending it checks again: still no open qozon, refused, nothing taken, the line stays held and flagged
        $this->till('POST', "/pos/orders/{$order['uuid']}/send", ['version' => $order['version'], 'item_ids' => [$plov['id']]])
            ->assertStatus(422)->assertJsonPath('data.reason', 'item_unavailable');
        $this->assertSame('10.000', $this->kazan->refresh()->quantity_left);
        $this->assertNull(OrderItem::findOrFail($plov['id'])->sent_at);

        // The cook opens a new qozon: the send takes the portion and clears the flag
        $this->kazan->forceFill(['closed_at' => null])->save();
        $order = $this->till('POST', "/pos/orders/{$order['uuid']}/send", ['version' => $order['version'], 'item_ids' => [$plov['id']]])->assertOk()->json('data');
        $plov = collect($order['items'])->firstWhere('id', $plov['id']);
        $this->assertNull($plov['unavailable_reason']);
        $this->assertNotNull($plov['sent_at']);
        $this->assertSame('8.000', $this->kazan->refresh()->quantity_left);
        $this->assertSame('998', (string) $this->plov->refresh()->stock);
        $item = OrderItem::findOrFail($plov['id']);
        $this->assertSame((int) $this->kazan->id, (int) $item->batch_id);
        $this->assertSame('2.000', \App\Support\Quantity::of($item->stock_taken)->toString());
    }

    public function test_keldi_opens_the_order_with_no_open_kazan_a_stop_listed_dish_and_an_empty_stock(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $this->shashlik->forceFill(['stock' => 2])->save();

        $order = $this->arrive($booking);
        $lines = collect($order['items'])->keyBy('product_variant_id');
        $this->assertStringContainsString('tugadi', (string) $lines[$this->plov->id]['unavailable_reason']);
        $this->assertStringContainsString('yetarli emas', (string) $lines[$this->shashlik->id]['unavailable_reason']);
        $this->assertSame('2', (string) $this->shashlik->refresh()->stock);
        $this->assertSame('10.000', $this->kazan->refresh()->quantity_left);
        // The guests' tea and bread are there as always
        $this->assertSame(['2', '4'], [(string) $lines[$this->tea->id]['quantity'], (string) $lines[$this->bread->id]['quantity']]);

        // A flagged line that is voided gives nothing back (it took nothing)
        $this->till('POST', "/pos/orders/{$order['uuid']}/items/{$lines[$this->shashlik->id]['id']}/void", ['version' => $order['version'], 'reason' => 'Tugagan'])->assertOk();
        $this->assertSame('2', (string) $this->shashlik->refresh()->stock);
    }

    public function test_keldi_with_everything_available_is_unchanged(): void
    {
        $booking = $this->bookingWithPreOrder();

        $order = $this->arrive($booking);
        $this->assertSame([null], collect($order['items'])->pluck('unavailable_reason')->unique()->values()->all());
        $this->assertSame('8.000', $this->kazan->refresh()->quantity_left);
        $this->assertSame('998', (string) $this->plov->refresh()->stock);
    }

    /**
     * Money review: a flagged pre-order line took nothing (no stock, no kazan, never cooked), yet it was in the
     * order's totals and on its bill: the guests were billed for a dish they did not get. It counts 0 in the totals
     * while flagged, and billing the order voids it (a system void: no stock movement, not a staff void in the X/Z).
     * Payment is never held up for it.
     */
    public function test_a_flagged_line_is_not_in_the_totals_and_billing_voids_it(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $order = $this->arrive($booking);
        $plov = collect($order['items'])->firstWhere('product_variant_id', $this->plov->id);
        $this->assertNotNull($plov['unavailable_reason']);

        // 3 shashlik 54 000 + 2 tea 10 000 + 4 bread 16 000 = 80 000; the 240 000 of plov is not there. Service 10 %
        // of the dishes that are; the room 300 000
        $this->assertSame('240000.00', $plov['total_price']);
        $this->assertSame('80000.00', $order['subtotal']);
        $this->assertSame('8000.00', $order['service_charge_amount']);
        $this->assertSame('388000.00', $order['total_price']);
        // The billing state (what is left to bill) agrees before any bill exists
        $this->assertSame('388000.00', $this->till('GET', "/pos/orders/{$order['uuid']}/bills")->assertOk()->json('data.order.unbilled_amount'));

        $bill = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'single'])->assertCreated()->json('data.bills.0');
        $this->assertSame('388000.00', $bill['total']);
        $this->assertSame('80000.00', $bill['subtotal']);
        $this->assertNotContains($plov['id'], array_column($bill['items'], 'order_item_id'));

        $item = OrderItem::findOrFail($plov['id']);
        $this->assertNotNull($item->voided_at);
        $this->assertSame('void', $item->kitchen_status->value);
        $this->assertNull($item->voided_by);
        $this->assertStringContainsString('Mavjud emas', (string) $item->void_reason);
        $this->assertFalse((bool) $item->void_restock);
        // Nothing moved: it had taken nothing
        $this->assertSame('10.000', $this->kazan->refresh()->quantity_left);
        $this->assertSame('1000', (string) $this->plov->refresh()->stock);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pos.item_auto_voided', 'model_id' => $item->order_id, 'user_id' => null]);

        // Paid and closed; the X does not count it among the lines the staff voided
        $this->till('POST', "/pos/bills/{$bill['uuid']}/payments", ['tenders' => [['tender' => 'cash', 'amount' => '388000']]])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $stored = Order::findOrFail($item->order_id);
        $this->assertNotNull($stored->closed_at);
        $this->assertSame('388000.00', (string) $stored->total_price);
        $shift = \App\Models\PosShift::where('store_id', $this->store->id)->sole();
        $x = app(\App\Domain\Pos\Shifts\ShiftReport::class)->build($shift);
        $this->assertSame(['count' => 0, 'amount' => '0.00'], $x['voids']);
        $this->assertSame('388000.00', $x['sales']['received']);
    }

    public function test_a_flagged_line_is_left_out_of_a_split_and_of_a_bill_with_a_discount(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $order = $this->arrive($booking);
        $plov = collect($order['items'])->firstWhere('product_variant_id', $this->plov->id);

        // 10 % off the dishes that are there: 8 000 (not 32 000), the service charge on what is left
        $order = $this->till('POST', "/pos/orders/{$order['uuid']}/discount", ['version' => $order['version'], 'kind' => 'percent', 'value' => '10', 'reason' => 'Doimiy mijoz', 'approval_token' => $this->managerApproves('orders.discount')])->assertOk()->json('data');
        $this->assertSame('8000.00', $order['discount']);
        $this->assertSame('7200.00', $order['service_charge_amount']);
        $this->assertSame('379200.00', $order['total_price']);

        $bills = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'equal', 'parts' => 2])->assertCreated()->json('data.bills');
        $this->assertCount(2, $bills);
        $this->assertSame('379200.00', $this->sum(array_column($bills, 'total')));
        foreach ($bills as $bill) {
            $this->assertNotContains($plov['id'], array_column($bill['items'], 'order_item_id'));
        }
        $this->assertNotNull(OrderItem::findOrFail($plov['id'])->voided_at);
    }

    public function test_a_split_by_items_that_names_the_flagged_line_is_taken_without_it(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $order = $this->arrive($booking);
        $lines = collect($order['items']);
        $plov = $lines->firstWhere('product_variant_id', $this->plov->id);
        $spec = fn (array $items) => ['items' => array_map(fn (array $line) => ['order_item_id' => $line['id'], 'quantity' => (string) $line['quantity']], $items)];

        $bills = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'items', 'bills' => [
            $spec($lines->where('product_variant_id', $this->shashlik->id)->values()->all()),
            $spec($lines->whereNotIn('product_variant_id', [$this->shashlik->id])->values()->all()),
        ]])->assertCreated()->json('data.bills');
        $this->assertCount(2, $bills);
        $this->assertSame('388000.00', $this->sum(array_column($bills, 'total')));
        $this->assertNotNull(OrderItem::findOrFail($plov['id'])->voided_at);
    }

    public function test_a_line_flagged_for_a_missing_mxik_code_does_not_hold_the_receipt_up(): void
    {
        $booking = $this->bookingWithPreOrder();
        // Fiscal mode: the dish lost its code after it was pre-ordered
        \App\Models\Product::whereKey($this->plov->product_id)->update(['mxik_code' => null]);
        $order = $this->arrive($booking);
        $plov = collect($order['items'])->firstWhere('product_variant_id', $this->plov->id);
        $this->assertNotNull($plov['unavailable_reason']);
        $this->assertSame('388000.00', $order['total_price']);

        $bill = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'single'])->assertCreated()->json('data.bills.0');
        $this->till('POST', "/pos/bills/{$bill['uuid']}/payments", ['tenders' => [['tender' => 'card', 'amount' => '388000', 'card_type' => 'uzcard', 'transaction_id' => 'RRN-77']]])
            ->assertOk()->assertJsonPath('data.bill.status', 'paid')->assertJsonPath('data.bill.fiscal.status', 'issued');
        $this->assertNotNull(Order::findOrFail(OrderItem::findOrFail($plov['id'])->order_id)->closed_at);
    }

    public function test_a_flagged_line_that_is_sent_after_all_comes_back_into_the_totals(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $order = $this->arrive($booking);
        $plov = collect($order['items'])->firstWhere('product_variant_id', $this->plov->id);
        $this->assertSame('388000.00', $order['total_price']);

        $this->kazan->forceFill(['closed_at' => null])->save();
        $order = $this->till('POST', "/pos/orders/{$order['uuid']}/send", ['version' => $order['version'], 'item_ids' => [$plov['id']]])->assertOk()->json('data');
        // 80 000 + 240 000 = 320 000; service 32 000; room 300 000
        $this->assertSame('320000.00', $order['subtotal']);
        $this->assertSame('652000.00', $order['total_price']);
        $bill = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'single'])->assertCreated()->json('data.bills.0');
        $this->assertSame('652000.00', $bill['total']);
        $this->assertNull(OrderItem::findOrFail($plov['id'])->voided_at);
    }

    /**
     * Round 2 review: the kitchen bumps a held pre-order line "ready" before the till sends it (osh cooked ahead).
     * A flagged line becomes a line that counts there, so the order's charges must be taken again.
     */
    public function test_a_flagged_line_the_kitchen_bumps_ready_is_back_in_the_charges(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $order = $this->arrive($booking);
        $plov = collect($order['items'])->firstWhere('product_variant_id', $this->plov->id);
        $this->assertSame('388000.00', $order['total_price']);

        $stored = Order::findOrFail(OrderItem::findOrFail($plov['id'])->order_id);
        app(\App\Services\Order\KitchenService::class)->bump($stored, OrderItem::findOrFail($plov['id']), $this->owner);
        $after = $this->till('GET', "/pos/orders/{$order['uuid']}")->assertOk()->json('data');
        $this->assertSame('320000.00', $after['subtotal']);
        $this->assertSame('32000.00', $after['service_charge_amount']);
        $this->assertSame('652000.00', $after['total_price']);

        $bill = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $after['version'], 'mode' => 'single'])->assertCreated()->json('data.bills.0');
        $this->assertSame('652000.00', $bill['total']);
        $this->assertContains($plov['id'], array_column($bill['items'], 'order_item_id'));
    }

    public function test_billing_takes_the_charges_again_when_a_flagged_line_counts_but_the_order_row_is_stale(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $order = $this->arrive($booking);
        $plov = collect($order['items'])->firstWhere('product_variant_id', $this->plov->id);
        // The line became one that counts on a path that did not take the charges again
        OrderItem::findOrFail($plov['id'])->forceFill(['sent_at' => now(), 'kitchen_status' => 'ready'])->save();

        $bill = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'single'])->assertCreated()->json('data.bills.0');
        $this->assertSame('320000.00', $bill['subtotal']);
        $this->assertSame('32000.00', $bill['service_charge_amount']);
        $this->assertSame('652000.00', $bill['total']);
        $this->assertSame('652000.00', (string) Order::findOrFail(OrderItem::findOrFail($plov['id'])->order_id)->total_price);
    }

    /**
     * Round 2 review: the guests prepaid more than the order is worth once the unavailable dish dropped out. The bill
     * takes only what it is worth from the deposit; the rest stays the guest's money and goes back.
     */
    public function test_a_deposit_larger_than_the_total_without_the_flagged_line_stays_returnable(): void
    {
        $booking = $this->bookingWithPreOrder();
        $deposit = (string) $this->till('POST', "/pos/bookings/{$booking}/deposits", ['amount' => '500000', 'tender' => 'cash'])->assertCreated()->json('data.payment.uuid');
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $order = $this->arrive($booking);
        $this->assertSame('388000.00', $order['total_price']);

        $bill = $this->till('POST', "/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'single'])->assertCreated()->json('data.bills.0');
        $this->assertSame('388000.00', $bill['total']);
        // More of the deposit than the bill is refused, never swallowed
        $this->till('POST', "/pos/bills/{$bill['uuid']}/payments", ['tenders' => [['tender' => 'prepayment', 'amount' => '500000']]])->assertStatus(422);
        $this->till('POST', "/pos/bills/{$bill['uuid']}/payments", ['tenders' => [['tender' => 'prepayment', 'amount' => '388000']]])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $stored = Order::where('uuid', $order['uuid'])->firstOrFail();
        $this->assertNotNull($stored->closed_at);
        $this->assertSame('112000.00', app(AdvanceLedger::class)->available($stored)->toString());

        // The 112 000 left goes back to the guest
        $this->till('POST', "/pos/bookings/{$booking}/deposits/{$deposit}/refund", ['reason' => 'Osh yetmadi, qoldiq qaytarildi', 'approval_token' => $this->managerApproves('pos.refund')])->assertOk()
            ->assertJsonPath('data.payment.applied_amount', '388000.00')
            ->assertJsonPath('data.payment.refunded_amount', '112000.00');
        $this->assertTrue(app(AdvanceLedger::class)->available($stored)->isZero());
    }

    public function test_a_flagged_line_moved_by_a_merge_still_counts_nothing_and_billing_voids_it(): void
    {
        $booking = $this->bookingWithPreOrder();
        $this->kazan->forceFill(['closed_at' => now()])->save();
        $source = $this->arrive($booking);
        $plov = collect($source['items'])->firstWhere('product_variant_id', $this->plov->id);

        $target = $this->till('POST', '/pos/orders', ['channel' => 'pos_hall', 'table_id' => $this->vipRoom->id, 'guests_count' => 2])->assertCreated()->json('data');
        $merged = $this->till('POST', "/pos/orders/{$target['uuid']}/merge", ['version' => $target['version'], 'source_uuid' => $source['uuid'], 'source_version' => $source['version']])
            ->assertOk()->json('data');
        $moved = collect($merged['items'])->firstWhere('product_variant_id', $this->plov->id);
        $this->assertNotNull($moved['unavailable_reason']);
        // The plov's 240 000 is in no total of the merged order
        $counted = $this->sum(collect($merged['items'])->where('kitchen_status', '!=', 'void')->where('product_variant_id', '!=', $this->plov->id)->pluck('total_price'));
        $this->assertSame($counted, $merged['subtotal']);

        $bill = $this->till('POST', "/pos/orders/{$merged['uuid']}/bills", ['version' => $merged['version'], 'mode' => 'single'])->assertCreated()->json('data.bills.0');
        $this->assertSame($merged['total_price'], $bill['total']);
        $this->assertNotContains($moved['id'], array_column($bill['items'], 'order_item_id'));
        $this->assertNotNull(OrderItem::findOrFail($moved['id'])->voided_at);
        $this->assertSame($plov['total_price'], $moved['total_price']);
    }
}
