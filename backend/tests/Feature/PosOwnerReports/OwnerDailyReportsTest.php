<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Jobs\SendOwnerDailyReport;
use App\Models\AuditLog;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\PosShift;
use App\Models\Store;
use App\Models\TariffPlan;
use App\Models\User;
use App\Services\Finance\Billing\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * H wave A2: the owner's nightly Telegram report — which day a send time reports (23:30, 01:00, 06:00) in the store's
 * time zone, the default settings every active store gets, the dispatcher (one run per store and day however often
 * it runs, days missed while it was down), what is sent to whom (the owners' private chats by default, the store's
 * group on request, one message per branch), the days nothing is sent (no sales twice in a row, a store that is not
 * active or is locked, nobody to send to), a blocked bot, a lost worker, the one correction, and the settings API
 * with its audit.
 */
class OwnerDailyReportsTest extends TestCase
{
    use OwnerReportFixtures;
    use RefreshDatabase;

    /** Monday; local time is UTC+5 */
    private const DAY = '2026-12-14';

    private const GROUP = '-1001234567';

    /** @var list<array{chat: string, text: string}> */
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
     * Telegram answers $status to every chat (or per chat: [chat => status]); what was sent is kept in $this->sent.
     *
     * @param  int|array<string, int>  $status
     */
    private function telegram(int|array $status = 200): void
    {
        $this->sent = [];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function (Request $request) use ($status) {
            $chat = (string) $request['chat_id'];
            $code = is_array($status) ? ($status[$chat] ?? 200) : $status;
            $this->sent[] = ['chat' => $chat, 'text' => (string) $request['text'], 'parse_mode' => $request['parse_mode'] ?? null];

            return $code === 200
                ? Http::response(['ok' => true, 'result' => ['message_id' => 1]])
                : Http::response(['ok' => false, 'error_code' => $code, 'description' => $code === 403 ? 'Forbidden: bot was blocked by the user' : 'Too Many Requests', 'parameters' => ['retry_after' => 3]], $code);
        });
    }

    private function reports(): OwnerDailyReports
    {
        return app(OwnerDailyReports::class);
    }

    /**
     * The store's settings row, due at $dueUtc.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function setting(string $dueUtc, array $attributes = [], ?Store $store = null): OwnerReportSetting
    {
        return OwnerReportSetting::updateOrCreate(['store_id' => ($store ?? $this->store)->id], $attributes + [
            'enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners', 'per_branch' => false, 'next_due_at' => Carbon::parse($dueUtc, 'UTC'),
        ]);
    }

    /** 23:30 local on the 14th has just passed: the dispatcher runs. */
    private function dispatchAt(string $utc = self::DAY . ' 18:30:00'): array
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));

        return $this->reports()->dispatchDue();
    }

    private function runOf(string $day = self::DAY): ?OwnerReportRun
    {
        return OwnerReportRun::where('store_id', $this->store->id)->where('business_date', $day)->first();
    }

    private function api(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->json($method, '/api/v1/owner/reports' . $uri, $data);
    }

    public function test_the_day_reported_is_the_local_date_twelve_hours_before_the_send_time(): void
    {
        $day = fn (string $local, string $zone = 'Asia/Tashkent') => OwnerDailyReports::businessDateFor(Carbon::parse($local, $zone), $zone);

        $this->assertSame('2026-12-14', $day('2026-12-14 23:30'));
        $this->assertSame('2026-12-14', $day('2026-12-15 01:00'));
        $this->assertSame('2026-12-14', $day('2026-12-15 06:00'));
        $this->assertSame('2026-12-14', $day('2026-12-15 11:00'));
        $this->assertSame('2026-12-14', $day('2026-12-14 20:00'));
        // The same instant is another local day in another time zone
        $instant = Carbon::parse('2026-12-14 20:00:00', 'UTC'); // 01:00 on the 15th in Tashkent, 23:00 on the 14th in Moscow
        $this->assertSame('2026-12-14', OwnerDailyReports::businessDateFor($instant, 'Asia/Tashkent'));
        $this->assertSame('2026-12-14', OwnerDailyReports::businessDateFor($instant, 'Europe/Moscow'));
        $this->assertSame('2026-12-13', OwnerDailyReports::businessDateFor($instant, 'Pacific/Honolulu')); // 10:00 on the 14th there

        // The next send time, as a UTC instant of the store's local clock
        $now = Carbon::parse('2026-12-14 05:00:00', 'UTC');
        $this->assertSame('2026-12-14 18:30:00', OwnerDailyReports::nextDueAt('23:30', 'Asia/Tashkent', $now)->toDateTimeString());
        $this->assertSame('2026-12-14 20:30:00', OwnerDailyReports::nextDueAt('23:30', 'Europe/Moscow', $now)->toDateTimeString());
        $this->assertSame('2026-12-15 01:00:00', OwnerDailyReports::nextDueAt('06:00', 'Asia/Tashkent', $now)->toDateTimeString());
        $this->assertSame('2026-12-15 18:30:00', OwnerDailyReports::nextDueAt('23:30', 'Asia/Tashkent', Carbon::parse('2026-12-14 18:30:00', 'UTC'))->toDateTimeString());

        $times = OwnerDailyReports::sendTimes();
        $this->assertSame(['20:00', '20:30', '11:00', 31], [$times[0], $times[1], end($times), count($times)]);
        $this->assertNotContains('12:00', $times);
        $this->assertNotContains('19:30', $times);
    }

    public function test_every_active_store_gets_the_default_settings_once(): void
    {
        $moscow = $this->makeStore('Moskva');
        $moscow->forceFill(['timezone' => 'Europe/Moscow'])->save();
        $broken = $this->makeStore('Notogri zona');
        $broken->forceFill(['timezone' => 'Mars/Olympus'])->save();
        $pending = $this->makeStore('Kutilmoqda');
        $pending->forceFill(['status' => 'pending'])->save();

        $this->assertSame(3, $this->reports()->ensureSettings());
        $this->assertSame(0, $this->reports()->ensureSettings());

        $own = OwnerReportSetting::where('store_id', $this->store->id)->sole();
        // The owner's answers: on, 23:30, the owners' private chats
        $this->assertSame([true, '23:30', 'owners', null, false], [$own->enabled, $own->send_time, $own->recipients, $own->branch_ids, $own->per_branch]);
        $this->assertSame('2026-12-14 18:30:00', $own->next_due_at->toDateTimeString());
        $this->assertSame('2026-12-14 20:30:00', OwnerReportSetting::where('store_id', $moscow->id)->sole()->next_due_at->toDateTimeString());
        $this->assertSame('2026-12-14 18:30:00', OwnerReportSetting::where('store_id', $broken->id)->sole()->next_due_at->toDateTimeString());
        $this->assertFalse(OwnerReportSetting::where('store_id', $pending->id)->exists());

        // Past today's send time: tomorrow's
        OwnerReportSetting::query()->delete();
        $this->travelTo(Carbon::parse(self::DAY . ' 19:00:00', 'UTC'));
        $this->reports()->ensureSettings();
        $this->assertSame('2026-12-15 18:30:00', OwnerReportSetting::where('store_id', $this->store->id)->sole()->next_due_at->toDateTimeString());
    }

    public function test_the_dispatcher_writes_one_run_per_store_and_day_however_often_it_runs(): void
    {
        Bus::fake([SendOwnerDailyReport::class]);
        $second = $this->makeStore('Ikkinchi');
        $this->setting(self::DAY . ' 18:30:00');
        $this->setting(self::DAY . ' 18:30:00', [], $second);
        $later = $this->makeStore('Keyinroq');
        $this->setting(self::DAY . ' 19:00:00', ['send_time' => '00:00'], $later);
        $off = $this->makeStore('Ochirilgan');
        $this->setting(self::DAY . ' 18:30:00', ['enabled' => false], $off);

        // Not due yet
        $this->assertSame(['queued' => 0, 'missed' => 0, 'requeued' => 0, 'corrections' => 0], $this->dispatchAt(self::DAY . ' 18:29:00'));
        $this->assertSame(['queued' => 2, 'missed' => 0, 'requeued' => 0, 'corrections' => 0], $this->dispatchAt(self::DAY . ' 18:30:10'));
        // Twice more in the same minute and the next one: nothing new
        $this->assertSame(0, $this->reports()->dispatchDue()['queued']);
        $this->assertSame(0, $this->dispatchAt(self::DAY . ' 18:31:00')['queued']);

        $this->assertSame(2, OwnerReportRun::count());
        $run = $this->runOf();
        $this->assertSame([OwnerReportRun::PENDING, self::DAY, '2026-12-14 18:30:00'], [$run->status, $run->business_date->toDateString(), $run->due_at->toDateTimeString()]);
        $this->assertSame('2026-12-15 18:30:00', OwnerReportSetting::where('store_id', $this->store->id)->sole()->next_due_at->toDateTimeString());
        Bus::assertDispatchedTimes(SendOwnerDailyReport::class, 2);
        Bus::assertDispatched(SendOwnerDailyReport::class, fn (SendOwnerDailyReport $job) => $job->storeId === $this->store->id
            && $job->kind === SendOwnerDailyReport::DAILY && $job->businessDate === self::DAY && $job->runId === $run->id && $job->queue === 'reports');

        // The unique key is the last word: a second dispatcher that got past everything else still adds no run
        OwnerReportSetting::where('store_id', $this->store->id)->update(['next_due_at' => Carbon::parse(self::DAY . ' 18:30:00', 'UTC')]);
        $this->assertSame(0, $this->reports()->dispatchDue()['queued']);
        $this->assertSame(1, OwnerReportRun::where('store_id', $this->store->id)->count());
        Bus::assertDispatchedTimes(SendOwnerDailyReport::class, 2);

        // The next store's time, then the next day
        $this->assertSame(1, $this->dispatchAt(self::DAY . ' 19:00:30')['queued']);
        $this->assertSame(2, $this->dispatchAt('2026-12-15 18:30:30')['queued']);
        $this->assertSame(2, OwnerReportRun::where('store_id', $this->store->id)->count());
    }

    public function test_a_wave_of_reports_is_spread_at_the_configured_rate(): void
    {
        Bus::fake([SendOwnerDailyReport::class]);
        config(['reports.daily.rate_per_second' => 2, 'reports.daily.batch' => 2]);
        $this->setting(self::DAY . ' 18:30:00');
        foreach (range(1, 4) as $i) {
            $this->setting(self::DAY . ' 18:30:00', [], $this->makeStore("Dokon {$i}"));
        }

        $this->assertSame(5, $this->dispatchAt()['queued']);

        $delays = [];
        Bus::assertDispatched(SendOwnerDailyReport::class, function (SendOwnerDailyReport $job) use (&$delays) {
            $delays[] = (int) $job->delay;
            // Wave S: the reports stay on `reports` (the sweep moved to its own queue), spread as before
            $this->assertSame('reports', $job->queue);

            return true;
        });
        sort($delays);
        $this->assertSame([0, 0, 1, 1, 2], $delays);
    }

    public function test_days_missed_while_the_scheduler_was_down_are_caught_up_but_old_ones_are_not_sent(): void
    {
        Bus::fake([SendOwnerDailyReport::class]);
        $this->setting('2026-12-10 18:30:00');

        // The scheduler comes back on the 14th at 10:00 local: the 10th and 11th are too old, the 12th and 13th are sent
        $this->assertSame(['queued' => 2, 'missed' => 2, 'requeued' => 0, 'corrections' => 0], $this->dispatchAt(self::DAY . ' 05:00:00'));

        $this->assertSame(
            ['2026-12-10' => 'missed', '2026-12-11' => 'missed', '2026-12-12' => 'pending', '2026-12-13' => 'pending'],
            OwnerReportRun::orderBy('business_date')->get()->mapWithKeys(fn (OwnerReportRun $run) => [$run->business_date->toDateString() => $run->status])->all(),
        );
        Bus::assertDispatchedTimes(SendOwnerDailyReport::class, 2);
        $this->assertSame('2026-12-14 18:30:00', OwnerReportSetting::sole()->next_due_at->toDateTimeString());

        // A row forgotten for months does not write a run per day
        OwnerReportRun::query()->delete();
        $this->setting('2026-06-01 18:30:00');
        $this->reports()->dispatchDue();
        $this->assertLessThanOrEqual(5, OwnerReportRun::count());
    }

    public function test_the_report_goes_to_the_owners_private_chats_by_default_and_never_twice(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $this->makeStaff(UserRole::OWNER, null, null, ['telegram_id' => null]);
        $blocked = $this->makeStaff(UserRole::OWNER);
        $blocked->forceFill(['blocked_at' => now()])->save();
        $this->assertTrue($blocked->refresh()->isBlocked());

        $shift = $this->shiftOn(self::DAY);
        $this->sale($shift, [['Osh', '2', '70000']], self::DAY . ' 08:00:00', 'cash');
        $this->sale($shift, [['Choy', '1', '5000']], self::DAY . ' 09:00:00', 'card');
        $this->setting(self::DAY . ' 18:30:00');

        $this->assertSame(1, $this->dispatchAt()['queued']);

        // Each owner with Telegram, in private; not the store's group (staff read it), not the manager, not a blocked owner
        $this->assertEqualsCanonicalizing([(string) $this->owner->telegram_id, (string) $coOwner->telegram_id], array_column($this->sent, 'chat'));
        $text = $this->sent[0]['text'];
        $this->assertStringStartsWith("Kunlik hisobot — 14.12.2026, dushanba\n", $text);
        $this->assertStringContainsString("Tushum: 75 000 so'm", $text);
        $this->assertStringContainsString('Naqd 70 000 · Karta 5 000', $text);
        // Plain text: no parse_mode, so a `*` in a dish cannot break the message
        $this->assertNull($this->sent[0]['parse_mode']);
        $this->assertLessThanOrEqual(DayReportText::HARD_LIMIT, mb_strlen($text));
        $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}/', $text);

        $run = $this->runOf();
        $this->assertSame(OwnerReportRun::SENT, $run->status);
        $this->assertNotNull($run->sent_at);
        $this->assertSame(['75000.00', '75000.00', 2], [$run->totals['received'], $run->totals['net'], $run->totals['bills']]);
        // The correction is looked at an hour into the next business day (05:00 + 1h local = 01:00 UTC on the 15th)
        $this->assertSame('2026-12-15 01:00:00', $run->correction_due_at->toDateTimeString());

        // The same job delivered again sends nothing: the run is no longer pending
        $this->sent = [];
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, self::DAY, $run->id));
        $this->assertSame([], $this->sent);
    }

    public function test_the_owner_may_choose_the_stores_group_and_one_message_per_branch(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->sale($this->shiftOn(self::DAY, $this->otherBranch->id), [['Manti', '1', '30000']], self::DAY . ' 08:00:00');
        $this->setting(self::DAY . ' 18:30:00', ['recipients' => 'store_chat', 'per_branch' => true]);

        $this->dispatchAt();

        $this->assertSame([self::GROUP, self::GROUP], array_column($this->sent, 'chat'));
        $this->assertStringContainsString("Lifecycle Burger — Main Branch\nTushum: 70 000 so'm", $this->sent[0]['text']);
        $this->assertStringContainsString("Lifecycle Burger — Second Branch\nTushum: 30 000 so'm", $this->sent[1]['text']);
        // The run keeps the whole store's figures
        $this->assertSame('100000.00', $this->runOf()->totals['received']);

        // Chosen branches only, in one message
        $this->telegram();
        $this->setting('2026-12-15 18:30:00', ['recipients' => 'store_chat', 'per_branch' => false, 'branch_ids' => [$this->otherBranch->id]]);
        $this->sale($this->shiftOn('2026-12-15'), [['Osh', '1', '35000']], '2026-12-15 08:00:00');
        $this->sale($this->shiftOn('2026-12-15', $this->otherBranch->id), [['Manti', '2', '60000']], '2026-12-15 08:00:00');
        $this->dispatchAt('2026-12-15 18:30:00');
        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString("Tushum: 60 000 so'm", $this->sent[0]['text']);

        // No group linked: `store_chat` falls back to the owners (the Z message's rule)
        $this->telegram();
        $this->store->forceFill(['telegram_admin_chat_id' => null])->save();
        $this->sale($this->shiftOn('2026-12-16', $this->otherBranch->id), [['Manti', '2', '60000']], '2026-12-16 08:00:00');
        $this->dispatchAt('2026-12-16 18:30:00');
        $this->assertSame([(string) $this->owner->telegram_id], array_column($this->sent, 'chat'));
    }

    public function test_a_day_without_sales_is_one_line_after_a_day_with_sales_and_silence_after_that(): void
    {
        $this->sale($this->shiftOn('2026-12-13'), [['Osh', '2', '70000']], '2026-12-13 08:00:00');
        $this->setting(self::DAY . ' 18:30:00');

        $this->dispatchAt();
        $this->assertCount(1, $this->sent);
        $this->assertSame("Kunlik hisobot — 14.12.2026, dushanba\nLifecycle Burger (2 filial)\nBugun savdo bo'lmadi.", $this->sent[0]['text']);
        $this->assertSame(OwnerReportRun::SENT, $this->runOf()->status);

        // The second empty day in a row: nothing is sent
        $this->sent = [];
        $this->dispatchAt('2026-12-15 18:30:00');
        $this->assertSame([], $this->sent);
        $this->assertSame(OwnerReportRun::SKIPPED_EMPTY, $this->runOf('2026-12-15')->status);

        // An online order alone is a sale
        $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => 64000, 'created_at' => Carbon::parse('2026-12-16 08:00:00', 'UTC')]);
        $this->dispatchAt('2026-12-16 18:30:00');
        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString("Onlayn (RIZQIM): 1 ta buyurtma, 64 000 so'm", $this->sent[0]['text']);
        $this->assertStringNotContainsString('Tushum:', $this->sent[0]['text']);
    }

    public function test_a_store_that_is_not_active_or_is_locked_gets_no_report_and_the_till_is_not_asked(): void
    {
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->setting(self::DAY . ' 18:30:00');

        $this->store->forceFill(['status' => 'suspended'])->save();
        $this->dispatchAt();
        $this->assertSame([OwnerReportRun::SKIPPED_PAUSED, 'store_inactive'], [$this->runOf()->status, $this->runOf()->error]);

        // A locked subscription: no report; an overdue one that is not locked yet still gets it
        $this->store->forceFill(['status' => 'active'])->save();
        $this->sale($this->shiftOn('2026-12-15'), [['Osh', '2', '70000']], '2026-12-15 08:00:00');
        $this->partialMock(Entitlements::class, fn ($mock) => $mock->shouldReceive('settingsLocked')->andReturn(true));
        $this->dispatchAt('2026-12-15 18:30:00');
        $this->assertSame([OwnerReportRun::SKIPPED_PAUSED, 'subscription_locked'], [$this->runOf('2026-12-15')->status, $this->runOf('2026-12-15')->error]);
        $this->assertSame('subscription_locked', $this->reports()->pausedReason($this->store));

        // A subscription that ended (only cancelled rows are left)
        $this->app->forgetInstance(Entitlements::class);
        DB::table('store_subscriptions')->insert([
            'store_id' => $this->store->id, 'tariff_plan_id' => TariffPlan::query()->value('id'), 'status' => 'cancelled',
            'started_at' => now()->subMonths(2), 'current_period_start' => now()->subMonths(2), 'current_period_end' => now()->subMonth(), 'cancelled_at' => now()->subMonth(),
        ]);
        $this->assertSame('subscription_ended', $this->reports()->pausedReason($this->store));
        DB::table('store_subscriptions')->where('store_id', $this->store->id)->update(['status' => 'past_due', 'cancelled_at' => null]);
        $this->assertNull($this->reports()->pausedReason($this->store));

        // Switched off between the dispatch and the send
        $this->sale($this->shiftOn('2026-12-16'), [['Osh', '2', '70000']], '2026-12-16 08:00:00');
        $run = OwnerReportRun::create(['store_id' => $this->store->id, 'business_date' => '2026-12-16', 'status' => 'pending', 'due_at' => now()]);
        OwnerReportSetting::query()->update(['enabled' => false]);
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, '2026-12-16', $run->id));
        $this->assertSame([OwnerReportRun::SKIPPED_PAUSED, 'disabled'], [$run->refresh()->status, $run->error]);

        $this->assertSame([], $this->sent);
    }

    public function test_nobody_to_send_to_is_recorded_and_shown_in_the_settings(): void
    {
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->owner->forceFill(['telegram_id' => null])->save();
        $this->setting(self::DAY . ' 18:30:00');

        $this->dispatchAt();

        $this->assertSame([], $this->sent);
        $this->assertSame(OwnerReportRun::SKIPPED_NO_CHAT, $this->runOf()->status);
        $data = $this->api($this->owner, 'GET', '/daily-settings')->assertOk()->json('data');
        $this->assertSame(['no_chat', 0, false, 'skipped_no_chat'], [$data['last_error'], $data['owners_with_telegram'], $data['store_chat_linked'], $data['last_run']['status']]);
        $this->api($this->owner, 'POST', '/daily-settings/test')->assertStatus(422)->assertJsonPath('data.reason', 'no_chat');
    }

    public function test_a_blocked_bot_fails_the_run_without_retrying_and_without_switching_the_report_off(): void
    {
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->setting(self::DAY . ' 18:30:00');
        $this->telegram(403);

        $this->dispatchAt();

        $this->assertCount(1, $this->sent); // refused: not tried again
        $run = $this->runOf();
        $this->assertSame(OwnerReportRun::FAILED, $run->status);
        $this->assertStringContainsString('bot was blocked', (string) $run->error);
        $this->assertNull($run->sent_at);
        $setting = OwnerReportSetting::sole();
        $this->assertSame(['chat_unreachable', true], [$setting->last_error, $setting->enabled]);

        // One owner blocked the bot, the other gets it: sent, and the panel still says a chat is unreachable
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $this->telegram([(string) $this->owner->telegram_id => 403]);
        $this->sale($this->shiftOn('2026-12-15'), [['Osh', '2', '70000']], '2026-12-15 08:00:00');
        $this->dispatchAt('2026-12-15 18:30:00');
        $this->assertSame(OwnerReportRun::SENT, $this->runOf('2026-12-15')->status);
        $this->assertSame('chat_unreachable', OwnerReportSetting::sole()->last_error);
        $this->assertContains((string) $coOwner->telegram_id, array_column($this->sent, 'chat'));

        // Everybody gets it again: the warning goes away
        $this->telegram();
        $this->sale($this->shiftOn('2026-12-16'), [['Osh', '2', '70000']], '2026-12-16 08:00:00');
        $this->dispatchAt('2026-12-16 18:30:00');
        $this->assertNull(OwnerReportSetting::sole()->last_error);

        // Telegram's rate limit on the last attempt (the sync queue cannot try later): failed, as a kept failure
        $this->telegram(429);
        $this->sale($this->shiftOn('2026-12-17'), [['Osh', '2', '70000']], '2026-12-17 08:00:00');
        $this->dispatchAt('2026-12-17 18:30:00');
        $this->assertSame(OwnerReportRun::FAILED, $this->runOf('2026-12-17')->status);
        $this->assertSame('telegram_failed', OwnerReportSetting::sole()->last_error);
    }

    public function test_a_report_whose_outcome_is_unknown_is_not_sent_again(): void
    {
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        $this->setting(self::DAY . ' 18:30:00');
        $run = OwnerReportRun::create(['store_id' => $this->store->id, 'business_date' => self::DAY, 'status' => 'pending', 'due_at' => now()]);
        $job = new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, self::DAY, $run->id);

        // The worker lost the job (a timeout): the message may or may not have arrived
        $job->failed(new \RuntimeException('Job has timed out: https://api.telegram.org/bot123456:fake-token/sendMessage'));

        $this->assertSame(OwnerReportRun::UNKNOWN, $run->refresh()->status);
        $this->assertStringNotContainsString('fake-token', (string) $run->error);
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, self::DAY, $run->id));
        $this->assertSame([], $this->sent);
        $this->assertSame(OwnerReportRun::UNKNOWN, $run->refresh()->status);

        // A retry after some chats got the message does not send to them again
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $second = OwnerReportRun::create(['store_id' => $this->store->id, 'business_date' => '2026-12-13', 'status' => 'pending', 'due_at' => now()]);
        $this->sale($this->shiftOn('2026-12-13'), [['Osh', '2', '70000']], '2026-12-13 08:00:00');
        $this->telegram([(string) $coOwner->telegram_id => 429]);
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, '2026-12-13', $second->id));
        $this->assertSame([(string) $this->owner->telegram_id, (string) $coOwner->telegram_id], array_column($this->sent, 'chat'));
        OwnerReportRun::whereKey($second->id)->update(['status' => 'pending']); // as the queue's next attempt finds it
        $this->telegram();
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, '2026-12-13', $second->id));
        $this->assertSame([(string) $coOwner->telegram_id], array_column($this->sent, 'chat'));
    }

    public function test_sales_that_arrive_after_the_report_bring_one_correction_and_no_more(): void
    {
        $shift = $this->shiftOn(self::DAY);
        $this->sale($shift, [['Osh', '2', '4250000']], self::DAY . ' 08:00:00');
        $this->setting(self::DAY . ' 18:30:00');
        $this->dispatchAt();
        $this->assertCount(1, $this->sent);

        // Three bills of the 14th reach the server later (an offline till)
        foreach (range(1, 3) as $i) {
            $this->sale($shift, [['Kabob', '1', '48333.33']], self::DAY . ' 17:00:00');
        }
        $this->sale($shift, [['Kabob', '1', '0.01']], self::DAY . ' 17:00:00');
        PosShift::whereKey($shift->id)->update(['summary' => null]);

        // Not before an hour into the next business day
        $this->sent = [];
        $this->assertSame(0, $this->dispatchAt('2026-12-15 00:59:00')['corrections']);
        $this->assertSame(1, $this->dispatchAt('2026-12-15 01:00:30')['corrections']);

        $this->assertCount(1, $this->sent);
        $this->assertSame((string) $this->owner->telegram_id, $this->sent[0]['chat']);
        $this->assertSame("Tuzatish: 14.12 hisoboti yuborilgandan keyin 4 ta chek qo'shildi: tushum 4 250 000 → 4 395 000 so'm\nLifecycle Burger", $this->sent[0]['text']);
        $run = $this->runOf();
        $this->assertNotNull($run->corrected_at);
        $this->assertSame('4395000.00', $run->totals['corrected']['net']);
        // What was sent stays as it was sent
        $this->assertSame('4250000.00', $run->totals['net']);

        // Later changes bring no more messages
        $this->sale($shift, [['Kabob', '1', '50000']], self::DAY . ' 17:30:00');
        $this->sent = [];
        $this->assertSame(0, $this->dispatchAt('2026-12-15 03:00:00')['corrections']);
        $this->assertSame(0, $this->dispatchAt('2026-12-16 03:00:00')['corrections']);
        $this->assertSame([], array_filter($this->sent, fn (array $message) => str_starts_with($message['text'], 'Tuzatish')));

        // Nothing changed: looked at once, no message
        $this->telegram();
        $this->sale($this->shiftOn('2026-12-17'), [['Osh', '1', '35000']], '2026-12-17 08:00:00');
        $this->dispatchAt('2026-12-17 18:30:00');
        $this->sent = [];
        $this->assertSame(1, $this->dispatchAt('2026-12-18 01:00:30')['corrections']);
        $this->assertSame([], $this->sent);
        $this->assertNotNull($this->runOf('2026-12-17')->corrected_at);
    }

    public function test_the_settings_api_reads_changes_and_audits(): void
    {
        $data = $this->api($this->owner, 'GET', '/daily-settings')->assertOk()->json('data');
        // Nothing saved yet: the defaults, on
        $this->assertSame([true, '23:30', 'owners', null, false, 'Asia/Tashkent', null, null], [
            $data['enabled'], $data['send_time'], $data['recipients'], $data['branch_ids'], $data['per_branch'], $data['timezone'], $data['paused'], $data['last_run'],
        ]);
        $this->assertSame('2026-12-14T18:30:00+00:00', $data['next_due_at']);
        $this->assertContains('06:00', $data['send_times']);
        $this->assertFalse(OwnerReportSetting::exists());

        $saved = $this->api($this->owner, 'PUT', '/daily-settings', [
            'enabled' => true, 'send_time' => '06:00', 'recipients' => 'store_chat', 'branch_ids' => [$this->otherBranch->id], 'per_branch' => true,
        ])->assertOk()->assertJsonPath('message', 'Kunlik hisobot sozlamalari saqlandi.')->json('data');
        $this->assertSame(['06:00', 'store_chat', [$this->otherBranch->id], true, '2026-12-15T01:00:00+00:00'], [$saved['send_time'], $saved['recipients'], $saved['branch_ids'], $saved['per_branch'], $saved['next_due_at']]);

        $audit = AuditLog::where('action', 'reports.daily_settings.updated')->sole();
        $this->assertSame([$this->owner->id, $this->store->id], [$audit->user_id, $audit->store_id]);
        $this->assertSame(['send_time' => '23:30', 'recipients' => 'owners', 'branch_ids' => null, 'per_branch' => false], $audit->before);
        $this->assertSame(['send_time' => '06:00', 'recipients' => 'store_chat', 'branch_ids' => [$this->otherBranch->id], 'per_branch' => true], $audit->after);

        // Switching off: audited too, and nothing is due any more
        $off = $this->api($this->owner, 'PUT', '/daily-settings', ['enabled' => false, 'send_time' => '06:00', 'recipients' => 'store_chat', 'branch_ids' => [$this->otherBranch->id], 'per_branch' => true])->assertOk()->json('data');
        $this->assertSame([false, null], [$off['enabled'], $off['next_due_at']]);
        $this->assertSame(2, AuditLog::where('action', 'reports.daily_settings.updated')->count());
        Bus::fake([SendOwnerDailyReport::class]);
        $this->assertSame(0, $this->dispatchAt('2026-12-15 01:00:30')['queued']);

        // Bad input
        $valid = ['enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners'];
        $this->api($this->owner, 'PUT', '/daily-settings', ['send_time' => '12:00'] + $valid)->assertStatus(422)->assertJsonValidationErrors('send_time');
        $this->api($this->owner, 'PUT', '/daily-settings', ['send_time' => '23:15'] + $valid)->assertStatus(422);
        $this->api($this->owner, 'PUT', '/daily-settings', ['recipients' => 'everyone'] + $valid)->assertStatus(422);
        $foreign = $this->makeStore('Boshqa');
        $foreignBranch = $this->makeBranch($foreign, 'Boshqa filial');
        $this->api($this->owner, 'PUT', '/daily-settings', ['branch_ids' => [$foreignBranch->id]] + $valid)->assertStatus(422)->assertJsonValidationErrors('branch_ids');

        // Switched on again: due at the next send time, not for the days it was off
        $on = $this->api($this->owner, 'PUT', '/daily-settings', $valid)->assertOk()->json('data');
        $this->assertSame('2026-12-15T18:30:00+00:00', $on['next_due_at']);
    }

    public function test_only_the_store_wide_settings_holder_reaches_the_settings_and_a_locked_store_can_still_switch_off(): void
    {
        $valid = ['enabled' => false, 'send_time' => '23:30', 'recipients' => 'owners'];

        // settings.manage: not the manager (by default), the cashier or the waiter
        foreach ([$this->manager, $this->cashier, $this->waiter] as $user) {
            $this->api($user, 'GET', '/daily-settings')->assertForbidden();
            $this->api($user, 'PUT', '/daily-settings', $valid)->assertForbidden();
            $this->api($user, 'POST', '/daily-settings/test')->assertForbidden();
        }
        // Never from a staff PIN session on a terminal
        $this->givePin($this->owner, '5926');
        $pin = $this->pinSession($this->till, $this->owner, '5926');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withBearer($pin)->getJson('/api/v1/owner/reports/daily-settings')->assertForbidden();

        // Another store reads and changes its own row only
        $foreign = $this->makeStore('Boshqa');
        $foreignOwner = $this->makeStaff(UserRole::OWNER, null, $foreign);
        $this->api($foreignOwner, 'PUT', '/daily-settings', ['enabled' => true, 'send_time' => '08:00', 'recipients' => 'owners'])->assertOk();
        $this->assertSame('23:30', $this->api($this->owner, 'GET', '/daily-settings')->assertOk()->json('data.send_time'));
        $this->assertSame([$foreign->id], OwnerReportSetting::pluck('store_id')->all());

        // A locked subscription refuses other settings, but the report can be switched off (no billing.unlocked)
        $this->partialMock(Entitlements::class, fn ($mock) => $mock->shouldReceive('settingsLocked')->andReturn(true));
        $this->api($this->owner, 'PUT', '/daily-settings', $valid)->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.paused', 'subscription_locked');
        $routes = collect(app('router')->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'owner/reports/da'));
        // The three settings routes, the day and the day explained
        $this->assertCount(5, $routes);
        foreach ($routes as $route) {
            $this->assertNotContains('billing.unlocked', $route->gatherMiddleware(), $route->uri());
            $this->assertContains('not-staff-session', $route->gatherMiddleware(), $route->uri());
            $this->assertContains('tenant', $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_a_test_send_goes_out_now_without_touching_the_runs(): void
    {
        $this->sale($this->shiftOn('2026-12-13'), [['Osh', '2', '70000']], '2026-12-13 08:00:00');

        // 10:00 local on the 14th: the last business day by the twelve-hour rule is the 13th
        $this->api($this->owner, 'POST', '/daily-settings/test')->assertOk()
            ->assertJsonPath('data.business_date', '2026-12-13')->assertJsonPath('data.chats', 1)->assertJsonPath('data.queued', true);

        $this->assertCount(1, $this->sent);
        $this->assertSame((string) $this->owner->telegram_id, $this->sent[0]['chat']);
        $this->assertStringContainsString("Kunlik hisobot — 13.12.2026, yakshanba", $this->sent[0]['text']);
        $this->assertStringContainsString("Tushum: 70 000 so'm", $this->sent[0]['text']);
        $this->assertSame(0, OwnerReportRun::count());
        $audit = AuditLog::where('action', 'reports.daily_report.test_sent')->sole();
        $this->assertSame(['business_date' => '2026-12-13', 'chats' => 1], $audit->payload_json);

        // A chosen day, even one without sales (a test must show something); a day too far back is refused
        $this->sent = [];
        $this->api($this->owner, 'POST', '/daily-settings/test', ['date' => '2026-12-10'])->assertOk();
        $this->assertStringContainsString("Bugun savdo bo'lmadi.", $this->sent[0]['text']);
        $this->api($this->owner, 'POST', '/daily-settings/test', ['date' => '2026-12-01'])->assertStatus(422);
        $this->api($this->owner, 'POST', '/daily-settings/test', ['date' => '2026-12-20'])->assertStatus(422);

        config(['services.telegram.bot_token' => null]);
        $this->api($this->owner, 'POST', '/daily-settings/test')->assertStatus(422)->assertJsonPath('data.reason', 'telegram_not_configured');
    }

    public function test_a_report_never_reads_another_stores_day(): void
    {
        $foreign = $this->makeStore('Boshqa');
        $foreignOwner = $this->makeStaff(UserRole::OWNER, null, $foreign);
        $this->makeBranch($foreign, 'Boshqa filial');
        $this->sale($this->shiftOn(self::DAY), [['Osh', '2', '70000']], self::DAY . ' 08:00:00');
        // The foreign store's settings name a branch of this store: it is not theirs to report
        $this->setting(self::DAY . ' 18:30:00', ['branch_ids' => [$this->branch->id]], $foreign);
        $this->setting(self::DAY . ' 18:30:00');

        $this->dispatchAt();

        $this->assertSame([(string) $this->owner->telegram_id], array_column($this->sent, 'chat'));
        $this->assertSame(OwnerReportRun::SKIPPED_EMPTY, OwnerReportRun::where('store_id', $foreign->id)->sole()->status);
        $this->assertNotContains((string) $foreignOwner->telegram_id, array_column($this->sent, 'chat'));
    }
}
