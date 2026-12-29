<?php

namespace Tests\Feature\Stores;

use App\Domain\Stores\AvailabilityReport;
use App\Models\StoreAvailabilityEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\ManagementFixtures;
use Tests\TestCase;

/**
 * Plan step 5 / 4.8 (T3 design 6): `closed_minutes` of GET /owner/reports/quality = the time the restaurant was
 * unavailable (the owner's switch, the store's status, with a branch also its pause) inside its working hours, in the
 * store's time zone, clipped to now and to where the journal starts; split into the restaurant's own and the platform's.
 */
class AvailabilityClosedMinutesTest extends TestCase
{
    use ManagementFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        // Wednesday 21 October 2026, 12:00 in Tashkent (UTC+5)
        Carbon::setTestNow(Carbon::parse('2026-10-21 07:00:00', 'UTC'));
        Cache::flush();
        $this->setUpManagement();
        // The journal knows both stores since 1 October 00:00 Tashkent
        DB::table('store_availability_events')->delete();
        $this->event('2026-09-30 19:00:00', 2, 'resumed', 'baseline');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function event(string $atUtc, int $track, string $kind, string $source = 'owner', ?int $branchId = null, ?int $storeId = null): void
    {
        DB::table('store_availability_events')->insert([
            'store_id' => $storeId ?? $this->store->id, 'branch_id' => $branchId, 'track' => $track, 'kind' => $kind, 'source' => $source, 'at' => $atUtc,
        ]);
    }

    private function hours(string $open, string $close, ?string $timezone = null): void
    {
        // The columns as the report reads them (the model's saving hook would put the settings' hours back)
        DB::table('stores')->where('id', $this->store->id)->update(['open_time' => $open, 'close_time' => $close] + ($timezone !== null ? ['timezone' => $timezone] : []));
        $this->store->refresh();
    }

    /** @return array{minutes: int|null, from: string|null, by: array{owner: int, platform: int}|null} */
    private function closed(string $from, string $to, ?int $branchId = null): array
    {
        $timezone = \App\Support\StoreTimezone::of($this->store);

        return app(AvailabilityReport::class)->closedMinutes($this->store, $branchId, CarbonImmutable::parse($from, $timezone), CarbonImmutable::parse($to, $timezone));
    }

    public function test_a_store_never_closed_has_zero_and_an_always_open_one_counts_every_minute(): void
    {
        $this->assertSame(['minutes' => 0, 'from' => null, 'by' => ['owner' => 0, 'platform' => 0]], $this->closed('2026-10-12', '2026-10-18'));

        // Round the clock (equal hours): closed Tue 13th 10:00 -> 12:30 local
        $this->event('2026-10-13 05:00:00', 1, 'closed');
        $this->event('2026-10-13 07:30:00', 1, 'opened');
        $this->assertSame(['minutes' => 150, 'from' => null, 'by' => ['owner' => 150, 'platform' => 0]], $this->closed('2026-10-12', '2026-10-18'));
        $this->assertSame(150, $this->closed('2026-10-13', '2026-10-13')['minutes']);
        // A day it does not touch
        $this->assertSame(0, $this->closed('2026-10-14', '2026-10-14')['minutes']);
    }

    public function test_only_the_time_inside_working_hours_counts(): void
    {
        $this->hours('09:00', '23:00');
        // Closed 07:00 -> 10:30 local: 90 minutes of it are working time; closed 22:00 -> next day 09:30: 60 + 30
        $this->event('2026-10-13 02:00:00', 1, 'closed');
        $this->event('2026-10-13 05:30:00', 1, 'opened');
        $this->event('2026-10-13 17:00:00', 1, 'closed');
        $this->event('2026-10-14 04:30:00', 1, 'opened');

        $this->assertSame(150, $this->closed('2026-10-13', '2026-10-13')['minutes']);
        $this->assertSame(30, $this->closed('2026-10-14', '2026-10-14')['minutes']);
        $this->assertSame(180, $this->closed('2026-10-12', '2026-10-18')['minutes']);
    }

    public function test_overnight_hours_wrap_past_midnight(): void
    {
        $this->hours('18:00', '03:00');
        // Closed Tue 23:00 -> Wed 05:00 local: working until 03:00, so 4 hours; 1 on Tuesday, 3 on Wednesday
        $this->event('2026-10-13 18:00:00', 1, 'closed');
        $this->event('2026-10-14 00:00:00', 1, 'opened');
        // Closed Thu 10:00 -> 12:00 local: outside the hours
        $this->event('2026-10-15 05:00:00', 1, 'closed');
        $this->event('2026-10-15 07:00:00', 1, 'opened');

        $this->assertSame(60, $this->closed('2026-10-13', '2026-10-13')['minutes']);
        $this->assertSame(180, $this->closed('2026-10-14', '2026-10-14')['minutes']);
        $this->assertSame(240, $this->closed('2026-10-12', '2026-10-18')['minutes']);
    }

    public function test_a_closure_across_the_start_of_the_period_counts_the_part_of_the_overnight_window_inside_it(): void
    {
        $this->hours('18:00', '03:00');
        // Closed Mon 12th 22:00 -> Tue 13th 02:00 local, inside Monday's window (18:00 -> Tue 03:00)
        $this->event('2026-10-12 17:00:00', 1, 'closed');
        $this->event('2026-10-12 21:00:00', 1, 'opened');

        // Tuesday alone: the window that began on Monday is cut at Tuesday 00:00, the closure with it
        $this->assertSame(120, $this->closed('2026-10-13', '2026-10-13')['minutes']);
        $this->assertSame(120, $this->closed('2026-10-12', '2026-10-12')['minutes']);
        $this->assertSame(240, $this->closed('2026-10-12', '2026-10-13')['minutes']);

        // Still closed when the period starts and for all of it: Wed 14th has 00:00 -> 03:00 and 18:00 -> 24:00
        $this->event('2026-10-13 12:00:00', 1, 'closed');
        $this->event('2026-10-15 12:00:00', 1, 'opened');
        $this->assertSame(540, $this->closed('2026-10-14', '2026-10-14')['minutes']);
    }

    public function test_a_day_of_a_clock_change_has_its_real_length(): void
    {
        // Stores may be in any zone PHP knows (StoreTimezone), so one with summer time is possible. Berlin goes back
        // an hour on Sunday 25 October 2026 (03:00 CEST -> 02:00 CET): that local day lasts 25 hours
        Carbon::setTestNow(Carbon::parse('2026-11-02 07:00:00', 'UTC'));
        $this->hours('00:00', '00:00', 'Europe/Berlin');
        // Closed Sunday 00:00 CEST (Sat 22:00 UTC) -> Monday 00:00 CET (Sun 23:00 UTC)
        $this->event('2026-10-24 22:00:00', 1, 'closed');
        $this->event('2026-10-25 23:00:00', 1, 'opened');
        $this->assertSame(1500, $this->closed('2026-10-25', '2026-10-25')['minutes']);
        $this->assertSame(0, $this->closed('2026-10-24', '2026-10-24')['minutes']);
        $this->assertSame(0, $this->closed('2026-10-26', '2026-10-26')['minutes']);

        // Hours 01:00 -> 05:00 on that day are five real hours (02:00 -> 03:00 happens twice)
        $this->hours('01:00', '05:00');
        $this->assertSame(300, $this->closed('2026-10-25', '2026-10-25')['minutes']);
        // And four on any other day
        $this->event('2026-10-27 00:00:00', 1, 'closed');
        $this->event('2026-10-27 12:00:00', 1, 'opened');
        $this->assertSame(240, $this->closed('2026-10-27', '2026-10-27')['minutes']);
    }

    public function test_the_period_is_cut_at_the_local_midnight_of_the_store(): void
    {
        // 18:59 UTC = 23:59 Sunday, 19:01 UTC = 00:01 Monday in Tashkent
        $this->event('2026-10-18 18:59:00', 1, 'closed');
        $this->event('2026-10-18 19:01:00', 1, 'opened');

        $this->assertSame(1, $this->closed('2026-10-18', '2026-10-18')['minutes']);
        $this->assertSame(1, $this->closed('2026-10-19', '2026-10-19')['minutes']);
        $this->assertSame(2, $this->closed('2026-10-18', '2026-10-19')['minutes']);
    }

    public function test_another_time_zone_moves_the_day_and_the_hours(): void
    {
        $this->hours('10:00', '20:00', 'Europe/Istanbul'); // UTC+3
        // Closed 06:00 -> 08:00 UTC = 09:00 -> 11:00 in Istanbul: one working hour (in Tashkent hours it would be two)
        $this->event('2026-10-13 06:00:00', 1, 'closed');
        $this->event('2026-10-13 08:00:00', 1, 'opened');
        // 21:30 UTC Tuesday = 00:30 Wednesday in Istanbul: outside the hours, and Wednesday's
        $this->assertSame(60, $this->closed('2026-10-13', '2026-10-13')['minutes']);
        $this->assertSame(0, $this->closed('2026-10-14', '2026-10-14')['minutes']);
    }

    public function test_closed_before_the_period_and_reopened_inside_it_counts_from_the_first_day(): void
    {
        $this->hours('09:00', '21:00');
        $this->event('2026-10-08 10:00:00', 1, 'closed'); // Thursday 8th 15:00 local
        $this->event('2026-10-13 06:00:00', 1, 'opened'); // Tuesday 13th 11:00 local

        // Monday 12th whole (12 h) + Tuesday 09:00 -> 11:00
        $this->assertSame(['minutes' => 840, 'from' => null, 'by' => ['owner' => 840, 'platform' => 0]], $this->closed('2026-10-12', '2026-10-18'));
    }

    public function test_still_closed_now_counts_up_to_now_and_a_future_period_has_nothing(): void
    {
        $this->hours('09:00', '21:00');
        $this->event('2026-10-20 14:00:00', 1, 'closed'); // Tuesday 19:00 local; now is Wednesday 12:00

        // Tuesday 19:00 -> 21:00, Wednesday 09:00 -> 12:00 (now); the rest of the week has not happened
        $this->assertSame(300, $this->closed('2026-10-19', '2026-10-25')['minutes']);
        $this->assertSame(180, $this->closed('2026-10-21', '2026-10-21')['minutes']);
        $this->assertSame(['minutes' => 0, 'from' => null, 'by' => ['owner' => 0, 'platform' => 0]], $this->closed('2026-10-22', '2026-10-25'));
    }

    public function test_platform_downtime_counts_in_the_total_and_is_shown_apart(): void
    {
        // Owner closes 10:00 -> 14:00 local on the 13th; a debt lock 12:00 -> 16:00; an admin suspension on the 15th 10:00 -> 11:00
        $this->event('2026-10-13 05:00:00', 1, 'closed', 'owner');
        $this->event('2026-10-13 07:00:00', 2, 'paused', 'credit_lock');
        $this->event('2026-10-13 09:00:00', 1, 'opened', 'owner');
        $this->event('2026-10-13 11:00:00', 2, 'resumed', 'credit_lock');
        $this->event('2026-10-15 05:00:00', 2, 'paused', 'admin');
        $this->event('2026-10-15 06:00:00', 2, 'resumed', 'admin');

        // 10 -> 16 is 6 hours once (the overlap is not doubled): 2 the owner's alone, 4 the platform's; + 1 hour
        $this->assertSame(['minutes' => 420, 'from' => null, 'by' => ['owner' => 120, 'platform' => 300]], $this->closed('2026-10-12', '2026-10-18'));
    }

    public function test_a_branch_pause_counts_only_with_that_branch_and_uses_its_hours(): void
    {
        $this->hours('09:00', '23:00');
        $this->branch->forceFill(['open_time' => '12:00', 'close_time' => '20:00'])->save();
        // The branch paused 10:00 -> 13:00 local; the other branch paused all day; the store closed 19:00 -> 22:00
        $this->event('2026-10-13 05:00:00', 3, 'paused', 'owner', $this->branch->id);
        $this->event('2026-10-13 08:00:00', 3, 'resumed', 'owner', $this->branch->id);
        $this->event('2026-10-12 19:00:00', 3, 'paused', 'owner', $this->otherBranch->id);
        $this->event('2026-10-13 14:00:00', 1, 'closed');
        $this->event('2026-10-13 17:00:00', 1, 'opened');

        // The whole store: the switch only, in the store's hours
        $this->assertSame(180, $this->closed('2026-10-13', '2026-10-13')['minutes']);
        // The branch (12 -> 20): its pause 12:00 -> 13:00 and the store's 19:00 -> 20:00
        $this->assertSame(120, $this->closed('2026-10-13', '2026-10-13', (int) $this->branch->id)['minutes']);
        // The other branch has no hours of its own: the store's 09 -> 23, paused all day (the switch inside it once)
        $this->assertSame(840, $this->closed('2026-10-13', '2026-10-13', (int) $this->otherBranch->id)['minutes']);
    }

    /** BranchHours, as at checkout: a branch with both hours of its own is open in those alone, whatever its store's are. */
    public function test_a_branch_with_its_own_hours_is_counted_by_those_alone(): void
    {
        // The store 09 -> 23, the branch 08 -> 24
        $this->hours('09:00', '23:00');
        $this->branch->forceFill(['open_time' => '08:00', 'close_time' => '00:00'])->save();
        // The branch paused Tue 13th 07:00 local -> Wed 14th 01:00 local
        $this->event('2026-10-13 02:00:00', 3, 'paused', 'owner', $this->branch->id);
        $this->event('2026-10-13 20:00:00', 3, 'resumed', 'owner', $this->branch->id);
        $this->assertSame(960, $this->closed('2026-10-13', '2026-10-13', (int) $this->branch->id)['minutes']);
        $this->assertSame(0, $this->closed('2026-10-14', '2026-10-14', (int) $this->branch->id)['minutes']);

        // An overnight store (18 -> 03) with a day branch (12 -> 22), then a round-the-clock one: 12 -> 22 both times
        $this->branch->forceFill(['open_time' => '12:00', 'close_time' => '22:00'])->save();
        foreach ([['18:00', '03:00'], ['00:00', '00:00']] as [$open, $close]) {
            $this->hours($open, $close);
            $this->assertSame(600, $this->closed('2026-10-13', '2026-10-13', (int) $this->branch->id)['minutes']);
        }

        // Round the clock in a store that is not: the pause's 17 hours of the 13th. One time alone is none: the store's
        $this->hours('09:00', '23:00');
        $this->branch->forceFill(['open_time' => '00:00', 'close_time' => '00:00'])->save();
        $this->assertSame(1020, $this->closed('2026-10-13', '2026-10-13', (int) $this->branch->id)['minutes']);
        $this->branch->forceFill(['open_time' => '12:00', 'close_time' => null])->save();
        $this->assertSame(840, $this->closed('2026-10-13', '2026-10-13', (int) $this->branch->id)['minutes']);
    }

    public function test_a_pause_after_the_stores_closing_counts_in_a_branch_that_is_open_longer(): void
    {
        $this->hours('09:00', '21:00');
        $this->branch->forceFill(['open_time' => '09:00', 'close_time' => '23:30'])->save();
        // Paused 21:30 -> 22:30 local
        $this->event('2026-10-13 16:30:00', 3, 'paused', 'owner', $this->branch->id);
        $this->event('2026-10-13 17:30:00', 3, 'resumed', 'owner', $this->branch->id);
        $this->assertSame(60, $this->closed('2026-10-13', '2026-10-13', (int) $this->branch->id)['minutes']);
        $this->assertSame(0, $this->closed('2026-10-13', '2026-10-13')['minutes']);
    }

    public function test_before_the_journal_there_is_no_answer_and_a_period_across_its_start_says_where_it_counts_from(): void
    {
        DB::table('store_availability_events')->delete();
        // The journal starts Wednesday 14th 15:00 local with the store switched off; reopened Thursday 10:00
        $this->event('2026-10-14 10:00:00', 2, 'resumed', 'baseline');
        $this->event('2026-10-14 10:00:00', 1, 'closed', 'baseline');
        $this->event('2026-10-15 05:00:00', 1, 'opened');

        $this->assertSame(['minutes' => null, 'from' => null, 'by' => null], $this->closed('2026-10-05', '2026-10-11'));
        $this->assertSame(['minutes' => null, 'from' => null, 'by' => null], $this->closed('2026-10-13', '2026-10-13'));
        // 14th 15:00 -> 15th 10:00 = 19 hours, the restaurant's own switch
        $this->assertSame(['minutes' => 1140, 'from' => '2026-10-14', 'by' => ['owner' => 1140, 'platform' => 0]], $this->closed('2026-10-12', '2026-10-18'));
        $this->assertSame(600, $this->closed('2026-10-15', '2026-10-15')['minutes']);
        $this->assertNull($this->closed('2026-10-15', '2026-10-15')['from']);

        // A store that was not available when the journal started (moderation, suspension): the platform's
        DB::table('store_availability_events')->delete();
        $this->event('2026-10-14 10:00:00', 2, 'paused', 'baseline');
        $this->event('2026-10-14 12:00:00', 2, 'resumed', 'admin');
        $this->assertSame(['minutes' => 120, 'from' => '2026-10-14', 'by' => ['owner' => 0, 'platform' => 120]], $this->closed('2026-10-12', '2026-10-18'));
    }

    public function test_nothing_older_than_the_retention_is_counted(): void
    {
        DB::table('store_availability_events')->delete();
        // The only row left of a store closed two years ago and never reopened
        $this->event('2024-10-01 05:00:00', 1, 'closed');
        $horizon = CarbonImmutable::now('UTC')->subMonthsNoOverflow(StoreAvailabilityEvent::KEEP_MONTHS); // 2025-09-21 07:00 UTC = 12:00 local

        $this->assertNull($this->closed('2025-09-01', '2025-09-20')['minutes']);
        $across = $this->closed('2025-09-20', '2025-09-22');
        $this->assertSame($horizon->setTimezone('Asia/Tashkent')->toDateString(), $across['from']);
        $this->assertSame(12 * 60 + 24 * 60, $across['minutes']); // the 21st from 12:00, the 22nd whole
    }

    public function test_the_quality_report_carries_the_three_fields_and_never_another_stores_rows(): void
    {
        $this->event('2026-10-13 05:00:00', 1, 'closed');
        $this->event('2026-10-13 07:30:00', 1, 'opened');
        $this->event('2026-10-13 05:00:00', 2, 'paused', 'admin', null, (int) $this->foreignStore->id);

        $data = $this->as($this->owner, 'GET', '/api/v1/owner/reports/quality?from=2026-10-12&to=2026-10-18')->assertOk()->json('data');
        $this->assertSame(150, $data['closed_minutes']);
        $this->assertNull($data['closed_minutes_from']);
        $this->assertSame(['owner' => 150, 'platform' => 0], $data['closed_minutes_by']);

        // A manager bound to a branch gets the branch's figure (the store's switch counts for every branch)
        $manager = $this->as($this->manager, 'GET', '/api/v1/owner/reports/quality?from=2026-10-12&to=2026-10-18')->assertOk()->json('data');
        $this->assertSame((int) $this->branch->id, $manager['branch_id']);
        $this->assertSame(150, $manager['closed_minutes']);

        // Before the journal: all three null
        Cache::flush();
        $before = $this->as($this->owner, 'GET', '/api/v1/owner/reports/quality?from=2026-09-01&to=2026-09-10')->assertOk()->json('data');
        $this->assertNull($before['closed_minutes']);
        $this->assertNull($before['closed_minutes_from']);
        $this->assertNull($before['closed_minutes_by']);
    }
}
