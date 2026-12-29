<?php

namespace Tests\Feature;

use App\Domain\Pos\Orders\PosChargesCalculator;
use App\Domain\Pos\Orders\WeightStatus;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Events\Broadcast\OrderItemsChangedBroadcast;
use App\Events\OrderItemMoved;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Review L (LH 7): a dish, or a part of it, goes to another table with everything the kitchen and the store room know
 * of it. Before, it was voided and entered again: "O'CHIRILDI" in the kitchen, a second ticket, a waste line and the
 * stock taken twice.
 */
class PosMoveItemTest extends TestCase
{
    use PosHallFixtures;
    use RefreshDatabase;

    private Order $from;

    private Order $to;

    private OrderItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosHall();
        $this->from = $this->openedOrder($this->openPos($this->waiter, $this->table, 4, ['send' => true, 'items' => [
            $this->line($this->shashlik, 3, ['note' => 'Piyozsiz', 'seat_no' => 2]), $this->line($this->tea, 1),
        ]]));
        $this->to = $this->openedOrder($this->openPos($this->waiter, $this->tapchan, 2, ['items' => [$this->line($this->bread, 1)]]));
        $this->item = OrderItem::where('order_id', $this->from->id)->where('product_variant_id', $this->shashlik->id)->firstOrFail();
    }

    /** @param  array<string, mixed>  $data */
    private function moveItem(array $data = [], $actor = null, ?OrderItem $item = null, ?string $key = null): TestResponse
    {
        $data += ['version' => (int) $this->from->refresh()->version];
        if (!isset($data['to_table_id'])) {
            $data += ['to_order_uuid' => $this->to->uuid];
        }

        return $this->pos($actor ?? $this->waiter, 'POST', "/pos/orders/{$this->from->uuid}/items/" . ($item ?? $this->item)->id . '/move', $data, $key);
    }

    /** @return list<array<string, mixed>> */
    private function audits(string $action, Order $order): array
    {
        return AuditLog::where('action', $action)->where('model_id', $order->id)->orderBy('id')->get()->map(fn (AuditLog $row) => $row->payload_json)->all();
    }

    public function test_a_dish_goes_to_another_open_table_as_it_is(): void
    {
        $this->travel(5)->minutes();
        $before = $this->item->refresh()->getAttributes();
        $stock = $this->shashlik->refresh()->stock;
        Event::fake([OrderItemMoved::class, OrderItemsChangedBroadcast::class]);

        $data = $this->moveItem()->assertOk()->json('data');

        $after = $this->item->refresh()->getAttributes();
        $changed = array_keys(array_diff_assoc(array_map('strval', array_diff_key($after, ['updated_at' => 1])), array_map('strval', $before)));
        // Everything else is the line's own: sent_at, kitchen_status, note, price, stock_taken, station, created_at
        $this->assertEqualsCanonicalizing(['moved_from', 'order_id', 'round_no', 'seat_no'], array_values(array_diff($changed, ['auto_guest'])));
        $this->assertSame((int) $this->to->id, (int) $after['order_id']);
        $this->assertSame('Stol 5', $after['moved_from']);
        $this->assertSame(2, (int) $after['round_no']);
        $this->assertSame('sent', $after['kitchen_status']);
        $this->assertEquals($stock, $this->shashlik->refresh()->stock);

        $this->assertSame('5000.00', $data['source']['subtotal']);
        $this->assertSame('58000.00', $data['target']['subtotal']);
        $this->assertFalse($data['source_closed']);
        // The kitchen has the target order now
        $this->assertSame('preparing', $data['target']['status']);

        // Both histories
        $this->assertSame('Tapchan 1', $this->audits('pos.item_moved_out', $this->from)[0]['to_place']);
        $this->assertSame('Stol 5', $this->audits('pos.item_moved_in', $this->to)[0]['from_place']);
        // Both screens, and whoever prints the kitchen's paper
        Event::assertDispatched(OrderItemsChangedBroadcast::class, fn ($e) => $e->uuid === $this->from->uuid && $e->change === 'item_moved');
        Event::assertDispatched(OrderItemsChangedBroadcast::class, fn ($e) => $e->uuid === $this->to->uuid && $e->change === 'item_moved' && $e->itemIds === [(int) $this->item->id]);
        Event::assertDispatched(OrderItemMoved::class, fn (OrderItemMoved $e) => $e->sent && $e->fromPlace === 'Stol 5' && $e->toPlace === 'Tapchan 1' && $e->movedItemId === (int) $this->item->id);

        // The kitchen display: the same line under the new table, not a new dish and not a void
        $tickets = collect($this->pos($this->manager, 'GET', "/staff/kitchen/tickets?branch_id={$this->branch->id}")->assertOk()->json('data.tickets') ?? $this->pos($this->manager, 'GET', "/staff/kitchen/tickets?branch_id={$this->branch->id}")->json('data'));
        $lines = $tickets->flatMap(fn (array $t) => array_map(fn (array $l) => [$t['table_ref'], $l['id'], $l['kitchen_status'], $l['moved_from'] ?? null], $t['items']))->filter(fn (array $l) => $l[1] === (int) $this->item->id)->values()->all();
        $this->assertSame([['Tapchan 1', (int) $this->item->id, 'sent', 'Stol 5']], $lines);
    }

    public function test_a_part_becomes_a_line_of_its_own_and_everything_adds_up(): void
    {
        $this->item->forceFill(['total_price' => '53999.00', 'course_no' => 1, 'kitchen_status' => 'ready', 'ready_at' => now()])->save();
        $stock = $this->shashlik->refresh()->stock;

        $id = $this->moveItem(['quantity' => 1])->assertOk()->json('data.item_id');

        $moved = OrderItem::findOrFail($id);
        $rest = $this->item->refresh();
        $this->assertNotSame((int) $rest->id, (int) $moved->id);
        $this->assertSame((int) $rest->id, $moved->split_from_id);
        $this->assertEquals([2, 1], [(int) $rest->quantity, (int) $moved->quantity]);
        $this->assertSame('53999.00', bcadd((string) $rest->total_price, (string) $moved->total_price, 2));
        $this->assertEquals([2, 1], [(int) $rest->stock_taken, (int) $moved->stock_taken]);
        $this->assertEquals($stock, $this->shashlik->refresh()->stock);
        foreach (['kitchen_status', 'sent_at', 'ready_at', 'note', 'unit_price', 'station_id', 'course_no', 'added_by', 'created_at', 'product_name', 'mxik_code'] as $column) {
            $this->assertEquals($rest->getRawOriginal($column), $moved->getRawOriginal($column), $column);
        }

        // Voided at the new table without being cooked: only its own piece goes back
        $moved->forceFill(['kitchen_status' => 'sent', 'ready_at' => null])->save();
        $this->pos($this->manager, 'POST', "/pos/orders/{$this->to->uuid}/items/{$id}/void", ['version' => (int) $this->to->refresh()->version, 'reason' => 'Xato', 'restock' => true])->assertOk();
        $this->assertEquals((float) $stock + 1, (float) $this->shashlik->refresh()->stock);
    }

    public function test_a_wrong_quantity_is_refused_and_a_dish_by_weight_is_divided_by_its_weight(): void
    {
        foreach (['0.5', '4'] as $quantity) {
            $this->moveItem(['quantity' => $quantity])->assertStatus(422)->assertJsonPath('data.reason', 'quantity_invalid');
        }

        $plov = OrderItem::create(['order_id' => $this->from->id, 'product_variant_id' => $this->plov->id, 'product_name' => 'Osh', 'unit' => 'kg', 'quantity' => '1.500', 'unit_price' => '120000', 'total_price' => '180000', 'round_no' => 1, 'fire_mode' => 'now', 'kitchen_status' => 'pending', 'weight_status' => WeightStatus::AWAITING->value]);
        $this->moveItem(['quantity' => '0.5'], null, $plov)->assertStatus(422)->assertJsonPath('data.reason', 'weight_pending');
        $plov->forceFill(['weight_status' => 'weighed', 'modifiers' => [['id' => 1, 'name' => 'Qazi', 'quantity' => 1, 'price_delta' => '5000.00']]])->save();
        $this->moveItem(['quantity' => '0.5'], null, $plov)->assertStatus(422)->assertJsonPath('data.reason', 'not_divisible');
        $plov->forceFill(['modifiers' => null])->save();
        $moved = OrderItem::findOrFail($this->moveItem(['quantity' => '0.5'], null, $plov)->assertOk()->json('data.item_id'));
        $this->assertSame(['60000.00', '120000.00'], [(string) $moved->total_price, (string) $plov->refresh()->total_price]);
        $this->assertSame('0.500', $moved->getRawOriginal('quantity'));
    }

    public function test_a_free_table_gets_a_bill_of_its_own_without_a_second_choy_non(): void
    {
        $this->choyNonRule();
        $free = $this->place($this->hall, 'Stol 9', 'table', ['seats' => 4]);

        $data = $this->moveItem(['to_table_id' => $free->id, 'quantity' => 2, 'guests_count' => 2])->assertOk()->json('data');

        $this->assertSame('Stol 9', $data['target']['table']['name']);
        $this->assertCount(1, $data['target']['items']);
        $this->assertSame([2, 2], [$data['source']['guests_count'], $data['target']['guests_count']]);
        $this->assertSame((int) $this->waiter->id, $data['target']['waiter']['id']);

        // Somebody opened a bill there meanwhile: that bill is the one to choose
        $this->moveItem(['to_table_id' => $free->id])->assertStatus(409)->assertJsonPath('data.reason', 'table_has_order');
        $this->moveItem(['to_table_id' => $this->table->id])->assertStatus(422)->assertJsonPath('data.reason', 'same_table');
        $this->assertSame(1, Order::where('table_id', $free->id)->count());
    }

    public function test_the_last_dish_to_a_free_table_moves_the_whole_order(): void
    {
        OrderItem::where('order_id', $this->from->id)->where('id', '!=', $this->item->id)->update(['kitchen_status' => 'void', 'voided_at' => now()]);
        $free = $this->place($this->hall, 'Stol 9', 'table', ['seats' => 4]);

        $data = $this->moveItem(['to_table_id' => $free->id])->assertOk()->json('data');

        $this->assertSame($this->from->uuid, $data['target']['uuid']);
        $this->assertSame('Stol 9', $data['target']['table']['name']);
        $this->assertSame(4, $data['target']['guests_count']);
        $this->assertSame(2, Order::count());
    }

    public function test_an_emptied_order_is_closed_as_a_merge_closes_it_unless_something_is_kept_there(): void
    {
        $this->serviceFee('10', null, '1000');
        OrderItem::where('order_id', $this->from->id)->where('id', '!=', $this->item->id)->update(['kitchen_status' => 'void', 'voided_at' => now()]);
        $this->from->refresh()->forceFill(['discount_kind' => 'amount', 'discount_value' => '4000', 'discount' => '4000'])->save();

        $data = $this->moveItem()->assertOk()->json('data');

        $this->assertTrue($data['source_closed']);
        $this->assertSame('4000.00', $data['lost_discount']);
        $this->assertSame(OrderStatus::CANCELED, $this->from->refresh()->status);
        $this->assertStringContainsString("ko'chirildi", (string) $this->from->cancel_note);
        // Its four guests sit at the tapchan now: the place fee follows them, 10% is of the dishes there
        $this->assertSame(6, $data['target']['guests_count']);
        $this->assertSame(['6000.00', '5800.00'], [$data['target']['place_fee_amount'], $data['target']['service_charge_amount']]);
    }

    /**
     * L review F5: a percent discount or a waived charge goes with the emptied order as an amount does. The device is
     * told before it happens (`ask_lost`), as a merge is asked, and the journal keeps what was lost.
     */
    public function test_the_last_dish_names_the_lost_percent_and_the_waived_charge_before_it_goes(): void
    {
        $this->serviceFee('10');
        OrderItem::where('order_id', $this->from->id)->where('id', '!=', $this->item->id)->update(['kitchen_status' => 'void', 'voided_at' => now()]);
        $this->from->refresh()->forceFill(['discount_kind' => 'percent', 'discount_value' => '20', 'discount_reason' => 'Doimiy mijoz'])->save();
        \App\Models\OrderChargeWaiver::create(['order_id' => $this->from->id, 'charge' => 'service_charge', 'reason' => 'Uzr', 'waived_by' => $this->manager->id, 'approved_by' => $this->manager->id]);
        app(PosChargesCalculator::class)->recalculate($this->from->refresh());
        app(PosChargesCalculator::class)->recalculate($this->to->refresh());
        $gross = (string) $this->item->refresh()->total_price;
        $discount = Money::of($gross)->percent('20')->toString();
        $version = (int) $this->from->refresh()->version;
        $owed = Money::of($this->from->total_price)->plus((string) $this->to->total_price);

        $asked = $this->moveItem(['ask_lost' => true])->assertStatus(409)
            ->assertJsonPath('data.reason', 'move_loses')
            ->assertJsonPath('data.lost.discount', $discount)
            ->assertJsonPath('data.lost.discount_reason', 'Doimiy mijoz')
            ->assertJsonPath('data.lost.waived.0.charge', 'service_charge')
            ->assertJsonPath('data.total_before', $owed->toString())
            ->json('data');
        $this->assertSame([$version, $this->from->id], [(int) $this->from->refresh()->version, (int) $this->item->refresh()->order_id]);
        $this->assertSame([], $this->audits('pos.item_moved_out', $this->from));

        $data = $this->moveItem()->assertOk()->json('data');

        $this->assertTrue($data['source_closed']);
        $this->assertSame($asked['total_after'], $data['target']['total_price']);
        $this->assertSame($discount, $data['lost_discount']);
        $this->assertSame($asked['lost']['waived'], $data['lost_waived']);
        $audit = $this->audits('pos.item_moved_out', $this->from)[0];
        $this->assertSame([$discount, 'Doimiy mijoz'], [$audit['lost_discount'], $audit['lost_discount_reason']]);
        $this->assertEquals($asked['lost']['waived'], $audit['lost_waived']);
    }

    public function test_nothing_is_asked_when_nothing_is_lost(): void
    {
        // Not the last dish: the discount stays with what is left
        $this->from->refresh()->forceFill(['discount_kind' => 'percent', 'discount_value' => '20', 'discount_reason' => 'Doimiy mijoz'])->save();
        $data = $this->moveItem(['ask_lost' => true])->assertOk()->json('data');
        $this->assertSame([false, null, []], [$data['source_closed'], $data['lost_discount'], $data['lost_waived']]);

        // The last one to a free table: the whole order goes, with its discount
        $tea = OrderItem::where('order_id', $this->from->id)->firstOrFail();
        $data = $this->moveItem(['ask_lost' => true, 'to_table_id' => $this->room->id], null, $tea)->assertOk()->json('data');
        $this->assertSame([false, null, []], [$data['source_closed'], $data['lost_discount'], $data['lost_waived']]);
        $this->assertSame('1000.00', $data['target']['discount']);

        // The last one of an order without any
        $this->from->refresh()->forceFill(['discount_kind' => null, 'discount_value' => null, 'discount_reason' => null, 'discount' => '0'])->save();
        $data = $this->moveItem(['ask_lost' => true], null, $tea)->assertOk()->json('data');
        $this->assertSame([true, null, []], [$data['source_closed'], $data['lost_discount'], $data['lost_waived']]);
    }

    public function test_an_emptied_booking_stays_open(): void
    {
        OrderItem::where('order_id', $this->from->id)->where('id', '!=', $this->item->id)->update(['kitchen_status' => 'void', 'voided_at' => now()]);
        $booking = \App\Models\Booking::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'table_id' => $this->table->id, 'contact_name' => 'Aziz', 'contact_phone' => '+998901112233',
            'guests_planned' => 4, 'starts_at' => now(), 'ends_at' => now()->addHours(2), 'status' => 'arrived', 'source' => 'phone',
        ]);
        $this->from->refresh()->forceFill(['booking_id' => $booking->id])->save();

        $this->moveItem()->assertOk()->assertJsonPath('data.source_closed', false);
        $this->assertContains($this->from->refresh()->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING]);
    }

    public function test_the_percent_discount_is_worked_out_again_on_both_bills_and_an_amount_stays_where_it_was_given(): void
    {
        $this->serviceFee('10');
        $this->from->refresh()->forceFill(['discount_kind' => 'amount', 'discount_value' => '20000', 'discount' => '20000'])->save();
        $this->to->refresh()->forceFill(['discount_kind' => 'percent', 'discount_value' => '10', 'discount' => '400'])->save();

        $data = $this->moveItem()->assertOk()->json('data');

        // 5 000 of tea left: the discount is at most that
        $this->assertSame(['5000.00', '5000.00', '0.00'], [$data['source']['subtotal'], $data['source']['discount'], $data['source']['total_price']]);
        $this->assertSame(['58000.00', '5800.00', '5220.00', '57420.00'], [$data['target']['subtotal'], $data['target']['discount'], $data['target']['service_charge_amount'], $data['target']['total_price']]);
    }

    public function test_after_the_guest_bill_is_printed_a_manager_decides(): void
    {
        $this->to->forceFill(['bill_locked_at' => now()])->save();

        $this->moveItem()->assertStatus(403)->assertJsonPath('data.reason', 'approval_required')->assertJsonPath('data.permission', Permission::ORDERS_VOID_ITEM->value);
        $this->assertSame((int) $this->from->id, (int) $this->item->refresh()->order_id);

        $token = $this->approval(Permission::ORDERS_VOID_ITEM->value, $this->manager);
        $this->moveItem(['approval_token' => $token])->assertOk();
        $this->assertSame((int) $this->manager->id, $this->audits('pos.item_moved_out', $this->from)[0]['approved_by']);
    }

    public function test_another_waiters_table_needs_a_managers_word_and_one_covers_both(): void
    {
        $other = $this->makeStaff(\App\Enums\UserRole::WAITER, $this->branch);
        Order::whereKey($this->to->id)->update(['waiter_id' => $other->id]);

        $this->moveItem()->assertStatus(403)->assertJsonPath('data.permission', Permission::ORDERS_MANAGE->value);
        $this->moveItem([], $other)->assertStatus(403)->assertJsonPath('data.permission', Permission::ORDERS_MANAGE->value);
        $this->assertSame((int) $this->from->id, (int) $this->item->refresh()->order_id);

        Order::whereKey($this->from->id)->update(['waiter_id' => $other->id]);
        $third = $this->makeStaff(\App\Enums\UserRole::WAITER, $this->branch);
        $this->moveItem(['approval_token' => $this->approval(Permission::ORDERS_MANAGE->value, $this->manager)], $third)->assertOk();
        // The cashier is no waiter
        $this->from->refresh();
        $tea = OrderItem::where('order_id', $this->from->id)->where('product_variant_id', $this->tea->id)->firstOrFail();
        $this->moveItem([], $this->cashier, $tea)->assertOk();
    }

    public function test_a_dish_on_a_bill_being_paid_stays_and_the_others_go(): void
    {
        $tea = OrderItem::where('order_id', $this->from->id)->where('product_variant_id', $this->tea->id)->firstOrFail();
        $bill = OrderBill::create(['uuid' => (string) Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $this->from->id, 'number' => 1, 'split_mode' => 'items', 'status' => 'paid', 'subtotal' => '18000', 'total' => '18000', 'basis' => 'x']);
        OrderBillItem::create(['bill_id' => $bill->id, 'order_item_id' => $this->item->id, 'name' => 'Shashlik', 'quantity' => '1.000', 'unit_price' => '18000', 'amount' => '18000', 'discount' => '0']);
        Payment::create(['uuid' => (string) Str::uuid(), 'store_id' => $this->store->id, 'order_id' => $this->from->id, 'bill_id' => $bill->id, 'amount' => '18000', 'provider' => 'cash', 'status' => 'paid']);

        $this->moveItem(['quantity' => 1])->assertStatus(409)->assertJsonPath('data.reason', 'paid_bill_affected');
        $this->moveItem([], null, $tea)->assertOk();
        $this->assertSame((int) $this->to->id, (int) $tea->refresh()->order_id);
        $this->assertSame(2, OrderItem::where('order_id', $this->to->id)->count());
    }

    public function test_two_devices_and_a_repeat_move_it_once(): void
    {
        $version = (int) $this->from->refresh()->version;
        $key = (string) Str::uuid();
        $first = $this->moveItem(['quantity' => 1, 'version' => $version], null, null, $key)->assertOk();
        // The answer was lost: the same request again
        $again = $this->moveItem(['quantity' => 1, 'version' => $version], null, null, $key)->assertOk();
        $this->assertSame($first->json('data.item_id'), $again->json('data.item_id'));
        // Another device still showing the old order
        $this->moveItem(['quantity' => 1, 'version' => $version])->assertStatus(409)->assertJsonPath('data.reason', 'version_conflict');

        $this->assertEquals(2, (int) $this->item->refresh()->quantity);
        $this->assertSame(2, OrderItem::where('order_id', $this->to->id)->count());
    }

    public function test_it_stays_inside_the_branch_and_the_open_hall_orders(): void
    {
        $this->moveItem(['to_order_uuid' => $this->from->uuid])->assertStatus(422)->assertJsonPath('data.reason', 'same_order');
        $takeaway = $this->openedOrder($this->pos($this->cashier, 'POST', '/pos/orders', ['branch_id' => $this->branch->id, 'channel' => 'pos_takeaway', 'items' => [$this->line($this->tea)]]));
        $this->moveItem(['to_order_uuid' => $takeaway->uuid])->assertStatus(422)->assertJsonPath('data.reason', 'move_not_allowed');
        $this->to->forceFill(['status' => OrderStatus::CANCELED->value])->save();
        $this->moveItem()->assertStatus(409)->assertJsonPath('data.reason', 'target_closed');
        $this->moveItem(['to_order_uuid' => (string) Str::uuid()])->assertStatus(404);
        $this->assertSame((int) $this->from->id, (int) $this->item->refresh()->order_id);
    }
}
