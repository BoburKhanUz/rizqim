<?php

namespace Tests\Feature\AdminMarketing;

use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Enums\AdminPermission;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Admin\AdminPermissionService;
use App\Services\Finance\Reports\KeshbekLiabilityReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\Analytics\Customers\CustomerRollupFixtures;
use Tests\TestCase;

/**
 * T4 step 17: Marketing -> the campaign reports, "Do'st taklifi", "Sayt" and the campaigns export: permissions,
 * shapes, periods, the switch, the referral money against the keshbek report, masked phones and audited exports.
 */
class AdminMarketingReportTest extends TestCase
{
    use CustomerRollupFixtures;
    use RefreshDatabase;

    private const PERIOD = ['from' => '2026-09-01', 'to' => '2026-09-30'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['analytics.attribution.enabled' => true, 'analytics.customers.enabled' => true, 'admin.export.per_minute' => 1000]);
    }

    private function fetch(string $uri, string $token, array $query = self::PERIOD): TestResponse
    {
        return $this->adminJson('GET', $uri . ($query === [] ? '' : '?' . http_build_query($query)), $token);
    }

    private function campaign(string $code, array $attributes = []): Campaign
    {
        return Campaign::create($attributes + ['code' => $code, 'name' => 'Kampaniya ' . $code, 'channel' => 'telegram_ads', 'starts_at' => now()->subYear(), 'is_active' => true]);
    }

    private function signedUp(Campaign $campaign, bool $verified = false): User
    {
        $user = $this->rollupCustomer();
        if ($verified) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }
        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('user_attributions')->insert(['user_id' => $user->id, 'campaign_id' => $campaign->id, 'store_id' => $campaign->store_id, 'start_kind' => 1, 'source' => 1, 'first_seen_at' => $now, 'created_at' => $now]);

        return $user;
    }

    private function runRollups(string $from, int $days = 7): void
    {
        $rollup = app(PlatformCustomerRollup::class);
        $after = 0;
        do {
            $batch = $rollup->refreshBatch(true, $after);
            $after = $batch['next'] ?? 0;
        } while ($batch['next'] !== null);
        app(CampaignStatsRollup::class)->refresh($from, $days);
    }

    private function landing(string $date, int $visits, array $dimensions = []): void
    {
        DB::table('landing_daily_visits')->insert($dimensions + ['date' => $date, 'path' => '/', 'utm_source' => '', 'utm_medium' => '', 'utm_campaign' => '', 'referrer_host' => '', 'lang' => 'uz', 'visits' => $visits]);
    }

    /**
     * @return array<string, list<list<mixed>>> sheet name => rows
     */
    private function sheets(TestResponse $response): array
    {
        $reader = new Reader();
        $reader->open($response->baseResponse->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    public function test_the_reports_need_marketing_view_and_a_valid_period(): void
    {
        $campaign = $this->campaign('tg_ads_1');
        $uris = ['/marketing/campaigns/report', "/marketing/campaigns/{$campaign->id}/report", '/marketing/referrals', '/marketing/landing'];

        $viewer = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $sales = $this->signIn($this->makeMember(PlatformRole::SALES));
        $finance = $this->signIn($this->makeMember(PlatformRole::FINANCE));
        foreach ($uris as $uri) {
            $this->adminJson('GET', $uri . '?' . http_build_query(self::PERIOD))->assertUnauthorized();
            $this->fetch($uri, $viewer)->assertOk();
            $this->fetch($uri, $sales)->assertForbidden();
            $this->fetch($uri, $finance)->assertForbidden();

            $this->fetch($uri, $viewer, [])->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
            $this->fetch($uri, $viewer, ['from' => '2026-09-30', 'to' => '2026-09-01'])->assertStatus(422)->assertJsonValidationErrors('to');
            $this->fetch($uri, $viewer, ['from' => '2025-09-01', 'to' => '2026-09-02'])->assertStatus(422)->assertJsonValidationErrors('to');
            $this->fetch($uri, $viewer, ['from' => '2025-09-02', 'to' => '2026-09-02'])->assertOk()->assertJsonPath('data.period.days', 366);
            $this->fetch($uri, $viewer, ['from' => '01.09.2026', 'to' => '2026-09-02'])->assertStatus(422);
        }
        // Sales reads after the grant the owner decided on (decision 13); nobody changes anything here
        app(AdminPermissionService::class)->setOverride(PlatformRole::SALES, AdminPermission::MARKETING_VIEW, true);
        $this->fetch($uris[0], $sales)->assertOk();

        $this->fetch('/marketing/campaigns/999999/report', $viewer)->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
        $this->fetch('/marketing/campaigns/2147483648/report', $viewer)->assertStatus(404);
        $this->fetch('/marketing/campaigns/report', $viewer, self::PERIOD + ['channel' => 'tv'])->assertStatus(422)->assertJsonValidationErrors('channel');
        // The campaign's own card still answers (the report's path is not read as an id)
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}", $viewer)->assertOk()->assertJsonPath('data.code', 'tg_ads_1');
    }

    public function test_the_campaigns_report_lists_totals_and_the_card_report_has_the_days(): void
    {
        $store = $this->rollupStore('Hisobot oshxonasi');
        $ads = $this->campaign('tg_ads_1', ['cost' => '100000.00']);
        $flyer = $this->campaign('flyer_1', ['channel' => 'flyer', 'store_id' => $store->id]);
        $quiet = $this->campaign('quiet_1');

        $this->moveTo('2026-09-03 10:00');
        $a = $this->signedUp($ads, true);
        $b = $this->signedUp($ads);
        // (Phase 9, review m2: a phone proved only by a Telegram contact is not a "verified phone" of the report)
        $b->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_TELEGRAM])->save();
        $c = $this->signedUp($flyer);
        $this->moveTo('2026-09-05 12:00');
        $this->cashOrder($store, '200000.00', '20000.00', ['user_id' => $a->id]);
        $this->cashOrder($store, '100000.00', '10000.00', ['user_id' => $c->id]);
        $this->moveTo('2026-09-06 12:00');
        $this->cashOrder($store, '50000.00', '5000.00', ['user_id' => $a->id]);
        $this->landing('2026-09-04', 7, ['utm_campaign' => 'tg_ads_1', 'utm_source' => 'telegram']);
        $this->landing('2026-09-04', 2, ['utm_campaign' => 'tg_ads_1', 'path' => '/hamkor']);
        $this->landing('2026-08-31', 50, ['utm_campaign' => 'tg_ads_1']);
        $this->moveTo('2026-09-07 09:00');
        $this->runRollups('2026-09-01');
        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));

        $list = $this->fetch('/marketing/campaigns/report', $token)->assertOk()
            ->assertJsonPath('data.period', self::PERIOD + ['days' => 30, 'timezone' => 'Asia/Tashkent', 'basis' => 'created_at'])
            ->assertJsonPath('data.collecting', true)
            ->assertJsonCount(3, 'data.rows');
        // Most sign-ups first, then the newest
        $this->assertSame([$ads->id, $flyer->id, $quiet->id], array_column($list->json('data.rows'), 'id'));
        $this->assertNotNull($list->json('data.computed_at'));
        $this->assertStringStartsWith('2026-09-07T04:0', (string) $list->json('data.money_computed_at'), 'when the customer rollup last ran');
        $this->assertSame([
            'id' => $ads->id, 'code' => 'tg_ads_1', 'name' => 'Kampaniya tg_ads_1', 'channel' => 'telegram_ads', 'channel_label' => 'Telegram reklama', 'store' => null,
            'visits' => 0, 'landing_visits' => 9, 'signups' => 2, 'phone_verified' => 1, 'first_orders' => 1, 'orders' => 2,
            'gmv_30d' => '250000.00', 'gmv_all' => '250000.00', 'commission_30d' => '25000.00', 'commission_all' => '25000.00', 'cost_per_first_order' => '100000.00',
        ], $list->json('data.rows.0'));
        $list->assertJsonPath('data.rows.1.store', ['id' => $store->id, 'name' => 'Hisobot oshxonasi'])
            ->assertJsonPath('data.rows.1.commission_all', '10000.00')
            ->assertJsonPath('data.rows.1.cost_per_first_order', null)
            ->assertJsonPath('data.rows.2.signups', 0);

        // Filters
        $this->fetch('/marketing/campaigns/report', $token, self::PERIOD + ['store_id' => $store->id])->assertOk()->assertJsonCount(1, 'data.rows')->assertJsonPath('data.rows.0.id', $flyer->id);
        $this->fetch('/marketing/campaigns/report', $token, self::PERIOD + ['channel' => 'telegram_ads'])->assertOk()->assertJsonCount(2, 'data.rows');

        // One campaign: the same totals and every day
        $one = $this->fetch("/marketing/campaigns/{$ads->id}/report", $token)->assertOk()
            ->assertJsonPath('data.campaign', ['id' => $ads->id, 'code' => 'tg_ads_1', 'name' => 'Kampaniya tg_ads_1', 'channel' => 'telegram_ads', 'channel_label' => 'Telegram reklama', 'cost' => '100000.00'])
            ->assertJsonPath('data.window_days', 30)
            ->assertJsonCount(30, 'data.series')
            ->assertJsonPath('data.series.2', ['date' => '2026-09-03', 'visits' => 0, 'landing_visits' => 0, 'signups' => 2, 'first_orders' => 0, 'orders' => 0, 'gmv' => '0.00', 'commission' => '0.00'])
            ->assertJsonPath('data.series.3.landing_visits', 9)
            ->assertJsonPath('data.series.4', ['date' => '2026-09-05', 'visits' => 0, 'landing_visits' => 0, 'signups' => 0, 'first_orders' => 1, 'orders' => 1, 'gmv' => '200000.00', 'commission' => '20000.00']);
        $this->assertSame(array_slice($list->json('data.rows.0'), 6), $one->json('data.totals'));
        $this->assertSame($list->json('data.money_computed_at'), $one->json('data.money_computed_at'));

        // No customer is in either answer
        foreach ([$list->getContent(), $one->getContent()] as $body) {
            $this->assertStringNotContainsString('user_id', $body);
            $this->assertStringNotContainsString((string) $a->phone, $body);
            $this->assertDoesNotMatchRegularExpression('/998\d{9}/', $body);
        }

        // Switched off: the same shapes, nothing counted
        config(['analytics.attribution.enabled' => false]);
        $this->fetch('/marketing/campaigns/report', $token)->assertOk()->assertJsonPath('data.collecting', false)->assertJsonPath('data.rows', []);
        $this->fetch("/marketing/campaigns/{$ads->id}/report", $token)->assertOk()->assertJsonPath('data.collecting', false)
            ->assertJsonPath('data.totals.signups', 0)->assertJsonPath('data.totals.gmv_all', '0.00')->assertJsonCount(30, 'data.series');
    }

    public function test_the_referral_report_is_the_keshbek_reports_money_and_masks_phones(): void
    {
        $store = $this->rollupStore('Taklif oshxonasi');
        // Invited before the period: their orders and bonuses in it still count as the period's events
        $this->moveTo('2026-08-20 10:00');
        $old = $this->referredCustomer();
        $this->moveTo('2026-09-02 10:00');
        $first = $this->referredCustomer();
        $second = $this->referredCustomer();
        $second->forceFill(['referred_by' => $first->referred_by])->save();
        $third = $this->referredCustomer();
        $gone = $this->referredCustomer();
        // A removed account (users are not hard-deleted): neither it nor the people it invited are counted
        DB::table('users')->where('id', $gone->referred_by)->update(['deleted_at' => now()]);
        // ... and an invited account that was removed itself
        $removed = $this->referredCustomer();
        DB::table('users')->where('id', $removed->id)->update(['deleted_at' => now()]);

        $this->moveTo('2026-09-05 12:00');
        $this->onlineOrder($store, 'payme', '100000.00', '10000.00', $first);
        $refunded = $this->onlineOrder($store, 'click', '80000.00', '8000.00', $third);
        $this->onlineOrder($store, 'click', '60000.00', '6000.00', $old);
        // Too small for a bonus, still the invited customer's order
        $this->onlineOrder($store, 'click', '20000.00', '2000.00', $first);
        $this->legacyReferralRow($store);
        $this->moveTo('2026-09-10 12:00');
        $this->refundFully($refunded);
        $this->moveTo('2026-10-02 12:00');
        $this->onlineOrder($store, 'click', '90000.00', '9000.00', $second);

        $viewer = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $response = $this->fetch('/marketing/referrals', $viewer)->assertOk()
            ->assertJsonPath('data.period.days', 30)
            ->assertJsonPath('data.referrers', 2)
            ->assertJsonPath('data.referred_signups', 3)
            ->assertJsonPath('data.first_orders_computed_at', null)
            ->assertJsonPath('data.referred_first_orders', 2)
            ->assertJsonPath('data.referred_gmv', '180000.00')
            ->assertJsonPath('data.rewards', [
                'count' => 4, 'amount' => '20000.00',
                'platform_paid' => ['count' => 3, 'amount' => '15000.00'],
                'legacy_store_paid' => ['count' => 1, 'amount' => '5000.00'],
                'clawed_back' => ['count' => 1, 'amount' => '5000.00'],
            ]);

        // The same rows as Moliya -> Keshbek for the same month
        $keshbek = app(KeshbekLiabilityReport::class)->build('2026-09');
        $rewards = $response->json('data.rewards');
        $this->assertSame([$keshbek['issued']['count'], $keshbek['issued']['amount']->toString()], [$rewards['platform_paid']['count'], $rewards['platform_paid']['amount']]);
        $this->assertSame([$keshbek['legacy_store_paid']['count'], $keshbek['legacy_store_paid']['amount']->toString()], [$rewards['legacy_store_paid']['count'], $rewards['legacy_store_paid']['amount']]);
        $this->assertSame([$keshbek['clawed_back']['count'], $keshbek['clawed_back']['amount']->toString()], [$rewards['clawed_back']['count'], $rewards['clawed_back']['amount']]);

        // Top: the person who invited two; the removed account is left out; phones masked for a viewer
        $top = $response->json('data.top');
        $this->assertCount(2, $top);
        $referrer = User::findOrFail($first->referred_by);
        $this->assertSame(['user_id' => $referrer->id, 'name' => $referrer->name, 'invited' => 2, 'rewarded' => 1, 'reward_amount' => '5000.00'], array_diff_key($top[0], ['phone' => true]));
        $this->assertSame(['invited' => 1, 'rewarded' => 1, 'reward_amount' => '0.00'], array_intersect_key($top[1], array_flip(['invited', 'rewarded', 'reward_amount'])), 'the bonus was taken back');
        $this->assertStringContainsString('*', (string) $top[0]['phone']);
        $this->assertStringNotContainsString(substr((string) $referrer->phone, -7, 5), $response->getContent());
        $this->assertSame(0, AuditLog::where('action', 'admin.pii.revealed')->count());

        // With pii.view the phone is shown and the reveal is audited, as a reveal of a user (review I-7). The counts
        // are remembered for two minutes (review I-6): the second answer reads no account by referred_by, no order
        // and no ledger row again — only the names and phones of the people in `top`, which are never cached
        $super = $this->signIn($this->makeMember(PlatformRole::SUPERADMIN));
        $counted = [];
        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (&$counted) {
            if (preg_match('/referred_by|"orders"|store_transactions/', $query->sql) === 1) {
                $counted[] = $query->sql;
            }
        });
        $again = $this->fetch('/marketing/referrals', $super)->assertOk();
        $this->assertSame([], $counted);
        $full = $again->json('data.top.0.phone');
        $this->assertSame(preg_replace('/\D/', '', (string) $referrer->phone), preg_replace('/\D/', '', (string) $full));
        $this->assertSame(array_diff_key($response->json('data'), ['top' => true]), array_diff_key($again->json('data'), ['top' => true]));
        $reveal = AuditLog::where('action', 'admin.pii.revealed')->sole();
        $this->assertSame(
            [['type' => 'user', 'id' => $top[0]['user_id'], 'field' => 'phone'], ['type' => 'user', 'id' => $top[1]['user_id'], 'field' => 'phone']],
            $reveal->payload_json['revealed'],
        );
        foreach ((array) Cache::getStore()->all(false) as $key => $entry) {
            $this->assertStringNotContainsString(preg_replace('/\D/', '', (string) $referrer->phone), preg_replace('/\D/', '', serialize($entry) . $key), 'no phone is in the cache');
            $this->assertStringNotContainsString((string) $referrer->name, serialize($entry));
        }
        // After the two minutes the accounts are read again
        $this->travel(121)->seconds();
        $this->fetch('/marketing/referrals', $super)->assertOk();
        $this->assertNotSame([], $counted);

        // Review M4: once the customer rollup has rows, the first orders come from it (platform_customer_stats:
        // first_order_at in the period) — the same figure as the live count, and the answer says as of when
        $this->moveTo('2026-10-03 02:00');
        $this->runRollups('2026-09-01');
        Cache::flush();
        $viewer = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $rolled = $this->fetch('/marketing/referrals', $viewer)->assertOk()
            ->assertJsonPath('data.referred_first_orders', 2)->assertJsonPath('data.referred_gmv', '180000.00');
        $this->assertStringStartsWith('2026-10-02T21:0', (string) $rolled->json('data.first_orders_computed_at'));
        // A first order the rollup has not seen yet is not counted until its next run
        $late = $this->referredCustomer();
        DB::table('users')->where('id', $late->id)->update(['created_at' => $this->utc('2026-08-01 10:00')]);
        $this->placed($store, $late, '2026-09-20 10:00', '10000.00');
        $this->moveTo('2026-10-03 03:00');
        Cache::flush();
        $viewer = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $this->fetch('/marketing/referrals', $viewer)->assertOk()->assertJsonPath('data.referred_first_orders', 2)->assertJsonPath('data.referred_gmv', '190000.00');
        // Switched off: the live count again
        config(['analytics.customers.enabled' => false]);
        Cache::flush();
        $this->fetch('/marketing/referrals', $viewer)->assertOk()->assertJsonPath('data.referred_first_orders', 3)->assertJsonPath('data.first_orders_computed_at', null);
        config(['analytics.customers.enabled' => true]);
        $this->runRollups('2026-09-01');
        Cache::flush();

        // October: the bonus of the customer invited in September
        $this->fetch('/marketing/referrals', $viewer, ['from' => '2026-10-01', 'to' => '2026-10-31'])->assertOk()
            ->assertJsonPath('data.referred_signups', 0)->assertJsonPath('data.referred_first_orders', 1)
            ->assertJsonPath('data.rewards.platform_paid', ['count' => 1, 'amount' => '5000.00'])->assertJsonPath('data.top', []);
    }

    /** Review M3: `0.00` would read as "the campaign brought no money" while the customer rollup has simply not run */
    public function test_the_money_totals_are_null_until_the_customer_rollup_has_counted_them(): void
    {
        $store = $this->rollupStore('Pul oshxonasi');
        $ads = $this->campaign('tg_ads_1', ['cost' => '100000.00']);
        $this->moveTo('2026-09-03 10:00');
        $a = $this->signedUp($ads);
        $this->moveTo('2026-09-05 12:00');
        $this->cashOrder($store, '200000.00', '20000.00', ['user_id' => $a->id]);
        $this->moveTo('2026-09-07 09:00');
        app(CampaignStatsRollup::class)->refresh('2026-09-01', 7);
        $token = $this->signIn($this->makeMember(PlatformRole::SUPERADMIN));
        $unknown = ['gmv_30d' => null, 'gmv_all' => null, 'commission_30d' => null, 'commission_all' => null];
        $money = fn (TestResponse $response, string $at) => array_intersect_key((array) $response->json($at), $unknown);

        // The rollup has no rows: what the daily table knows is there, the customers' money is not known
        $list = $this->fetch('/marketing/campaigns/report', $token)->assertOk()->assertJsonPath('data.money_computed_at', null)
            ->assertJsonPath('data.rows.0.signups', 1)->assertJsonPath('data.rows.0.first_orders', 1)->assertJsonPath('data.rows.0.cost_per_first_order', '100000.00');
        $this->assertSame($unknown, $money($list, 'data.rows.0'));
        $one = $this->fetch("/marketing/campaigns/{$ads->id}/report", $token)->assertOk()->assertJsonPath('data.money_computed_at', null)
            ->assertJsonPath('data.series.4.gmv', '200000.00')->assertJsonPath('data.series.4.commission', '20000.00');
        $this->assertSame($unknown, $money($one, 'data.totals'));
        $sheets = $this->sheets($this->fetch('/exports/campaigns', $token)->assertOk());
        $this->assertSame(['', '', '', '', 100000], array_map(fn ($cell) => is_float($cell) ? (int) $cell : $cell, array_slice($sheets['Kampaniyalar'][1], 13)));
        $this->assertStringContainsString('Mijozlar jamlanmasi', json_encode($sheets["Ma'lumot"], JSON_UNESCAPED_UNICODE));
        $this->assertArrayHasKey('pul', AuditLog::where('action', 'admin.exports.campaigns')->sole()->payload_json['filters']);

        // It ran: strings, and when
        $this->runRollups('2026-09-01');
        $list = $this->fetch('/marketing/campaigns/report', $token)->assertOk();
        $this->assertStringStartsWith('2026-09-07T04:0', (string) $list->json('data.money_computed_at'));
        $this->assertSame(['gmv_30d' => '200000.00', 'gmv_all' => '200000.00', 'commission_30d' => '20000.00', 'commission_all' => '20000.00'], $money($list, 'data.rows.0'));

        // Switched off after it ran: the rows are stale and no longer kept up, so the money is not shown as current
        config(['analytics.customers.enabled' => false]);
        $one = $this->fetch("/marketing/campaigns/{$ads->id}/report", $token)->assertOk()->assertJsonPath('data.money_computed_at', $list->json('data.money_computed_at'));
        $this->assertSame($unknown, $money($one, 'data.totals'));
        $this->assertSame($unknown, $money($this->fetch('/marketing/campaigns/report', $token)->assertOk(), 'data.rows.0'));
    }

    /** Nits: `other` is the landing counter's own bucket for a day's values past its limit, never a campaign */
    public function test_the_code_other_is_reserved_for_the_counters_bucket(): void
    {
        foreach (['other', 'OTHER'] as $code) {
            try {
                app(\App\Services\Admin\Marketing\Campaigns::class)->create(['name' => 'Boshqa', 'channel' => 'flyer', 'code' => $code], null);
                $this->fail('the code is reserved');
            } catch (\App\Services\Admin\Marketing\MarketingException $e) {
                $this->assertSame('code_reserved', $e->reason);
            }
        }
        $token = $this->signIn($this->makeMember(PlatformRole::SUPERADMIN));
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Boshqa', 'channel' => 'flyer', 'code' => 'other', 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonPath('code', 'code_reserved');
        $this->assertSame(0, Campaign::count());
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Boshqalar', 'channel' => 'flyer', 'code' => 'other_1', 'reason' => 'Sinov'])->assertCreated();

        // A campaign that already has the code (made before the rule) is not shown as the bucket's campaign
        $this->campaign('other');
        $this->landing('2026-09-02', 5, ['utm_campaign' => 'other']);
        $this->landing('2026-09-02', 2, ['utm_campaign' => 'other_1']);
        $this->fetch('/marketing/landing', $token, ['from' => '2026-09-01', 'to' => '2026-09-03'])->assertOk()
            ->assertJsonPath('data.by_campaign.0', ['utm_campaign' => 'other', 'campaign' => null, 'visits' => 5])
            ->assertJsonPath('data.by_campaign.1.campaign.name', 'Boshqalar');
    }

    /** Review I-8: a date in an export's filters is not a phone number — the audit entry keeps it as it was typed */
    public function test_an_exports_audit_entry_keeps_its_dates_and_still_masks_a_phone(): void
    {
        $token = $this->signIn($this->makeMember(PlatformRole::SUPERADMIN));
        $this->fetch('/exports/orders', $token, ['from' => '2026-09-01', 'to' => '2026-09-30', 'q' => '+998 90 123-45-67'])->assertOk();
        $filters = AuditLog::where('action', 'admin.exports.orders')->sole()->payload_json['filters'];
        $this->assertSame(['2026-09-01', '2026-09-30'], [$filters['from'], $filters['to']]);
        $this->assertStringNotContainsString('1234567', preg_replace('/\D/', '', (string) $filters['q']));
        // Digits shaped like a date that is no date, or a date inside a longer number, are still masked
        $this->fetch('/exports/orders', $token, ['q' => '9989-01-23 45-67'])->assertOk();
        $this->fetch('/exports/orders', $token, ['q' => '2026-13-45'])->assertOk();
        $typed = AuditLog::where('action', 'admin.exports.orders')->orderBy('id')->get()->map(fn (AuditLog $log) => (string) $log->payload_json['filters']['q'])->all();
        $this->assertStringContainsString('*', $typed[1]);
        $this->assertStringContainsString('*', $typed[2]);
    }

    public function test_the_landing_report_adds_up_the_counter(): void
    {
        $campaign = $this->campaign('tg_ads_1');
        $this->landing('2026-09-01', 10);
        $this->landing('2026-09-01', 4, ['path' => '/hamkor', 'lang' => 'ru', 'referrer_host' => 'google.com']);
        $this->landing('2026-09-02', 6, ['utm_source' => 'telegram', 'utm_medium' => 'cpc', 'utm_campaign' => 'tg_ads_1']);
        $this->landing('2026-09-02', 3, ['utm_source' => 'instagram', 'utm_campaign' => 'unknown_code', 'referrer_host' => 'instagram.com']);
        $this->landing('2026-10-01', 99);
        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));

        $this->fetch('/marketing/landing', $token, ['from' => '2026-09-01', 'to' => '2026-09-03'])->assertOk()
            ->assertJsonPath('data.period', ['basis' => 'received_at', 'from' => '2026-09-01', 'to' => '2026-09-03', 'days' => 3, 'timezone' => 'Asia/Tashkent'])
            ->assertJsonPath('data.collecting', false)
            ->assertJsonPath('data.total', 23)
            ->assertJsonPath('data.series', [['date' => '2026-09-01', 'visits' => 14], ['date' => '2026-09-02', 'visits' => 9], ['date' => '2026-09-03', 'visits' => 0]])
            ->assertJsonPath('data.by_path', [['path' => '/', 'visits' => 19], ['path' => '/hamkor', 'visits' => 4]])
            ->assertJsonPath('data.by_source', [
                ['utm_source' => '', 'utm_medium' => '', 'visits' => 14],
                ['utm_source' => 'telegram', 'utm_medium' => 'cpc', 'visits' => 6],
                ['utm_source' => 'instagram', 'utm_medium' => '', 'visits' => 3],
            ])
            ->assertJsonPath('data.by_campaign', [
                ['utm_campaign' => 'tg_ads_1', 'campaign' => ['id' => $campaign->id, 'name' => 'Kampaniya tg_ads_1'], 'visits' => 6],
                ['utm_campaign' => 'unknown_code', 'campaign' => null, 'visits' => 3],
            ])
            ->assertJsonPath('data.by_referrer', [['host' => 'google.com', 'visits' => 4], ['host' => 'instagram.com', 'visits' => 3]])
            ->assertJsonPath('data.by_lang', [['lang' => 'uz', 'visits' => 19], ['lang' => 'ru', 'visits' => 4]]);

        config(['analytics.landing.enabled' => true]);
        $this->fetch('/marketing/landing', $token, ['from' => '2026-11-01', 'to' => '2026-11-02'])->assertOk()
            ->assertJsonPath('data.collecting', true)->assertJsonPath('data.total', 0)->assertJsonPath('data.by_path', []);
    }

    public function test_the_campaigns_export_needs_export_and_marketing_view_is_audited_and_holds_the_reports_numbers(): void
    {
        $store = $this->rollupStore('Eksport oshxonasi');
        $ads = $this->campaign('tg_ads_1', ['cost' => '100000.00']);
        $this->moveTo('2026-09-03 10:00');
        $a = $this->signedUp($ads, true);
        $this->moveTo('2026-09-05 12:00');
        $this->cashOrder($store, '200000.00', '20000.00', ['user_id' => $a->id]);
        $this->moveTo('2026-09-07 09:00');
        $this->runRollups('2026-09-01');

        $uri = '/exports/campaigns';
        $this->adminJson('GET', $uri . '?' . http_build_query(self::PERIOD))->assertUnauthorized();
        // The viewer reads the report and has no export; finance has export and no marketing.view
        $this->fetch($uri, $this->signIn($this->makeMember(PlatformRole::VIEWER)))->assertForbidden();
        $this->fetch($uri, $this->signIn($this->makeMember(PlatformRole::FINANCE)))->assertForbidden();

        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->signIn($member);
        $this->fetch($uri, $token, [])->assertStatus(422);
        $this->fetch($uri, $token, ['from' => '2025-09-01', 'to' => '2026-09-02'])->assertStatus(422);
        $this->assertSame(0, AuditLog::where('action', 'admin.exports.campaigns')->count());

        $response = $this->fetch($uri, $token)->assertOk();
        $response->assertHeader('X-Export-Rows', '1')->assertHeader('X-Export-Truncated', '0');
        $sheets = $this->sheets($response);
        $this->assertSame(['Kampaniyalar', "Ma'lumot"], array_keys($sheets));
        $this->assertCount(18, $sheets['Kampaniyalar'][0]);
        $this->assertSame([$ads->id, 'tg_ads_1', 'Kampaniya tg_ads_1', 'Telegram reklama', null, 'Faol', 100000, 0, 0, 1, 1, 1, 1, 200000, 200000, 20000, 20000, 100000],
            array_map(fn ($cell) => $cell === '' ? null : (is_float($cell) ? (int) $cell : $cell), $sheets['Kampaniyalar'][1]));

        $audit = AuditLog::where('action', 'admin.exports.campaigns')->sole();
        $this->assertSame($member->id, $audit->user_id);
        $this->assertSame(1, $audit->payload_json['rows']);
        $this->assertFalse($audit->payload_json['phones_shown']);
        $this->assertSame(['from' => '2026-09-01', 'to' => '2026-09-30', 'timezone' => 'Asia/Tashkent'], $audit->payload_json['filters']);
        $this->assertSame(0, AuditLog::where('action', 'admin.pii.revealed')->count(), 'no personal data is in the file');

        // Capped like every export
        config(['admin.export.max_rows' => 1]);
        $this->campaign('flyer_9');
        $this->fetch($uri, $token)->assertOk()->assertHeader('X-Export-Rows', '1')->assertHeader('X-Export-Truncated', '1');
    }
}
