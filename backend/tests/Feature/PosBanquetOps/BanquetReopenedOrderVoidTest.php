<?php

namespace Tests\Feature\PosBanquetOps;

use App\Domain\Pos\Banquet\BanquetEventStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave S (review R NIT a): the void of a line of a `ready`, unpaid order (PosReadyOrderVoidTest) is the counter
 * order's whose number waits on the board. A banquet event's order that BanquetSettlementService opened again for the
 * settlement's bill is `ready` and not closed too (a dine-in hall order), but it is not that case: its lines
 * are on bills already paid, and it stays closed to every line change, as it was before wave R (422 `order_closed`).
 * Its settlement bill is paid as before.
 */
class BanquetReopenedOrderVoidTest extends TestCase
{
    use PosBanquetOpsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBanquetOps();
        $this->openShift('100000');
    }

    public function test_a_banquet_order_reopened_for_its_settlement_takes_no_line_void(): void
    {
        $event = $this->pricedEvent(200, 150);
        [$deposit, $interim] = $this->rows($event)->all();
        $this->payRow($event, $deposit, ['tender' => 'cash'])->assertCreated();
        $this->payRow($event, $interim, ['tender' => 'card', 'card_type' => 'humo', 'transaction_id' => 'RRN-1'])->assertCreated();
        $this->pos('POST', "/banquets/{$event->uuid}/start")->assertOk();

        // The stuck state (BanquetSettlementIntegrityTest, C1): the drinks billed and paid straight on the event's order
        $line = $this->eventDayLine($event);
        $order = Order::findOrFail($event->refresh()->order_id);
        app(\App\Domain\Pos\Orders\PosChargesCalculator::class)->recalculate($order);
        $event->forceFill(['status' => BanquetEventStatus::CONFIRMED->value])->save();
        $drinks = $this->bill($order)->assertCreated()->json('data.bills.0');
        $this->pay($drinks['uuid'], [['tender' => 'cash', 'amount' => $drinks['total']]])->assertOk();
        $event->forceFill(['status' => BanquetEventStatus::IN_PROGRESS->value])->save();
        $this->assertNotNull($order->refresh()->closed_at);

        // Settle opens the order again: ready, not closed
        $bill = $this->pos('POST', "/banquets/{$event->uuid}/settle")->assertOk()->json('data.bill');
        $order->refresh();
        $this->assertSame(OrderStatus::READY, $order->status);
        $this->assertNull($order->closed_at);

        $this->pos('POST', "/orders/{$order->uuid}/items/{$line->id}/void", ['version' => (int) $order->version, 'reason' => 'Xato', 'restock' => false], $this->managerToken)
            ->assertStatus(422)->assertJsonPath('data.reason', 'order_closed');
        $this->assertFalse(OrderItem::findOrFail($line->id)->isVoid());

        // The settlement's bill is paid and the order closed, as ever
        $this->pay($bill['uuid'], [['tender' => 'cash', 'amount' => $bill['due_amount']]])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertNotNull($order->refresh()->closed_at);
    }
}
