<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\HourlySales;
use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Jobs\SendOwnerDailyReport;
use App\Models\Order;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\Payment;
use App\Models\Store;
use App\Services\Finance\Billing\Entitlements;
use App\Services\Telegram\TelegramBotApi;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * H wave, the review's findings: an attempt that dies is never sent again to a chat that got the report; a void is
 * counted once however many tills were open; a locked store gets no test send; the hourly online columns and the
 * export's days sheet agree with the day report; a lost pending run is queued again; one store's error does not stop
 * the dispatcher; the export reads the period's shifts once; a switched-off report has no due time and old runs are
 * pruned; an online order paid on a terminal outside a shift is counted once; the export's totals block adds up; a
 * new send time skips no day; a bad request is not called an unreachable chat.
 */
class HWaveReviewFixesTest extends TestCase
{
    use OwnerReportFixtures;
    use RefreshDatabase;

    /** Monday; local time is UTC+5 */
    private const DAY = '2026-12-14';

    /** @var list<string> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.telegram.bot_token' => '123456:fake-token']);
        $this->travelTo(Carbon::parse(self::DAY . ' 05:00:00', 'UTC')); // 10:00 in Tashkent
        $this->setUpPosBilling();
        $this->telegram();
    }

    /**
     * Telegram accepts every message; $answer(chat) may throw or return [status, description] to refuse.
     *
     * @param  (callable(string): (array{0: int, 1: string}|null))|null  $answer
     */
    private function telegram(?callable $answer = null): void
    {
        $this->sent = [];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function (Request $request) use ($answer) {
            $chat = (string) $request['chat_id'];
            $refusal = $answer !== null ? $answer($chat) : null;
            if ($refusal !== null) {
                return Http::response(['ok' => false, 'error_code' => $refusal[0], 'description' => $refusal[1]], $refusal[0]);
            }
            $this->sent[] = $chat;

            return Http::response(['ok' => true, 'result' => ['message_id' => 1]]);
        });
    }

    private function reports(): OwnerDailyReports
    {
        return app(OwnerDailyReports::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function setting(string $dueUtc, array $attributes = [], ?Store $store = null): OwnerReportSetting
    {
        return OwnerReportSetting::updateOrCreate(['store_id' => ($store ?? $this->store)->id], $attributes + [
            'enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners', 'per_branch' => false, 'next_due_at' => Carbon::parse($dueUtc, 'UTC'),
        ]);
    }

    private function pendingRun(string $day = self::DAY): OwnerReportRun
    {
        return OwnerReportRun::create(['store_id' => $this->store->id, 'business_date' => $day, 'status' => 'pending', 'due_at' => now()]);
    }

    private function job(OwnerReportRun $run): SendOwnerDailyReport
    {
        return new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, $run->business_date->toDateString(), $run->id);
    }

    private function online(?int $branchId, string $total = '50000'): Order
    {
        return Order::create([
            'store_id' => $this->store->id, 'branch_id' => $branchId, 'user_id' => $this->cashier->id, 'status' => OrderStatus::DELIVERED,
            'order_type' => 'delivery', 'channel' => 'telegram', 'payment_method' => 'cash', 'payment_owner' => 'STORE', 'commission_amount' => 0,
            'total_price' => $total, 'subtotal' => $total, 'version' => 1,
        ]);
    }

    // 1

    public function test_an_attempt_that_dies_is_not_tried_again_and_no_chat_gets_the_report_twice(): void
    {
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->setting(self::DAY . ' 18:30:00');
        $run = $this->pendingRun();

        // An exception or a timeout ends the job at once (failed() marks the run), whatever $tries allows for 429
        $job = $this->job($run);
        $this->assertSame(1, $job->maxExceptions);
        $this->assertTrue($job->failOnTimeout);
        $this->assertSame(5, $job->tries);

        // The attempt dies at the second owner, after the first one got the report
        $this->telegram(fn (string $chat) => $chat === (string) $coOwner->telegram_id ? throw new \RuntimeException('unexpected error mid-send') : null);
        $died = null;
        try {
            $job->handle(app(TelegramBotApi::class));
        } catch (\RuntimeException $e) {
            $died = $e;
        }
        $this->assertNotNull($died);
        $this->assertSame([(string) $this->owner->telegram_id], $this->sent);
        // What went out is kept at once, not only when the attempt ends well
        $this->assertCount(1, $run->refresh()->totals['delivered']['daily']);

        // Whoever runs the pending run again (the queue after a killed worker, the dispatcher's re-queue): the first
        // owner is not sent the report a second time
        $this->telegram();
        $this->job($run)->handle(app(TelegramBotApi::class));
        $this->assertSame([(string) $coOwner->telegram_id], $this->sent);
        $this->assertSame(OwnerReportRun::SENT, $run->refresh()->status);

        // The queue's answer to an exception is failed(): unknown, and nothing more is sent
        $second = $this->pendingRun('2026-12-13');
        $this->sale($this->shiftOn('2026-12-13'), [['Osh', '2', '70000']], '2026-12-13 08:00:00');
        $this->job($second)->failed($died);
        $this->assertSame(OwnerReportRun::UNKNOWN, $second->refresh()->status);
        $this->telegram();
        $this->job($second)->handle(app(TelegramBotApi::class));
        $this->assertSame([], $this->sent);
    }

    // 2

    public function test_a_void_is_counted_once_however_many_tills_of_the_branch_were_open(): void
    {
        $a = $this->shiftOn(self::DAY, null, self::DAY . ' 03:00:00');
        $this->shiftOn(self::DAY, null, self::DAY . ' 03:30:00');
        $bill = $this->sale($a, [['Osh', '1', '35000'], ['Choy', '1', '5000']], self::DAY . ' 08:00:00');
        OrderItem::where('order_id', $bill->order_id)->where('product_name', 'Choy')->update(['voided_at' => self::DAY . ' 07:00:00']);
        // A void of the other branch, in its own shift
        $other = $this->shiftOn(self::DAY, $this->otherBranch->id, self::DAY . ' 04:00:00');
        $otherBill = $this->sale($other, [['Lagmon', '1', '40000'], ['Non', '1', '3000']], self::DAY . ' 08:00:00');
        OrderItem::where('order_id', $otherBill->order_id)->where('product_name', 'Non')->update(['voided_at' => self::DAY . ' 09:00:00']);
        // A void outside every shift's time is nobody's, as in the shift reports
        $late = $this->posOrder([['Suv', '1', '2000']]);
        OrderItem::where('order_id', $late->id)->update(['voided_at' => '2026-12-16 09:00:00']);

        $day = app(DayReport::class);
        $report = $day->build($this->store, $day->branchesOf($this->store), self::DAY, true);

        $this->assertCount(3, $report['shifts']);
        $this->assertSame(['count' => 2, 'amount' => '8000.00'], $report['voids']);
        $this->assertSame(['count' => 1, 'amount' => '5000.00'], $day->build($this->store, [$this->branch], self::DAY)['voids']);
        // The takings stay the sum of the shifts' reports
        $this->assertSame('83000.00', $report['sales']['received']);
    }

    // 3

    public function test_a_locked_store_gets_no_test_send(): void
    {
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->partialMock(Entitlements::class, fn ($mock) => $mock->shouldReceive('settingsLocked')->andReturn(true));
        $this->assertSame('subscription_locked', $this->reports()->pausedReason($this->store));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/reports/daily-settings/test', ['date' => self::DAY])
            ->assertStatus(422)->assertJsonPath('data.reason', 'paused');
        $this->assertSame([], $this->sent);

        // A test send queued before the lock sends nothing either
        (new SendOwnerDailyReport(SendOwnerDailyReport::TEST, $this->store->id, self::DAY))->handle(app(TelegramBotApi::class));
        $this->assertSame([], $this->sent);
    }

    // 4

    public function test_the_hourly_online_columns_and_the_export_days_sheet_equal_the_day_reports_online_part(): void
    {
        $shift = $this->shiftOn(self::DAY);
        $this->online(null, '30000'); // an order without a branch: in the whole store's figures
        $failed = $this->online($this->branch->id); // a failed card attempt at the till, then paid to the courier
        Payment::create(['order_id' => $failed->id, 'store_id' => $this->store->id, 'provider' => 'card', 'amount' => '50000', 'status' => 'failed',
            'shift_id' => $shift->id, 'device_id' => $this->till['device']->id]);

        $day = app(DayReport::class);
        $report = $day->build($this->store, $day->branchesOf($this->store), self::DAY, true);
        $this->assertSame(['orders' => 2, 'revenue' => '80000.00'], $report['online']);

        $hourly = app(HourlySales::class)->build($this->store, null, self::DAY, self::DAY);
        $this->assertSame(2, array_sum(array_column($hourly['hours'], 'online_orders')));
        $this->assertSame('80000.00', Money::sum(...array_column($hourly['hours'], 'online_revenue'))->toString());
        // One branch: its own orders only, as the day report of that branch
        $branch = app(HourlySales::class)->build($this->store, $this->branch, self::DAY, self::DAY);
        $this->assertSame(1, array_sum(array_column($branch['hours'], 'online_orders')));

        // The accountant's days sheet: the orders without a branch on a row of their own in a whole-store workbook
        $days = app(AccountingExport::class)->build($this->store, null, self::DAY, self::DAY)['days'];
        $this->assertSame('80000.00', Money::sum(...array_column($days, 'online'))->toString());
        $this->assertSame(['Filialsiz' => '30000.00'], array_column(array_filter($days, fn (array $row) => $row['branch'] === 'Filialsiz'), 'online', 'branch'));
        $one = app(AccountingExport::class)->build($this->store, $this->branch, self::DAY, self::DAY)['days'];
        $this->assertSame('50000.00', Money::sum(...array_column($one, 'online'))->toString());
    }

    // 5

    public function test_a_pending_run_lost_by_the_queue_is_queued_again_and_never_sent_twice(): void
    {
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->setting('2026-12-15 18:30:00');
        $run = $this->pendingRun();
        // The first attempt reached the first owner and was lost
        $key = substr(hash('sha256', $this->owner->telegram_id . '|0'), 0, 16);
        $run->forceFill(['totals' => ['delivered' => ['daily' => [$key]]]])->save();

        // Still young: the queue may well hold it
        Bus::fake([SendOwnerDailyReport::class]);
        $this->travelTo(now()->addMinutes(29));
        $this->assertSame(0, $this->reports()->dispatchDue()['requeued']);
        Bus::assertNotDispatched(SendOwnerDailyReport::class);

        // Half an hour without a sign of life: queued again, once
        $this->travelTo(now()->addMinutes(2));
        $this->assertSame(1, $this->reports()->dispatchDue()['requeued']);
        $this->assertSame(0, $this->reports()->dispatchDue()['requeued']);
        Bus::assertDispatchedTimes(SendOwnerDailyReport::class, 1);
        Bus::assertDispatched(SendOwnerDailyReport::class, fn (SendOwnerDailyReport $job) => $job->kind === SendOwnerDailyReport::DAILY && $job->runId === $run->id && $job->storeId === $this->store->id);

        // The re-queued job sends only what did not go out
        $this->job($run)->handle(app(TelegramBotApi::class));
        $this->assertSame([(string) $coOwner->telegram_id], $this->sent);
        $this->assertSame(OwnerReportRun::SENT, $run->refresh()->status);

        // A run lost for days is closed as unknown instead of being sent late
        $old = OwnerReportRun::create(['store_id' => $this->store->id, 'business_date' => '2026-12-10', 'status' => 'pending', 'due_at' => Carbon::parse('2026-12-10 18:30:00', 'UTC')]);
        $this->travelTo(now()->addMinutes(31));
        $this->assertSame(0, $this->reports()->dispatchDue()['requeued']);
        $this->assertSame([OwnerReportRun::UNKNOWN, 'worker_lost'], [$old->refresh()->status, $old->error]);
        Bus::assertDispatchedTimes(SendOwnerDailyReport::class, 1);
    }

    // 6

    public function test_one_stores_error_does_not_stop_the_dispatcher_for_the_others(): void
    {
        Bus::fake([SendOwnerDailyReport::class]);
        $broken = $this->makeStore('Buzilgan');
        // A send time nobody can parse, first in the dispatcher's order
        $this->setting(self::DAY . ' 18:00:00', ['send_time' => 'zz:zz'], $broken);
        $this->setting(self::DAY . ' 18:30:00');

        $this->travelTo(Carbon::parse(self::DAY . ' 18:30:00', 'UTC'));
        $done = $this->reports()->dispatchDue();

        $this->assertSame(1, $done['queued']);
        Bus::assertDispatched(SendOwnerDailyReport::class, fn (SendOwnerDailyReport $job) => $job->storeId === $this->store->id);
        $this->assertSame(1, OwnerReportRun::where('store_id', $this->store->id)->count());
        // Nothing of the failed store stays, and it is not the first due row any more
        $this->assertSame(0, OwnerReportRun::where('store_id', $broken->id)->count());
        $this->assertTrue(OwnerReportSetting::where('store_id', $broken->id)->sole()->next_due_at->greaterThan(now()));
    }

    // 7

    public function test_a_93_day_export_reads_the_shifts_once_and_shows_the_day_reports_figures(): void
    {
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00', 'card', ['discount' => '5000', 'service_charge_amount' => '6000']);
        $this->sale($this->shiftOn('2026-11-02', $this->otherBranch->id), [['Lagmon', '1', '40000']], '2026-11-02 08:00:00');
        $this->online($this->branch->id, '20000')->forceFill(['created_at' => '2026-10-01 10:00:00'])->save();

        // Closed shifts keep their Z report: reading a day costs no query per shift
        foreach (\App\Models\PosShift::all() as $shift) {
            $shift->forceFill(['summary' => app(\App\Domain\Pos\Shifts\ShiftReport::class)->build($shift)])->save();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $days = app(AccountingExport::class)->build($this->store, null, '2026-09-13', self::DAY)['days'];
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Not a query per day and branch (it was about four per day and branch: several hundred)
        $this->assertLessThan(20, $queries);

        // Each row is DayReport::summary() of that day and branch
        $this->assertSame(['2026-10-01', '2026-11-02', self::DAY], array_column($days, 'date'));
        $reports = app(DayReport::class);
        foreach ([[self::DAY, $this->branch], ['2026-11-02', $this->otherBranch], ['2026-10-01', $this->branch]] as [$date, $branch]) {
            $summary = $reports->summary($this->store, [$branch], $date);
            $row = collect($days)->firstWhere('date', $date);
            $this->assertSame((string) $branch->name, $row['branch']);
            $this->assertSame([$summary['sales']['bills'], $summary['sales']['received'], $summary['sales']['refunded'], $summary['discounts']['amount'], $summary['sales']['service_charge'], $summary['online']['revenue']],
                [$row['bills'], $row['revenue'], $row['refunded'], $row['discount'], $row['service_charge'], $row['online']]);
            $this->assertSame(array_column($summary['by_tender'], 'amount', 'tender')['card'], $row['card']);
        }
        $this->assertSame(['71000.00', '5000.00', '6000.00', '71000.00'], [$days[2]['revenue'], $days[2]['discount'], $days[2]['service_charge'], $days[2]['card']]);
    }

    // 8

    public function test_a_switched_off_report_has_no_due_time_and_old_runs_are_pruned(): void
    {
        $data = ['enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners'];
        $this->reports()->update($this->store, $data, $this->owner);
        $this->assertNotNull(OwnerReportSetting::sole()->next_due_at);

        // Off: the dispatcher's index holds no moment for the store
        $this->reports()->update($this->store, ['enabled' => false] + $data, $this->owner);
        $this->assertNull(OwnerReportSetting::sole()->next_due_at);
        $this->assertNull($this->reports()->present($this->store, OwnerReportSetting::sole())['next_due_at']);

        // On again: from the next send time
        $this->reports()->update($this->store, $data, $this->owner);
        $this->assertSame(self::DAY . ' 18:30:00', OwnerReportSetting::sole()->next_due_at->toDateTimeString());

        // Runs older than 400 days go with the daily model:prune
        $kept = OwnerReportRun::create(['store_id' => $this->store->id, 'business_date' => now()->subDays(399)->toDateString(), 'status' => 'sent', 'due_at' => now()->subDays(399)]);
        OwnerReportRun::create(['store_id' => $this->store->id, 'business_date' => now()->subDays(402)->toDateString(), 'status' => 'sent', 'due_at' => now()->subDays(402)]);
        $this->artisan('model:prune', ['--model' => [OwnerReportRun::class]])->assertSuccessful();
        $this->assertSame([$kept->id], OwnerReportRun::pluck('id')->all());
    }

    // 9

    public function test_an_online_order_paid_on_a_terminal_outside_a_shift_is_counted_once(): void
    {
        $this->sale($this->shiftOn(self::DAY), [['Osh', '1', '40000']], self::DAY . ' 08:00:00');
        // A delivery paid on the terminal, the payment arrived after the shift was closed: no shift
        $order = $this->online($this->branch->id, '64000');
        $order->forceFill(['business_date' => self::DAY])->save();
        Payment::create(['order_id' => $order->id, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '64000', 'status' => 'paid',
            'paid_at' => now(), 'offline_paid_at' => now(), 'shift_id' => null, 'device_id' => $this->till['device']->id]);
        // A till order's payment outside a shift stays on its own line
        $late = $this->posOrder([['Norin', '1', '180000']]);
        $late->forceFill(['business_date' => self::DAY])->save();
        Payment::create(['order_id' => $late->id, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '180000', 'status' => 'paid',
            'paid_at' => now(), 'offline_paid_at' => now(), 'shift_id' => null, 'device_id' => $this->till['device']->id]);

        $day = app(DayReport::class);
        $report = $day->build($this->store, $day->branchesOf($this->store), self::DAY, true);

        $this->assertSame(['orders' => 1, 'revenue' => '64000.00'], $report['online']);
        $this->assertSame(['count' => 1, 'amount' => '180000.00'], $report['unassigned_payments']);
        $this->assertSame('40000.00', $report['sales']['received']);
        $this->assertSame('104000.00', $report['grand_total']);
    }

    // 10

    public function test_the_sales_block_lines_add_up_to_the_total_when_a_bill_line_has_no_row(): void
    {
        $shift = $this->shiftOn(self::DAY);
        $bill = $this->sale($shift, [['Osh', '2', '70000'], ['Choy', '1', '5000']], self::DAY . ' 08:00:00', 'cash', ['discount' => '3000', 'service_charge_amount' => '7000']);
        // A line the bill kept in its subtotal but that has no row above any more
        OrderBillItem::where('bill_id', $bill->id)->where('amount', '5000.00')->delete();

        $sales = app(AccountingExport::class)->build($this->store, null, self::DAY, self::DAY)['sales'];
        $lines = $sales['totals']['lines'];

        $this->assertSame('70000.00', Money::sum(...array_column($sales['rows'], 'amount'))->toString());
        $labels = array_column($lines, 1, 0);
        $this->assertSame('70000.00', $labels['Taomlar jami']);
        $this->assertSame('5000.00', $labels["Qatorlarda ko'rsatilmagan"]);
        $this->assertSame('79000.00', $labels['Jami']);
        // Every line above Jami, added up, is Jami
        $this->assertSame($labels['Jami'], Money::sum(...array_column(array_filter($lines, fn (array $line) => !$line[2]), 1))->toString());
    }

    // 11

    public function test_moving_the_send_time_from_morning_to_evening_does_not_skip_a_day(): void
    {
        Bus::fake([SendOwnerDailyReport::class]);
        // 06:00: the 14th is reported on the 15th at 06:00 local (01:00 UTC)
        $this->setting('2026-12-15 01:00:00', ['send_time' => '06:00']);
        // 21:00 local on the 14th: the owner moves the report to 20:00
        $this->travelTo(Carbon::parse(self::DAY . ' 16:00:00', 'UTC'));
        $this->reports()->update($this->store, ['enabled' => true, 'send_time' => '20:00', 'recipients' => 'owners'], $this->owner);

        // The 14th still comes at the old time, once
        $this->assertSame('2026-12-15 01:00:00', OwnerReportSetting::sole()->next_due_at->toDateTimeString());
        $this->travelTo(Carbon::parse('2026-12-15 01:00:00', 'UTC'));
        $this->assertSame(1, $this->reports()->dispatchDue()['queued']);
        $this->assertSame([self::DAY], OwnerReportRun::pluck('business_date')->map->toDateString()->all());
        // Then the new time: the 15th at 20:00 local
        $this->assertSame('2026-12-15 15:00:00', OwnerReportSetting::sole()->next_due_at->toDateTimeString());
        $this->travelTo(Carbon::parse('2026-12-15 15:00:00', 'UTC'));
        $this->reports()->dispatchDue();
        $this->assertSame([self::DAY, '2026-12-15'], OwnerReportRun::orderBy('business_date')->pluck('business_date')->map->toDateString()->all());

        // A time that reports the same day moves at once (20:00 to 23:30 at noon: both report today)
        $this->travelTo(Carbon::parse('2026-12-16 07:00:00', 'UTC'));
        $this->reports()->update($this->store, ['enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners'], $this->owner);
        $this->assertSame('2026-12-16 18:30:00', OwnerReportSetting::sole()->next_due_at->toDateTimeString());
    }

    public function test_a_bad_request_or_a_bad_token_is_not_called_an_unreachable_chat(): void
    {
        $send = function (string $day, int $status, string $description): array {
            $this->sale($this->shiftOn($day), [['Osh', '2', '70000']], $day . ' 08:00:00');
            $this->setting('2026-12-30 18:30:00');
            $run = $this->pendingRun($day);
            $this->telegram(fn () => [$status, $description]);
            $this->job($run)->handle(app(TelegramBotApi::class));

            return [$run->refresh()->status, OwnerReportSetting::sole()->last_error];
        };

        // The owner can do something about these: start the bot again, link the group again
        $this->assertSame([OwnerReportRun::FAILED, 'chat_unreachable'], $send('2026-12-10', 403, 'Forbidden: bot was blocked by the user'));
        $this->assertSame([OwnerReportRun::FAILED, 'chat_unreachable'], $send('2026-12-11', 400, 'Bad Request: chat not found'));
        // These are ours (a bad token, a message Telegram does not take): not the owner's chat
        $this->assertSame([OwnerReportRun::FAILED, 'telegram_failed'], $send('2026-12-12', 401, 'Unauthorized'));
        $this->assertSame([OwnerReportRun::FAILED, 'telegram_failed'], $send('2026-12-13', 400, 'Bad Request: message is too long'));
    }
}
