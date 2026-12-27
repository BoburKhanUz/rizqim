<?php

namespace Tests\Feature\Analytics\Campaigns;

use App\Domain\Analytics\AnalyticsErasure;
use App\Domain\Analytics\AnalyticsEvent;
use App\Domain\Analytics\AnalyticsPlatform;
use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Jobs\RefreshCampaignStatsJob;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Admin\Marketing\CampaignReports;
use App\Services\Finance\Billing\CommissionStats;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Analytics\Customers\CustomerRollupFixtures;
use Tests\TestCase;

/**
 * T4 step 17 (design sections 3, 4 and 8): campaign_daily_stats as CampaignStatsRollup writes it from the first
 * touches, the Mini App's events, the orders and the ledgers; the job, the schedule command and the backfill; and the
 * campaign report's money against the ledger (CommissionStats).
 */
class CampaignStatsRollupTest extends TestCase
{
    use CustomerRollupFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.attribution.enabled' => true, 'analytics.customers.enabled' => true]);
    }

    private function rollup(): CampaignStatsRollup
    {
        return app(CampaignStatsRollup::class);
    }

    private function campaign(string $code, array $attributes = []): Campaign
    {
        return Campaign::create($attributes + ['code' => $code, 'name' => 'Kampaniya ' . $code, 'channel' => 'telegram_ads', 'starts_at' => now()->subYear(), 'is_active' => true]);
    }

    /** A customer created at the clock's moment whose first touch is $campaign (null: a referral touch) */
    private function signedUp(?Campaign $campaign, array $attributes = []): User
    {
        $user = $this->rollupCustomer();
        $user->forceFill($attributes)->save();
        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('user_attributions')->insert([
            'user_id' => $user->id, 'campaign_id' => $campaign?->id, 'store_id' => $campaign?->store_id, 'referrer_user_id' => $campaign === null ? 1 : null,
            'start_kind' => $campaign !== null ? 1 : 2, 'source' => 1, 'first_seen_at' => $now, 'created_at' => $now,
        ]);

        return $user;
    }

    private function appOpen(User $user, ?int $campaignId, string $tashkent, ?string $session = null): string
    {
        $session ??= (string) Str::uuid();
        DB::table('analytics_events')->insert([
            'received_at' => $this->utc($tashkent), 'occurred_at' => $this->utc($tashkent), 'session_id' => $session, 'event_uid' => (string) Str::uuid(),
            'user_id' => $user->id, 'event' => AnalyticsEvent::APP_OPEN->value, 'source' => AnalyticsEvent::SOURCE_MINIAPP,
            'platform' => AnalyticsPlatform::ANDROID->value, 'campaign_id' => $campaignId,
        ]);

        return $session;
    }

    /** @return array<string, array<string, mixed>> "date campaign" => the row without id and computed_at */
    private function stats(): array
    {
        $rows = [];
        foreach (DB::table('campaign_daily_stats')->orderBy('date')->orderBy('campaign_id')->get() as $row) {
            $row = (array) $row;
            unset($row['id'], $row['computed_at']);
            $rows[substr((string) $row['date'], 0, 10) . ' ' . $row['campaign_id']] = array_slice($row, 2);
        }

        return $rows;
    }

    private function fullCustomerRun(): void
    {
        $rollup = app(PlatformCustomerRollup::class);
        $after = 0;
        do {
            $batch = $rollup->refreshBatch(true, $after);
            $after = $batch['next'] ?? 0;
        } while ($batch['next'] !== null);
    }

    public function test_a_day_counts_visits_signups_first_orders_orders_gmv_and_commission_by_tashkent_day(): void
    {
        $store = $this->rollupStore('Kampaniya oshxonasi');
        $ads = $this->campaign('tg_ads_1');
        $flyer = $this->campaign('flyer_1');

        // Signed up on 09.06 at 23:59 Tashkent and on 10.06 at 00:01: two days
        $this->moveTo('2026-06-09 23:59');
        $late = $this->signedUp($ads, ['phone_verified_at' => now()]);
        $this->moveTo('2026-06-10 00:01');
        // (Phase 9, review m2: a phone proved only by a Telegram contact is not a "verified phone" of the report)
        $early = $this->signedUp($ads, ['phone_verified_at' => now(), 'phone_verified_via' => \App\Models\User::PHONE_VIA_TELEGRAM]);
        $other = $this->signedUp($flyer, ['phone_verified_at' => now()]);
        $friend = $this->signedUp(null);

        // Sessions: two of one customer on the 10th, a repeated app_open of the same session, one of an unknown id
        $session = $this->appOpen($early, $ads->id, '2026-06-10 09:00');
        $this->appOpen($early, $ads->id, '2026-06-10 09:05', $session);
        $this->appOpen($early, $ads->id, '2026-06-10 18:00');
        $this->appOpen($late, $ads->id, '2026-06-09 23:59');
        $this->appOpen($other, null, '2026-06-10 10:00');
        $this->appOpen($other, 999999, '2026-06-10 10:00');

        // Orders: the first and a second of one customer, a POS order (the cashier's), a cancelled one, a friend's
        $first = $this->placed($store, $early, '2026-06-10 12:00', '120000.00', ['commission_amount' => '12000.00']);
        $this->ledger()->processOrderDelivered($first);
        $second = $this->placed($store, $early, '2026-06-10 20:00', '80000.00', ['commission_amount' => '8000.00']);
        $this->ledger()->processOrderDelivered($second);
        $this->placed($store, $early, '2026-06-10 21:00', '55000.00', ['channel' => OrderChannel::POS_HALL->value]);
        $this->placed($store, $other, '2026-06-10 13:00', '70000.00', ['status' => OrderStatus::CANCELED]);
        $this->placed($store, $friend, '2026-06-10 14:00', '90000.00');
        // 11.06 at 00:30 Tashkent is still 10.06 in UTC: the next day's row
        $this->placed($store, $late, '2026-06-11 00:30', '60000.00');

        $this->moveTo('2026-06-11 09:00');
        $this->assertSame(['from' => '2026-06-09', 'to' => '2026-06-11', 'rows' => 4], $this->rollup()->refresh('2026-06-09', 3));

        $row = fn (int $visits, int $signups, int $verified, int $firstOrders, int $orders, string $gmv, string $commission) => [
            'visits' => $visits, 'signups' => $signups, 'phone_verified' => $verified, 'first_orders' => $firstOrders, 'orders' => $orders, 'gmv' => $gmv, 'commission' => $commission,
        ];
        $this->assertSame([
            "2026-06-09 {$ads->id}" => $row(1, 1, 1, 0, 0, '0.00', '0.00'),
            "2026-06-10 {$ads->id}" => $row(2, 1, 0, 1, 2, '200000.00', '20000.00'),
            "2026-06-10 {$flyer->id}" => $row(0, 1, 1, 0, 0, '0.00', '0.00'),
            "2026-06-11 {$ads->id}" => $row(0, 0, 0, 1, 1, '60000.00', '0.00'),
        ], $this->stats());

        // A second run and a run day by day write the same rows; a refund seen by the next run
        $before = $this->stats();
        $this->rollup()->refresh('2026-06-09', 3);
        $this->assertSame($before, $this->stats());
        foreach (['2026-06-09', '2026-06-10', '2026-06-11'] as $day) {
            $this->rollup()->refresh($day);
        }
        $this->assertSame($before, $this->stats());
        $this->assertSame(4, DB::table('campaign_daily_stats')->count());

        $this->refundFully($first);
        $this->rollup()->refresh('2026-06-10');
        $this->assertSame($row(2, 1, 0, 1, 1, '80000.00', '8000.00'), $this->stats()["2026-06-10 {$ads->id}"], 'the second order is the first delivered one now');

        // A dry run writes nothing
        DB::table('campaign_daily_stats')->delete();
        $this->assertSame(4, $this->rollup()->refresh('2026-06-09', 3, true)['rows']);
        $this->assertSame(0, DB::table('campaign_daily_stats')->count());
    }

    public function test_campaign_commission_is_the_ledgers_by_the_billing_rules(): void
    {
        $store = $this->rollupStore('Komissiya');
        $campaign = $this->campaign('tg_ads_2', ['cost' => '300000.00']);
        $this->moveTo('2026-09-01 09:00');
        [$cash, $online, $partial, $refunded, $late] = array_map(fn () => $this->signedUp($campaign), range(1, 5));
        $organic = $this->rollupCustomer();

        $this->moveTo('2026-09-04 12:00');
        $cashOrder = $this->cashOrder($store, '250000.00', '25000.00', ['user_id' => $cash->id]);
        $this->cashOrder($store, '100000.00', '10000.00', ['user_id' => $organic->id]);
        $this->moveTo('2026-09-08 12:00');
        $onlineOrder = $this->onlineOrder($store, 'click', '333333.33', '41666.67', $online);
        $this->moveTo('2026-09-09 12:00');
        $partialOrder = $this->onlineOrder($store, 'payme', '300000.00', '30000.00', $partial);
        $this->moveTo('2026-09-10 12:00');
        $refundedOrder = $this->cashOrder($store, '80000.00', '8000.00', ['user_id' => $refunded->id]);
        $this->cashOrder($store, '60000.00', '6000.00', ['user_id' => $refunded->id]);
        // A reward charged to the store the old way is a COMMISSION row that is not commission
        $this->legacyReferralRow($store);
        // The settlement booked again (a retry) books nothing twice
        $this->ledger()->processOrderDelivered($cashOrder->refresh());
        $this->ledger()->processOrderDelivered($onlineOrder->refresh());
        $this->moveTo('2026-09-20 12:00');
        $this->refundPart($partialOrder, '100000.00', '100000.00');
        $this->moveTo('2026-09-22 12:00');
        $this->refundFully($refundedOrder);
        // Placed 30 days after the sign-up or later: in `commission_all`, not in `commission_30d`
        $this->moveTo('2026-10-05 12:00');
        $this->cashOrder($store, '100000.00', '15000.00', ['user_id' => $late->id]);

        $this->moveTo('2026-11-02 03:00');
        $this->fullCustomerRun();
        $this->artisan('analytics:campaigns-backfill')->assertSuccessful();

        $report = app(CampaignReports::class)->one($campaign, '2026-09-01', '2026-10-31');
        // The ledger's own figure (CommissionStats, by billing month) less the organic customer's order
        $stats = app(CommissionStats::class);
        $ledger = $stats->inMonth($store->id, '2026-09')->plus($stats->inMonth($store->id, '2026-10'))->minus('10000.00');
        $this->assertSame('107666.67', $ledger->toString());
        $this->assertSame($ledger->toString(), $report['totals']['commission_all']);
        $this->assertSame($stats->inMonth($store->id, '2026-09')->minus('10000.00')->toString(), $report['totals']['commission_30d']);
        $this->assertSame('92666.67', $report['totals']['commission_30d']);
        // 250 000 + 333 333.33 + 300 000 + 60 000 (+ 100 000 after the window); the fully refunded order is no longer delivered
        $this->assertSame('943333.33', $report['totals']['gmv_30d']);
        $this->assertSame('1043333.33', $report['totals']['gmv_all']);

        // The days of the chart carry the same money, every delivered order once
        $series = collect($report['series']);
        $this->assertSame($report['totals']['commission_all'], Money::of((string) $series->reduce(fn ($sum, $day) => Money::of($sum)->plus($day['commission']), '0'))->toString());
        $this->assertSame($report['totals']['gmv_all'], Money::of((string) $series->reduce(fn ($sum, $day) => Money::of($sum)->plus($day['gmv']), '0'))->toString());
        $this->assertSame($report['totals']['orders'], $series->sum('orders'));
        $this->assertSame(5, $report['totals']['first_orders']);
        $this->assertSame(5, $report['totals']['orders']);
        $this->assertSame(5, $report['totals']['signups']);
        $this->assertSame('60000.00', $report['totals']['cost_per_first_order']);
        $this->assertSame(30, $report['window_days']);
        $this->assertSame((string) DB::table('campaign_daily_stats')->sum('commission'), $report['totals']['commission_all']);

        // Signed up in the period: a period after the sign-ups has their later orders as events, not their money
        $october = app(CampaignReports::class)->one($campaign, '2026-10-01', '2026-10-31');
        $this->assertSame(['signups' => 0, 'first_orders' => 1, 'orders' => 1, 'gmv_all' => '0.00', 'commission_all' => '0.00'],
            array_intersect_key($october['totals'], array_flip(['signups', 'orders', 'first_orders', 'gmv_all', 'commission_all'])));
    }

    public function test_the_backfill_writes_the_rows_of_the_job_and_can_be_run_again(): void
    {
        $store = $this->rollupStore('Backfill');
        $campaign = $this->campaign('flyer_2');
        $this->moveTo('2026-05-20 10:00');
        $first = $this->signedUp($campaign);
        $this->placed($store, $first, '2026-05-25 10:00', '50000.00');
        $this->moveTo('2026-06-02 10:00');
        $second = $this->signedUp($campaign);
        $this->placed($store, $second, '2026-06-09 10:00', '70000.00');
        $this->appOpen($second, $campaign->id, '2026-06-10 08:00');
        $this->moveTo('2026-06-10 09:00');

        $this->artisan('analytics:campaigns-backfill', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('campaign_daily_stats')->count());

        $this->artisan('analytics:campaigns-backfill')->assertSuccessful();
        $backfilled = $this->stats();
        $this->assertSame(['2026-05-20', '2026-05-25', '2026-06-02', '2026-06-09', '2026-06-10'], array_map(fn (string $key) => substr($key, 0, 10), array_keys($backfilled)));
        $this->artisan('analytics:campaigns-backfill', ['--from' => '2026-06-01'])->assertSuccessful();
        $this->assertSame($backfilled, $this->stats());

        // The jobs the schedule queues (today; at night the 35 days before it, a week per job) write the same rows
        DB::table('campaign_daily_stats')->delete();
        Bus::fake();
        $this->artisan('analytics:campaigns-refresh')->assertSuccessful();
        $this->artisan('analytics:campaigns-refresh', ['--night' => true])->assertSuccessful();
        $jobs = Bus::dispatched(RefreshCampaignStatsJob::class);
        $this->assertSame([['2026-06-10', 1], ['2026-05-06', 7], ['2026-05-13', 7], ['2026-05-20', 7], ['2026-05-27', 7], ['2026-06-03', 7]], $jobs->map(fn (RefreshCampaignStatsJob $job) => [$job->from, $job->days])->all());
        $this->assertSame('reports', $jobs->first()->queue);
        $jobs->each(fn (RefreshCampaignStatsJob $job) => $job->handle());
        $this->assertSame($backfilled, $this->stats());

        $this->artisan('analytics:campaigns-backfill', ['--from' => '2026-13-01'])->assertFailed();
        $this->artisan('analytics:campaigns-backfill', ['--from' => '2026-06-11'])->assertFailed();
    }

    public function test_switched_off_nothing_is_read_written_or_queued(): void
    {
        $campaign = $this->campaign('tg_ads_3');
        $this->moveTo('2026-06-10 10:00');
        $this->signedUp($campaign);
        config(['analytics.attribution.enabled' => false]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertNull($this->rollup()->refresh('2026-06-10'));
        (new RefreshCampaignStatsJob('2026-06-10'))->handle();
        $this->assertSame([], DB::getQueryLog(), 'no query while switched off');
        DB::disableQueryLog();

        Bus::fake();
        $this->artisan('analytics:campaigns-refresh')->assertSuccessful();
        $this->artisan('analytics:campaigns-refresh', ['--night' => true])->assertSuccessful();
        $this->artisan('analytics:campaigns-backfill')->assertSuccessful();
        Bus::assertNothingDispatched();
        $this->assertSame(0, DB::table('campaign_daily_stats')->count());

        $report = app(CampaignReports::class)->one($campaign, '2026-06-10', '2026-06-11');
        $this->assertFalse($report['collecting']);
        $this->assertSame(0, $report['totals']['signups']);
        $this->assertNull($report['computed_at']);
        $this->assertCount(2, $report['series']);
        $this->assertSame(['period', 'collecting', 'computed_at', 'money_computed_at', 'rows'], array_keys(app(CampaignReports::class)->list('2026-06-10', '2026-06-11')));
        $this->assertSame([], app(CampaignReports::class)->list('2026-06-10', '2026-06-11')['rows']);
    }

    public function test_an_erased_first_touch_is_not_counted_by_the_next_run(): void
    {
        $store = $this->rollupStore('Erasure');
        $campaign = $this->campaign('tg_ads_4');
        $this->moveTo('2026-06-10 10:00');
        $kept = $this->signedUp($campaign);
        $erased = $this->signedUp($campaign);
        $this->placed($store, $kept, '2026-06-10 12:00', '50000.00');
        $this->placed($store, $erased, '2026-06-10 13:00', '70000.00');
        $this->fullCustomerRun();
        $this->rollup()->refresh('2026-06-10');
        $this->assertSame(['signups' => 2, 'orders' => 2, 'gmv' => '120000.00'], array_intersect_key($this->stats()["2026-06-10 {$campaign->id}"], array_flip(['signups', 'orders', 'gmv'])));
        $this->assertSame('120000.00', app(CampaignReports::class)->one($campaign, '2026-06-10', '2026-06-10')['totals']['gmv_all']);

        app(AnalyticsErasure::class)->forget($erased->id);

        // The live totals at once (Q5: the link to the campaign is removed at once, the orders stay orders)
        $totals = app(CampaignReports::class)->one($campaign, '2026-06-10', '2026-06-10')['totals'];
        $this->assertSame([1, '50000.00'], [$totals['signups'], $totals['gmv_all']]);
        // ... and the day's row from the next run on
        $this->rollup()->refresh('2026-06-10');
        $this->assertSame(['signups' => 1, 'orders' => 1, 'gmv' => '50000.00'], array_intersect_key($this->stats()["2026-06-10 {$campaign->id}"], array_flip(['signups', 'orders', 'gmv'])));
        $this->assertSame(1, DB::table('orders')->where('user_id', $erased->id)->count());
    }
}
