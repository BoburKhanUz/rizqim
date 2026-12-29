<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Billing\BillFiscalizer;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ServiceFeeSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review LR F1: the guests split the bill by dishes, one part is paid, and what nobody paid for goes to another table
 * or is taken off. Everything left is paid, but the order stayed open with a bill that could be neither paid
 * (`order_changed`), made again (`nothing_to_bill`), closed (`order_not_settled`) nor cancelled (`has_payments`), its
 * table busy. It ends now as any paid order does.
 */
class PosPaidPartEndsTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private Order $order;

    private OrderItem $osh;

    private OrderItem $tea;

    /** @var list<array<string, mixed>> */
    private array $bills;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
        $this->openShift();
    }

    /** Osh on the first bill, the tea on the second; the first is paid. */
    private function half(array $attributes = [], bool $salad = false): void
    {
        $this->order = $this->posOrder([['Osh', '1', '120000'], ['Choy', '2', '10000'], ...($salad ? [['Salat', '1', '25000']] : [])], $attributes);
        OrderItem::where('order_id', $this->order->id)->update(['kitchen_status' => 'sent', 'sent_at' => now(), 'fire_mode' => 'now']);
        [$this->osh, $this->tea, $third] = [...OrderItem::where('order_id', $this->order->id)->orderBy('id')->get()->all(), null];
        $this->bills = $this->bill($this->order, 'items', ['bills' => [
            ['items' => [['order_item_id' => $this->osh->id, 'quantity' => '1']]],
            ['items' => [['order_item_id' => $this->tea->id, 'quantity' => '2'], ...($third ? [['order_item_id' => $third->id, 'quantity' => '1']] : [])]],
        ]])->assertSuccessful()->json('data.bills');
        $this->pay((string) $this->bills[0]['uuid'], [['tender' => 'cash', 'amount' => $this->bills[0]['total']]])->assertOk();
        $this->assertNull($this->order->refresh()->closed_at);
    }

    private function moveTea(array $extra = []): \Illuminate\Testing\TestResponse
    {
        $to = $this->posOrder([['Non', '1', '4000']]);

        return $this->posAs($this->manager, 'POST', "/orders/{$this->order->uuid}/items/{$this->tea->id}/move", $extra + ['version' => (int) $this->order->refresh()->version, 'to_order_uuid' => $to->uuid]);
    }

    private function voidTea(): \Illuminate\Testing\TestResponse
    {
        return $this->posAs($this->manager, 'POST', "/orders/{$this->order->uuid}/items/{$this->tea->id}/void", ['version' => (int) $this->order->refresh()->version, 'reason' => 'Mehmon voz kechdi']);
    }

    private function assertEndedAsPaid(string $total): void
    {
        $order = $this->order->refresh();
        $this->assertSame([OrderStatus::DELIVERED, PaymentStatus::PAID, $total], [$order->status, $order->payment_status, $order->total_price]);
        $this->assertNotNull($order->closed_at);
        $this->assertSame(['paid', 'void'], OrderBill::where('order_id', $order->id)->orderBy('id')->get()->map(fn (OrderBill $bill) => $bill->status->value)->all());
        // What an ordinary closing does: off the kitchen's screen, one line in the journal, one sale in the reports
        $this->assertSame('ready', $this->osh->refresh()->kitchen_status->value);
        $this->assertSame(1, AuditLog::where('action', 'pos.order_closed')->where('model_id', $order->id)->count());
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $day = now('Asia/Tashkent')->toDateString();
        $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/owner/reports/sales?from={$day}&to={$day}")->assertOk()
            ->assertJsonPath('data.summary.delivered_count', 1)->assertJsonPath('data.summary.revenue', $total);
    }

    public function test_the_order_ends_when_its_last_unpaid_dish_is_moved_away(): void
    {
        $this->half();

        $data = $this->moveTea()->assertOk()->json('data');

        $this->assertSame([true, 'delivered'], [$data['source_closed'], $data['source']['status']]);
        $this->assertSame((int) $this->order->refresh()->version, $data['source']['version']);
        $this->assertSame('14000.00', $data['target']['subtotal']);
        $this->assertSame('sent', $this->tea->refresh()->kitchen_status->value);
        $this->assertEndedAsPaid('120000.00');
    }

    public function test_the_order_ends_when_its_last_unpaid_dish_is_voided(): void
    {
        $this->half();

        $this->voidTea()->assertOk()->assertJsonPath('data.status', 'delivered');

        $this->assertEndedAsPaid('120000.00');
        // An older till presses "Buyurtmani yopish" all the same
        $this->pos('POST', "/orders/{$this->order->uuid}/close")->assertOk();
    }

    public function test_it_stays_open_while_something_is_still_to_be_paid(): void
    {
        $this->half([], true);

        $this->moveTea()->assertOk()->assertJsonPath('data.source_closed', false);

        $this->assertNull($this->order->refresh()->closed_at);
        $this->assertSame('25000.00', $this->bill($this->order)->assertCreated()->json('data.bills.1.total'));
    }

    public function test_a_receipt_still_awaited_closes_it_when_it_comes(): void
    {
        $this->fiscal->mode = 'pending';
        $this->half();

        $this->voidTea()->assertOk();
        $this->assertNull($this->order->refresh()->closed_at);
        $this->assertSame('void', OrderBill::where('uuid', $this->bills[1]['uuid'])->sole()->status->value);

        $this->fiscal->mode = 'issued';
        app(BillFiscalizer::class)->issue(OrderBill::where('uuid', $this->bills[0]['uuid'])->sole());
        $this->assertEndedAsPaid('120000.00');
    }

    public function test_an_order_whose_money_all_went_back_is_not_called_paid(): void
    {
        $this->half();
        $shift = \App\Models\PosShift::sole();
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => Payment::sole()->uuid, 'amount' => '120000', 'reason' => 'Taom sifatsiz', 'shift_uuid' => $shift->uuid])->assertCreated();

        $this->voidTea()->assertOk();

        $this->assertNull($this->order->refresh()->closed_at);
        $this->posAs($this->manager, 'POST', "/orders/{$this->order->uuid}/cancel", ['version' => (int) $this->order->version, 'reason' => 'Ketishdi'])->assertOk();
    }

    public function test_the_percent_charge_goes_with_the_dish_and_a_fee_of_the_table_is_still_owed(): void
    {
        $fee = ServiceFeeSetting::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'service_charge_percent' => '10', 'place_fee_amount' => '0', 'place_fee_mode' => 'per_person']);
        $this->half(['service_charge_percent' => '10', 'service_charge_amount' => '13000']);
        $this->assertSame('132000.00', $this->bills[0]['total']);
        $this->voidTea()->assertOk();
        $this->assertEndedAsPaid('132000.00');

        // The place fee of four guests does not shrink with the dish: the other half's share of it is still to be paid
        $fee->forceFill(['service_charge_percent' => '0', 'place_fee_amount' => '3250'])->save();
        $this->half(['place_fee_amount' => '13000']);
        $this->voidTea()->assertOk()->assertJsonPath('data.status', 'accepted');
        $rest = $this->bill($this->order)->assertCreated()->json('data.bills.1');
        $this->assertSame('1000.00', $rest['total']);
        $this->pay((string) $rest['uuid'], [['tender' => 'cash', 'amount' => '1000']])->assertOk();
        $this->assertNotNull($this->order->refresh()->closed_at);
    }
}
