<?php

namespace Tests\Feature\Courier;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave K0 (docs/PHASE7_PLAN.md 4 "Yetkazib bo'lmasa", 6): the three reasons of a delivery that failed at the door
 * (`delivery_failed_absent`, `_refused`, `_address`). The food left the kitchen and does not come back: the stock is
 * not restored, the cancellation records what was wasted, no commission is booked. Only for a delivery order that is
 * on its way, only in a store with the `courier_app` flag; the lists staff choose a reason from do not carry them.
 */
class HooksDeliveryFailedCancelTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
    }

    private function onTheWay(array $attributes = []): Order
    {
        return $this->deliveryOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id] + $attributes);
    }

    private function cancel(Order $order, CancelReason|string $reason, ?\App\Models\User $actor = null)
    {
        return $this->statuses()->transition($order, OrderStatus::CANCELED, $actor ?? $this->manager, ['cancel_reason' => $reason, 'cancel_note' => 'Eshikni ochmadi']);
    }

    public function test_the_three_reasons_exist_with_labels_and_restore_no_stock(): void
    {
        $failures = [CancelReason::DELIVERY_FAILED_ABSENT, CancelReason::DELIVERY_FAILED_REFUSED, CancelReason::DELIVERY_FAILED_ADDRESS];

        $this->assertSame(['delivery_failed_absent', 'delivery_failed_refused', 'delivery_failed_address'], array_map(fn (CancelReason $reason) => $reason->value, $failures));
        $this->assertSame($failures, CancelReason::deliveryFailures());
        foreach (CancelReason::cases() as $reason) {
            $this->assertNotSame('', $reason->label());
            $this->assertNotSame('', $reason->customerLabel());
            $this->assertSame(!in_array($reason, $failures, true), $reason->restocks(), $reason->value);
            $this->assertSame(in_array($reason, $failures, true), $reason->isDeliveryFailure(), $reason->value);
        }
    }

    public function test_the_lists_staff_choose_from_are_as_before(): void
    {
        // Flag off = no change: the Telegram cancel buttons, the panels and the request rules read these lists
        $before = ['customer_request', 'no_show', 'out_of_stock', 'store_closed', 'courier_unavailable', 'other'];

        $this->assertSame($before, CancelReason::staffValues());
        $this->assertSame($before, array_keys(CancelReason::staffOptions()));
        $this->assertSame(['customer_request', 'out_of_stock', 'store_closed', 'courier_unavailable', 'other'], array_keys(CancelReason::staffOptionsFor('delivery', OrderStatus::ON_THE_WAY)));
    }

    public function test_a_failed_delivery_restores_no_stock_books_no_commission_and_records_the_waste(): void
    {
        $this->courierApp(true);
        $order = $this->onTheWay();
        $ledger = [StoreTransaction::count(), StoreWalletTransaction::count()];

        $result = $this->cancel($order, CancelReason::DELIVERY_FAILED_ABSENT);

        $order->refresh();
        $this->assertTrue($result->changed);
        $this->assertSame(OrderStatus::CANCELED, $order->status);
        $this->assertSame(CancelReason::DELIVERY_FAILED_ABSENT, $order->cancel_reason);
        // The two burgers are gone: 8 stays 8
        $this->assertSame(8.0, (float) $this->variant->fresh()->stock);
        // No commission, no settlement
        $this->assertSame($ledger, [StoreTransaction::count(), StoreWalletTransaction::count()]);

        $history = OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->first();
        $this->assertStringContainsString('qoldiqqa qaytarilmadi', (string) $history->notes);
        $log = AuditLog::where('action', 'order.cancelled')->where('model_id', $order->id)->sole();
        $this->assertSame('delivery_failed_absent', $log->payload_json['reason']);
        $this->assertTrue($log->payload_json['no_restock']);
        $this->assertSame([['product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2]], $log->payload_json['wasted_items']);
    }

    public function test_every_other_reason_restores_the_stock_as_before(): void
    {
        $this->courierApp(true);
        $order = $this->onTheWay();

        $this->cancel($order, CancelReason::OTHER);

        $this->assertSame(10.0, (float) $this->variant->fresh()->stock);
        $log = AuditLog::where('action', 'order.cancelled')->where('model_id', $order->id)->sole();
        $this->assertArrayNotHasKey('no_restock', $log->payload_json);
        $this->assertArrayNotHasKey('wasted_items', $log->payload_json);
    }

    public function test_with_the_flag_off_the_reasons_are_refused(): void
    {
        $order = $this->onTheWay();

        foreach (CancelReason::deliveryFailures() as $reason) {
            try {
                $this->cancel($order, $reason);
                $this->fail("{$reason->value} was accepted with the flag off.");
            } catch (OrderTransitionException $e) {
                $this->assertSame(422, $e->status);
                $this->assertSame('reason', $e->reason);
            }
        }

        $this->assertSame(OrderStatus::ON_THE_WAY, $order->refresh()->status);
        $this->assertSame(8.0, (float) $this->variant->fresh()->stock);
    }

    public function test_only_a_delivery_order_on_its_way_fails_at_the_door(): void
    {
        $this->courierApp(true);
        $refused = [
            // Not picked up yet: the food is still in the kitchen
            $this->deliveryOrder(OrderStatus::COURIER_ASSIGNED, ['courier_id' => $this->courier->id]),
            $this->deliveryOrder(OrderStatus::READY),
            $this->deliveryOrder(OrderStatus::PREPARING, ['order_type' => 'pickup']),
        ];

        foreach ($refused as $order) {
            try {
                $this->cancel($order, CancelReason::DELIVERY_FAILED_REFUSED);
                $this->fail("Accepted for an order in {$order->status->value}.");
            } catch (OrderTransitionException $e) {
                $this->assertSame(422, $e->status);
                $this->assertSame('reason', $e->reason);
            }
            $this->assertNotSame(OrderStatus::CANCELED, $order->refresh()->status);
        }

        $legacy = $this->deliveryOrder(OrderStatus::DELIVERY, ['courier_id' => $this->courier->id]);
        $this->cancel($legacy, CancelReason::DELIVERY_FAILED_ADDRESS);
        $this->assertSame(OrderStatus::CANCELED, $legacy->refresh()->status);
    }

    public function test_the_order_endpoints_do_not_take_the_reasons_whatever_the_flag(): void
    {
        foreach ([false, true] as $flag) {
            $this->courierApp($flag);
            $order = $this->onTheWay();

            $this->setStatus($order, $this->manager, 'canceled', ['reason' => 'delivery_failed_absent'])->assertStatus(422);
            $this->actingAs($this->manager, 'sanctum')
                ->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'canceled', 'reason' => 'delivery_failed_absent'])
                ->assertStatus(422);

            $this->assertSame(OrderStatus::ON_THE_WAY, $order->refresh()->status);
        }
    }

    public function test_the_flag_of_another_store_does_not_open_the_reasons(): void
    {
        $this->courierApp(true, $this->makeStore('Other Store'));
        $order = $this->onTheWay();

        $this->expectException(OrderTransitionException::class);
        $this->cancel($order, CancelReason::DELIVERY_FAILED_ABSENT);
    }

    public function test_a_courier_cannot_cancel_with_them(): void
    {
        $this->courierApp(true);
        $order = $this->onTheWay();

        try {
            $this->cancel($order, CancelReason::DELIVERY_FAILED_ABSENT, $this->courier);
            $this->fail('A courier cancelled the order.');
        } catch (OrderTransitionException $e) {
            $this->assertSame(403, $e->status);
        }
    }

    // ---- review of K0-S: money, batches, voided lines, the ingredient ledger --------------------------------------

    public function test_a_failed_delivery_paid_with_keshbek_gives_the_whole_keshbek_back(): void
    {
        // As any cancellation (docs/API.md 9.2): the customer gets the money back, the food and the trip are the loss
        $this->courierApp(true);
        $customer = $this->makeCustomer(200000);
        $order = $this->checkout($customer, 2, 'keshbek');
        $paid = (float) $order->total_price;
        $this->assertSame(200000.0 - $paid, (float) $customer->fresh()->balance);
        $stock = (float) $this->variant->fresh()->stock;
        $order->forceFill(['order_type' => 'delivery', 'status' => OrderStatus::ON_THE_WAY, 'courier_id' => $this->courier->id])->save();

        $result = $this->cancel($order, CancelReason::DELIVERY_FAILED_REFUSED);

        $this->assertFalse($result->manualRefundRequired);
        $this->assertSame(200000.0, (float) $customer->fresh()->balance);
        $this->assertSame($stock, (float) $this->variant->fresh()->stock);
        // Once: a repeat gives nothing more
        $this->assertFalse($this->cancel($order, CancelReason::DELIVERY_FAILED_REFUSED)->changed);
        $this->assertSame(200000.0, (float) $customer->fresh()->balance);
    }

    public function test_a_failed_delivery_paid_through_paylov_is_refunded_through_paylov(): void
    {
        $this->courierApp(true);
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\RefundPaylovPayment::class]);
        $order = $this->payThroughPaylov($this->onTheWay());

        $result = $this->cancel($order, CancelReason::DELIVERY_FAILED_ABSENT);

        $payment = \App\Models\Payment::where('order_id', $order->id)->sole();
        $this->assertFalse($result->manualRefundRequired);
        $this->assertSame(\App\Services\Payment\Paylov\PaylovPayments::REFUND_REQUESTED, $payment->payload['paylov']['refund']['status']);
        $this->assertArrayNotHasKey('manual_refund_required', $payment->payload);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\RefundPaylovPayment::class, 1);
        $this->assertSame(8.0, (float) $this->variant->fresh()->stock);
    }

    public function test_a_failed_delivery_paid_through_another_provider_is_flagged_for_a_manual_refund(): void
    {
        $this->courierApp(true);
        $order = $this->onTheWay();
        $order->forceFill(['payment_method' => 'click', 'payment_status' => 'paid'])->save();
        $payment = \App\Models\Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'click', 'amount' => $order->total_price, 'status' => 'paid', 'paid_at' => now()]);

        $result = $this->cancel($order, CancelReason::DELIVERY_FAILED_ADDRESS);

        $this->assertTrue($result->manualRefundRequired);
        $this->assertTrue($payment->fresh()->payload['manual_refund_required']);
        $this->assertStringContainsString("qo'lda qaytarilishi kerak", (string) OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->value('notes'));
        $this->assertSame(8.0, (float) $this->variant->fresh()->stock);
    }

    public function test_a_batch_portion_is_not_given_back_either_and_a_voided_line_is_no_waste(): void
    {
        $this->courierApp(true);
        $kazan = fn () => \App\Models\MenuBatch::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $this->product->id,
            'quantity_produced' => '10', 'quantity_left' => '7', 'started_at' => now(),
        ]);
        $withLines = function (\App\Models\MenuBatch $batch): Order {
            $order = $this->onTheWay();
            // Two portions of the kazan, and a line voided at the till (given back or written off there already)
            \App\Models\OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Osh', 'quantity' => 2,
                'unit_price' => 30000, 'total_price' => 60000, 'batch_id' => $batch->id, 'batch_quantity' => 2, 'kitchen_status' => 'ready']);
            \App\Models\OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Choy', 'quantity' => 3,
                'unit_price' => 5000, 'total_price' => 15000, 'stock_taken' => 3, 'kitchen_status' => 'void']);

            return $order;
        };

        $failedBatch = $kazan();
        $failed = $withLines($failedBatch);
        $this->cancel($failed, CancelReason::DELIVERY_FAILED_ABSENT);

        $this->assertSame(7.0, (float) $failedBatch->fresh()->quantity_left);
        $this->assertSame(8.0, (float) $this->variant->fresh()->stock);
        $log = AuditLog::where('action', 'order.cancelled')->where('model_id', $failed->id)->sole();
        $this->assertSame(['Cheeseburger', 'Osh'], array_column($log->payload_json['wasted_items'], 'product_name'));
        $note = (string) OrderStatusHistory::where('order_id', $failed->id)->orderByDesc('id')->value('notes');
        $this->assertStringContainsString('Osh × 2', $note);
        $this->assertStringNotContainsString('Choy', $note);

        // The same order cancelled for another reason gives both back (the voided line neither way)
        $this->cancel($withLines($failedBatch), CancelReason::OTHER);
        $this->assertSame(9.0, (float) $failedBatch->fresh()->quantity_left);
        $this->assertSame(10.0, (float) $this->variant->fresh()->stock);
    }

    public function test_the_cancellation_posts_nothing_to_the_ingredient_ledger(): void
    {
        // The move writes the waste to the status history and the audit record only: the ingredient ledger is written
        // later, by the sweep (K2-S6: Tests\Feature\Stock\Sweep\WastedDeliverySweepTest)
        $this->courierApp(true);
        $order = $this->onTheWay();
        $before = [\App\Models\StockMovement::count(), \App\Models\StockWriteoff::count()];

        $this->cancel($order, CancelReason::DELIVERY_FAILED_ABSENT);

        $this->assertSame($before, [\App\Models\StockMovement::count(), \App\Models\StockWriteoff::count()]);
    }
}
