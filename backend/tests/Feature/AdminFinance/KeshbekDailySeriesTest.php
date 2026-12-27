<?php

namespace Tests\Feature\AdminFinance;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Enums\StoreTransactionType;
use App\Enums\UserRole;
use App\Jobs\RefundPaylovPayment;
use App\Jobs\SendTelegramRequest;
use App\Jobs\SnapshotKeshbekJob;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Services\Finance\Reports\KeshbekDailySeries;
use App\Services\Order\OrderStatusService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\AdminOrders\AdminOrdersFixtures;
use Tests\Feature\Referral\ReferralOrders;
use Tests\TestCase;

/**
 * T4 step 18: the keshbek liability by day (keshbek_daily_snapshots; App\Services\Finance\Reports\KeshbekDailySeries),
 * beside the month report. The nightly job measures yesterday's liability from the live balances and restates every
 * stored day's movements; the backfill computes the past days back from the ledgers (`backfilled`). Money: the days
 * of a month add up to the month report (KeshbekLiabilityReport) exactly, and the day check `unexplained` is 0.00
 * while every balance change left a record. `paid_to_stores`: what LedgerService::hasSettlement finds for keshbek
 * orders.
 */
class KeshbekDailySeriesTest extends TestCase
{
    use RefreshDatabase;
    use AdminOrdersFixtures;
    use ReferralOrders;

    private const MOVEMENTS = ['issued', 'clawed_back', 'legacy_store_paid', 'redeemed', 'returned'];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SendTelegramRequest::class, RefundPaylovPayment::class]);
        $this->setUpLifecycleStore();
        $this->store->forceFill(['credit_limit' => -1000000])->save();
        // The fixture's accounts were created at the real clock's now; the tests travel to October 2026. The backfill
        // never starts before the platform's first day (its first user or order), so that day is put before them
        DB::table('users')->update(['created_at' => $this->tashkent('2026-01-01 00:00')]);
    }

    private function tashkent(string $at): Carbon
    {
        return Carbon::parse($at, 'Asia/Tashkent')->setTimezone((string) config('app.timezone'));
    }

    /** The nightly job as the scheduler runs it: at 00:07 Asia/Tashkent of $day, for the day before. */
    private function nightly(string $day): void
    {
        $this->travelTo($this->tashkent("{$day} 00:07"));
        (new SnapshotKeshbekJob())->handle();
    }

    private function token(PlatformRole $role = PlatformRole::FINANCE): string
    {
        return $this->confirmedSession($this->makeMember($role));
    }

    /** @return array<string, mixed> GET /admin/finance/reports/keshbek/daily, `data` */
    private function daily(string $from, string $to, ?string $token = null): array
    {
        return $this->adminJson('GET', "/finance/reports/keshbek/daily?from={$from}&to={$to}", $token ?? $this->token())->assertOk()->json('data');
    }

    /** @return array<string, mixed> GET /admin/finance/reports/keshbek, `data` */
    private function month(string $period): array
    {
        return $this->adminJson('GET', "/finance/reports/keshbek?period={$period}", $this->token())->assertOk()->json('data');
    }

    /**
     * The stored rows as [date => [liability, issued, clawed_back, legacy_store_paid, redeemed, returned]].
     *
     * @return array<string, list<string>>
     */
    private function stored(): array
    {
        return DB::table('keshbek_daily_snapshots')->orderBy('date')->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->date => [(string) $row->liability, ...array_map(fn (string $column) => (string) $row->{$column}, self::MOVEMENTS)]])
            ->all();
    }

    /** A legacy, store-paid referral bonus as the code before owner decision 3's addition booked it. */
    private function legacyBonus(User $referrer, string $at, int $referredUserId): void
    {
        StoreTransaction::forceCreate([
            'store_id' => $this->store->id, 'type' => StoreTransactionType::COMMISSION->value, 'amount' => '5000.00',
            'balance_before' => '0.00', 'balance_after' => '5000.00', 'notes' => LedgerService::referralNote($referredUserId),
            'created_at' => $this->tashkent($at), 'updated_at' => $this->tashkent($at),
        ]);
        DB::table('users')->where('id', $referrer->id)->increment('balance', 5000);
    }

    /**
     * Asserts that the stored days of each month add up to that month's report, source by source, and that the last
     * stored day of a closed month holds the report's closing total.
     *
     * @param  list<string>  $periods
     */
    private function assertDaysAddUpToTheMonths(array $periods): void
    {
        foreach ($periods as $period) {
            $report = $this->month($period);
            $days = fn () => DB::table('keshbek_daily_snapshots')->where('date', '>=', "{$period}-01")->where('date', '<=', Carbon::createFromFormat('!Y-m', $period)->endOfMonth()->format('Y-m-d'));
            $this->assertGreaterThan(0, $days()->count(), "{$period} has stored days");
            foreach (['issued' => 'issued', 'clawed_back' => 'clawed_back', 'legacy_store_paid' => 'legacy_store_paid', 'redeemed' => 'spent', 'returned' => 'returned'] as $column => $source) {
                // Summed in the database as numeric: no float ever touches the comparison
                $this->assertSame($report[$source]['amount'], $days()->selectRaw("COALESCE(SUM({$column}), 0)::numeric(16,2)::text AS total")->value('total'), "{$period} {$column}");
            }
        }
    }

    /**
     * The first week of October 2026 through the real paths (the fixture the test plan names: a bonus, a clawback, a
     * spend, a partial and a full give-back), the job run each night at 00:07:
     *   1st  K's ten legacy store-paid bonuses (+50 000) and three platform bonuses (+15 000)       65 000
     *   2nd  one bonus taken back by a full refund (−5 000)                                         60 000
     *   3rd  K's 50 000 keshbek checkout, delivered (the store is credited 50 000 of real money)    10 000
     *   4th  20 000 of it given back by an approved refund request                                  30 000
     *   5th  the order refunded in full: the other 30 000 back                                      60 000
     *   6th  nothing
     * Every day's check is 0.00. Then the same days by the backfill give the same liabilities and movements, marked
     * `backfilled`; a balance edited by hand on the 7th shows as that day's `unexplained`; a night the job missed is
     * filled in by the next run.
     */
    public function test_nightly_rows_hold_the_day_check_and_the_backfill_gives_the_same_rows(): void
    {
        $k = $this->makeCustomer();
        $this->referrer = $k;

        $this->travelTo($this->tashkent('2026-10-01 12:00'));
        for ($i = 1; $i <= 10; $i++) {
            $this->legacyBonus($k, '2026-10-01 12:00', 900000 + $i);
        }
        $earned = [];
        for ($i = 0; $i < 3; $i++) {
            $friend = $this->makeCustomer(0, ['referred_by' => $k->id]);
            $friend->forceFill(['referred_by' => $k->id])->save();
            $earned[] = $this->deliveredOrder('platform_click', ['user_id' => $friend->id]);
        }
        $this->assertSame('65000.00', (string) $k->fresh()->balance);
        $this->nightly('2026-10-02');
        // An empty table: the first run writes yesterday alone, measured from the live balances
        $this->assertSame(['2026-10-01' => ['65000.00', '15000.00', '0.00', '50000.00', '0.00', '0.00']], $this->stored());

        $this->travelTo($this->tashkent('2026-10-02 12:00'));
        $admin = $this->makeStaff(UserRole::SUPER_ADMIN, null, null, ['store_id' => null]);
        $this->assertTrue(app(OrderStatusService::class)->refund($earned[0]->fresh(), $admin, 'Mijoz shikoyati')->changed);
        $this->nightly('2026-10-03');

        $this->travelTo($this->tashkent('2026-10-03 12:00'));
        $order = $this->checkout($k, 1, 'keshbek');
        foreach ([OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::DELIVERED] as $status) {
            app(OrderStatusService::class)->transition($order->fresh(), $status, $this->manager);
        }
        $this->assertSame('10000.00', (string) $k->fresh()->balance);
        $this->nightly('2026-10-04');

        $this->travelTo($this->tashkent('2026-10-04 12:00'));
        $requester = $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR));
        $approver = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        $request = $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $requester, ['amount' => '20000', 'reason' => 'Qisman qaytarish'])->assertCreated()->json('data');
        $this->adminJson('POST', "/refund-requests/{$request['id']}/approve", $approver, ['reason' => 'Tasdiqlandi'])->assertOk();
        $this->assertSame('30000.00', (string) $k->fresh()->balance);
        $this->nightly('2026-10-05');

        $this->travelTo($this->tashkent('2026-10-05 12:00'));
        $this->assertTrue(app(OrderStatusService::class)->refund($order->fresh(), $admin, 'Toʻliq qaytarish')->changed);
        $this->assertSame('60000.00', (string) $k->fresh()->balance);
        $this->nightly('2026-10-06');
        $this->nightly('2026-10-07');

        $measured = [
            //               liability    issued      clawed_back legacy      redeemed    returned
            '2026-10-01' => ['65000.00', '15000.00', '0.00', '50000.00', '0.00', '0.00'],
            '2026-10-02' => ['60000.00', '0.00', '5000.00', '0.00', '0.00', '0.00'],
            '2026-10-03' => ['10000.00', '0.00', '0.00', '0.00', '50000.00', '0.00'],
            '2026-10-04' => ['30000.00', '0.00', '0.00', '0.00', '0.00', '20000.00'],
            '2026-10-05' => ['60000.00', '0.00', '0.00', '0.00', '0.00', '30000.00'],
            '2026-10-06' => ['60000.00', '0.00', '0.00', '0.00', '0.00', '0.00'],
        ];
        $this->assertSame($measured, $this->stored());
        $this->assertSame(0, DB::table('keshbek_daily_snapshots')->where('backfilled', true)->count());

        $series = $this->daily('2026-10-01', '2026-10-06');
        $this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-06', 'days' => 6, 'timezone' => 'Asia/Tashkent', 'basis' => 'created_at'], $series['period']);
        $this->assertNull($series['backfilled_from']);
        $this->assertNotNull($series['computed_at']);
        // The first day of the series has no day before it; every other day's check is 0.00
        $this->assertSame([null, '0.00', '0.00', '0.00', '0.00', '0.00'], array_column($series['days'], 'unexplained'));
        $this->assertSame([1, 1, 1, 1, 1, 1], array_column($series['days'], 'holders'));
        $this->assertSame(
            ['date' => '2026-10-03', 'liability' => '10000.00', 'holders' => 1, 'issued' => '0.00', 'clawed_back' => '0.00', 'legacy_store_paid' => '0.00', 'redeemed' => '50000.00', 'returned' => '0.00', 'erased' => '0.00', 'unexplained' => '0.00', 'backfilled' => false],
            $series['days'][2],
        );

        // Run again: nothing is written (the same rows, the same computed_at)
        $before = DB::table('keshbek_daily_snapshots')->orderBy('date')->get()->all();
        $this->travelTo($this->tashkent('2026-10-07 03:00'));
        $this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-06', 'inserted' => 0, 'updated' => 0, 'unchanged' => 6, 'backfilled' => 0], app(KeshbekDailySeries::class)->refresh());
        $this->assertEquals($before, DB::table('keshbek_daily_snapshots')->orderBy('date')->get()->all());

        // paid_to_stores: the real money the store was credited for the keshbek order (delivered on the 3rd): what
        // LedgerService::hasSettlement finds for it — wallet settlement + the debt payoffs (booked negative). The three
        // Click orders' settlements are not keshbek's; the refund's reversal is not taken off
        $this->assertTrue(app(LedgerService::class)->hasSettlement($order->fresh()));
        $settled = StoreWalletTransaction::where('order_id', $order->id)->where('type', StoreTransactionType::SETTLEMENT->value)->get()
            ->concat(StoreTransaction::where('order_id', $order->id)->where('type', StoreTransactionType::TOPUP->value)->get());
        $this->assertSame(50000.0, $settled->sum(fn ($row) => abs((float) $row->amount)));
        $this->assertGreaterThan(0, StoreWalletTransaction::whereIn('order_id', array_map(fn (Order $o) => $o->id, $earned))->where('type', StoreTransactionType::SETTLEMENT->value)->count()
            + StoreTransaction::whereIn('order_id', array_map(fn (Order $o) => $o->id, $earned))->where('type', StoreTransactionType::TOPUP->value)->count());
        $this->assertSame(['count' => 1, 'amount' => '50000.00'], $this->month('2026-10')['paid_to_stores']);
        $this->assertSame(['count' => 0, 'amount' => '0.00'], $this->month('2026-09')['paid_to_stores']);
        // Review K3: what the two refunds took back from the store for that order (20 000 on the 4th, the rest on the
        // 5th), beside the gross figure; the refunded Click order's reversal is not keshbek's
        $this->assertSame(['count' => 1, 'amount' => '50000.00'], $this->month('2026-10')['reversed']);
        $this->assertSame(['count' => 0, 'amount' => '0.00'], $this->month('2026-09')['reversed']);
        $this->assertDaysAddUpToTheMonths(['2026-10']);

        // The backfill, on an empty table, is the job's code with a wider scope: the same liabilities and movements;
        // the past days are marked backfilled, the latest closed day is measured
        DB::table('keshbek_daily_snapshots')->delete();
        $this->artisan('analytics:keshbek-backfill', ['--dry-run' => true])->expectsOutputToContain('[dry run] 2026-10-01 .. 2026-10-06: 6 day(s) to insert')->assertSuccessful();
        $this->assertSame(0, DB::table('keshbek_daily_snapshots')->count());
        $this->artisan('analytics:keshbek-backfill')->expectsOutputToContain('2026-10-01 .. 2026-10-06: 6 day(s) inserted, 0 updated, 0 unchanged; 5 of them backfilled.')->assertSuccessful();
        $this->assertSame($measured, $this->stored());
        $this->assertSame(['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05'], DB::table('keshbek_daily_snapshots')->where('backfilled', true)->orderBy('date')->pluck('date')->map(fn ($date) => (string) $date)->all());
        $this->artisan('analytics:keshbek-backfill')->expectsOutputToContain('0 day(s) inserted, 0 updated, 6 unchanged')->assertSuccessful();

        $series = $this->daily('2026-10-01', '2026-10-06');
        $this->assertSame('2026-10-06', $series['backfilled_from']);
        $this->assertSame([true, true, true, true, true, false], array_column($series['days'], 'backfilled'));
        // Who held a balance on a past day is not recorded; nor on the 6th, measured at 03:00 (more than an hour after
        // its end: test_a_run_long_after_the_days_end_measures_the_liability_but_not_the_holders)
        $this->assertSame([null, null, null, null, null, null], array_column($series['days'], 'holders'));
        $this->assertSame([null, '0.00', '0.00', '0.00', '0.00', '0.00'], array_column($series['days'], 'unexplained'));

        // The 7th: a balance edited by hand, no record. The night after: the day's check shows it
        $this->travelTo($this->tashkent('2026-10-07 12:00'));
        DB::table('users')->where('id', $k->id)->increment('balance', 1000);
        $this->nightly('2026-10-08');
        // The 8th's night is missed; the next run fills the 8th in from the 9th (backfilled) and measures the 9th
        $this->nightly('2026-10-10');

        $series = $this->daily('2026-10-06', '2026-10-09');
        $this->assertSame(['60000.00', '61000.00', '61000.00', '61000.00'], array_column($series['days'], 'liability'));
        $this->assertSame(['0.00', '1000.00', '0.00', '0.00'], array_column($series['days'], 'unexplained'));
        $this->assertSame([false, false, true, false], array_column($series['days'], 'backfilled'));
        $this->assertSame('2026-10-09', $series['backfilled_from']);
        $this->assertSame('1000.00', $this->month('2026-10')['reconciliation']['difference']);
    }

    /**
     * Reconciliation: the days of each month add up to the month report, to the tiyin, also at the month's edges —
     * 23:30 on 30 September is the 30th, 00:10 on 1 October the 1st; a keshbek payment of 31 October 23:50 whose part
     * was given back at 00:05 on 1 November; a cancellation's give-back stamped in UTC (19:30 on 31 October = 00:30 on
     * 1 November in Tashkent). Rows as the code writes them (the month report's own boundary fixture).
     */
    public function test_the_days_of_a_month_add_up_to_the_month_report(): void
    {
        $u = $this->makeCustomer();
        $row = fn (string $type, string $amount, string $at, string $notes) => StoreTransaction::forceCreate([
            'store_id' => $this->store->id, 'type' => $type, 'amount' => $amount, 'balance_before' => '0.00', 'balance_after' => '0.00',
            'notes' => $notes, 'created_at' => $this->tashkent($at), 'updated_at' => $this->tashkent($at),
        ]);
        $row('referral_bonus', '5000.00', '2026-07-01 12:00', LedgerService::referralBonusNote(3));
        $row('referral_bonus', '5000.00', '2026-09-30 23:30', LedgerService::referralBonusNote(1));
        $row('referral_bonus', '5000.00', '2026-10-01 00:10', LedgerService::referralBonusNote(2));
        $row('referral_bonus', '-5000.00', '2026-10-10 12:00', LedgerService::referralClawbackNote(3, 'AB12'));
        $this->legacyBonus($u, '2026-10-15 12:00', 4);
        $keshbek = function (string $amount, string $at, ?array $payload, string $status = 'paid') use ($u): void {
            $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $u->id, 'payment_method' => 'keshbek', 'payment_owner' => 'PLATFORM', 'payment_status' => $status, 'total_price' => $amount]);
            $payment = Payment::create(['order_id' => $order->id, 'provider' => 'keshbek', 'amount' => $amount, 'status' => $status, 'payload' => $payload]);
            DB::table('payments')->where('id', $payment->id)->update(['created_at' => $this->tashkent($at), 'updated_at' => $this->tashkent($at)]);
        };
        $keshbek('10000.00', '2026-10-31 23:50', ['refunded_to_balance_parts' => [['refund_request_id' => 1, 'amount' => '3000.00', 'refunded_at' => '2026-11-01T00:05:00+05:00']]]);
        $keshbek('2000.00', '2026-10-02 12:00', ['refunded_to_balance' => 2000, 'refunded_at' => '2026-10-31T19:30:00+00:00'], 'refunded');
        // An amount with tiyin, and one the report cannot read (not counted, by either)
        $keshbek('1234.56', '2026-10-20 09:00', ['refunded_to_balance_parts' => [['amount' => '234.56', 'refunded_at' => '2026-10-21T08:00:00+05:00'], ['amount' => 'garbage', 'refunded_at' => '2026-10-21T08:00:00+05:00']]]);
        // The balances the code moved: +5 000 ×3 −5 000 +5 000 (legacy) −10 000 +3 000 −2 000 +2 000 −1 234.56 +234.56
        DB::table('users')->where('id', $u->id)->update(['balance' => '7000.00']);

        $this->travelTo($this->tashkent('2026-11-20 12:00'));
        $this->artisan('analytics:keshbek-backfill')->assertSuccessful();

        // From the day of the first movement to yesterday, a row a day
        $this->assertSame(['2026-07-01', '2026-11-19', 142], [DB::table('keshbek_daily_snapshots')->min('date'), DB::table('keshbek_daily_snapshots')->max('date'), DB::table('keshbek_daily_snapshots')->count()]);
        $this->assertDaysAddUpToTheMonths(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11']);

        $stored = $this->stored();
        $this->assertSame(['5000.00', '5000.00', '0.00', '0.00', '0.00', '0.00'], $stored['2026-07-01']);
        $this->assertSame(['10000.00', '5000.00', '0.00', '0.00', '0.00', '0.00'], $stored['2026-09-30']);
        $this->assertSame(['15000.00', '5000.00', '0.00', '0.00', '0.00', '0.00'], $stored['2026-10-01']);
        $this->assertSame(['13000.00', '0.00', '0.00', '0.00', '2000.00', '0.00'], $stored['2026-10-02']);
        $this->assertSame(['11765.44', '0.00', '0.00', '0.00', '1234.56', '0.00'], $stored['2026-10-20']);
        $this->assertSame(['12000.00', '0.00', '0.00', '0.00', '0.00', '234.56'], $stored['2026-10-21']);
        $this->assertSame(['2000.00', '0.00', '0.00', '0.00', '10000.00', '0.00'], $stored['2026-10-31']);
        // 1 November: the 3 000 part (00:05) and the cancellation's 2 000 (00:30 Tashkent, written in UTC)
        $this->assertSame(['7000.00', '0.00', '0.00', '0.00', '0.00', '5000.00'], $stored['2026-11-01']);
        $this->assertSame(['7000.00', '0.00', '0.00', '0.00', '0.00', '0.00'], $stored['2026-11-19']);

        // The last day of a month holds the month report's closing total; the first day its opening + the day
        foreach (['2026-07', '2026-08', '2026-09', '2026-10'] as $period) {
            $report = $this->month($period);
            $this->assertSame('0.00', $report['reconciliation']['difference']);
            $last = Carbon::createFromFormat('!Y-m', $period)->endOfMonth()->format('Y-m-d');
            $this->assertSame($report['reconciliation']['closing'], $stored[$last][0], "{$period} closing");
        }

        // A whole year is served, its checks all 0.00; the range is at most 366 days
        $series = $this->daily('2026-07-01', '2026-11-19');
        $this->assertCount(142, $series['days']);
        $this->assertSame([null, '0.00'], array_values(array_unique(array_column($series['days'], 'unexplained'))));
        // Everything before yesterday was computed back; the check means something from the first measured day on
        $this->assertSame('2026-11-19', $series['backfilled_from']);
    }

    /**
     * A movement dated back reaches its day at the next run, as it reaches the month report (owner decision B): a
     * legacy keshbek order whose debit left no payment row shows as that day's `unexplained` (−50 000); its refund
     * writes the missing row — spent at the order's placing, returned at the refund —, and the next nightly run
     * restates the past day: both checks are 0.00 and the days add up to the month again.
     */
    public function test_a_movement_dated_back_is_restated_into_its_day(): void
    {
        $customer = $this->makeCustomer();
        for ($i = 1; $i <= 10; $i++) {
            $this->legacyBonus($customer, '2026-10-01 12:00', 900000 + $i);
        }
        $this->nightly('2026-10-02');
        $this->nightly('2026-10-03');

        $this->travelTo($this->tashkent('2026-10-03 12:00'));
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'payment_method' => 'keshbek', 'payment_owner' => 'PLATFORM', 'payment_status' => PaymentStatus::PAID->value, 'total_price' => 50000]);
        DB::table('users')->where('id', $customer->id)->decrement('balance', 50000);
        foreach (['2026-10-04', '2026-10-05', '2026-10-06'] as $day) {
            $this->nightly($day);
        }
        $series = $this->daily('2026-10-01', '2026-10-05');
        $this->assertSame(['50000.00', '50000.00', '0.00', '0.00', '0.00'], array_column($series['days'], 'liability'));
        $this->assertSame([null, '0.00', '-50000.00', '0.00', '0.00'], array_column($series['days'], 'unexplained'));
        $this->assertSame('0.00', $series['days'][2]['redeemed']);

        $this->travelTo($this->tashkent('2026-10-06 12:00'));
        $admin = $this->makeStaff(UserRole::SUPER_ADMIN, null, null, ['store_id' => null]);
        $this->assertTrue(app(OrderStatusService::class)->refund($order->fresh(), $admin, 'Mijoz shikoyati')->changed);
        $this->assertSame('50000.00', (string) $customer->fresh()->balance);
        $this->nightly('2026-10-07');

        $series = $this->daily('2026-10-01', '2026-10-06');
        // The measured liabilities stay what the balances were; the 3rd now has its spend, the 6th the give-back
        $this->assertSame(['50000.00', '50000.00', '0.00', '0.00', '0.00', '50000.00'], array_column($series['days'], 'liability'));
        $this->assertSame(['0.00', '0.00', '50000.00', '0.00', '0.00', '0.00'], array_column($series['days'], 'redeemed'));
        $this->assertSame(['0.00', '0.00', '0.00', '0.00', '0.00', '50000.00'], array_column($series['days'], 'returned'));
        $this->assertSame([null, '0.00', '0.00', '0.00', '0.00', '0.00'], array_column($series['days'], 'unexplained'));
        $this->assertDaysAddUpToTheMonths(['2026-10']);
        $this->assertSame('0.00', $this->month('2026-10')['reconciliation']['difference']);
    }

    /**
     * finance.view reads the series (a member holding support + finance too; an operator does not); the range is
     * validated; by default the last 30 closed days. Nothing personal is in it: sums and counts.
     */
    public function test_the_endpoint_needs_finance_view_and_a_valid_range(): void
    {
        $this->legacyBonus($this->makeCustomer(), '2026-10-05 12:00', 7);
        $this->nightly('2026-10-06');
        $this->travelTo($this->tashkent('2026-10-06 12:00'));

        $this->adminJson('GET', '/finance/reports/keshbek/daily', $this->token(PlatformRole::OPERATOR))->assertForbidden();
        $this->adminJson('GET', '/finance/reports/keshbek/daily')->assertUnauthorized();
        $both = $this->makeMember(PlatformRole::SUPPORT, true, ['platform_roles' => [PlatformRole::SUPPORT->value, PlatformRole::FINANCE->value]]);
        $data = $this->adminJson('GET', '/finance/reports/keshbek/daily', $this->confirmedSession($both))->assertOk()->json('data');
        $this->assertSame(['from' => '2026-09-06', 'to' => '2026-10-05', 'days' => 30, 'timezone' => 'Asia/Tashkent', 'basis' => 'created_at'], $data['period']);
        $this->assertSame(
            [['date' => '2026-10-05', 'liability' => '5000.00', 'holders' => 1, 'issued' => '0.00', 'clawed_back' => '0.00', 'legacy_store_paid' => '5000.00', 'redeemed' => '0.00', 'returned' => '0.00', 'erased' => '0.00', 'unexplained' => null, 'backfilled' => false]],
            $data['days'],
        );
        $this->assertSame(['period', 'backfilled_from', 'computed_at', 'days'], array_keys($data));

        $viewer = $this->token(PlatformRole::VIEWER);
        $this->adminJson('GET', '/finance/reports/keshbek/daily?from=2026-10-01&to=2026-10-05', $viewer)->assertOk()->assertJsonCount(1, 'data.days');
        $this->adminJson('GET', '/finance/reports/keshbek/daily?from=2025-10-05&to=2026-10-05', $viewer)->assertOk()->assertJsonPath('data.period.days', 366);
        $invalid = [
            'from=2026-10-06&to=2026-10-05', 'from=2025-10-04&to=2026-10-05', 'from=2026-13-01', 'to=05.10.2026', 'from=yesterday',
            // Review K1: a year no series can hold (0001-01-05 less 29 days is before year 1: it was a 500), the floor
            // and the ceiling on both ends, and a date with a line feed in it
            'to=0001-01-05', 'from=0001-01-01&to=0001-01-05', 'to=0000-01-01', 'from=0000-00-00', 'from=0001-01-01', 'from=2019-12-31&to=2020-01-05',
            'to=2019-12-31', 'from=2101-01-01&to=2101-01-02', 'to=2101-01-01', 'to=2026-10-05%0A1', 'from=2026-10-01%0A%0D2&to=2026-10-05', 'from[]=2026-10-01',
        ];
        foreach ($invalid as $query) {
            $this->assertSame(422, $this->adminJson('GET', "/finance/reports/keshbek/daily?{$query}", $viewer)->status(), $query);
        }
        // A line feed after the date never reaches the rules (TrimStrings), nor the series: the plain date is served
        $this->adminJson('GET', '/finance/reports/keshbek/daily?from=2026-10-01%0A&to=2026-10-05%0A', $viewer)->assertOk()->assertJsonPath('data.period.from', '2026-10-01')->assertJsonPath('data.period.to', '2026-10-05');
        // The edges themselves are served; a default `from` never goes below the floor
        $this->adminJson('GET', '/finance/reports/keshbek/daily?to=2020-01-05', $viewer)->assertOk()->assertJsonPath('data.period', ['from' => '2020-01-01', 'to' => '2020-01-05', 'days' => 5, 'timezone' => 'Asia/Tashkent', 'basis' => 'created_at']);
        $this->adminJson('GET', '/finance/reports/keshbek/daily?from=2100-12-01&to=2100-12-31', $viewer)->assertOk()->assertJsonPath('data.days', []);
    }

    /**
     * The Excel export carries the paid_to_stores line and the month's days on a second sheet "Kunlik"; it still needs
     * admin.export and is audited (with the number of days written).
     */
    public function test_the_export_has_the_daily_sheet_and_the_paid_to_stores_line(): void
    {
        $k = $this->makeCustomer();
        $this->legacyBonus($k, '2026-10-05 12:00', 7);
        $this->legacyBonus($k, '2026-10-07 12:00', 8);
        $this->travelTo($this->tashkent('2026-11-02 12:00'));
        $this->artisan('analytics:keshbek-backfill', ['--from' => '2026-10-06'])->assertSuccessful();
        // --from cannot start before the first movement's day, nor leave a stored day out
        $this->assertSame('2026-10-06', DB::table('keshbek_daily_snapshots')->min('date'));
        $this->artisan('analytics:keshbek-backfill', ['--from' => '2020-01-01'])->assertSuccessful();
        $this->assertSame('2026-10-05', DB::table('keshbek_daily_snapshots')->min('date'));
        $this->artisan('analytics:keshbek-backfill', ['--from' => '2026-11-02'])->assertFailed();
        $this->artisan('analytics:keshbek-backfill', ['--from' => 'kecha'])->assertFailed();

        $this->adminJson('GET', '/finance/reports/keshbek/export?period=2026-10', $this->token(PlatformRole::VIEWER))->assertForbidden();
        $finance = $this->makeMember(PlatformRole::FINANCE);
        $response = $this->adminJson('GET', '/finance/reports/keshbek/export?period=2026-10', $this->confirmedSession($finance))->assertOk()->assertDownload('rizqim-keshbek-2026-10.xlsx');

        $reader = new Reader();
        $reader->open($response->baseResponse->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertSame(['Keshbek', 'Kunlik'], array_keys($sheets));
        $lines = array_column(array_filter($sheets['Keshbek'], fn (array $row) => count($row) >= 2), null, 0);
        $this->assertSame(0, (int) $lines["Restoranlarga to'langan (keshbek buyurtmalari, yalpi; harakatga kirmaydi)"][1]);
        $this->assertSame([0, 0], [(int) $lines["Shundan qaytarib olingan (qaytarilgan buyurtmalar)"][1], (int) $lines["Shundan qaytarib olingan (qaytarilgan buyurtmalar)"][2]]);
        $this->assertSame(10000, (int) $lines["Eski bonuslar (ovqatxona to'lagan)"][1]);
        // A header and the 27 days from the 5th to the 31st
        $this->assertCount(28, $sheets['Kunlik']);
        $this->assertSame('Kun', $sheets['Kunlik'][0][0]);
        $days = array_column(array_slice($sheets['Kunlik'], 1), null, 0);
        $this->assertSame(['2026-10-05', 5000, 5000], [$days['2026-10-05'][0], (int) $days['2026-10-05'][1], (int) $days['2026-10-05'][5]]);
        $this->assertSame([10000, 5000, 0, 'ha'], [(int) $days['2026-10-07'][1], (int) $days['2026-10-07'][5], (int) $days['2026-10-07'][8], $days['2026-10-07'][9]]);
        $this->assertSame(10000, (int) $days['2026-10-31'][1]);

        $entry = AuditLog::where('action', 'admin.finance.keshbek_report_exported')->sole();
        $this->assertSame($finance->id, (int) $entry->user_id);
        $this->assertSame(['2026-10', 27], [$entry->payload_json['period'], $entry->payload_json['days']]);
    }

    /**
     * Review K4: the 00:07 run is tried three times, and a second schedule runs the same job at 06:07. A run that
     * finds yesterday's row writes nothing; one that has to measure it more than an hour after the day's end (the
     * 06:07 run after a failed night, the backfill at noon) still measures the liability exactly — the live sum less
     * the movements since midnight — but not the holders: who held a balance at midnight is not known any more, and
     * the count of the morning would be a different day's. `holders` is null then (stored as -1: the column is NOT
     * NULL), as on a backfilled day.
     */
    public function test_a_run_long_after_the_days_end_measures_the_liability_but_not_the_holders(): void
    {
        $k = $this->makeCustomer();
        $this->legacyBonus($k, '2026-10-05 12:00', 7);
        // 03:00 on the 6th: a second customer gets a bonus (a movement after the day's end, a holder more)
        $this->legacyBonus($this->makeCustomer(), '2026-10-06 03:00', 8);

        // The night's run failed; the 06:07 one measures the 5th
        $this->travelTo($this->tashkent('2026-10-06 06:07'));
        (new SnapshotKeshbekJob())->handle();
        $day = $this->daily('2026-10-05', '2026-10-05')['days'][0];
        $this->assertSame(['2026-10-05', '5000.00', null, false, '5000.00'], [$day['date'], $day['liability'], $day['holders'], $day['backfilled'], $day['legacy_store_paid']]);
        $this->assertSame(-1, (int) DB::table('keshbek_daily_snapshots')->where('date', '2026-10-05')->value('holders'));

        // The next night is on time: the 6th has its holders, the 5th stays as it was measured
        $this->nightly('2026-10-07');
        $days = $this->daily('2026-10-05', '2026-10-06')['days'];
        $this->assertSame([[null, '5000.00', false], [2, '10000.00', false]], array_map(fn (array $day) => [$day['holders'], $day['liability'], $day['backfilled']], $days));
        $this->assertSame('0.00', $days[1]['unexplained']);

        // The retry of that run and the 06:07 schedule after it: the same job again, nothing is written
        $before = DB::table('keshbek_daily_snapshots')->orderBy('date')->get()->all();
        (new SnapshotKeshbekJob())->handle();
        $this->travelTo($this->tashkent('2026-10-07 06:07'));
        (new SnapshotKeshbekJob())->handle();
        $this->assertSame(['from' => '2026-10-05', 'to' => '2026-10-06', 'inserted' => 0, 'updated' => 0, 'unchanged' => 2, 'backfilled' => 0], app(KeshbekDailySeries::class)->refresh());
        $this->assertEquals($before, DB::table('keshbek_daily_snapshots')->orderBy('date')->get()->all());

        // Up to an hour after midnight the holders are still the day's; later they are not
        DB::table('keshbek_daily_snapshots')->delete();
        $this->travelTo($this->tashkent('2026-10-08 01:00:00'));
        (new SnapshotKeshbekJob())->handle();
        $this->assertSame(2, $this->daily('2026-10-07', '2026-10-07')['days'][0]['holders']);
        DB::table('keshbek_daily_snapshots')->delete();
        $this->travelTo($this->tashkent('2026-10-08 01:00:01'));
        (new SnapshotKeshbekJob())->handle();
        $this->assertNull($this->daily('2026-10-07', '2026-10-07')['days'][0]['holders']);
    }

    /**
     * Review K (nit): a movement dated absurdly far back — a payload time is any ISO 8601 time, here the year 1900 on
     * a backfilled keshbek payment — cannot make the backfill write a row per day since then: the series never starts
     * before the platform's first day (the day of its first user or order).
     */
    public function test_the_backfill_never_starts_before_the_platforms_first_day(): void
    {
        $k = $this->makeCustomer();
        $this->legacyBonus($k, '2026-10-05 12:00', 7);
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $k->id, 'payment_method' => 'keshbek', 'payment_owner' => 'PLATFORM', 'payment_status' => 'refunded', 'total_price' => '1000']);
        Payment::create(['order_id' => $order->id, 'provider' => 'keshbek', 'amount' => '1000', 'status' => 'refunded', 'payload' => [
            'backfilled_without_debit_record' => true, 'debited_at' => '1900-01-01T12:00:00+05:00', 'refunded_to_balance' => 1000, 'refunded_at' => '1900-01-02T12:00:00+05:00',
        ]]);
        DB::table('users')->update(['created_at' => $this->tashkent('2026-09-28 10:00')]);
        DB::table('orders')->update(['created_at' => $this->tashkent('2026-09-30 10:00')]);

        $this->travelTo($this->tashkent('2026-10-08 12:00'));
        $this->artisan('analytics:keshbek-backfill')->expectsOutputToContain('2026-09-28 .. 2026-10-07: 10 day(s) inserted')->assertSuccessful();
        $this->assertSame(['2026-09-28', 10], [DB::table('keshbek_daily_snapshots')->min('date'), DB::table('keshbek_daily_snapshots')->count()]);
        // --from earlier than that day changes nothing
        $this->artisan('analytics:keshbek-backfill', ['--from' => '2020-01-01'])->expectsOutputToContain('0 day(s) inserted, 0 updated, 10 unchanged')->assertSuccessful();
        $this->assertSame(['5000.00', '0.00'], [$this->stored()['2026-10-07'][0], $this->stored()['2026-09-28'][0]]);
    }

    /**
     * The job: on the `reports` queue, scheduled at 00:07 and again at 06:07 Asia/Tashkent, tried three times. A run reads in one transaction and writes in
     * another, under an advisory lock taken before the table is read; every write is a query-builder insert or update
     * of keshbek_daily_snapshots (no raw write, no upsert, nothing else is written).
     */
    public function test_the_job_is_scheduled_and_writes_only_its_table_under_a_lock(): void
    {
        $this->assertSame('reports', (new SnapshotKeshbekJob())->queue);
        $events = array_values(array_filter(app(Schedule::class)->events(), fn ($event) => str_starts_with((string) $event->description, 'keshbek-snapshot-')));
        // Review K4: 00:07, and 06:07 again (a night whose run failed is measured the same morning); three tries
        $this->assertSame(
            [['7 0 * * *', 'Asia/Tashkent', true], ['7 6 * * *', 'Asia/Tashkent', true]],
            array_map(fn ($event) => [$event->expression, $event->timezone instanceof \DateTimeZone ? $event->timezone->getName() : (string) $event->timezone, $event->withoutOverlapping], $events),
        );
        $this->assertNotSame($events[0]->mutexName(), $events[1]->mutexName(), 'each run has its own overlap lock');
        $this->assertSame([3, [60, 300]], [(new SnapshotKeshbekJob())->tries, (new SnapshotKeshbekJob())->backoff]);

        $this->legacyBonus($this->makeCustomer(), '2026-10-03 12:00', 7);
        $this->nightly('2026-10-05');

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $this->travelTo($this->tashkent('2026-10-08 00:07'));
        (new SnapshotKeshbekJob())->handle();

        $writes = array_values(array_filter($queries, fn (string $sql) => preg_match('/^\s*(insert|update|delete|with|merge|truncate|alter|create|drop)\b/i', $sql) === 1));
        // The 5th..7th are new (two filled in, one measured); the 4th is unchanged
        $this->assertCount(1, $writes);
        $this->assertStringStartsWith('insert into "keshbek_daily_snapshots"', $writes[0]);
        $this->assertStringNotContainsStringIgnoringCase('returning', $writes[0]);
        $this->assertStringNotContainsStringIgnoringCase('on conflict', $writes[0]);
        $lock = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'pg_advisory_xact_lock')));
        $firstTableRead = array_key_last(array_filter($queries, fn (string $sql) => preg_match('/^select \* from "keshbek_daily_snapshots"/', $sql) === 1));
        $this->assertNotNull($lock);
        $this->assertGreaterThan($lock, $firstTableRead, 'the stored rows are read under the lock');
        $this->assertSame(['2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07'], array_keys($this->stored()));
        $this->assertSame([false, true, true, false], DB::table('keshbek_daily_snapshots')->orderBy('date')->pluck('backfilled')->all());

        // A changed movement of a stored day is an update of that day alone
        $queries = [];
        StoreTransaction::forceCreate([
            'store_id' => $this->store->id, 'type' => 'referral_bonus', 'amount' => '5000.00', 'balance_before' => '0.00', 'balance_after' => '0.00',
            'notes' => LedgerService::referralBonusNote(9), 'created_at' => $this->tashkent('2026-10-06 10:00'), 'updated_at' => $this->tashkent('2026-10-06 10:00'),
        ]);
        (new SnapshotKeshbekJob())->handle();
        $updates = array_values(array_filter($queries, fn (string $sql) => preg_match('/^\s*update\b/i', $sql) === 1));
        // The 6th (its movement) and the 5th (backfilled from the 6th: its liability follows)
        $this->assertCount(2, $updates);
        $this->assertStringStartsWith('update "keshbek_daily_snapshots" set', $updates[0]);
        $this->assertSame(['5000.00', '0.00', '5000.00', '5000.00'], array_column($this->stored(), 0));
        $this->assertSame('5000.00', $this->stored()['2026-10-06'][1]);
    }
}
