<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * H wave A1: the day report is the sum of the day's shift reports, to the tiyin (cash, card and QR, a refund, a
 * discount, a shift that runs past midnight, two branches, an open and a closed shift); a payment outside any shift
 * is on its own line and not in the takings; an online order paid at the till is counted once; a voided line is not
 * a best seller; the comparison in whole percent; GET /owner/reports/day and who may read it.
 *
 * The sales go through the real till requests (bill, pay, refund, Z close), so the reports summed are the real ones.
 */
class DayReportTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    /** Monday; local time is UTC+5 */
    private const DAY = '2026-12-14';

    /** @var array{device: \App\Models\Device, token: string} */
    private array $secondTill;

    private User $secondCashier;

    private string $secondToken;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->travelTo(Carbon::parse(self::DAY . ' 05:00:00', 'UTC')); // 10:00 in Tashkent
        $this->setUpPosBilling();

        $this->secondTill = $this->pairTerminal($this->owner, $this->otherBranch);
        $this->secondCashier = $this->makeStaff(UserRole::CASHIER, $this->otherBranch);
        $this->secondToken = $this->pinSession($this->secondTill, $this->secondCashier, '4832');
    }

    /**
     * The clock moves to $utc; the tills' staff sessions (which end after some hours) are signed in again.
     */
    private function moveTo(string $utc): void
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->secondToken = $this->pinSession($this->secondTill, $this->secondCashier, '4832');
    }

    /**
     * A POS order paid in full at the first till (or the second branch's).
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $lines
     * @param  list<array<string, mixed>>  $tenders
     * @param  array<string, mixed>  $attributes
     */
    private function sell(array $lines, array $tenders, array $attributes = [], bool $second = false): Order
    {
        $order = $this->posOrder($lines, $attributes + ($second ? [
            'branch_id' => $this->otherBranch->id,
            'device_id' => $this->secondTill['device']->id,
            'user_id' => $this->secondCashier->id,
        ] : []));
        $token = $second ? $this->secondToken : null;
        $this->pay($this->bill($order, 'single', [], $token)->json('data.bills.0.uuid'), $tenders, [], $token)->assertOk()->assertJsonPath('data.bill.status', 'paid');

        return $order->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function report(?array $branches = null, string $day = self::DAY): array
    {
        return $branches === null
            ? app(DayReport::class)->build($this->store, app(DayReport::class)->branchesOf($this->store), $day, true)
            : app(DayReport::class)->build($this->store, $branches, $day);
    }

    /**
     * The same key summed over the shift reports the day is made of: a closed shift's frozen Z, an open shift's X.
     *
     * @param  \Illuminate\Support\Collection<int, PosShift>  $shifts
     */
    private function zSum(\Illuminate\Support\Collection $shifts, string $key): string
    {
        return $this->sumOf($shifts->map(fn (PosShift $shift) => ($shift->isOpen() ? app(ShiftReport::class)->build($shift) : $shift->summary)['sales'][$key]));
    }

    public function test_the_day_is_the_sum_of_its_shift_reports_to_the_tiyin(): void
    {
        // Branch 1, shift 1: cash, card and QR, a discount, a refund; closed with its Z
        $first = $this->openShift('100000');
        $this->sell([['Osh', '3', '105000.50'], ['Choy', '2', '10000']], [['tender' => 'cash', 'amount' => '105000.50']], ['discount' => '10000', 'waiter_id' => $this->waiter->id]);
        $this->sell([['Lagmon', '1', '45000.25']], [['tender' => 'card', 'amount' => '45000.25', 'card_type' => 'uzcard', 'transaction_id' => '77']]);
        $this->sell([['Somsa', '4', '32000']], [['tender' => 'qr', 'amount' => '32000']]);
        $cash = Payment::where('provider', 'cash')->value('uuid');
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $cash, 'amount' => '5000.50', 'reason' => 'Sovuq choy', 'shift_uuid' => $first->uuid])->assertCreated();
        $this->pos('POST', "/shifts/{$first->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk();

        // Branch 1, shift 2, the same business day: still open
        $this->moveTo(self::DAY . ' 12:00:00');
        $second = $this->openShift('0');
        $this->sell([['Osh', '1', '35000']], [['tender' => 'cash', 'amount' => '35000']]);

        // Branch 2: its own till, closed
        $third = $this->openShift('0', $this->secondTill['device'], $this->secondCashier);
        $this->sell([['Manti', '2', '60000.75']], [['tender' => 'cash', 'amount' => '60000.75']], [], true);
        $this->pos('POST', "/shifts/{$third->uuid}/close", ['counted_breakdown' => []], $this->secondToken)->assertOk();

        $shifts = PosShift::where('business_date', self::DAY)->orderBy('id')->get();
        $this->assertSame(['closed', 'open', 'closed'], $shifts->map(fn (PosShift $shift) => $shift->status->value)->all());

        $report = $this->report();

        foreach (['received', 'refunded', 'net', 'bills_total', 'subtotal', 'discount'] as $key) {
            $this->assertSame($this->zSum($shifts, $key), $report['sales'][$key], $key);
        }
        $this->assertSame('277001.50', $report['sales']['received']);
        $this->assertSame('5000.50', $report['sales']['refunded']);
        $this->assertSame('272001.00', $report['sales']['net']);
        $this->assertSame(5, $report['sales']['bills']);
        // 277 001.50 ÷ 5 in whole tiyin
        $this->assertSame('55400.30', $report['sales']['average_bill']);
        $this->assertSame(['cash' => '200001.25', 'card' => '45000.25', 'qr' => '32000.00'], array_filter(array_column($report['by_tender'], 'amount', 'tender'), fn (string $amount) => $amount !== '0.00'));
        $this->assertSame($report['sales']['received'], $this->sumOf(array_column($report['by_tender'], 'amount')));
        $this->assertSame(['count' => 1, 'amount' => '10000.00'], ['count' => $report['discounts']['count'], 'amount' => $report['discounts']['amount']]);
        $this->assertSame(['count' => 1, 'amount' => '5000.50'], ['count' => $report['refunds']['count'], 'amount' => $report['refunds']['amount']]);
        $this->assertFalse($report['final']);
        $this->assertSame('shifts', $report['basis']);
        $this->assertSame($report['sales']['received'], $report['grand_total']);

        // One row per shift and per branch; the rows add up to the day
        $this->assertCount(3, $report['shifts']);
        $this->assertSame($report['sales']['received'], $this->sumOf(array_column($report['shifts'], 'received')));
        $branches = array_column($report['branches'], null, 'branch_id');
        $this->assertSame('217000.75', $branches[$this->branch->id]['received']);
        $this->assertSame(1, $branches[$this->branch->id]['open_shifts']);
        $this->assertSame('60000.75', $branches[$this->otherBranch->id]['received']);
        $this->assertSame($this->waiter->id, collect($report['by_waiter'])->firstWhere('waiter_id', '!=', null)['waiter_id']);

        // One branch alone is its own shifts' sum
        $one = $this->report([$this->otherBranch]);
        $this->assertSame('60000.75', $one['sales']['received']);
        $this->assertTrue($one['final']);
        // Another store's branch is never read, whatever is passed
        $foreign = $this->makeStore('Boshqa');
        $this->assertSame('0.00', app(DayReport::class)->build($foreign, [$this->branch], self::DAY)['sales']['received']);

        // The second shift closes: the day is final and still the Z reports' sum
        $this->pos('POST', "/shifts/{$second->uuid}/close", ['counted_breakdown' => []])->assertOk();
        $closed = $this->report();
        $this->assertTrue($closed['final']);
        $this->assertSame($this->sumOf(PosShift::all()->map(fn (PosShift $shift) => $shift->summary['sales']['received'])), $closed['sales']['received']);
        $this->assertSame($report['sales']['received'], $closed['sales']['received']);
    }

    public function test_a_shift_that_runs_past_midnight_stays_on_its_business_day(): void
    {
        $this->moveTo(self::DAY . ' 18:00:00'); // 23:00 on the 14th
        $this->openShift('0');
        $this->sell([['Osh', '1', '40000']], [['tender' => 'cash', 'amount' => '40000']]);
        $this->moveTo(self::DAY . ' 21:30:00'); // 02:30 on the 15th, still the 14th's business day
        $this->sell([['Kabob', '2', '90000']], [['tender' => 'cash', 'amount' => '90000']]);

        $this->assertSame('130000.00', $this->report()['sales']['received']);
        $next = $this->report(null, '2026-12-15');
        $this->assertSame('0.00', $next['sales']['received']);
        $this->assertSame([], $next['shifts']);
        $this->assertSame(['date' => self::DAY, 'received' => '130000.00', 'percent' => -100], $next['compare']['previous_day']);
    }

    public function test_a_payment_outside_any_shift_is_on_its_own_line_and_not_in_the_takings(): void
    {
        $this->openShift('0');
        $sold = $this->sell([['Osh', '1', '40000']], [['tender' => 'cash', 'amount' => '40000']]);
        $this->assertSame(self::DAY, $sold->business_date->toDateString());

        // An offline payment that reached the server after its shift was closed (PosSyncApplier): no shift
        $late = $this->posOrder([['Norin', '1', '180000']]);
        $late->forceFill(['business_date' => self::DAY])->save();
        Payment::create([
            'order_id' => $late->id, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '180000', 'status' => 'paid',
            'paid_at' => now(), 'offline_paid_at' => now(), 'shift_id' => null, 'device_id' => $this->till['device']->id,
        ]);
        // An online payment has no terminal: not a till payment at all
        Payment::create(['order_id' => $late->id, 'store_id' => $this->store->id, 'provider' => 'payme', 'amount' => '1000', 'status' => 'paid', 'paid_at' => now()]);

        $report = $this->report();

        $this->assertSame(['count' => 1, 'amount' => '180000.00'], $report['unassigned_payments']);
        $this->assertSame('40000.00', $report['sales']['received']);
        $this->assertSame('40000.00', $report['grand_total']);
        $this->assertStringContainsString("Smenaga tushmagan to'lovlar: 1 ta, 180 000 so'm (menejer tekshirsin)", app(DayReportText::class)->render($report));
    }

    public function test_an_online_order_paid_at_the_till_is_counted_once_and_the_rest_is_the_online_part(): void
    {
        $shift = $this->openShift('0');
        $this->sell([['Osh', '1', '40000']], [['tender' => 'cash', 'amount' => '40000']]);

        $online = fn (array $attributes) => $this->makeOrder(OrderStatus::DELIVERED, $attributes + ['channel' => 'telegram', 'total_price' => 64000]);
        // Paid online (did not pass the till): the online part
        $online([]);
        // Without a branch: only in the whole-store report
        $online(['branch_id' => null, 'total_price' => 30000]);
        // Delivery paid in cash at the till: in the shift already
        $atTill = $online(['total_price' => 55000]);
        Payment::create(['order_id' => $atTill->id, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '55000', 'status' => 'paid', 'paid_at' => now(), 'shift_id' => $shift->id, 'device_id' => $this->till['device']->id]);
        // Not delivered, another day, a POS order without a payment, another store: none of them
        $this->makeOrder(OrderStatus::ACCEPTED, ['channel' => 'telegram']);
        $online(['created_at' => Carbon::parse('2026-12-13 05:00:00', 'UTC')]);
        // 04:59 local on the 15th is still the 14th's business day; 05:00 is the next one
        $online(['created_at' => Carbon::parse('2026-12-14 23:59:00', 'UTC'), 'total_price' => 1000]);
        $online(['created_at' => Carbon::parse('2026-12-15 00:00:00', 'UTC'), 'total_price' => 7000]);
        $this->posOrder([['Choy', '1', '5000']], ['status' => OrderStatus::DELIVERED]);
        $foreign = $this->makeStore('Boshqa');
        $online(['store_id' => $foreign->id, 'branch_id' => $this->makeBranch($foreign, 'Boshqa filial')->id]);

        $report = $this->report();

        $this->assertSame(['orders' => 3, 'revenue' => '95000.00'], $report['online']);
        // The till's takings include the 55 000 taken for the delivery; nothing is added twice
        $this->assertSame('95000.00', $report['sales']['received']);
        $this->assertSame('190000.00', $report['grand_total']);
        $this->assertSame(['orders' => 2, 'revenue' => '65000.00'], $this->report([$this->branch])['online']);
        $this->assertSame(['orders' => 1, 'revenue' => '7000.00'], $this->report(null, '2026-12-15')['online']);
    }

    public function test_best_sellers_leave_out_voided_lines_and_follow_the_paid_bills(): void
    {
        $this->openShift('0');
        $order = $this->posOrder([['Osh', '3', '105000'], ['Choy', '2', '10000']]);
        $this->line($order, 'Somsa', '5', '40000')->forceFill(['voided_at' => now(), 'kitchen_status' => 'void'])->save();
        $this->pay($this->bill($order)->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => '115000']])->assertOk();
        $this->sell([['Osh', '1', '35000']], [['tender' => 'cash', 'amount' => '35000']]);
        // An open (unpaid) order is no sale yet
        $this->posOrder([['Norin', '9', '90000']]);
        // An online order of the day counts
        $online = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => 20000]);
        \App\Models\OrderItem::create(['order_id' => $online->id, 'product_variant_id' => null, 'product_name' => 'Choy', 'quantity' => '4', 'unit' => 'piece', 'unit_price' => '5000', 'total_price' => '20000']);

        $report = $this->report();

        // A POS order is `delivered` once it is paid and closed, which is what topProductRows() asks for
        $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
        $this->assertSame([
            ['name' => 'Choy', 'quantity' => 6, 'revenue' => '30000.00', 'orders' => 2],
            ['name' => 'Osh', 'quantity' => 4, 'revenue' => '140000.00', 'orders' => 2],
        ], $report['top_products']);
        $this->assertSame(['count' => 1, 'amount' => '40000.00'], $report['voids']);
    }

    public function test_the_comparison_is_in_whole_percent_of_tiyin_and_empty_against_nothing(): void
    {
        $this->assertSame(8, DayReport::percentChange('100.00', '108.00'));
        $this->assertSame(-3, DayReport::percentChange('14824742.27', '14380000.00'));
        $this->assertSame(1, DayReport::percentChange('200.00', '201.00')); // 0.5% rounds away from zero
        $this->assertSame(-1, DayReport::percentChange('200.00', '199.00'));
        $this->assertSame(0, DayReport::percentChange('1000.00', '1004.99'));
        $this->assertSame(-100, DayReport::percentChange('50.00', '0.00'));
        $this->assertNull(DayReport::percentChange('0.00', '500.00'));

        // The day before and a week before, each from its own closed shifts
        foreach (['2026-12-07' => '200000', '2026-12-13' => '100000'] as $day => $amount) {
            $this->moveTo("{$day} 05:00:00");
            $shift = $this->openShift('0');
            $this->sell([['Osh', '1', $amount]], [['tender' => 'cash', 'amount' => $amount]]);
            $this->pos('POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => []])->assertOk();
        }
        $this->moveTo(self::DAY . ' 05:00:00');
        $this->openShift('0');
        $this->sell([['Osh', '1', '150000']], [['tender' => 'cash', 'amount' => '150000']]);

        $compare = $this->report()['compare'];

        $this->assertSame(['date' => '2026-12-13', 'received' => '100000.00', 'percent' => 50], $compare['previous_day']);
        $this->assertSame(['date' => '2026-12-07', 'received' => '200000.00', 'percent' => -25], $compare['previous_week']);
        $this->assertStringContainsString("kechagiga nisbatan +50%, o'tgan dushanbaga −25%", app(DayReportText::class)->render($this->report()));
    }

    public function test_the_day_endpoint_shows_the_same_report_to_those_who_may_see_reports(): void
    {
        $shift = $this->openShift('0');
        $this->sell([['Osh', '1', '40000']], [['tender' => 'cash', 'amount' => '40000']]);
        $this->openShift('0', $this->secondTill['device'], $this->secondCashier);
        $this->sell([['Manti', '1', '30000']], [['tender' => 'cash', 'amount' => '30000']], [], true);

        $ask = function (User $user, string $query = '') {
            $this->app['auth']->forgetGuards();
            $this->flushHeaders();
            Cache::flush();

            return $this->actingAs($user, 'sanctum')->getJson('/api/v1/owner/reports/day' . $query);
        };

        $data = $ask($this->owner, '?date=' . self::DAY)->assertOk()->json('data');
        $this->assertSame('70000.00', $data['sales']['received']);
        $this->assertSame(self::DAY, $data['business_date']);
        $this->assertSame('Asia/Tashkent', $data['timezone']);
        $this->assertCount(2, $data['branches']);
        // Without a date: today's business day
        $this->assertSame(self::DAY, $ask($this->owner)->assertOk()->json('data.business_date'));
        $this->assertSame('30000.00', $ask($this->owner, '?branch_id=' . $this->otherBranch->id)->assertOk()->json('data.sales.received'));

        // A branch-bound manager: their branch, whatever they ask for
        $this->assertSame('40000.00', $ask($this->manager)->assertOk()->json('data.sales.received'));
        $ask($this->manager, '?branch_id=' . $this->otherBranch->id)->assertForbidden();

        // No reports.view: the cashier and the waiter
        $ask($this->cashier)->assertForbidden();
        $ask($this->waiter)->assertForbidden();
        // Another store sees nothing of this one
        $foreign = $this->makeStore('Boshqa');
        $foreignOwner = $this->makeStaff(UserRole::OWNER, null, $foreign);
        $this->assertSame('0.00', $ask($foreignOwner, '?date=' . self::DAY)->assertOk()->json('data.sales.received'));
        $ask($foreignOwner, '?branch_id=' . $this->branch->id)->assertNotFound();
        $ask($this->owner, '?date=14.12.2026')->assertStatus(422);

        // Never from a staff PIN session on a terminal
        $this->givePin($this->manager, '5926');
        $pin = $this->pinSession($this->till, $this->manager, '5926');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withBearer($pin)->getJson('/api/v1/owner/reports/day')->assertForbidden();
        $this->assertNotNull($shift);
    }

    public function test_the_message_is_plain_text_without_customer_data_and_fits_telegram(): void
    {
        $customer = $this->makeCustomer(0, ['name' => 'Mijoz Maxfiy', 'phone' => '+998901112233']);
        $first = $this->openShift('0');
        $this->sell([['To\'y *oshi*', '3', '105000'], ['Choy_ko\'k', '2', '10000']], [['tender' => 'cash', 'amount' => '105000']], ['discount' => '10000', 'user_id' => $customer->id, 'waiter_id' => $this->waiter->id, 'service_charge_amount' => '0']);
        $cash = Payment::where('provider', 'cash')->value('uuid');
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $cash, 'amount' => '5000', 'reason' => 'Mijoz +998901112233 shikoyat qildi', 'shift_uuid' => $first->uuid])->assertCreated();
        $this->posAs($this->manager, 'POST', "/shifts/{$first->uuid}/cash-movements", ['type' => 'purchase', 'category' => 'bazaar', 'amount' => '60000', 'note' => 'Guruch'])->assertCreated();
        $this->posAs($this->manager, 'POST', "/shifts/{$first->uuid}/cash-movements", ['type' => 'wage', 'category' => 'daily_wage', 'amount' => '20000', 'employee_id' => $this->waiter->id])->assertCreated();
        $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => 64000, 'user_id' => $customer->id]);

        $report = $this->report();
        $text = app(DayReportText::class)->render($report);

        $this->assertStringStartsWith("Kunlik hisobot — 14.12.2026, dushanba\nLifecycle Burger (2 filial)\nTushum: 105 000 so'm\n", $text);
        $this->assertStringContainsString("Cheklar: 1 ta, o'rtacha chek 105 000 so'm", $text);
        $this->assertStringContainsString('Naqd 105 000', $text);
        $this->assertStringContainsString("Onlayn (RIZQIM): 1 ta buyurtma, 64 000 so'm", $text);
        $this->assertStringContainsString("Jami (kassa + onlayn): 169 000 so'm", $text);
        $this->assertStringContainsString('Qaytarish: 1 ta, 5 000', $text);
        $this->assertStringContainsString('Chegirma: 1 ta, 10 000', $text);
        $this->assertStringContainsString('Kassadan chiqim: 80 000 (bozorlik 60 000, ish haqi 20 000)', $text);
        $this->assertStringContainsString("  1. To'y *oshi* — 3 ta, 105 000", $text);
        $this->assertStringContainsString($this->cashier->name . ' (Kassa): 105 000', $text);
        $this->assertStringContainsString($this->waiter->name . ' (ofitsiant): 105 000', $text);
        $this->assertStringContainsString('Smena hali ochiq: Main Branch, Kassa — raqamlar yakuniy emas.', $text);
        // Zero lines are left out
        $this->assertStringNotContainsString("O'chirilgan taomlar", $text);
        $this->assertStringNotContainsString('Karta', $text);

        // No customer name, phone or refund reason anywhere in the report or its text
        $everything = $text . json_encode($report, JSON_UNESCAPED_UNICODE);
        foreach (['Mijoz Maxfiy', '998901112233', 'shikoyat', $customer->phone] as $secret) {
            $this->assertStringNotContainsString($secret, $everything);
        }
        $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}/', $text);

        // A very long day: the lists shrink and the message never passes Telegram's limit
        $report['by_waiter'] = array_map(fn (int $i) => ['waiter_id' => $i, 'name' => str_repeat('Ofitsiant', 6) . $i, 'orders' => 1, 'bills' => 1, 'amount' => '100000.00', 'service_charge' => '10000.00'], range(1, 80));
        $report['top_products'] = array_map(fn (int $i) => ['name' => str_repeat('Taom ', 20) . $i, 'quantity' => 2, 'revenue' => '20000.00', 'orders' => 1], range(1, 10));
        $report['branches'] = array_map(fn (int $i) => ['branch_id' => $i, 'name' => str_repeat('Filial ', 8) . $i, 'bills' => 3, 'received' => '500000.00', 'refunded' => '0.00', 'net' => '500000.00', 'open_shifts' => 1, 'online_orders' => 0, 'online_revenue' => '0.00'], range(1, 60));
        $report['shifts'] = array_map(fn (int $i) => ['uuid' => "u{$i}", 'branch_id' => $i, 'branch_name' => str_repeat('Filial ', 8) . $i, 'device_name' => 'Kassa ' . $i, 'z_number' => null, 'status' => 'open', 'opened_by' => 'Kassir ' . $i, 'opened_at' => null, 'closed_at' => null, 'bills' => 3, 'received' => '500000.00', 'refunded' => '0.00', 'net' => '500000.00'], range(1, 60));
        $long = app(DayReportText::class)->render($report);

        $this->assertLessThanOrEqual(DayReportText::SOFT_LIMIT, mb_strlen($long));
        $this->assertLessThanOrEqual(4096, mb_strlen($long));
        $this->assertStringContainsString('va yana 75 ta ofitsiant', $long);
        $this->assertStringContainsString('va yana 55 ta', $long);
        $this->assertStringContainsString("Tushum: 105 000 so'm", $long);
        $this->assertSame('−1 234 568', DayReportText::plain('-1234567.50'));
        $this->assertSame("0 so'm", DayReportText::som(Money::zero()->toString()));
    }
}
