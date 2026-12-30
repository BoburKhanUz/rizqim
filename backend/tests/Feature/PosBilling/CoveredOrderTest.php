<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Billing\BillFiscalizer;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Orders\PosOrderAlerts;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\HourlySales;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\StaffPay\StaffPayMetrics;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\DiningTable;
use App\Models\Hall;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\PosSyncOperation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A sale whose money is all in and whose receipt is refused or unanswered (CoveredOrders, config('fiscal.refused_ways_out')):
 * it holds neither the shift nor the table nor the room, the cashier alone closes over it knowing how many and how much,
 * and it is a sale of the shift that took the money, once. With the flag off every answer is what it was.
 */
class CoveredOrderTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private DiningTable $room;

    private DiningTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        config(['fiscal.refused_ways_out' => true]);
        $this->setUpPosBilling();
        $hall = Hall::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'Asosiy zal', 'sort_order' => 1]);
        [$this->room, $this->table] = array_map(fn (array $place) => DiningTable::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'hall_id' => $hall->id, 'name' => $place[0], 'kind' => $place[1], 'seats' => 6,
        ]), [['1-xona', 'room'], ['Stol 5', 'table']]);
    }

    /** @return array<string, array{string}> */
    public static function missing(): array
    {
        return ['refused' => ['failed'], 'unanswered' => ['pending']];
    }

    /** An order of 100 000 so'm all paid in cash whose receipt did not come. */
    private function covered(string $receipt = 'failed', ?DiningTable $place = null, array $attributes = [], string $total = '100000'): Order
    {
        $order = $this->posOrder([['Osh', '1', $total]], $attributes + ['table_id' => $place?->id, 'hall_id' => $place?->hall_id]);
        $this->fiscal->mode = $receipt;
        $this->pay($this->bill($order)->assertCreated()->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => $total]])->assertOk()
            ->assertJsonPath('data.order.status', 'accepted');

        return $order->refresh();
    }

    private function billOf(Order $order): OrderBill
    {
        return OrderBill::where('order_id', $order->id)->where('status', '!=', BillStatus::VOID->value)->firstOrFail();
    }

    private function receiptComes(Order $order): void
    {
        $this->fiscal->mode = 'issued';
        app(BillFiscalizer::class)->issue($this->billOf($order));
    }

    /** @param  array<string, mixed>  $data */
    private function close(PosShift $shift, array $data = []): TestResponse
    {
        return $this->pos('POST', "/shifts/{$shift->uuid}/close", $data + ['counted_breakdown' => []]);
    }

    /** @return array<string, mixed> */
    private function floor(DiningTable $place): array
    {
        return collect($this->pos('GET', "/floor?branch_id={$this->branch->id}")->assertOk()->json('data.halls'))->flatMap(fn (array $hall) => $hall['tables'])->firstWhere('id', $place->id);
    }

    private function seat(DiningTable $place): TestResponse
    {
        return $this->pos('POST', '/orders', ['branch_id' => $this->branch->id, 'channel' => 'pos_hall', 'table_id' => $place->id, 'guests_count' => 2]);
    }

    #[DataProvider('missing')]
    public function test_the_cashier_alone_closes_over_missing_receipts_knowing_how_many_and_how_much(string $receipt): void
    {
        $shift = $this->openShift('0');
        $orders = [$this->covered($receipt), $this->covered($receipt, total: '45000')];
        $asked = count($this->fiscal->uuids);

        $refusal = $this->close($shift)->assertStatus(409)
            ->assertJsonPath('data.reason', 'shift_has_pending_receipts')
            ->assertJsonPath('data.can_accept', true)
            ->assertJsonPath('data.unreceipted', ['sales' => ['count' => 2, 'amount' => '145000.00'], 'refunds' => ['count' => 0, 'amount' => '0.00']]);
        $this->assertSame("2 ta sotuvning cheki chiqmagan, jami 145 000 so'm. Pul smenaga kirgan. Chek keyin chiqariladi.", $refusal->json('message'));
        $bills = array_map(fn (Order $order) => (string) $this->billOf($order)->uuid, $orders);
        $this->assertEqualsCanonicalizing($bills, $refusal->json('data.pending_bills'));

        $this->close($shift, ['accept_unreceipted' => true, 'counted_breakdown' => ['100000' => 1, '20000' => 2, '5000' => 1]])->assertOk()
            ->assertJsonPath('data.force_closed', false)
            ->assertJsonPath('data.expected_cash', '145000.00')
            ->assertJsonPath('data.difference', '0.00')
            ->assertJsonPath('data.summary.open_orders', [])
            ->assertJsonPath('data.summary.sales.bills', 2)
            ->assertJsonPath('data.summary.sales.bills_total', '145000.00')
            ->assertJsonPath('data.summary.unreceipted.sales', ['count' => 2, 'amount' => '145000.00']);

        $this->assertCount($asked, $this->fiscal->uuids, 'the same receipts were asked about, none was added');
        $this->assertSame([(int) $shift->id, (int) $shift->id], Order::whereKey([$orders[0]->id, $orders[1]->id])->pluck('shift_id')->map(fn ($id) => (int) $id)->all());
        $audit = AuditLog::where('action', 'pos.shift_closed')->firstOrFail();
        $this->assertSame((int) $this->cashier->id, (int) $audit->user_id);
        $this->assertSame(['count' => 2, 'amount' => '145000.00'], $audit->payload_json['accepted_unreceipted']['sales'] ?? null);
        $this->assertStringContainsString("Cheki chiqmagan sotuvlar: 2 ta, 145 000 so'm", app(ShiftOwnerSummary::class)->text($shift->refresh(), (array) $shift->summary));
    }

    public function test_a_bill_paid_over_two_shifts_says_what_this_one_took(): void
    {
        $first = $this->openShift('0');
        $order = $this->posOrder([['Osh', '1', '100000']]);
        $bill = $this->bill($order)->json('data.bills.0.uuid');
        $this->pay($bill, [['tender' => 'cash', 'amount' => '60000']])->assertOk();
        $this->close($first, ['force' => true, 'reason' => 'Kun tugadi', 'approval_token' => $this->approval('orders.cancel')])->assertOk();
        $second = $this->openShift('0');
        $this->fiscal->mode = 'failed';
        $this->pay($bill, [['tender' => 'cash', 'amount' => '40000']])->assertOk();

        $refusal = $this->close($second)->assertStatus(409)->assertJsonPath('data.unreceipted.sales', ['count' => 1, 'amount' => '40000.00']);
        $this->assertSame("1 ta sotuvning cheki chiqmagan, jami 40 000 so'm. Pul smenaga kirgan. Chek keyin chiqariladi.", $refusal->json('message'));
        $this->close($second, ['accept_unreceipted' => true])->assertOk()
            ->assertJsonPath('data.expected_cash', '40000.00')
            ->assertJsonPath('data.summary.unreceipted.sales', ['count' => 1, 'amount' => '40000.00'])
            ->assertJsonPath('data.summary.sales.bills_total', '100000.00');
    }

    public function test_a_receipt_gone_missing_after_the_warning_is_shown_first(): void
    {
        $shift = $this->openShift('0');
        $this->covered();
        $this->close($shift, ['accept_unreceipted' => true, 'accepted_count' => 0])->assertStatus(409)->assertJsonPath('data.unreceipted.sales.count', 1);
        $this->covered(total: '45000');

        $this->close($shift, ['accept_unreceipted' => true, 'accepted_count' => 1])->assertStatus(409)
            ->assertJsonPath('data.reason', 'shift_has_pending_receipts')->assertJsonPath('data.can_accept', true)
            ->assertJsonPath('data.unreceipted.sales', ['count' => 2, 'amount' => '145000.00']);
        // One of them came meanwhile: fewer than were shown is no news to ask about
        $this->close($shift, ['accept_unreceipted' => true, 'accepted_count' => 3])->assertOk();
    }

    /**
     * The best dishes of the day, as the owner's report has them.
     *
     * @return list<array{string, float, string}>
     *
     * @phpstan-impure
     */
    private function dishes(): array
    {
        return array_map(fn (array $row) => [$row['name'], (float) $row['quantity'], $row['revenue']], app(DayReport::class)
            ->build($this->store->refresh(), [$this->branch], PosShift::firstOrFail()->business_date->toDateString(), true)['top_products']);
    }

    public function test_the_day_shows_the_dishes_of_a_covered_bill_once(): void
    {
        $this->openShift('0');
        $order = $this->covered();
        $this->assertSame([['Osh', 1.0, '100000.00']], $this->dishes());

        $this->receiptComes($order);
        $this->assertSame([['Osh', 1.0, '100000.00']], $this->dishes());

        // Billed and paid again after an earlier bill was given back: what it repeats is known once it is paid
        $bill = $this->billOf($order);
        $bill->forceFill(['reopened_at' => now()])->save();
        $again = $bill->replicate(['uuid']);
        $again->forceFill(['uuid' => (string) Str::uuid(), 'number' => 2, 'status' => 'open', 'fiscal_status' => 'failed', 'reopened_at' => null, 'paid_at' => null])->save();
        $line = OrderBillItem::where('bill_id', $bill->id)->firstOrFail()->replicate();
        $line->forceFill(['bill_id' => $again->id])->save();
        Payment::where('bill_id', $bill->id)->firstOrFail()->replicate(['uuid'])->forceFill(['uuid' => (string) Str::uuid(), 'bill_id' => $again->id])->save();
        $this->assertSame([['Osh', 1.0, '100000.00']], $this->dishes());

        config(['fiscal.refused_ways_out' => false]);
        $this->assertSame([['Osh', 1.0, '100000.00']], $this->dishes());
    }

    public function test_a_place_kept_by_a_covered_order_says_which_order_it_is(): void
    {
        $this->openShift('0');
        $order = $this->covered('failed', $this->table);
        $delete = fn (string $uri) => $this->actingAs($this->owner, 'sanctum')->deleteJson('/api/v1/owner' . $uri)->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        $this->assertStringContainsString($order->short_code, $delete("/dining-tables/{$this->table->id}")->assertJsonPath('data.reason', 'table_in_use')->json('message'));
        $this->assertStringContainsString($order->short_code, $delete("/halls/{$this->table->hall_id}")->assertJsonPath('data.reason', 'hall_in_use')->json('message'));
        config(['fiscal.refused_ways_out' => false]);
        $this->assertSame("Stolda ochiq buyurtma bor: avval uni yoping yoki ko'chiring.", $delete("/dining-tables/{$this->table->id}")->json('message'));
    }

    public function test_the_provider_is_asked_once_more_even_when_the_cashier_accepts(): void
    {
        $shift = $this->openShift('0');
        $order = $this->covered();
        $this->fiscal->mode = 'issued';

        $this->close($shift, ['accept_unreceipted' => true])->assertOk()
            ->assertJsonPath('data.summary.unreceipted.sales.count', 0)
            ->assertJsonPath('data.summary.sales.bills', 1);

        $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
        $this->assertArrayNotHasKey('accepted_unreceipted', AuditLog::where('action', 'pos.shift_closed')->firstOrFail()->payload_json);
    }

    public function test_an_old_till_closes_by_force_as_before(): void
    {
        $shift = $this->openShift('0');
        $order = $this->covered();

        $this->close($shift, ['force' => true])->assertStatus(422)->assertJsonPath('data.reason', 'force_reason_required');
        $this->close($shift, ['force' => true, 'reason' => 'Chek chiqmadi'])->assertForbidden()->assertJsonPath('data.reason', 'approval_required');
        $this->close($shift, ['force' => true, 'reason' => 'Chek chiqmadi', 'approval_token' => $this->approval('orders.cancel')])->assertOk()
            ->assertJsonPath('data.force_closed', true)
            ->assertJsonPath('data.summary.pending_receipts.bills', [(string) $this->billOf($order)->uuid])
            ->assertJsonPath('data.summary.unreceipted.sales.count', 1);
        $this->assertSame((int) $shift->id, (int) $order->refresh()->shift_id);
    }

    public function test_an_unpaid_part_or_an_unbilled_dish_still_holds_everything(): void
    {
        $shift = $this->openShift('0');
        $order = $this->posOrder([['Osh', '2', '100000']], ['table_id' => $this->room->id, 'hall_id' => $this->room->hall_id]);
        $bills = $this->bill($order, 'equal', ['parts' => 2])->assertCreated()->json('data.bills');
        $this->fiscal->mode = 'failed';
        $this->pay($bills[0]['uuid'], [['tender' => 'cash', 'amount' => '50000']])->assertOk();

        $this->close($shift, ['accept_unreceipted' => true])->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_open_orders')
            ->assertJsonPath('data.open_orders', [$order->uuid])->assertJsonPath('data.pending_bills', [$bills[0]['uuid']]);
        $this->assertSame('occupied', $this->floor($this->room)['status']);
        $this->seat($this->room)->assertStatus(422)->assertJsonPath('data.reason', 'table_occupied');

        $this->pay($bills[1]['uuid'], [['tender' => 'cash', 'amount' => '50000']])->assertOk();
        $this->assertSame([(int) $order->id], CoveredOrders::among(Order::query()));

        // A dish added since: there is something to bill again
        $line = $this->line($order, 'Choy', '1', '5000');
        $this->assertSame([], CoveredOrders::among(Order::query()));
        $this->close($shift, ['accept_unreceipted' => true])->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_open_orders');
        $line->forceFill(['kitchen_status' => 'void', 'voided_at' => now()])->save();
        $this->close($shift, ['accept_unreceipted' => true])->assertOk();
    }

    public function test_a_part_with_its_receipt_and_a_part_without_are_covered_together(): void
    {
        $shift = $this->openShift('0');
        $order = $this->posOrder([['Osh', '2', '100000']]);
        $bills = $this->bill($order, 'equal', ['parts' => 2])->json('data.bills');
        $this->pay($bills[0]['uuid'], [['tender' => 'cash', 'amount' => '50000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->fiscal->mode = 'failed';
        $this->pay($bills[1]['uuid'], [['tender' => 'cash', 'amount' => '50000']])->assertOk();

        $this->close($shift)->assertStatus(409)->assertJsonPath('data.unreceipted.sales', ['count' => 1, 'amount' => '50000.00']);
        $this->close($shift, ['accept_unreceipted' => true])->assertOk()->assertJsonPath('data.summary.sales.bills', 2);
        $this->receiptComesFor($bills[1]['uuid']);
        $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
    }

    private function receiptComesFor(string $bill): void
    {
        $this->fiscal->mode = 'issued';
        app(BillFiscalizer::class)->issue(OrderBill::where('uuid', $bill)->firstOrFail());
    }

    public function test_what_else_holds_a_z_holds_it_all_the_same(): void
    {
        $shift = $this->openShift('0');
        $this->covered();
        Device::whereKey($this->till['device']->id)->update(['sync_pending_ops' => 2]);
        $this->close($shift, ['accept_unreceipted' => true])->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_unsynced_ops');
        Device::whereKey($this->till['device']->id)->update(['sync_pending_ops' => 0]);

        $open = $this->posOrder([['Choy', '1', '5000']]);
        $this->close($shift, ['accept_unreceipted' => true])->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_open_orders')->assertJsonPath('data.open_orders', [$open->uuid]);
        $open->forceFill(['status' => OrderStatus::CANCELED])->save();

        PosSyncOperation::create([
            'store_id' => $this->store->id, 'device_id' => $this->till['device']->id, 'op_id' => (string) Str::uuid(), 'seq' => 1, 'type' => 'order.open',
            'payload' => [], 'status' => 'rejected', 'received_at' => now(),
        ]);
        $this->close($shift)->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_pending_receipts');
        $this->close($shift, ['accept_unreceipted' => true])->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_sync_errors');
    }

    public function test_a_refund_without_its_receipt_is_accepted_the_same_way(): void
    {
        $shift = $this->openShift('0');
        $order = $this->posOrder([['Osh', '1', '100000']]);
        $payment = $this->pay($this->bill($order)->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => '100000']])->assertOk()->json('data.payments.0.uuid')
            ?? Payment::where('order_id', $order->id)->value('uuid');
        $this->fiscal->mode = 'failed';
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment, 'amount' => '30000', 'reason' => 'Shikoyat', 'shift_uuid' => $shift->uuid])->assertCreated();
        $this->cashierToken = $this->pinAgain();

        $refusal = $this->close($shift)->assertStatus(409)->assertJsonPath('data.can_accept', true)
            ->assertJsonPath('data.pending_refunds', [(string) PosRefund::firstOrFail()->uuid])
            ->assertJsonPath('data.unreceipted', ['sales' => ['count' => 0, 'amount' => '0.00'], 'refunds' => ['count' => 1, 'amount' => '30000.00']]);
        $this->assertSame("1 ta qaytarishning cheki chiqmagan, jami 30 000 so'm. Chek keyin chiqariladi.", $refusal->json('message'));
        $this->close($shift, ['accept_unreceipted' => true])->assertOk()
            ->assertJsonPath('data.expected_cash', '70000.00')
            ->assertJsonPath('data.summary.unreceipted.refunds', ['count' => 1, 'amount' => '30000.00']);
    }

    private function pinAgain(): string
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->pinSession($this->till, $this->cashier);
    }

    public function test_an_online_pickup_paid_at_the_till_without_its_receipt_is_accepted_too(): void
    {
        $shift = $this->openShift('0');
        $order = $this->orderWithItems(OrderStatus::READY, ['channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending', 'total_price' => '100000', 'subtotal' => '100000']);
        $this->fiscal->mode = 'failed';
        $bill = $this->bill($order)->assertCreated()->json('data.bills.0');
        $this->pay($bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->assertOk();

        $this->assertSame([], CoveredOrders::among(Order::query()), 'an online order goes its own way');
        $this->close($shift)->assertStatus(409)->assertJsonPath('data.unreceipted.sales', ['count' => 1, 'amount' => $bill['total']]);
        $this->close($shift, ['accept_unreceipted' => true])->assertOk()->assertJsonPath('data.summary.sales.bills', 1);
        $this->receiptComes($order);
        $this->assertSame((int) $shift->id, (int) $this->billOf($order)->shift_id);
    }

    #[DataProvider('missing')]
    public function test_the_room_and_the_table_are_free_again(string $receipt): void
    {
        $this->openShift('0');
        $inRoom = $this->covered($receipt, $this->room);
        $this->covered($receipt, $this->table);
        $takeaway = $this->covered($receipt, null, ['channel' => 'pos_takeaway', 'order_type' => 'pickup']);

        $this->assertSame(['free', 'free'], [$this->floor($this->room)['status'], $this->floor($this->table)['status']]);
        $this->assertNotContains($takeaway->uuid, array_column($this->pos('GET', "/floor?branch_id={$this->branch->id}")->json('data.untabled_orders'), 'uuid'));
        $next = $this->seat($this->room)->assertCreated()->json('data.uuid');
        $this->assertSame('occupied', $this->floor($this->room)['status']);
        // The new guests hold it like any others
        $this->seat($this->room)->assertStatus(422)->assertJsonPath('data.reason', 'table_occupied');

        $this->assertSame(OrderStatus::ACCEPTED, $inRoom->refresh()->status, 'nothing was closed for it');
        $this->receiptComes($inRoom);
        $this->assertSame(OrderStatus::DELIVERED, $inRoom->refresh()->status);
        $this->assertSame(OrderStatus::ACCEPTED, Order::where('uuid', $next)->firstOrFail()->status);
    }

    public function test_a_dish_moves_to_the_table_of_a_covered_order(): void
    {
        $this->openShift('0');
        $this->covered('failed', $this->table);
        $from = $this->posOrder([['Osh', '1', '50000'], ['Choy', '1', '5000']], ['table_id' => $this->room->id, 'hall_id' => $this->room->hall_id]);

        $this->pos('POST', "/orders/{$from->uuid}/items/{$from->items()->firstOrFail()->id}/move", ['version' => 1, 'to_table_id' => $this->table->id, 'guests_count' => 2])->assertOk();
        $this->assertSame('occupied', $this->floor($this->table)['status']);
    }

    public function test_the_owner_is_not_told_of_a_room_open_too_long_because_of_a_receipt(): void
    {
        $this->branch->forceFill(['pos_settings' => ['alerts' => ['open_room_hours' => 5]]])->save();
        $this->openShift('0');
        $order = $this->covered('failed', $this->room);
        Order::whereKey($order->id)->update(['created_at' => now()->subHours(9)]);

        $this->assertSame(0, app(PosOrderAlerts::class)->checkLongOpen());
        config(['fiscal.refused_ways_out' => false]);
        $this->assertSame(1, app(PosOrderAlerts::class)->checkLongOpen());
    }

    #[DataProvider('missing')]
    public function test_a_sale_is_counted_once_on_the_day_its_money_was_taken(string $receipt): void
    {
        $this->travelTo('2026-12-14 07:00:00');
        $this->cashierToken = $this->pinAgain();
        $first = $this->openShift('0');
        $order = $this->covered($receipt, null, ['waiter_id' => $this->waiter->id]);
        $books = fn (string $day) => $this->books($day);
        $this->close($first, ['accept_unreceipted' => true])->assertOk();
        $before = $books('2026-12-14');
        $this->assertSame([1, '100000.00', 1, 1, '100000.00', 1], [$before['day']['bills'], $before['day']['bills_total'], $before['hourly'], $before['export']['bills'], $before['export']['total'], $before['pay']]);

        $this->travelTo('2026-12-15 07:00:00');
        $this->cashierToken = $this->pinAgain();
        $second = $this->openShift('0');
        // Yesterday's receipt holds nobody today
        $this->assertSame(0, app(ShiftReport::class)->build($second)['unreceipted']['sales']['count']);
        $this->receiptComes($order);
        $this->assertSame([OrderStatus::DELIVERED, (int) $first->id], [$order->refresh()->status, (int) $this->billOf($order)->shift_id]);

        $this->close($second)->assertOk()->assertJsonPath('data.summary.sales.bills', 0)->assertJsonPath('data.summary.sales.received', '0.00')->assertJsonPath('data.summary.unreceipted.sales.count', 0);
        $this->assertSame($before, $books('2026-12-14'));
        $after = $books('2026-12-15');
        $this->assertSame([0, 0, 0, 0], [$after['day']['bills'], $after['hourly'], $after['export']['bills'], $after['pay']]);
        // Its own Z keeps what was missing that day
        $this->assertSame(1, $first->refresh()->summary['unreceipted']['sales']['count']);
    }

    /** @return array{day: array<string, mixed>, hourly: int, export: array<string, mixed>, pay: int} */
    private function books(string $day): array
    {
        return [
            'day' => app(DayReport::class)->build($this->store->refresh(), [$this->branch], $day, true)['sales'],
            'hourly' => app(HourlySales::class)->build($this->store, null, $day, $day)['totals']['bills'],
            'export' => app(AccountingExport::class)->build($this->store, null, $day, $day)['sales']['totals'],
            'pay' => (int) (app(StaffPayMetrics::class)->collect($this->branch, $day, $day)['days'][$this->waiter->id][$day]['bills'] ?? 0),
        ];
    }

    #[DataProvider('missing')]
    public function test_with_the_ways_out_off_every_answer_is_what_it_was(string $receipt): void
    {
        config(['fiscal.refused_ways_out' => false]);
        $shift = $this->openShift('0');
        $order = $this->covered($receipt, $this->room);

        $this->assertSame([], CoveredOrders::among(Order::query()));
        $this->assertSame('occupied', $this->floor($this->room)['status']);
        $this->seat($this->room)->assertStatus(422)->assertJsonPath('data.reason', 'table_occupied');
        $this->close($shift, ['accept_unreceipted' => true])->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_open_orders')->assertJsonPath('data.open_orders', [$order->uuid]);

        // The order closed another way, its bill still waiting: today's words, nothing to accept
        $order->forceFill(['status' => OrderStatus::DELIVERED])->save();
        $refusal = $this->close($shift, ['accept_unreceipted' => true])->assertStatus(409)->assertJsonPath('data.reason', 'shift_has_pending_receipts');
        $this->assertSame(['pending_bills', 'pending_refunds', 'reason'], collect(array_keys($refusal->json('data')))->sort()->values()->all());
        $this->assertStringStartsWith("Fiskal cheki chiqmagan to'lovlar bor", $refusal->json('message'));
        $report = app(ShiftReport::class)->build($shift);
        $this->assertArrayNotHasKey('unreceipted', $report);
        $this->assertSame([0, '100000.00'], [$report['sales']['bills'], $report['sales']['received']]);
    }
}
