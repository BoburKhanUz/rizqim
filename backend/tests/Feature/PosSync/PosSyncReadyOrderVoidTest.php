<?php

namespace Tests\Feature\PosSync;

use App\Enums\KitchenItemStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave V: the void of a line of a counter order that is `ready` and not paid yet (PosReadyOrderVoidTest, wave R/S)
 * was still refused when it came through POST /pos/sync: PosSyncApplier::openOrder knew only `accepted` and
 * `preparing`, so the till's queued void was rejected `order_closed` although the order is neither closed nor
 * cancelled. A queued void now takes the states the online void takes (PosOrderService::isReadyUnpaidCounterOrder):
 * the ready dine-in order (a banquet's, opened again for its settlement) and a paid or cancelled order stay
 * `order_closed`. What offline could never do stays so too: a line the kitchen has is not voided without a manager
 * (`line_sent`), so a cooked line is never given back by a sync void.
 */
class PosSyncReadyOrderVoidTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
    }

    /**
     * A takeaway of 2 x Shashlik (sent, bumped ready by the cook) and a tea added after it and never sent, the number
     * made ready (the kitchen's last bump does not move an order with a line still waiting; the pickup queue's
     * "Tayyor" and the status hook do): `ready`, not paid, one line the kitchen never saw.
     *
     * @return array{0: string, 1: string, 2: string, 3: Order} the device's order id, the shashlik and tea line ids
     */
    private function readyUnpaidWithAnUnsentLine(string $channel = 'pos_takeaway'): array
    {
        $order = (string) Str::uuid();
        $shashlik = (string) Str::uuid();
        $tea = (string) Str::uuid();
        $this->sync([
            $this->op('order.open', ['order' => $order, 'local_number' => 'K1-001', 'channel' => $channel, 'guests_count' => 2, 'items' => [$this->line($this->shashlik, '2', null, $shashlik), $this->line($this->tea, '1', null, $tea)]], null, 40),
            $this->op('order.send', ['order' => $order, 'lines' => [$shashlik]], null, 39),
        ])->assertOk()->assertJsonPath('data.results.1.status', 'applied');
        $model = Order::where('external_id', $order)->firstOrFail();

        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $item = OrderItem::where('client_line_id', $shashlik)->firstOrFail();
        $this->withBearer(null);
        $this->actingAs($cook, 'sanctum')->postJson("/api/v1/staff/orders/{$model->uuid}/items/{$item->id}/ready")->assertOk();
        $this->withBearer(null);
        app('auth')->forgetGuards();
        $model->refresh();
        if ($model->status !== OrderStatus::READY) {
            app(\App\Services\Order\OrderStatusService::class)->transition($model, OrderStatus::READY, $this->cashier, ['notes' => 'Navbat: tayyor']);
            $model->refresh();
        }
        $this->assertSame(OrderStatus::READY, $model->status);
        $this->assertNull($model->closed_at);
        $this->assertSame(KitchenItemStatus::READY, $item->refresh()->kitchen_status);
        $this->assertSame(KitchenItemStatus::PENDING, OrderItem::where('client_line_id', $tea)->firstOrFail()->kitchen_status);

        return [$order, $shashlik, $tea, $model];
    }

    public function test_an_unsent_line_of_a_ready_unpaid_counter_order_is_voided_by_a_queued_void_and_the_rest_is_paid(): void
    {
        [$order, $shashlik, $tea, $model] = $this->readyUnpaidWithAnUnsentLine();
        $stock = (string) \Illuminate\Support\Facades\DB::table('product_variants')->where('id', $this->tea->id)->value('stock');
        $bill = (string) Str::uuid();

        $response = $this->sync([
            $this->op('order.void', ['order' => $order, 'line' => $tea, 'reason' => 'Mehmon voz kechdi'], null, 20),
            $this->op('bill.create', ['order' => $order, 'bill' => $bill, 'expected_total' => '36000'], null, 19),
            $this->op('bill.pay', ['order' => $order, 'bill' => $bill, 'shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => '36000', 'tendered_amount' => '40000']]], null, 18),
            $this->op('order.close', ['order' => $order], null, 18),
        ])->assertOk();
        $response->assertJsonPath('data.results.0.status', 'applied')
            ->assertJsonPath('data.results.0.reason', null)
            ->assertJsonPath('data.results.1.status', 'applied')
            ->assertJsonPath('data.results.2.status', 'applied')
            ->assertJsonPath('data.results.3.status', 'applied');

        // Never cooked: the line is given back (no restock is sent by a sync void; an unsent line returns by default)
        $line = OrderItem::where('client_line_id', $tea)->firstOrFail();
        $this->assertSame(KitchenItemStatus::VOID, $line->kitchen_status);
        $this->assertTrue($line->void_restock);
        $this->assertSame('Mehmon voz kechdi', $line->void_reason);
        $this->assertSame((float) $stock + 1, (float) \Illuminate\Support\Facades\DB::table('product_variants')->where('id', $this->tea->id)->value('stock'));
        $audit = AuditLog::where('action', 'pos.item_voided')->where('model_id', $model->id)->sole();
        $this->assertFalse($audit->payload_json['sent']);
        $this->assertTrue($audit->payload_json['restocked']);
        $this->assertArrayNotHasKey('restock_ignored', $audit->payload_json);
        // The cooked line is untouched, and the sale is paid and closed
        $this->assertSame(KitchenItemStatus::READY, OrderItem::where('client_line_id', $shashlik)->firstOrFail()->kitchen_status);
        $model->refresh();
        $this->assertSame(OrderStatus::DELIVERED, $model->status);
        $this->assertNotNull($model->closed_at);
        $this->assertSame('36000.00', (string) Payment::where('order_id', $model->id)->sole()->amount);
        $this->assertSame(0, $this->tillAs('GET', '/pos/sync/errors')->assertOk()->json('data.meta.total'));
    }

    /**
     * Found with it: the bill of a `ready`, unpaid order made offline (a takeaway paid at pickup whose number was
     * already "Tayyor" when the till lost the server) was rejected `order_closed` too, and the money taken was kept
     * only as `payment_unallocated` for the manager. Online such an order is billed and paid as ever.
     */
    public function test_a_ready_unpaid_order_is_billed_paid_and_closed_by_the_queue(): void
    {
        [$order, , , $model] = $this->readyUnpaidWithAnUnsentLine();
        $bill = (string) Str::uuid();

        $this->sync([
            $this->op('bill.create', ['order' => $order, 'bill' => $bill, 'expected_total' => '41000'], null, 19),
            $this->op('bill.pay', ['order' => $order, 'bill' => $bill, 'shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => '41000', 'tendered_amount' => '50000']]], null, 18),
            $this->op('order.close', ['order' => $order], null, 18),
        ])->assertOk()
            ->assertJsonPath('data.results.0.status', 'applied')
            ->assertJsonPath('data.results.1.status', 'applied')
            ->assertJsonPath('data.results.2.status', 'applied');

        $payment = Payment::where('order_id', $model->id)->sole();
        $this->assertNotNull($payment->bill_id);
        $this->assertSame('41000.00', (string) $payment->amount);
        $this->assertSame(OrderStatus::DELIVERED, $model->refresh()->status);
        $this->assertNotNull($model->closed_at);
        $this->assertEmpty($model->sync_flags ?? []);
    }

    public function test_a_cooked_line_of_a_ready_order_is_still_not_voided_offline_and_is_never_given_back(): void
    {
        [$order, $shashlik, , $model] = $this->readyUnpaidWithAnUnsentLine();
        $stock = \Illuminate\Support\Facades\DB::table('product_variants')->where('id', $this->shashlik->id)->value('stock');

        // The till itself refuses it offline (a manager's approval needs the server); a hand-made one is refused here
        $this->sync([$this->op('order.void', ['order' => $order, 'line' => $shashlik, 'reason' => 'Xato kiritildi', 'restock' => true])])->assertOk()
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.reason', 'line_sent');

        $line = OrderItem::where('client_line_id', $shashlik)->firstOrFail();
        $this->assertSame(KitchenItemStatus::READY, $line->kitchen_status);
        $this->assertNull($line->void_restock);
        $this->assertSame($stock, \Illuminate\Support\Facades\DB::table('product_variants')->where('id', $this->shashlik->id)->value('stock'));
        $this->assertSame(OrderStatus::READY, $model->refresh()->status);
        $errors = $this->tillAs('GET', '/pos/sync/errors')->assertOk();
        $this->assertSame(['order.void'], array_column($errors->json('data.errors'), 'type'));
        $this->assertSame(['line_sent'], array_column($errors->json('data.errors'), 'reason'));
    }

    public function test_a_ready_dine_in_order_still_takes_no_queued_void(): void
    {
        // The one dine-in order that is `ready` and not closed is a banquet's, opened again for its settlement
        // (BanquetSettlementService::reopenForSettlement writes exactly this): closed to line changes, online too
        $order = (string) Str::uuid();
        $tea = (string) Str::uuid();
        $this->sync([$this->op('order.open', ['order' => $order, 'local_number' => 'K1-002', 'channel' => 'pos_hall', 'guests_count' => 2, 'items' => [$this->line($this->tea, '1', null, $tea)]])])->assertOk();
        $model = Order::where('external_id', $order)->firstOrFail();
        $model->forceFill(['status' => OrderStatus::READY->value, 'closed_at' => null])->save();

        $this->sync([$this->op('order.void', ['order' => $order, 'line' => $tea])])->assertOk()
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.reason', 'order_closed');

        $this->assertFalse(OrderItem::where('client_line_id', $tea)->firstOrFail()->isVoid());
        $this->assertSame(['order_closed'], array_column($this->tillAs('GET', '/pos/sync/errors')->assertOk()->json('data.errors'), 'reason'));
    }

    public function test_a_paid_or_cancelled_order_still_rejects_the_queued_void_and_shows_it_in_the_sync_errors(): void
    {
        // Paid and closed while the till was away
        [$order, , $tea, $model] = $this->readyUnpaidWithAnUnsentLine();
        $bill = $this->tillAs('POST', "/pos/orders/{$model->uuid}/bills", ['version' => (int) $model->version, 'mode' => 'single'])->assertSuccessful()->json('data.bills.0');
        $this->tillAs('POST', "/pos/bills/{$bill['uuid']}/payments", ['shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => $bill['total']]]])->assertSuccessful();
        $this->assertNotNull($model->refresh()->closed_at);

        $this->sync([$this->op('order.void', ['order' => $order, 'line' => $tea])])->assertOk()
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.reason', 'order_closed');
        $this->assertFalse(OrderItem::where('client_line_id', $tea)->firstOrFail()->isVoid());
        $this->assertSame((string) $bill['total'], (string) Payment::where('order_id', $model->id)->sole()->amount);

        // Cancelled on the server while the till was away
        $other = (string) Str::uuid();
        $line = (string) Str::uuid();
        $this->sync([$this->op('order.open', ['order' => $other, 'local_number' => 'K1-003', 'channel' => 'pos_takeaway', 'items' => [$this->line($this->tea, '1', null, $line)]])])->assertOk();
        $cancelled = Order::where('external_id', $other)->firstOrFail();
        $approval = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'orders.cancel', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', "/pos/orders/{$cancelled->uuid}/cancel", ['version' => $cancelled->version, 'reason' => 'Mijoz ketdi', 'approval_token' => $approval])->assertOk();

        $this->sync([$this->op('order.void', ['order' => $other, 'line' => $line])])->assertOk()
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.reason', 'order_closed');

        $errors = $this->tillAs('GET', '/pos/sync/errors')->assertOk();
        $this->assertSame(2, $errors->json('data.meta.total'));
        $this->assertSame(['order_closed', 'order_closed'], array_column($errors->json('data.errors'), 'reason'));
    }

    public function test_every_other_queued_change_of_a_ready_order_is_still_refused(): void
    {
        [$order, , $tea] = $this->readyUnpaidWithAnUnsentLine();

        $this->sync([
            $this->op('order.round', ['order' => $order, 'items' => [$this->line($this->tea, '1')]]),
            $this->op('order.send', ['order' => $order, 'lines' => [$tea]]),
        ])->assertOk()
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.reason', 'order_closed')
            ->assertJsonPath('data.results.1.status', 'rejected')
            ->assertJsonPath('data.results.1.reason', 'order_closed');
    }

    public function test_in_enforce_an_unsigned_void_of_a_ready_order_is_still_refused_as_a_concession(): void
    {
        [$order, , $tea, $model] = $this->readyUnpaidWithAnUnsentLine();
        $this->store->forceFill(['pos_sync_enforce_signatures' => true])->save();

        $this->sync([$this->op('order.void', ['order' => $order, 'line' => $tea, 'reason' => 'Xato kiritildi'])])->assertOk()
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.reason', 'signature_invalid');
        $this->assertFalse(OrderItem::where('client_line_id', $tea)->firstOrFail()->isVoid());
        $this->assertSame(OrderStatus::READY, $model->refresh()->status);
    }
}
