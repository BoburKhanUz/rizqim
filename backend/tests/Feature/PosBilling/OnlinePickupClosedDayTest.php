<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\StaffPay\StaffPayMetrics;
use App\Enums\OrderStatus;
use App\Enums\StockMovementKind;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Services\Order\OrderStatusService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * Review G (G1-G3): an online pickup paid at the till, whole or in halves, whose money goes back, is taken again or whose
 * order is cancelled on a later day. A closed day keeps in every report what it said, and over all the days every part of
 * the order is sold once and given back once: the reports make the money that is really in the store.
 */
class OnlinePickupClosedDayTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    private PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        // The channel revenue report needs the brands module
        $this->branch->forceFill(['pos_settings' => PosSettings::withFormat($this->branch->fresh()->pos_settings, FormatProfile::RESTORAN, ['multi_brand' => true])])->save();
        $this->at('2026-12-14 12:05:00');
        $this->shift = $this->openShift('1000000');
    }

    /** Two cheeseburgers (106 000, costed 34 000) and 1.5 kg of osh (120 000, no recipe): 226 000. */
    private function pickup(): Order
    {
        $order = $this->orderWithItems(OrderStatus::PREPARING, [
            'channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'total_price' => '226000', 'subtotal' => '226000', 'commission_amount' => '22600', 'commission_rate' => '10',
        ]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '226000', 'status' => 'pending']);

        return $order->refresh();
    }

    private function take(string $bill): Payment
    {
        $this->travel(1)->minutes();
        $this->pay($bill, [['tender' => 'cash', 'amount' => (string) (int) OrderBill::where('uuid', $bill)->value('total')]])->assertOk()->assertJsonPath('data.bill.status', 'paid');

        return Payment::where('bill_id', OrderBill::where('uuid', $bill)->value('id'))->firstOrFail();
    }

    private function giveBack(Payment $payment): void
    {
        $this->travel(1)->minutes();
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => (string) (int) $payment->amount, 'reason' => "To'lov turi xato", 'shift_uuid' => $this->shift->uuid])->assertCreated();
    }

    private function cancel(Order $order): void
    {
        $this->travel(1)->minutes();
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'other']);
    }

    private function nextDay(string $morning): void
    {
        $this->posAs($this->manager, 'POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $this->at("{$morning} 07:00:00");
        $this->app['auth']->forgetGuards();
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->shift = $this->openShift('1000000');
    }

    private function report(string $name, string $from, ?string $to = null): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        // An answer kept for a minute would be compared with itself
        Cache::flush();
        $query = $name === 'day' ? "date={$from}&branch_id={$this->branch->id}" : "from={$from}&to=" . ($to ?? $from);

        return Arr::except((array) $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/owner/reports/{$name}?{$query}")->assertOk()->json('data'), ['generated_at', 'as_of']);
    }

    /**
     * Every report of a day, flat: the owner's, the workbook, the cashier's sales the pay is counted from, the shifts' Z.
     *
     * @return array<string, mixed>
     */
    private function books(string $day): array
    {
        $books = array_combine($names = ['day', 'hourly', 'profit', 'channel-revenue', 'top-products', 'sales', 'branches'], array_map(fn (string $name) => $this->report($name, $day), $names));
        $books['profit-by-day'] = $this->report('profit', $day . '&group_by=day', $day);
        $books['export'] = Arr::except(app(AccountingExport::class)->build($this->store->refresh(), null, $day, $day, true), ['generated_at']);
        $books['pay'] = array_map(fn (array $of) => ['sales' => $of['sales']->toString(), 'service' => $of['service_charge']->toString(), 'bills' => $of['bills']],
            app(StaffPayMetrics::class)->collect($this->branch, $day, $day)['days'][$this->cashier->id] ?? []);
        foreach (PosShift::where('business_date', $day)->orderBy('id')->get() as $shift) {
            $books["z{$shift->id}"] = ['row' => $shift->getAttributes(), 'report' => Arr::except(app(ShiftReport::class)->build($shift), ['generated_at'])];
        }

        // How many of the day's orders are cancelled by now is no figure of the closed day
        return array_filter(Arr::dot($books), fn (string $key) => !preg_match('/^(sales|branches)\.(?!.*revenue)/', $key), ARRAY_FILTER_USE_KEY);
    }

    /** G1: only the cancel, then the refund; costed before the cancel or, on a till closed at once, only after it. */
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    public function test_a_pickup_paid_on_a_closed_day_and_cancelled_later_leaves_every_report_of_that_day(bool $costedBefore): void
    {
        $this->stockIn($this->meat, '10', '1000000');
        $order = $this->pickup();
        $payment = $this->take((string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid'));
        if ($costedBefore) {
            $this->sweepStock();
        }
        $this->nextDay('2026-12-15');
        $was = $this->books('2026-12-14');
        $this->assertSame(['226000.00', $costedBefore ? '34000.00' : '0.00'], [$was['profit.totals.revenue'], $was['profit.totals.cost']]);

        $this->cancel($order);
        $this->assertSame(0, OrderItem::where('order_id', $order->id)->whereNotNull('voided_at')->count());
        $this->sweepStock();
        $now = $this->books('2026-12-14');
        $this->assertSame(['226000.00', '34000.00', '72000.00'], [$now['profit.totals.revenue'], $now['profit.totals.cost'], $now['profit.totals.profit']]);
        if ($costedBefore) {
            $this->assertSame($was, $now);
        }
        $this->giveBack($payment);
        $this->assertSame($now, $this->books('2026-12-14'));

        // What was sold was taken out of the store room once, and nothing is written off for the cancel
        $line = OrderItem::where('order_id', $order->id)->orderBy('id')->firstOrFail();
        $this->assertSame([2, 0, 0], [count($this->moves($line)), count($this->moves($line, StockMovementKind::WASTE)), count($this->moves($line, StockMovementKind::RETURN))]);
        $today = $this->report('profit', '2026-12-15');
        $this->assertSame(['0.00', '226000.00', '226000.00'], [$today['totals']['revenue'], $today['refunds']['amount'], $today['refunds']['earlier']['amount']]);
    }

    /** G1: the bill of the 14th was given back and paid again on the 15th; cancelled on the 16th. */
    public function test_nor_does_the_day_it_was_paid_again_on(): void
    {
        $order = $this->pickup();
        $payment = $this->take((string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid'));
        $this->nextDay('2026-12-15');
        $this->giveBack($payment);
        $this->take((string) $this->bill($order->refresh())->assertCreated()->json('data.bills.0.uuid'));
        $this->sweepStock();
        $this->nextDay('2026-12-16');
        $was = [$this->books('2026-12-14'), $this->books('2026-12-15')];

        $this->cancel($order);
        $this->assertSame(0, OrderItem::where('order_id', $order->id)->whereNotNull('voided_at')->count());
        $this->assertSame($was, [$this->books('2026-12-14'), $this->books('2026-12-15')]);
    }

    /** G1: one half was paid on the closed day by its own dish; the dish nobody paid for is voided as before. */
    public function test_a_dish_that_was_on_no_paid_bill_of_a_closed_day_is_voided_with_the_order(): void
    {
        $order = $this->pickup();
        [$burger, $osh] = OrderItem::where('order_id', $order->id)->orderBy('id')->get()->all();
        $bills = $this->bill($order, 'items', ['bills' => [['items' => [['order_item_id' => $burger->id, 'quantity' => '2']]], ['items' => [['order_item_id' => $osh->id, 'quantity' => '1.5']]]]])->assertCreated()->json('data.bills');
        $this->take((string) $bills[0]['uuid']);
        $this->nextDay('2026-12-15');
        $was = $this->books('2026-12-14');
        $this->cancel($order);

        $this->assertSame([null, 'Buyurtma bekor qilindi'], [$burger->refresh()->void_reason, $osh->refresh()->void_reason]);
        $this->assertSame($was, $this->books('2026-12-14'));
    }

    /** Within the open shift nothing changed: the sale of the day goes with its order. */
    public function test_within_the_open_shift_the_unfinished_dishes_are_voided_as_before(): void
    {
        $order = $this->pickup();
        $this->take((string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid'));
        $this->cancel($order);
        $this->assertSame(2, OrderItem::where('order_id', $order->id)->whereNotNull('voided_at')->count());
        $this->assertSame('0.00', $this->report('profit', '2026-12-14')['totals']['revenue']);
    }

    /**
     * G3: what the cashier does with the 226 000, a day after another; then what was sold of it (1.0 = all of it).
     * `bill N`: what is not paid is billed in N equal parts; `dish`: a bill per dish; `pay`: the next unpaid bill; `back N`:
     * the Nth payment goes back; `day`: Z, and the next morning.
     *
     * @return array<string, array{0: string, 1: float}>
     */
    public static function sequences(): array
    {
        return [
            'whole, once' => ['bill 1, pay', 1],
            'whole, back, again the same day' => ['bill 1, pay, back 1, bill 1, pay', 1],
            'whole, back the next day' => ['bill 1, pay, day, back 1', 1],
            'whole, back and again the next day' => ['bill 1, pay, day, back 1, bill 1, pay', 1],
            'whole, back the next day, again on the third' => ['bill 1, pay, day, back 1, day, bill 1, pay', 1],
            'whole, back and again on two days running' => ['bill 1, pay, day, back 1, bill 1, pay, day, back 2, bill 1, pay', 1],
            'whole, back and again, back once more' => ['bill 1, pay, day, back 1, bill 1, pay, day, back 2', 1],
            'whole, back, again, back, again in one day' => ['bill 1, pay, day, back 1, bill 1, pay, back 2, bill 1, pay', 1],
            'whole, then again in halves' => ['bill 1, pay, day, back 1, bill 2, pay, pay', 1],
            'whole, then one half again' => ['bill 1, pay, day, back 1, bill 2, pay', 1],
            'whole, then the halves on two days' => ['bill 1, pay, day, back 1, bill 2, pay, day, pay', 1],
            'halves on two days' => ['bill 2, pay, day, pay', 1],
            'one half only, back the next day' => ['bill 2, pay, day, back 1', 0.5],
            'one half back, the whole paid' => ['bill 2, pay, day, back 1, bill 1, pay', 1],
            'one half back, the whole paid on the third day' => ['bill 2, pay, day, back 1, day, bill 1, pay', 1],
            'one half back, both halves paid' => ['bill 2, pay, day, back 1, bill 2, pay, pay', 1],
            'one half back, both halves paid on two days' => ['bill 2, pay, day, back 1, bill 2, pay, day, pay', 1],
            'one half back, one half paid, never the other' => ['bill 2, pay, day, back 1, bill 2, pay', 0.5],
            'the second half paid before the first goes back' => ['bill 2, pay, day, pay, back 1, bill 1, pay', 1],
            'both halves, the first back and again' => ['bill 2, pay, pay, day, back 1, bill 1, pay', 1],
            'both halves, both back, again as one' => ['bill 2, pay, pay, day, back 1, back 2, bill 1, pay', 1],
            'both halves, both back, again in thirds' => ['bill 2, pay, pay, day, back 2, back 1, bill 3, pay, pay, day, pay', 1],
            'both halves, both back on two days, again as one' => ['bill 2, pay, pay, day, back 1, day, back 2, bill 1, pay', 1],
            'both halves, both back on two days, each again' => ['bill 2, pay, pay, day, back 1, bill 1, pay, day, back 2, bill 1, pay', 1],
            'halves on two days, both back on the third' => ['bill 2, pay, day, pay, day, back 1, back 2, bill 1, pay', 1],
            'halves on two days, the first back twice' => ['bill 2, pay, day, pay, back 1, bill 1, pay, day, back 3, bill 1, pay', 1],
            'the second half back the same day, the first the next' => ['bill 2, pay, pay, back 2, day, back 1, bill 1, pay', 1],
            'a dish each, both back, again as one' => ['dish, pay, pay, day, back 1, back 2, bill 1, pay', 1],
            'a dish each, the first back and again on the third day' => ['dish, pay, pay, day, back 1, day, bill 1, pay', 1],
            'the whole, back, again a dish on each day' => ['bill 1, pay, day, back 1, dish, pay, day, pay', 1],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sequences')]
    public function test_over_all_days_every_part_is_sold_once_and_the_reports_make_the_money_that_moved(string $steps, float $sold): void
    {
        $order = $this->pickup();
        $days = ['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17'];
        [$day, $unpaid, $payments, $closed] = [0, [], [], []];
        // A half paid before stays on the list
        $open = fn (array $bills) => array_column(array_filter($bills, fn (array $bill) => $bill['status'] !== 'paid'), 'uuid');
        foreach (explode(', ', $steps) as $step) {
            [$do, $n] = explode(' ', $step . ' 0');
            match ($do) {
                'bill' => $unpaid = $open($this->bill($order, $n === '1' ? 'single' : 'equal', $n === '1' ? [] : ['parts' => (int) $n])->assertCreated()->json('data.bills')),
                'dish' => $unpaid = $open($this->bill($order, 'items', ['bills' => OrderItem::where('order_id', $order->id)->orderBy('id')->get()
                    ->map(fn (OrderItem $item) => ['items' => [['order_item_id' => $item->id, 'quantity' => (string) $item->quantity]]])->all()])->assertCreated()->json('data.bills')),
                'pay' => $payments[] = $this->take((string) array_shift($unpaid)),
                'back' => $this->giveBack($payments[(int) $n - 1]->refresh()),
                'day' => (function () use (&$day, &$closed, $days): void {
                    $this->sweep();
                    $this->nextDay($days[$day + 1]);
                    $closed[$days[$day]] = $this->books($days[$day]);
                    $day++;
                })(),
            };
        }
        $this->sweep();
        // No closed day moved by what came after it
        foreach ($closed as $date => $was) {
            $this->assertSame($was, $this->books($date), $date);
        }

        $money = Money::of(Payment::whereNotNull('shift_id')->sum('amount'))->minus(PosRefund::sum('amount'))->toString();
        $revenue = Money::of((string) (226000 * $sold))->toString();
        $cost = Money::of((string) (34000 * $sold))->toString();
        $all = $this->report('profit', $days[0], $days[$day]);
        $this->assertSame([$revenue, $cost], [$all['totals']['revenue'], $all['totals']['cost']], 'sold once in the period');
        $this->assertSame($money, Money::of($all['totals']['revenue'])->minus($all['refunds']['amount'])->plus($all['refunds']['taken_again'])->toString(), 'the period');
        $this->assertSame('0.00', $all['refunds']['taken_again'], 'nothing before the period');

        $sum = ['revenue' => Money::zero(), 'cost' => Money::zero(), 'net' => Money::zero(), 'day' => Money::zero(), 'export' => Money::zero(), 'export_cost' => Money::zero(), 'dishes' => Money::zero()];
        $osh = 0.0;
        foreach (array_slice($days, 0, $day + 1) as $date) {
            $profit = $this->report('profit', $date);
            $sum['revenue'] = $sum['revenue']->plus($profit['totals']['revenue']);
            $sum['cost'] = $sum['cost']->plus($profit['totals']['cost']);
            $sum['net'] = $sum['net']->plus($profit['totals']['revenue'])->minus($profit['refunds']['amount'])->plus($profit['refunds']['taken_again']);
            $report = $this->report('day', $date);
            $sum['day'] = $sum['day']->plus($report['sales']['received'])->minus($report['refunds']['amount']);
            foreach ($report['top_products'] as $dish) {
                $sum['dishes'] = $sum['dishes']->plus($dish['revenue']);
                $osh += $dish['name'] === 'Osh' ? $dish['quantity'] : 0;
            }
            $export = app(AccountingExport::class)->build($this->store->refresh(), null, $date, $date, true);
            foreach ($export['days'] as $row) {
                $sum['export'] = $sum['export']->plus($row['revenue'])->minus($row['refunded']);
            }
            foreach ($export['sales']['rows'] as $row) {
                $sum['export_cost'] = $sum['export_cost']->plus($row['cost'] ?? '0');
            }
        }
        $this->assertSame(['revenue' => $revenue, 'cost' => $cost, 'net' => $money, 'day' => $money, 'export' => $money, 'export_cost' => $cost, 'dishes' => $revenue],
            array_map(fn (Money $of) => $of->toString(), $sum), 'the days added up');
        $this->assertEqualsWithDelta(1.5 * $sold, $osh, 0.001);
    }

    /** G3: a discount and the packaging are given once too: 226 000 - 26 000 + 5 000, both halves back, again as one bill. */
    public function test_a_discount_and_the_packaging_of_a_split_pickup_count_once(): void
    {
        $order = $this->pickup();
        $order->forceFill(['discount' => '26000', 'packaging_amount' => '5000', 'total_price' => '205000'])->save();
        $unpaid = array_column($this->bill($order, 'equal', ['parts' => 2])->assertCreated()->json('data.bills'), 'uuid');
        $halves = array_map($this->take(...), $unpaid);
        $this->sweep();
        $this->nextDay('2026-12-15');
        $was = $this->books('2026-12-14');
        $this->assertSame(['226000.00', '26000.00'], [$was['profit.totals.revenue'], $was['profit.totals.discount']]);
        array_map($this->giveBack(...), $halves);
        $this->assertSame('205000.00', $this->report('profit', '2026-12-15')['refunds']['amount']);
        $this->nextDay('2026-12-16');
        $again = $this->take((string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid'));
        $this->assertSame('205000.00', (string) $again->amount);

        $this->assertSame($was, $this->books('2026-12-14'));
        $third = $this->report('profit', '2026-12-16');
        $this->assertSame(['0.00', '0.00', '0.00', '205000.00'], [$third['totals']['revenue'], $third['totals']['discount'], $third['refunds']['amount'], $third['refunds']['taken_again']]);
        $all = $this->report('profit', '2026-12-14', '2026-12-16');
        $this->assertSame(['226000.00', '34000.00', '26000.00', 0, '0.00'], [$all['totals']['revenue'], $all['totals']['cost'], $all['totals']['discount'], $all['refunds']['count'], $all['refunds']['taken_again']]);
    }
}
