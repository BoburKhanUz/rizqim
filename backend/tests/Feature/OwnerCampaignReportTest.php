<?php

namespace Tests\Feature;

use App\Domain\Analytics\AnalyticsEvent;
use App\Domain\Analytics\AnalyticsPlatform;
use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Campaign;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * T4 step 17: GET /owner/marketing/campaigns/{id}/report — a store's own campaign by day. Owner isolation: only the
 * store's campaigns (another store's is a 404) and only the store's own delivered customer orders; store-wide; counts
 * only (no customer is named, no commission, no cost).
 */
class OwnerCampaignReportTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    private Store $otherStore;

    private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->otherStore = $this->makeStore('Boshqa Oshxona');
        $this->otherOwner = $this->makeStaff(UserRole::OWNER, null, $this->otherStore);
        config(['analytics.attribution.enabled' => true, 'services.telegram.bot_username' => 'rizqim_test_bot']);
    }

    private function report(User $user, Campaign|int $campaign, array $query = ['from' => '2026-06-09', 'to' => '2026-06-11']): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $id = $campaign instanceof Campaign ? $campaign->id : $campaign;

        return $this->actingAs($user, 'sanctum')->json('GET', "/api/v1/owner/marketing/campaigns/{$id}/report", $query);
    }

    private function utc(string $tashkent): string
    {
        return Carbon::parse($tashkent, 'Asia/Tashkent')->utc()->format('Y-m-d H:i:s');
    }

    private function storeCampaign(Store $store, string $code): Campaign
    {
        return Campaign::create(['code' => $code, 'name' => 'Stol QR', 'channel' => 'store_qr', 'store_id' => $store->id, 'starts_at' => now()->subYear(), 'is_active' => true, 'cost' => '777000.00']);
    }

    private function signedUp(Campaign $campaign, string $tashkent): User
    {
        $user = $this->makeCustomer();
        DB::table('user_attributions')->insert([
            'user_id' => $user->id, 'campaign_id' => $campaign->id, 'store_id' => $campaign->store_id,
            'start_kind' => 1, 'source' => 1, 'first_seen_at' => $this->utc($tashkent), 'created_at' => $this->utc($tashkent),
        ]);

        return $user;
    }

    private function order(Store $store, User $user, string $tashkent, string $total, array $attributes = []): Order
    {
        $order = $this->makeOrder(OrderStatus::DELIVERED, $attributes + ['store_id' => $store->id, 'branch_id' => null, 'user_id' => $user->id, 'total_price' => $total]);
        DB::table('orders')->where('id', $order->id)->update(['created_at' => $this->utc($tashkent)]);

        return $order;
    }

    private function appOpen(User $user, Campaign $campaign, string $tashkent): void
    {
        DB::table('analytics_events')->insert([
            'received_at' => $this->utc($tashkent), 'occurred_at' => $this->utc($tashkent), 'session_id' => (string) Str::uuid(), 'event_uid' => (string) Str::uuid(),
            'user_id' => $user->id, 'event' => AnalyticsEvent::APP_OPEN->value, 'source' => AnalyticsEvent::SOURCE_MINIAPP,
            'platform' => AnalyticsPlatform::IOS->value, 'campaign_id' => $campaign->id,
        ]);
    }

    public function test_the_report_is_the_stores_own_campaign_by_day_and_nothing_of_another_store(): void
    {
        $mine = $this->storeCampaign($this->store, 'r1_aaaaa');
        $theirs = $this->storeCampaign($this->otherStore, 'r2_bbbbb');

        $a = $this->signedUp($mine, '2026-06-09 23:59');
        $b = $this->signedUp($mine, '2026-06-10 00:01');
        $c = $this->signedUp($theirs, '2026-06-10 10:00');
        $this->signedUp($theirs, '2026-06-10 11:00');

        $this->order($this->store, $a, '2026-06-10 12:00', '100000.00');
        $this->order($this->store, $a, '2026-06-11 12:00', '50000.00');
        $this->order($this->store, $b, '2026-06-11 13:00', '25000.50');
        // Not this store's business: my customer's order at the other store, the other campaign's customer's order here
        $this->order($this->otherStore, $a, '2026-06-10 15:00', '999000.00');
        $this->order($this->store, $c, '2026-06-10 16:00', '888000.00');
        // Not a customer's order: opened at the till; not delivered; outside the period
        $this->order($this->store, $b, '2026-06-10 17:00', '777000.00', ['channel' => OrderChannel::POS_HALL->value]);
        $this->order($this->store, $b, '2026-06-10 18:00', '666000.00', ['status' => OrderStatus::CANCELED]);
        $this->order($this->store, $b, '2026-06-12 00:01', '555000.00');

        $this->appOpen($a, $mine, '2026-06-09 23:59');
        $this->appOpen($b, $mine, '2026-06-10 09:00');
        $this->appOpen($b, $mine, '2026-06-10 19:00');
        foreach (range(1, 5) as $i) {
            $this->appOpen($c, $theirs, '2026-06-10 10:0' . $i);
        }
        app(CampaignStatsRollup::class)->refresh('2026-06-09', 3);

        $response = $this->report($this->owner, $mine)->assertOk()
            ->assertJsonPath('data.campaign', ['id' => $mine->id, 'code' => 'r1_aaaaa', 'name' => 'Stol QR'])
            ->assertJsonPath('data.period', ['from' => '2026-06-09', 'to' => '2026-06-11', 'days' => 3, 'timezone' => 'Asia/Tashkent', 'basis' => 'created_at'])
            ->assertJsonPath('data.collecting', true)
            ->assertJsonPath('data.totals', ['visits' => 3, 'signups' => 2, 'customers_ordered' => 2, 'orders' => 3, 'revenue' => '175000.50'])
            ->assertJsonPath('data.series', [
                ['date' => '2026-06-09', 'visits' => 1, 'signups' => 1, 'orders' => 0, 'revenue' => '0.00'],
                ['date' => '2026-06-10', 'visits' => 2, 'signups' => 1, 'orders' => 1, 'revenue' => '100000.00'],
                ['date' => '2026-06-11', 'visits' => 0, 'signups' => 0, 'orders' => 2, 'revenue' => '75000.50'],
            ]);

        // Counts only: no customer, no commission, no cost, nothing of the other store
        $body = $response->getContent();
        $this->assertSame(['campaign', 'period', 'collecting', 'totals', 'series'], array_keys($response->json('data')));
        foreach (['user_id', 'telegram_id', 'phone', 'address', 'email', 'commission', 'cost', 'gmv', '777000', (string) $a->phone, 'r2_bbbbb', $this->otherStore->name] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $body);
        }
        $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}|\b\d{9}\b/', $body);

        // Owner isolation: the other store's campaign does not exist for this owner, and the other way round
        $this->report($this->owner, $theirs)->assertStatus(404);
        $this->report($this->otherOwner, $mine)->assertStatus(404);
        $this->report($this->otherOwner, $theirs)->assertOk()
            ->assertJsonPath('data.totals', ['visits' => 5, 'signups' => 2, 'customers_ordered' => 0, 'orders' => 0, 'revenue' => '0.00']);
        // RIZQIM's own campaign is nobody's
        $platform = Campaign::create(['code' => 'tg_ads_9', 'name' => 'RIZQIM', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true]);
        $this->report($this->owner, $platform)->assertStatus(404);
        $this->report($this->owner, 2147483648)->assertStatus(404);

        // The list's counts (T3) and the report agree over the whole time
        $list = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/marketing/campaigns')->assertOk()->json('data.data.0.counts');
        $all = $this->report($this->owner, $mine, ['from' => '2026-01-01', 'to' => '2026-12-31'])->assertOk()->json('data.totals');
        $this->assertSame([$list['signups'], $list['customers_ordered'], $list['orders'], $list['revenue']], [$all['signups'], $all['customers_ordered'], $all['orders'], $all['revenue']]);
        $this->assertSame('730000.50', $all['revenue']);
    }

    public function test_a_row_of_campaign_daily_stats_is_read_only_through_the_stores_own_campaign(): void
    {
        $mine = $this->storeCampaign($this->store, 'r1_aaaaa');
        $theirs = $this->storeCampaign($this->otherStore, 'r2_bbbbb');
        // A campaign row that says another store although the caller found it (cannot happen through find(): the
        // service still names the store in every read)
        DB::table('campaign_daily_stats')->insert(['date' => '2026-06-10', 'campaign_id' => $theirs->id, 'visits' => 41, 'signups' => 7, 'computed_at' => now()]);
        $this->signedUp($theirs, '2026-06-10 10:00');

        $report = app(\App\Services\Store\StoreCampaigns::class)->report($this->store, $theirs, '2026-06-10', '2026-06-10');
        $this->assertSame(['visits' => 0, 'signups' => 0, 'customers_ordered' => 0, 'orders' => 0, 'revenue' => '0.00'], $report['totals']);
        $this->assertSame(0, $this->report($this->owner, $mine, ['from' => '2026-06-10', 'to' => '2026-06-10'])->assertOk()->json('data.totals.visits'));
    }

    public function test_store_wide_by_permission_validated_and_switched_off(): void
    {
        $campaign = $this->storeCampaign($this->store, 'r1_aaaaa');
        $this->json('GET', "/api/v1/owner/marketing/campaigns/{$campaign->id}/report", ['from' => '2026-06-09', 'to' => '2026-06-11'])->assertStatus(401);

        // The fixture's manager is bound to a branch; a courier has no reports.view; a customer is no staff
        $this->report($this->manager, $campaign)->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');
        $this->report($this->courier, $campaign)->assertStatus(403);
        $this->report($this->customer, $campaign)->assertStatus(403);
        $this->report($this->makeStaff(UserRole::MANAGER), $campaign)->assertOk();

        $this->report($this->owner, $campaign, [])->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $this->report($this->owner, $campaign, ['from' => '2026-06-11', 'to' => '2026-06-09'])->assertStatus(422)->assertJsonValidationErrors('to');
        $this->report($this->owner, $campaign, ['from' => '2025-06-01', 'to' => '2026-06-02'])->assertStatus(422)->assertJsonValidationErrors('to');
        $this->report($this->owner, $campaign, ['from' => '2025-06-02', 'to' => '2026-06-02'])->assertOk()->assertJsonCount(366, 'data.series');
        $this->report($this->owner, $campaign, ['from' => '10.06.2026', 'to' => '2026-06-11'])->assertStatus(422);

        // Switched off: the same shape, zeros, and nothing is read
        $customer = $this->signedUp($campaign, '2026-06-10 10:00');
        $this->order($this->store, $customer, '2026-06-10 12:00', '100000.00');
        config(['analytics.attribution.enabled' => false]);
        $this->report($this->owner, $campaign)->assertOk()
            ->assertJsonPath('data.collecting', false)
            ->assertJsonPath('data.totals', ['visits' => 0, 'signups' => 0, 'customers_ordered' => 0, 'orders' => 0, 'revenue' => '0.00'])
            ->assertJsonCount(3, 'data.series');
    }

    /** Review I-11: a report with the store's revenue is not for a PIN session on a shared terminal (as /owner/reports/day) */
    public function test_a_staff_pin_session_is_refused(): void
    {
        $campaign = $this->storeCampaign($this->store, 'r1_aaaaa');
        $query = ['from' => '2026-06-09', 'to' => '2026-06-11'];
        $this->givePin($this->owner, '5926');
        // A terminal of the whole store: a branch terminal's session is refused already (store_wide_report)
        $terminal = $this->pairTerminal($this->owner);
        $token = (string) $this->bearerJson('POST', "/api/v1/devices/{$terminal['device']->uuid}/staff-session", $terminal['token'], ['user_id' => $this->owner->id, 'pin' => '5926'])
            ->assertOk()->json('data.token');

        $this->bearerJson('GET', "/api/v1/owner/marketing/campaigns/{$campaign->id}/report", $token, $query)
            ->assertForbidden()->assertJsonPath('data.reason', 'staff_session_not_allowed');
        // The T3 lists stay as they were for the session; the owner's own sign-in reads the report
        $this->bearerJson('GET', '/api/v1/owner/marketing/campaigns', $token)->assertOk();
        $this->report($this->owner, $campaign, $query)->assertOk();
    }
}
