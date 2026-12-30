<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosSettings;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * L review F2 (owner's rule: a closed shift and its day do not change): money given back on a later day, in part or in
 * full, and a cancel after it leave every report of the day of the sale as it was; the refund is the later day's, in
 * the channel revenue report too.
 */
class PosLateRefundClosedDayTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private const REPORTS = ['sales', 'top-products', 'branches', 'cancellations', 'day', 'hourly', 'profit', 'channel-revenue'];

    private PosShift $yesterday;

    private PosShift $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 08:00:00');
        $this->setUpPosBilling();
        // The channel revenue report needs the brands module
        $this->branch->forceFill(['pos_settings' => PosSettings::withFormat($this->branch->fresh()->pos_settings, FormatProfile::RESTORAN, ['multi_brand' => true])])->save();
        $this->yesterday = $this->openShift('100000');
    }

    private function sold(string $mode = 'single', array $extra = []): Order
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']], ['business_date' => '2026-12-14']);
        // The kitchen got them; a paper kitchen never bumps
        OrderItem::where('order_id', $order->id)->update(['kitchen_status' => 'sent', 'sent_at' => now(), 'fire_mode' => 'now']);
        $first = $this->bill($order, $mode, $extra)->json('data.bills.0');
        $this->pay((string) $first['uuid'], [['tender' => 'cash', 'amount' => $first['total']]])->assertOk()->assertJsonPath('data.bill.status', 'paid');

        return $order->refresh();
    }

    private function nextDay(): void
    {
        $this->posAs($this->manager, 'POST', "/shifts/{$this->yesterday->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $this->travelTo('2026-12-15 08:00:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->today = $this->openShift('500000');
    }

    private function refund(string $amount): TestResponse
    {
        return $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => Payment::firstOrFail()->uuid, 'amount' => $amount, 'reason' => 'Taom sifatsiz', 'shift_uuid' => ($this->today ?? $this->yesterday)->uuid])->assertCreated();
    }

    private function cancel(Order $order): TestResponse
    {
        return $this->posAs($this->manager, 'POST', "/orders/{$order->uuid}/cancel", ['version' => (int) $order->refresh()->version, 'reason' => 'Mijoz qaytardi']);
    }

    private function report(string $name, string $day): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        // The reports are kept for a minute: the clock stands still here, and an answer kept would compare with itself
        \Illuminate\Support\Facades\Cache::flush();
        $query = $name === 'day' ? "date={$day}&branch_id={$this->branch->id}" : "from={$day}&to={$day}";

        return Arr::except((array) $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/owner/reports/{$name}?{$query}")->assertOk()->json('data'), ['generated_at', 'as_of']);
    }

    private function reports(string $day = '2026-12-14'): array
    {
        return Arr::dot(array_combine(self::REPORTS, array_map(fn (string $name) => $this->report($name, $day), self::REPORTS)));
    }

    public function test_a_full_late_refund_leaves_the_day_of_the_sale_and_the_order_is_not_cancelled(): void
    {
        $order = $this->sold();
        $this->nextDay();
        $was = $this->reports();
        $this->assertSame('130000.00', $was['channel-revenue.totals.gross']);

        $this->refund('130000');
        $this->assertSame($was, $this->reports());
        $this->posAs($this->cashier, 'GET', "/orders/{$order->uuid}/bills")->assertOk()->assertJsonPath('data.order.payment_status', 'refunded')->assertJsonPath('data.order.cancel_after_refund', false);

        $this->cancel($order)->assertStatus(409)->assertJsonPath('data.reason', 'sale_shift_closed');
        $this->assertSame('delivered', $order->refresh()->status->value);
        $this->assertSame($was, $this->reports());
    }

    public function test_the_channel_report_takes_a_late_refund_off_the_day_the_money_went_back(): void
    {
        $this->sold();
        $this->nextDay();
        $was = $this->report('channel-revenue', '2026-12-14');
        $this->refund('50000');

        $this->assertSame($was, $this->report('channel-revenue', '2026-12-14'));
        $today = $this->report('channel-revenue', '2026-12-15');
        $row = ['orders' => 0, 'gross' => '0.00', 'discounts' => '0.00', 'refunds' => '50000.00', 'commission' => '0.00', 'net' => '-50000.00'];
        $this->assertSame($row, $today['totals']);
        $this->assertSame($row, Arr::only($today['rows'][0], array_keys($row)));
        $this->assertSame($this->report('day', '2026-12-15')['refunds']['amount'], $today['totals']['refunds']);
        // A third day has nothing, both days together the sale less the refund
        $this->assertSame([], $this->report('channel-revenue', '2026-12-16')['rows']);
        $both = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/reports/channel-revenue?from=2026-12-14&to=2026-12-15')->assertOk()->json('data.totals');
        $this->assertSame([1, '130000.00', '50000.00'], [$both['orders'], $both['gross'], $both['refunds']]);
    }

    public function test_within_the_open_shift_the_order_is_cancelled_as_before(): void
    {
        $order = $this->sold();
        $this->refund('130000');
        $this->assertSame('130000.00', $this->report('channel-revenue', '2026-12-14')['totals']['refunds']);
        $this->posAs($this->cashier, 'GET', "/orders/{$order->uuid}/bills")->assertOk()->assertJsonPath('data.order.cancel_after_refund', true);
        $this->cancel($order)->assertOk();
        $this->assertSame('canceled', $order->refresh()->status->value);
        $this->assertSame([], $this->report('channel-revenue', '2026-12-14')['rows']);
    }

    /**
     * The money of the reports: without the count of orders by their status now (it was open, it is cancelled) and what the
     * cancelled ones were worth (`lost_revenue`).
     */
    private static function money(array $rows): array
    {
        return array_filter($rows, fn (string $key) => !preg_match('/^(sales|cancellations|branches)\./', $key) || preg_match('/(?<!lost_)revenue|amount|average/', $key), ARRAY_FILTER_USE_KEY);
    }

    /** A table still open from yesterday, half of it paid then: it can be cancelled (it must be freed), the day stays. */
    public function test_an_open_order_half_paid_on_the_closed_day_is_cancelled_and_that_day_stays(): void
    {
        $order = $this->sold('equal', ['parts' => 2]);
        $this->nextDay();
        $was = $this->reports();
        $this->refund((string) Payment::firstOrFail()->amount);
        $this->cancel($order)->assertOk();
        $this->assertSame('canceled', $order->refresh()->status->value);
        $this->assertSame(self::money($was), self::money($this->reports()));
    }

    /**
     * A part taken on the closed day and given back on the open bill (that day or the next) sold nothing there: the bill is
     * sold and given back today, so the order is cancelled, and the closed day stays as it was.
     */
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    public function test_a_part_reversed_on_the_open_bill_does_not_make_the_sale_the_closed_days(bool $reversedToday): void
    {
        [$order, $bill] = $this->partTaken();
        if ($reversedToday) {
            $this->nextDay();
        }
        // A second part first, so the bill is not left empty (it would be voided)
        $this->pay($bill, [['tender' => 'card', 'amount' => '10000', 'card_type' => 'humo', 'transaction_id' => 'RRN1']])->assertOk();
        if (!$reversedToday) {
            // Both of the closed day go back; the bill is made anew on the next
            $this->giveBack($order, '10000');
        }
        $this->giveBack($order, '30000');
        if (!$reversedToday) {
            $this->nextDay();
            $bill = (string) $this->bill($order->refresh())->assertCreated()->json('data.bills.0.uuid');
        }
        $was = $this->reports();
        $this->pay($bill, [['tender' => 'cash', 'amount' => $reversedToday ? '120000' : '130000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        foreach (Payment::where('order_id', $order->id)->where('status', 'paid')->orderBy('id')->pluck('amount') as $amount) {
            $this->giveBack($order, (string) $amount);
        }
        $this->assertSame('refunded', $order->refresh()->payment_status->value);
        $this->posAs($this->cashier, 'GET', "/orders/{$order->uuid}/bills")->assertOk()->assertJsonPath('data.order.cancel_after_refund', true);

        $this->cancel($order)->assertOk();
        $this->assertSame('canceled', $order->refresh()->status->value);
        $this->assertSame(self::money($was), self::money($this->reports()));
    }

    /** The same with the sale's own money of the closed day: a part that stood when the bill was paid keeps the order there. */
    public function test_a_part_of_the_closed_day_that_stood_in_the_sale_still_refuses_the_cancel(): void
    {
        [$order, $bill] = $this->partTaken();
        $this->pay($bill, [['tender' => 'cash', 'amount' => '10000']])->assertOk();
        $this->giveBack($order, '10000');
        $this->nextDay();
        $this->pay($bill, [['tender' => 'cash', 'amount' => '100000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->giveBack($order, '30000');
        $this->giveBack($order, '100000');

        $this->posAs($this->cashier, 'GET', "/orders/{$order->uuid}/bills")->assertOk()->assertJsonPath('data.order.cancel_after_refund', false);
        $this->cancel($order)->assertStatus(409)->assertJsonPath('data.reason', 'sale_shift_closed');
    }

    /**
     * A bill of 130 000, 30 000 of it taken in cash on the first day.
     *
     * @return array{0: Order, 1: string}
     */
    private function partTaken(): array
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']], ['business_date' => '2026-12-14']);
        OrderItem::where('order_id', $order->id)->update(['kitchen_status' => 'sent', 'sent_at' => now(), 'fire_mode' => 'now']);
        $bill = (string) $this->bill($order)->json('data.bills.0.uuid');
        $this->pay($bill, [['tender' => 'cash', 'amount' => '30000']])->assertOk()->assertJsonPath('data.bill.status', 'open');

        return [$order, $bill];
    }

    /** The order's payment of this amount, given back whole on the shift open now. */
    private function giveBack(Order $order, string $amount): void
    {
        $payment = Payment::where('order_id', $order->id)->where('amount', $amount)->where('status', 'paid')->firstOrFail();
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount, 'reason' => 'Xato', 'shift_uuid' => ($this->today ?? $this->yesterday)->uuid])->assertCreated();
    }

    /**
     * Where this meets review E: an online pickup paid at the till on the closed day, given back whole on the next one
     * (its bill is reopened: OrderBill::$reopened_at), then cancelled, or paid again and handed over. The closed day keeps
     * the sale once, by the bill; the next day has the refund, or, paid again, neither a refund nor a second sale.
     */
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_an_online_pickup_given_back_the_next_day_counts_once_in_every_report(bool $paidAgain): void
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']], ['channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending', 'status' => 'preparing']);
        $take = function () use ($order): void {
            $bill = $this->bill($order->refresh())->assertCreated()->json('data.bills.0');
            $this->pay((string) $bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        };
        $to = fn (string $status) => app(\App\Services\Order\OrderStatusService::class)->transition($order->refresh(), \App\Enums\OrderStatus::from($status), $this->manager, $status === 'canceled' ? ['cancel_reason' => 'other'] : []);
        $take();
        $this->nextDay();
        // The reports of what the shifts took (the others count the orders placed that day by their status now)
        $taken = fn (string $day) => Arr::dot(['day' => $this->report('day', $day), 'hourly' => $this->report('hourly', $day), 'profit' => $this->report('profit', $day)]);
        $was = $taken('2026-12-14');
        $this->assertSame('130000.00', $was['profit.totals.revenue']);

        $this->refund('130000');
        $this->assertSame($was, $taken('2026-12-14'));
        $refunded = $this->report('profit', '2026-12-15')['refunds'];
        $this->assertSame([1, '130000.00', '130000.00'], [$refunded['count'], $refunded['amount'], $refunded['earlier']['amount']]);
        if ($paidAgain) {
            $take();
            $to('ready');
            $to('delivered');
        } else {
            $to('canceled');
        }

        $this->assertSame($was, $taken('2026-12-14'));
        $profit = $this->report('profit', '2026-12-15');
        $this->assertSame(['0.00', $paidAgain ? '0.00' : '130000.00'], [$profit['totals']['revenue'], $profit['refunds']['amount']]);
        $this->assertSame([], $this->report('day', '2026-12-15')['top_products']);
        $this->assertSame([], $this->report('top-products', '2026-12-15')['products'] ?? $this->report('top-products', '2026-12-15'));
        // Placed on the first day: the channel report has it there, once, and no refund of money the store has again
        $both = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/reports/channel-revenue?from=2026-12-14&to=2026-12-15')->assertOk()->json('data.totals');
        $this->assertSame($paidAgain ? [1, '130000.00', '0.00'] : [0, '0.00', '0.00'], [$both['orders'], $both['gross'], $both['refunds']]);
        $this->assertSame([], $this->report('channel-revenue', '2026-12-15')['rows']);
    }

    /** Given back on the second day and paid again on the third: neither closed day moves, the three together have one sale. */
    public function test_an_online_pickup_paid_again_a_day_after_its_refund_leaves_both_closed_days(): void
    {
        $order = $this->posOrder([['Osh', '1', '130000']], ['channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending', 'status' => 'preparing']);
        $take = function () use ($order): void {
            $bill = $this->bill($order->refresh())->assertCreated()->json('data.bills.0');
            $this->pay((string) $bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->assertOk();
        };
        $take();
        $this->nextDay();
        $this->refund('130000');
        $this->posAs($this->manager, 'POST', "/shifts/{$this->today->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $this->travelTo('2026-12-16 08:00:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->openShift('500000');
        $was = [$this->reports(), $this->reports('2026-12-15')];
        $this->assertSame('130000.00', $was[1]['profit.refunds.amount']);

        $take();

        $this->assertSame($was, [$this->reports(), $this->reports('2026-12-15')]);
        $all = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/reports/profit?from=2026-12-14&to=2026-12-16')->assertOk()->json('data');
        $this->assertSame(['130000.00', '0.00'], [$all['totals']['revenue'], $all['refunds']['amount']]);
    }
}
