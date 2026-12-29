<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Contracts\CustomerAccountLedger;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosShift;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\PosBanquetPayments\PosBanquetPaymentsFixtures;
use Tests\TestCase;

/**
 * Wave L (finding 6): the Z message, the nightly report and the day report tell debts returned and booking advances
 * apart, money handed to the owner stands apart from the expenses, and the figures add up to the expected cash by a
 * person with a pencil.
 */
class DayCashLedgerTest extends TestCase
{
    use PosBanquetPaymentsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBanquetPayments();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-14 05:00:00', 'UTC'));
        $this->app->forgetInstance(CustomerAccountLedger::class);
        Branch::whereKey($this->branch->id)->update(['pos_settings' => json_encode(['modules' => ['banquet' => true, 'vouchers' => true, 'tips' => true]])]);
        $this->product->forceFill(['mxik_code' => '10202001001000001'])->save();
        app()->forgetScopedInstances();
    }

    /** @return array<string, mixed> */
    private function day(): array
    {
        return app(DayReport::class)->build($this->store->refresh(), [$this->branch->refresh()], '2026-11-14', true);
    }

    private function debtor(string $debt): string
    {
        $account = (string) $this->posAs($this->manager, 'POST', '/customer-accounts', ['name' => 'Akmal', 'phone' => '+998901112233', 'credit_limit' => '2000000'])->assertCreated()->json('data.uuid');
        app(CustomerAccountLedger::class)->charge($account, Money::of($debt), (string) Str::uuid(), (int) $this->manager->id);

        return $account;
    }

    private function deposit(string $amount, string $tender, ?PosShift $refundedOn = null): void
    {
        $booking = Booking::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'contact_name' => 'Sardor', 'contact_phone' => '+998901112244',
            'guests_planned' => 4, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2), 'status' => 'confirmed',
        ]);
        BookingPayment::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'booking_id' => $booking->id, 'amount' => $amount, 'tender' => $tender,
            'device_id' => $this->till['device']->id, 'user_id' => $this->cashier->id,
        ] + ($refundedOn !== null ? ['status' => 'refunded', 'refunded_amount' => $amount, 'refunded_shift_id' => $refundedOn->id, 'settled_at' => now()] : []));
    }

    private function movement(PosShift $shift, string $type, string $category, string $amount): void
    {
        CashMovement::create([
            'store_id' => $shift->store_id, 'branch_id' => $shift->branch_id, 'shift_id' => $shift->id, 'device_id' => $shift->device_id,
            'type' => $type, 'category' => $category, 'amount' => $amount, 'user_id' => $this->manager->id, 'employee_id' => $this->waiter->id,
        ]);
    }

    /**
     * What a person with a pencil does with the message: the drawer's opening sum, plus every line under "Kirdi",
     * less every line under "Chiqdi".
     *
     * @return array{0: string, 1: string} the sum by hand, the expected cash the message names
     */
    private function pencil(string $text, string $expectedLabel): array
    {
        $sum = null;
        $sign = 0;
        $expected = null;
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            // The first amount after the label's colon ("80 000 (bozorlik 60 000, ...)": 80 000)
            $amount = preg_match('/^[^:]+: ([\d ]*\d)/u', $line, $m) === 1 ? Money::of(str_replace(' ', '', $m[1])) : null;
            if (str_starts_with($line, 'Smena boshida')) {
                $sum = $amount;
            } elseif ($line === 'Kirdi:') {
                $sign = 1;
            } elseif ($line === 'Chiqdi:') {
                $sign = -1;
            } elseif (str_starts_with($line, $expectedLabel)) {
                $expected = $amount?->toString();
                break;
            } elseif ($sum !== null && $sign !== 0 && $amount !== null) {
                $sum = $sign > 0 ? $sum->plus($amount) : $sum->minus($amount);
            }
        }

        return [(string) $sum?->toString(), (string) $expected];
    }

    public function test_a_day_with_everything_adds_up_to_the_expected_cash_by_hand(): void
    {
        $account = $this->debtor('500000');
        $shift = $this->openShift('100000');
        $second = $this->openShift('50000', $this->managerTill['device'], $this->manager);

        // Sales: cash with a tip, card, nasiya; a cash refund
        $bill = function (): string {
            $order = $this->posOrder([['Osh', '1', '200000']]);
            OrderItem::where('order_id', $order->id)->update(['product_variant_id' => $this->variant->id]);

            return (string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        };
        $this->pay($bill(), [['tender' => 'cash', 'amount' => '200000', 'tendered_amount' => '210000', 'tip_amount' => '10000']])->assertOk();
        $this->pay($bill(), [['tender' => 'card', 'amount' => '200000', 'card_type' => 'uzcard', 'transaction_id' => 'T1']])->assertOk();
        $this->pay($bill(), [['tender' => 'account', 'amount' => '200000', 'account_uuid' => $account]], ['approval_token' => $this->approval('customer_accounts.manage')])->assertOk();
        $cash = Payment::where('provider', 'cash')->firstOrFail();
        $this->pos('POST', '/refunds', ['payment_uuid' => $cash->uuid, 'amount' => '30000', 'reason' => 'Sovuq keldi', 'approval_token' => $this->approval('pos.refund')])->assertCreated();
        // Debts returned: cash and card
        $this->pos('POST', "/customer-accounts/{$account}/repayments", ['amount' => '300000', 'tender' => 'cash'])->assertCreated();
        $this->pos('POST', "/customer-accounts/{$account}/repayments", ['amount' => '60000', 'tender' => 'card'])->assertCreated();
        // Booking advances: cash, card, and a cash one given back
        $this->deposit('150000', 'cash');
        $this->deposit('90000', 'card');
        $this->deposit('40000', 'cash', $shift);
        // A certificate and a banquet's advance in cash; an event cancelled, its cash given back from the second till
        $this->pos('POST', '/vouchers/sell', ['face_value' => '120000', 'tender' => 'cash'])->assertCreated();
        $event = $this->event('1000000', '2027-01-20');
        $this->payRow($event, $this->rows($event)->first())->assertCreated();
        $this->movement($second, 'cash_in', 'owner', '400000');
        $this->pos('POST', "/banquets/{$event->uuid}/cancellation", ['reason' => 'Bekor', 'approval_token' => $this->approval('pos.refund', $this->managerToken)], $this->managerToken)->assertOk();
        // Out of the drawer: expenses, the couriers' money, the tips, the owner's, the collection
        $this->movement($shift, 'cash_in', 'change_fund', '70000');
        $this->movement($shift, 'cash_in', 'courier', '45000');
        $this->movement($shift, 'cash_out', 'courier', '15000');
        $this->movement($shift, 'cash_out', 'utilities', '8000');
        $this->movement($shift, 'purchase', 'bazaar', '60000');
        $this->movement($shift, 'wage', 'daily_wage', '20000');
        $this->movement($shift, 'wage', 'tips', '6000');
        $this->movement($shift, 'cash_out', 'owner', '250000');
        $this->movement($shift, 'cash_out', 'collection', '100000');

        $report = app(ShiftReport::class)->build($shift);
        $counted = Money::of($report['cash']['expected']);
        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['1000' => intdiv($counted->toTiyin(), 100000)]])->assertOk();
        $z = app(ShiftOwnerSummary::class)->text($shift->refresh(), $shift->summary);
        $this->assertSame([$counted->toString(), $counted->toString()], $this->pencil($z, 'Kutilgan naqd'), $z);

        $this->assertStringContainsString("Qarz qaytarildi: 2 ta, 360 000 so'm (naqd 300 000 so'm; tushum emas)", $z);
        $this->assertStringContainsString("Bron avanslari: olindi 280 000 so'm (naqd 190 000 so'm; tushum emas), qaytarildi 40 000 so'm", $z);
        $this->assertStringContainsString("Kassadan chiqim: 88 000 so'm", $z);
        $this->assertStringContainsString("Egasiga berildi, xarajat emas: 250 000 so'm", $z);
        $this->assertStringContainsString("Inkassatsiya, xarajat emas: 100 000 so'm", $z);
        // A sold certificate and an advance are not takings: the takings are the bills paid
        $this->assertStringContainsString("Tushum: 600 000 so'm", $z);

        // The night: both tills of the day, one of them still open
        $day = $this->day();
        $expected = $counted->plus(app(ShiftReport::class)->build($second)['cash']['expected'])->toString();
        $night = app(DayReportText::class)->render($day);
        $this->assertSame([$expected, $expected], $this->pencil($night, "Kassada bo'lishi kerak"), $night);
        $this->assertStringContainsString("Qarz qaytarildi: 2 ta, 360 000 so'm (naqd 300 000; tushum emas)", $night);
        $this->assertStringContainsString("Bron avanslari: olindi 280 000 so'm (naqd 190 000; tushum emas), qaytarildi 40 000", $night);
        $this->assertStringContainsString('Kassadan chiqim: 88 000 (bozorlik 60 000, ish haqi 20 000, kommunal 8 000)', $night);
        $this->assertStringContainsString('Egasiga berildi, xarajat emas: 250 000', $night);
        $this->assertStringContainsString('Smena boshida (2 smena jami): 150 000', $night);

        // The panel's figures: the same drawer, line by line
        $drawer = $day['cash']['drawer'];
        $this->assertSame(['250000.00', '100000.00', '88000.00'], [$drawer['owner'], $drawer['collection'], $drawer['expenses']]);
        $this->assertSame($expected, $drawer['expected']);
        $in = Money::sum(...array_values(array_intersect_key($drawer, array_flip(['opening', 'sales', 'repayments', 'deposits', 'vouchers', 'banquets', 'tips', 'couriers_in', 'cash_in']))));
        $out = Money::sum(...array_values(array_intersect_key($drawer, array_flip(['refunds', 'deposit_refunds', 'banquet_refunds', 'tip_payouts', 'expenses', 'couriers_out', 'owner', 'collection']))));
        $this->assertSame($expected, $in->minus($out)->toString());
        $this->assertSame(['count' => 2, 'amount' => '360000.00', 'cash' => '300000.00'], $day['repayments']);
        $this->assertSame(['taken' => ['count' => 3, 'amount' => '280000.00', 'cash' => '190000.00'], 'refunded' => ['count' => 1, 'amount' => '40000.00', 'cash' => '40000.00']], $day['deposits']);
        // What was there before is as it was: the cash that left the drawers, whoever took it
        $this->assertSame('453000.00', $day['cash']['total']);
    }

    /** A Z kept before a line existed still renders: a missing figure is nothing */
    public function test_an_older_z_without_the_newer_lines_is_still_told(): void
    {
        $shift = $this->openShift('100000');
        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk();
        $summary = $shift->refresh()->summary;
        unset($summary['credit'], $summary['deposits'], $summary['cash']['tips'], $summary['cash']['tip_payouts'], $summary['cash']['vouchers'], $summary['cash']['banquets'], $summary['cash']['banquet_refunds'], $summary['movements']);
        $z = app(ShiftOwnerSummary::class)->text($shift, $summary);
        $this->assertSame(['100000.00', '100000.00'], $this->pencil($z, 'Kutilgan naqd'));
        $this->assertStringNotContainsString('Qarz', $z);
        $this->assertStringNotContainsString('Bron avanslari', $z);
    }
}
