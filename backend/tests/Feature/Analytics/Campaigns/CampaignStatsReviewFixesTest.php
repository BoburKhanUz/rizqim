<?php

namespace Tests\Feature\Analytics\Campaigns;

use App\Domain\Analytics\AnalyticsErasure;
use App\Domain\Analytics\AnalyticsEvent;
use App\Domain\Analytics\AnalyticsPlatform;
use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Jobs\RefreshCampaignStatsJob;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Analytics\Customers\CustomerRollupFixtures;
use Tests\TestCase;

/**
 * T4 step 17, the two reviews of B5 (isolation / privacy "I", money "M"): a run never loses the visits of a day whose
 * events are gone (I-1 / M1), the Sunday run rewrites every day (M2), the writers' lock (I-2, nits) and the backfill's
 * first day (nit).
 */
class CampaignStatsReviewFixesTest extends TestCase
{
    use CustomerRollupFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.attribution.enabled' => true, 'analytics.customers.enabled' => true, 'partitions.tables.analytics_events.online_months' => 3]);
    }

    private function rollup(): CampaignStatsRollup
    {
        return app(CampaignStatsRollup::class);
    }

    private function campaign(string $code): Campaign
    {
        return Campaign::create(['code' => $code, 'name' => 'Kampaniya ' . $code, 'channel' => 'telegram_ads', 'starts_at' => now()->subYears(2), 'is_active' => true]);
    }

    private function signedUp(Campaign $campaign): User
    {
        $user = $this->rollupCustomer();
        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('user_attributions')->insert(['user_id' => $user->id, 'campaign_id' => $campaign->id, 'start_kind' => 1, 'source' => 1, 'first_seen_at' => $now, 'created_at' => $now]);

        return $user;
    }

    private function appOpen(User $user, Campaign $campaign, string $tashkent): void
    {
        DB::table('analytics_events')->insert([
            'received_at' => $this->utc($tashkent), 'occurred_at' => $this->utc($tashkent), 'session_id' => (string) Str::uuid(), 'event_uid' => (string) Str::uuid(),
            'user_id' => $user->id, 'event' => AnalyticsEvent::APP_OPEN->value, 'source' => AnalyticsEvent::SOURCE_MINIAPP,
            'platform' => AnalyticsPlatform::ANDROID->value, 'campaign_id' => $campaign->id,
        ]);
    }

    /** @return array<string, array<string, mixed>> "date campaign" => visits, signups, first_orders, orders, gmv */
    private function stats(): array
    {
        $rows = [];
        foreach (DB::table('campaign_daily_stats')->orderBy('date')->orderBy('campaign_id')->get() as $row) {
            $rows[substr((string) $row->date, 0, 10) . ' ' . $row->campaign_id] = [
                'visits' => (int) $row->visits, 'signups' => (int) $row->signups, 'first_orders' => (int) $row->first_orders, 'orders' => (int) $row->orders, 'gmv' => (string) $row->gmv,
            ];
        }

        return $rows;
    }

    /** I-1 / M1: the events of a day are deleted after three months; the day's visits were counted while they existed */
    public function test_a_run_keeps_the_visits_of_a_day_older_than_the_events(): void
    {
        $store = $this->rollupStore('Tashriflar');
        $ads = $this->campaign('tg_ads_1');
        $quiet = $this->campaign('flyer_1');
        $this->moveTo('2026-06-10 10:00');
        $buyer = $this->signedUp($ads);
        $visitor = $this->signedUp($quiet);
        $order = $this->placed($store, $buyer, '2026-06-10 12:00', '50000.00');
        $this->appOpen($buyer, $ads, '2026-06-10 09:00');
        $this->appOpen($buyer, $ads, '2026-06-10 19:00');
        $this->appOpen($visitor, $quiet, '2026-06-11 09:00');
        $this->appOpen($visitor, $quiet, '2026-06-12 09:00');
        $this->moveTo('2026-06-13 09:00');
        $this->rollup()->refresh('2026-06-10', 3);
        $counted = $this->stats();
        $this->assertSame(['visits' => 2, 'signups' => 1, 'first_orders' => 1, 'orders' => 1, 'gmv' => '50000.00'], $counted["2026-06-10 {$ads->id}"]);
        $this->assertSame(['visits' => 1, 'signups' => 0, 'first_orders' => 0, 'orders' => 0, 'gmv' => '0.00'], $counted["2026-06-11 {$quiet->id}"]);

        // While the month's events are kept (June is kept until the end of August) a run counts the events it finds:
        // an event that is gone (a privacy request) is no longer a visit
        DB::table('analytics_events')->where('received_at', '>=', $this->utc('2026-06-12 00:00'))->delete();
        $this->moveTo('2026-08-31 12:00');
        $this->rollup()->refresh('2026-06-10', 3);
        $this->assertArrayNotHasKey("2026-06-12 {$quiet->id}", $this->stats());
        $this->assertSame($counted["2026-06-11 {$quiet->id}"], $this->stats()["2026-06-11 {$quiet->id}"]);

        // September: June's events left the database (db:partitions:archive). A run of those days — the Sunday run,
        // a backfill — rewrites the orders and keeps the visits it cannot count again
        DB::table('analytics_events')->delete();
        $this->moveTo('2026-09-20 12:00');
        $this->refundFully($order);
        $dry = $this->rollup()->refresh('2026-06-10', 3, true);
        $this->assertSame(3, $dry['rows'], 'a dry run counts the kept rows as well');
        $this->assertSame(['from' => '2026-06-10', 'to' => '2026-06-12', 'rows' => 3], $this->rollup()->refresh('2026-06-10', 3));
        $this->assertSame([
            "2026-06-10 {$ads->id}" => ['visits' => 2, 'signups' => 1, 'first_orders' => 0, 'orders' => 0, 'gmv' => '0.00'],
            "2026-06-10 {$quiet->id}" => ['visits' => 0, 'signups' => 1, 'first_orders' => 0, 'orders' => 0, 'gmv' => '0.00'],
            "2026-06-11 {$quiet->id}" => ['visits' => 1, 'signups' => 0, 'first_orders' => 0, 'orders' => 0, 'gmv' => '0.00'],
        ], $this->stats());

        // The backfill is the same code: again, and from an earlier day, nothing is lost
        $this->artisan('analytics:campaigns-backfill', ['--from' => '2026-06-01'])->assertSuccessful();
        $this->assertSame(3, (int) DB::table('campaign_daily_stats')->sum('visits'));
    }

    /** I-1: the day in which the kept months begin has only a part of its events (months are UTC, days Tashkent) */
    public function test_the_day_the_kept_months_begin_in_keeps_its_higher_count(): void
    {
        $ads = $this->campaign('tg_ads_2');
        $this->moveTo('2026-07-01 10:00');
        $visitor = $this->signedUp($ads);
        // 01.07 Tashkent: 02:00 is still June in UTC, 09:00 is July
        $this->appOpen($visitor, $ads, '2026-07-01 02:00');
        $this->appOpen($visitor, $ads, '2026-07-01 09:00');
        $this->rollup()->refresh('2026-07-01');
        $this->assertSame(2, $this->stats()["2026-07-01 {$ads->id}"]['visits']);

        // September keeps July, August, September: June's part of the day is gone
        DB::table('analytics_events')->where('received_at', '<', '2026-07-01 00:00:00')->delete();
        $this->moveTo('2026-09-10 10:00');
        $this->rollup()->refresh('2026-07-01');
        $this->assertSame(2, $this->stats()["2026-07-01 {$ads->id}"]['visits']);
        $this->rollup()->refresh('2026-07-02');
        $this->assertArrayNotHasKey("2026-07-02 {$ads->id}", $this->stats());
    }

    /**
     * M2: a customer's first order on day D, a second on D+40; D's order is refunded on D+41. The nightly run rewrites
     * D+40 (now the first delivered order) and not D (older than 35 days): the first order is counted twice until the
     * Sunday run rewrites every day.
     */
    public function test_the_sunday_run_rewrites_every_day_so_a_late_refund_is_not_a_second_first_order(): void
    {
        $store = $this->rollupStore('Kech qaytarish');
        $ads = $this->campaign('tg_ads_3');
        $this->moveTo('2026-03-01 10:00');
        $customer = $this->signedUp($ads);
        $first = $this->placed($store, $customer, '2026-03-01 12:00', '90000.00');
        $this->moveTo('2026-03-01 23:00');
        $this->rollup()->refresh('2026-03-01');
        $this->placed($store, $customer, '2026-04-10 12:00', '40000.00');
        $this->moveTo('2026-04-10 23:00');
        $this->rollup()->refresh('2026-04-10');
        $this->assertSame(1, (int) DB::table('campaign_daily_stats')->sum('first_orders'));

        $this->moveTo('2026-04-11 15:00');
        $this->refundFully($first);
        $run = function (array $options): array {
            Bus::fake();
            $this->artisan('analytics:campaigns-refresh', $options)->assertSuccessful();
            $jobs = Bus::dispatched(RefreshCampaignStatsJob::class);
            $jobs->each(fn (RefreshCampaignStatsJob $job) => $job->handle());

            return $jobs->map(fn (RefreshCampaignStatsJob $job) => [$job->from, $job->days])->all();
        };
        $this->moveTo('2026-04-12 00:53');
        $run(['--night' => true]);
        $this->assertSame(2, (int) DB::table('campaign_daily_stats')->sum('first_orders'), 'the nightly run cannot see the day of the refunded order');

        $jobs = $run(['--full' => true]);
        $this->assertSame(['2026-03-01', 7], $jobs[0]);
        $this->assertSame(['2026-04-12', 1], end($jobs));
        $this->assertSame(7, count($jobs), 'every day from the first sign-up to today, a week per job');
        $this->assertSame(1, (int) DB::table('campaign_daily_stats')->sum('first_orders'));
        $this->assertSame([
            "2026-03-01 {$ads->id}" => ['visits' => 0, 'signups' => 1, 'first_orders' => 0, 'orders' => 0, 'gmv' => '0.00'],
            "2026-04-10 {$ads->id}" => ['visits' => 0, 'signups' => 0, 'first_orders' => 1, 'orders' => 1, 'gmv' => '40000.00'],
        ], $this->stats());

        // Scheduled on Sunday after the customers' full run; nothing to do without a campaign's customer
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'analytics:campaigns-refresh --full'));
        $this->assertSame(['23 3 * * 0', 'Asia/Tashkent'], [$events->first()->expression, (string) $events->first()->timezone]);
        DB::table('user_attributions')->delete();
        $this->assertSame([], $run(['--full' => true]));
    }

    /** nit: the backfill never starts before the first sign-up through a campaign (nothing can be counted there) */
    public function test_the_backfill_starts_no_earlier_than_the_first_sign_up(): void
    {
        $ads = $this->campaign('tg_ads_4');
        $this->moveTo('2026-06-05 10:00');
        $this->signedUp($ads);
        $this->moveTo('2026-06-10 10:00');
        $days = [];
        DB::listen(function (QueryExecuted $query) use (&$days) {
            if (str_starts_with($query->sql, 'delete from "campaign_daily_stats"')) {
                $days[] = $query->bindings;
            }
        });

        $this->artisan('analytics:campaigns-backfill', ['--from' => '2020-01-01'])
            ->expectsOutputToContain('2026-06-05 .. 2026-06-10')->assertSuccessful();

        $this->assertSame([['2026-06-05', '2026-06-10']], $days);
    }

    /** nits: a run waits at most a minute for the writers' lock and the job is tried twice */
    public function test_a_run_bounds_its_wait_for_the_lock_and_the_job_is_tried_twice(): void
    {
        $this->moveTo('2026-06-10 10:00');
        $outside = DB::transactionLevel();
        $seen = [];
        DB::listen(function (QueryExecuted $query) use (&$seen) {
            $seen[] = [strtolower(substr($query->sql, 0, 32)), DB::transactionLevel(), $query->bindings[0] ?? null];
        });

        $this->rollup()->refresh('2026-06-10');

        $this->assertSame([
            ["set local lock_timeout = '60s'", $outside + 1, null],
            ['select pg_advisory_xact_lock(has', $outside + 1, CampaignStatsRollup::LOCK_KEY],
        ], array_slice($seen, 0, 2));
        $job = new RefreshCampaignStatsJob('2026-06-10');
        $this->assertSame([2, 120, true], [$job->tries, $job->timeout, $job->failOnTimeout]);
        $this->assertGreaterThan(0, $job->backoff);
    }

    /**
     * I-2: the erasure of a first touch waits for a running campaign run (and a run for it), in one order everywhere:
     * the customers' lock, then the campaigns'.
     */
    public function test_forgetting_a_first_touch_takes_the_customers_lock_then_the_campaigns_lock(): void
    {
        $ads = $this->campaign('tg_ads_5');
        $this->moveTo('2026-06-10 10:00');
        $customer = $this->signedUp($ads);
        $outside = DB::transactionLevel();
        $seen = [];
        DB::listen(function (QueryExecuted $query) use (&$seen) {
            $seen[] = [strtolower(substr($query->sql, 0, 28)), DB::transactionLevel(), $query->bindings[0] ?? null];
        });

        $this->assertSame(1, app(AnalyticsErasure::class)->forgetAttribution($customer->id));

        $this->assertSame([
            ['select pg_advisory_xact_lock', $outside + 1, PlatformCustomerRollup::LOCK_KEY],
            ['select pg_advisory_xact_lock', $outside + 1, CampaignStatsRollup::LOCK_KEY],
            ['delete from "user_attributio', $outside + 1, $customer->id],
        ], array_slice($seen, 0, 3));
        $this->assertNotSame(PlatformCustomerRollup::LOCK_KEY, CampaignStatsRollup::LOCK_KEY);
    }
}
