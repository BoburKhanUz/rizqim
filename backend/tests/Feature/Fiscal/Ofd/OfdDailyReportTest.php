<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\OfdDailyReportSender;
use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\OfdDailyReport;
use App\Models\OfdMarketplaceReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Wave F step C2: the daily report (technical instruction 6.3): per VFM per Tashkent day, from the receipts the OFD
 * accepted, sent once, skipped on an empty day, repeated until the OFD takes it. Platform-level: it reads the journal
 * of every store, from the scheduler (no tenant).
 */
class OfdDailyReportTest extends TestCase
{
    use OfdOpsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdOps();
    }

    private function sender(): OfdDailyReportSender
    {
        return app(OfdDailyReportSender::class);
    }

    public function test_the_report_is_summed_per_kind_from_the_accepted_receipts_of_the_tashkent_day(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal, ['card' => 100_000_00, 'vat' => 10_714_29]);
        $this->journal($terminal, ['card' => 50_000_00, 'cash' => 1_000_00, 'vat' => 5_464_29, 'store_id' => $this->foreignStore->id]);
        $this->journal($terminal, ['is_refund' => true, 'card' => 20_000_00, 'vat' => 2_142_86]);
        $this->journal($terminal, ['kind' => 1, 'card' => 10_000_00, 'vat' => 0]);
        $this->journal($terminal, ['kind' => 1, 'is_refund' => true, 'card' => 10_000_00, 'vat' => 0]);
        $this->journal($terminal, ['kind' => 2, 'card' => 5_000_00, 'vat' => 535_71]);
        // The edges of the day: 00:00:00 Tashkent belongs to it, the next 00:00:00 does not; yesterday's last second neither
        $this->journal($terminal, ['receipt_time' => $this->tashkent(1, '00:00:00'), 'card' => 1_00, 'vat' => 0]);
        $this->journal($terminal, ['receipt_time' => $this->tashkent(0, '00:00:00'), 'card' => 7_777_00]);
        $this->journal($terminal, ['receipt_time' => $this->tashkent(2, '23:59:59'), 'card' => 8_888_00]);
        // Not accepted: never in a report
        foreach ([OfdMarketplaceReceipt::ALLOCATED, OfdMarketplaceReceipt::REJECTED, OfdMarketplaceReceipt::REPLACED] as $status) {
            $this->journal($terminal, ['status' => $status, 'card' => 9_999_00]);
        }
        // Another VFM's receipts
        $other = $this->installTerminal(activate: false);
        $this->journal($other, ['card' => 3_000_00, 'vat' => 0]);

        $date = $this->tashkentDate();
        $this->assertSame([
            'ReportDate' => $date,
            'TotalCount' => 7,
            'PurchaseReceipt' => [
                'Sale' => ['Count' => 3, 'Cash' => 1_000_00, 'Card' => 150_001_00, 'VAT' => 16_178_58],
                'Refund' => ['Count' => 1, 'Cash' => 0, 'Card' => 20_000_00, 'VAT' => 2_142_86],
            ],
            'AdvanceReceipt' => [
                'Sale' => ['Count' => 1, 'Cash' => 0, 'Card' => 10_000_00, 'VAT' => 0],
                'Refund' => ['Count' => 1, 'Cash' => 0, 'Card' => 10_000_00, 'VAT' => 0],
            ],
            'CreditReceipt' => [
                'Sale' => ['Count' => 1, 'Cash' => 0, 'Card' => 5_000_00, 'VAT' => 535_71],
                'Refund' => ['Count' => 0, 'Cash' => 0, 'Card' => 0, 'VAT' => 0],
            ],
        ], $this->sender()->totals($terminal->terminal_id, $date));
    }

    public function test_the_command_sends_one_signed_report_per_terminal_and_the_emulator_accepts_it(): void
    {
        $terminal = $this->installTerminal();
        $retired = $this->installTerminal(activate: false);
        $this->journal($terminal);
        $this->journal($terminal, ['is_refund' => true, 'card' => 30_000_00, 'vat' => 3_214_29]);
        $this->journal($retired, ['card' => 3_000_00, 'vat' => 0]);
        $date = $this->tashkentDate();

        $this->artisan('ofd:daily-report')
            ->expectsOutputToContain("{$date} VFM {$terminal->terminal_id}: accepted")
            ->expectsOutputToContain("{$date} VFM {$retired->terminal_id}: accepted")
            ->assertSuccessful();

        // The emulator verified the signature against the VFM's certificate and kept what it was told
        $received = $this->emulator->reportFor($terminal->terminal_id, $date);
        $this->assertNotNull($received);
        $this->assertSame([2, 1, 100_000_00, 30_000_00], [$received['TotalCount'], $received['PurchaseReceipt']['Sale']['Count'], $received['PurchaseReceipt']['Sale']['Card'], $received['PurchaseReceipt']['Refund']['Card']]);
        $this->assertSame(1, $this->emulator->reportFor($retired->terminal_id, $date)['TotalCount'], 'a standby or retired VFM reports its own receipts under its own key');

        $report = OfdDailyReport::where('terminal_id', $terminal->terminal_id)->sole();
        $this->assertSame([$date, OfdDailyReport::ACCEPTED, 1, 2], [$report->report_date->toDateString(), $report->status, $report->attempts, $report->totals['TotalCount']]);
        $this->assertNotNull($report->sent_at);
        $this->assertSame(0, $report->response['Code'] ?? null);

        // Idempotent: the hourly retry run sends nothing more
        $sent = $this->reportsSent();
        $this->artisan('ofd:daily-report')->expectsOutputToContain('unchanged')->assertSuccessful();
        $this->artisan('ofd:daily-report', ['--date' => $date])->assertSuccessful();
        $this->assertSame($sent, $this->reportsSent());
        $this->assertSame(2, OfdDailyReport::count());
        $this->assertSame(1, $report->fresh()->attempts);
    }

    public function test_an_empty_day_sends_nothing_and_leaves_no_row(): void
    {
        $terminal = $this->installTerminal();
        // Only receipts of today (the day is not over) and a refused one yesterday
        $this->journal($terminal, ['receipt_time' => now()]);
        $this->journal($terminal, ['status' => OfdMarketplaceReceipt::REJECTED]);

        $this->artisan('ofd:daily-report')->expectsOutputToContain("yo'q")->assertSuccessful();

        $this->assertSame(0, $this->reportsSent());
        $this->assertSame(0, OfdDailyReport::count());
        $this->assertSame('empty', $this->sender()->send($terminal, $this->tashkentDate())['outcome']);
    }

    public function test_a_day_that_is_not_over_or_is_not_a_date_is_refused(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal, ['receipt_time' => now()]);

        $this->artisan('ofd:daily-report', ['--date' => CarbonImmutable::now('Asia/Tashkent')->toDateString()])->expectsOutputToContain('tugamagan')->assertFailed();
        $this->artisan('ofd:daily-report', ['--date' => '2026-13-45'])->assertFailed();
        $this->assertSame(0, $this->reportsSent());
    }

    public function test_a_report_the_ofd_did_not_take_is_sent_again_by_the_next_run(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);
        $date = $this->tashkentDate();

        // The OFD is busy (a retryable code), then unreachable, then answers
        $this->emulator->fail(1);
        $this->artisan('ofd:daily-report')->expectsOutputToContain('pending')->assertFailed();
        $report = OfdDailyReport::sole();
        $this->assertSame([OfdDailyReport::PENDING, 1], [$report->status, $report->attempts]);
        $this->assertNull($this->emulator->reportFor($terminal->terminal_id, $date));

        $this->emulator->loseNextAnswer();
        $this->assertSame('pending', $this->sender()->run()[0]['outcome']);
        $this->assertSame([OfdDailyReport::PENDING, 2], [$report->fresh()->status, $report->fresh()->attempts]);

        // The lost answer's report did reach the OFD: sending the same day again is accepted (the OFD keeps the last one)
        $this->artisan('ofd:daily-report')->expectsOutputToContain('accepted')->assertSuccessful();
        $this->assertSame([OfdDailyReport::ACCEPTED, 3], [$report->fresh()->status, $report->fresh()->attempts]);
        $this->assertSame(1, OfdDailyReport::count());
    }

    public function test_a_refused_report_is_marked_failed_and_retried_until_the_limit(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);
        $date = $this->tashkentDate();

        // A code that is not a "try again later" one
        $this->emulator->fail(10, 2);
        $first = $this->sender()->send($terminal, $date);
        $this->assertSame('failed', $first['outcome']);
        $this->assertStringContainsString('OFD:', (string) $first['detail']);
        $this->assertSame(OfdDailyReport::FAILED, OfdDailyReport::sole()->status);
        $this->assertSame(10, OfdDailyReport::sole()->response['Code'] ?? null);

        // Tried again by later runs, but not for ever
        OfdDailyReport::query()->update(['attempts' => OfdDailyReportSender::MAX_ATTEMPTS]);
        $sent = $this->reportsSent();
        $gaveUp = $this->sender()->send($terminal, $date);
        $this->assertSame('gave_up', $gaveUp['outcome']);
        $this->assertStringContainsString('--force', (string) $gaveUp['detail']);
        $this->assertSame($sent, $this->reportsSent());

        // By hand: forced, the second refusal, then accepted
        $this->assertSame('failed', $this->sender()->send($terminal, $date, force: true)['outcome']);
        $this->artisan('ofd:daily-report', ['--date' => $date, '--force' => true])->assertSuccessful();
        $this->assertSame(OfdDailyReport::ACCEPTED, OfdDailyReport::sole()->status);
    }

    public function test_a_rejected_signature_is_flagged_on_the_terminal_and_cleared_by_an_accepted_report(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);

        $this->emulator->fail(5);
        $this->sender()->send($terminal, $this->tashkentDate());
        $this->assertNotNull($terminal->fresh()->signature_rejected_at);

        $this->assertSame('accepted', $this->sender()->send($terminal->fresh(), $this->tashkentDate())['outcome']);
        $this->assertNull($terminal->fresh()->signature_rejected_at);
    }

    public function test_a_missing_key_sends_nothing_and_is_not_an_attempt(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);
        unlink($this->keyFile($terminal->key_name));

        $result = $this->sender()->send($terminal, $this->tashkentDate());

        $this->assertSame('pending', $result['outcome']);
        $this->assertSame(0, $this->reportsSent());
        $this->assertSame([OfdDailyReport::PENDING, 0], [OfdDailyReport::sole()->status, OfdDailyReport::sole()->attempts]);
    }

    public function test_a_receipt_accepted_after_the_report_makes_the_next_run_send_the_new_totals(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);
        $date = $this->tashkentDate();
        $this->sender()->run();
        $this->assertSame(1, $this->emulator->reportFor($terminal->terminal_id, $date)['TotalCount']);

        // A receipt of that day whose answer arrived only now (the gateway's retry after a lost answer)
        $this->journal($terminal, ['card' => 40_000_00, 'vat' => 4_285_71]);

        $this->assertSame('accepted', $this->sender()->run()[0]['outcome']);
        $this->assertSame([2, 140_000_00], [$this->emulator->reportFor($terminal->terminal_id, $date)['TotalCount'], $this->emulator->reportFor($terminal->terminal_id, $date)['PurchaseReceipt']['Sale']['Card']]);
        // New figures are a new report: its attempts are counted from one again
        $this->assertSame([1, 1, 2], [OfdDailyReport::count(), OfdDailyReport::sole()->attempts, OfdDailyReport::sole()->totals['TotalCount']]);
    }

    public function test_the_attempt_limit_is_per_figures_a_day_whose_figures_changed_is_sent_again(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);
        $date = $this->tashkentDate();
        // A day of refusals used the limit up (the hourly runs of a day the OFD was wrong about)
        $this->emulator->fail(10);
        $this->sender()->send($terminal, $date);
        OfdDailyReport::query()->update(['attempts' => OfdDailyReportSender::MAX_ATTEMPTS]);
        $this->assertSame('gave_up', $this->sender()->run()[0]['outcome']);

        // A receipt of that day is accepted later: other figures, a new round, without --force
        $this->journal($terminal, ['card' => 40_000_00, 'vat' => 4_285_71]);
        $this->assertSame('accepted', $this->sender()->run()[0]['outcome']);
        $this->assertSame([OfdDailyReport::ACCEPTED, 1, 2], [OfdDailyReport::sole()->status, OfdDailyReport::sole()->attempts, OfdDailyReport::sole()->totals['TotalCount']]);
        $this->assertSame(2, $this->emulator->reportFor($terminal->terminal_id, $date)['TotalCount']);
    }

    public function test_the_run_covers_the_last_seven_ended_days_oldest_first_and_the_window_is_configurable(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal, ['receipt_time' => $this->tashkent(7)]);
        $this->journal($terminal, ['receipt_time' => $this->tashkent(1)]);
        $this->journal($terminal, ['receipt_time' => $this->tashkent(8)]);
        $this->journal($terminal, ['receipt_time' => $this->tashkent(4)]);
        $this->assertSame(7, OfdDailyReportSender::lookbackDays());

        // A shorter window by configuration
        config(['fiscal.ofd_marketplace.daily_report_days' => 3]);
        $this->assertSame([[$this->tashkentDate(1), 'accepted']], array_map(fn (array $r) => [$r['date'], $r['outcome']], $this->sender()->run()));

        config(['fiscal.ofd_marketplace.daily_report_days' => 7]);
        $results = $this->sender()->run();

        $this->assertSame([[$this->tashkentDate(7), 'accepted'], [$this->tashkentDate(4), 'accepted'], [$this->tashkentDate(1), 'unchanged']], array_map(fn (array $r) => [$r['date'], $r['outcome']], $results));
        // An older day is sent by hand
        $this->artisan('ofd:daily-report', ['--date' => $this->tashkentDate(8)])->assertSuccessful();
        $this->assertSame(4, OfdDailyReport::where('status', OfdDailyReport::ACCEPTED)->count());
    }

    public function test_the_switches_keep_the_scheduled_run_quiet(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);

        config(['fiscal.ofd_marketplace.daily_report' => false]);
        $this->assertFalse(OfdDailyReportSender::enabled());
        $this->artisan('ofd:daily-report')->expectsOutputToContain("o'chiq")->assertSuccessful();

        config(['fiscal.ofd_marketplace.daily_report' => true, 'fiscal.ofd_marketplace.enabled' => false]);
        $this->assertFalse(OfdDailyReportSender::enabled());
        $this->artisan('ofd:daily-report')->assertSuccessful();
        $this->assertSame(0, $this->reportsSent());

        // The master switch was turned off after receipts were issued: their report can still be sent by hand
        $this->artisan('ofd:daily-report', ['--force' => true])->assertSuccessful();
        $this->assertSame(OfdDailyReport::ACCEPTED, OfdDailyReport::sole()->status);
    }

    public function test_reports_of_another_environment_are_not_sent_to_this_one(): void
    {
        $test = $this->installTerminal(environment: 'test');
        $this->journal($test);

        $this->assertSame([], $this->sender()->run());
        $this->assertSame(0, $this->reportsSent());
    }

    public function test_stuck_reports_are_named_for_the_alert(): void
    {
        $terminal = $this->installTerminal();
        $this->journal($terminal);
        $this->emulator->fail(10);
        $date = $this->tashkentDate();
        $this->sender()->run();
        $this->assertSame([], $this->sender()->stuck());

        $this->travel(7)->hours();

        $this->assertSame([['terminal_id' => $terminal->terminal_id, 'date' => $date, 'status' => OfdDailyReport::FAILED, 'attempts' => 1]], $this->sender()->stuck());
    }

    public function test_the_report_is_scheduled_at_twenty_past_every_hour_of_tashkent_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'ofd:daily-report'));

        $this->assertNotNull($event, 'ofd:daily-report is scheduled');
        // 00:20 sends the day that just ended; the later runs of the day only repeat what was not accepted
        $this->assertSame('20 * * * *', $event->expression);
        $this->assertSame('Asia/Tashkent', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertFalse(app(OfdTerminals::class)->ready(), 'scheduled whether or not a VFM exists: the command is a no-op then');
    }

    private function reportsSent(): int
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), '/emp/v3/dreport'))->count();
    }
}
