<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\AnalyticsEvent as E;
use App\Domain\Analytics\AnalyticsPlatform;
use App\Domain\Analytics\Funnel\FunnelAggregator;
use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Models\Campaign;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\AccessFixtures;
use Tests\Feature\AdminMetrics\MetricsFixtures;
use Tests\TestCase;

/**
 * T4 step 16 (T4 design 5): GET /admin/metrics/mini-app-funnel reads the platform rows of analytics_funnel_daily. The
 * "all platforms" / "all campaigns" figures are the job's own rows (never a sum of the others), the RIZQIM team is not
 * limited by the stores' minimum group, and a request reads neither raw events nor a store's rows.
 */
class AdminMiniAppFunnelTest extends TestCase
{
    use AccessFixtures;
    use FunnelFixtures;
    use MetricsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-12 08:00:00');
        $this->setUpLifecycleStore();
        config(['analytics.enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function platformRow(string $date, int $platform, int $campaign, array $counts): void
    {
        DB::table('analytics_funnel_daily')->insert($counts + ['date' => $date, 'grain' => 1, 'store_id' => 0, 'platform' => $platform, 'campaign_id' => $campaign, 'computed_at' => '2026-06-12 07:52:03']);
    }

    private function seedRows(): void
    {
        $all = ['sessions' => 100, 'users' => 80, 'store_view_sessions' => 60, 'add_to_cart_sessions' => 30, 'checkout_sessions' => 20, 'order_sessions' => 10, 'confirmed_sessions' => 9, 'delivered_sessions' => 8, 'orders_without_session' => 3];
        $this->platformRow('2026-06-10', 0, -1, $all);
        $this->platformRow('2026-06-11', 0, -1, ['sessions' => 50, 'users' => 40, 'store_view_sessions' => 20, 'add_to_cart_sessions' => 10, 'checkout_sessions' => 5, 'order_sessions' => 5, 'confirmed_sessions' => 5, 'delivered_sessions' => 2, 'orders_without_session' => 1]);
        // The parts overlap and miss the unknown platform: adding them up would not give the "all" row
        $this->platformRow('2026-06-10', 0, 0, ['sessions' => 70, 'users' => 60, 'order_sessions' => 6]);
        $this->platformRow('2026-06-10', 0, 7, ['sessions' => 30, 'users' => 25, 'order_sessions' => 4, 'delivered_sessions' => 4]);
        $this->platformRow('2026-06-10', AnalyticsPlatform::IOS->value, -1, ['sessions' => 40, 'users' => 35, 'order_sessions' => 7]);
        $this->platformRow('2026-06-10', AnalyticsPlatform::IOS->value, 7, ['sessions' => 11, 'users' => 11, 'order_sessions' => 2]);
        $this->platformRow('2026-06-10', AnalyticsPlatform::ANDROID->value, -1, ['sessions' => 55, 'users' => 44, 'order_sessions' => 3]);
        $this->platformRow('2026-06-11', AnalyticsPlatform::ANDROID->value, -1, ['sessions' => 50, 'users' => 40, 'order_sessions' => 5]);
        // A day before the period, and store rows (never the platform's figures)
        $this->platformRow('2026-06-01', 0, -1, ['sessions' => 9000, 'users' => 9000]);
        $this->weekRow($this->store, '2026-06-08', 2, ['sessions' => 7000]);
        DB::table('analytics_funnel_daily')->insert(['date' => '2026-06-10', 'grain' => 1, 'store_id' => $this->store->id, 'platform' => 0, 'campaign_id' => -1, 'sessions' => 8000, 'users' => 1, 'computed_at' => now()]);
    }

    public function test_the_funnel_is_the_all_rows_of_the_days_added_up(): void
    {
        $this->seedRows();
        $token = $this->memberToken(PlatformRole::FINANCE);

        $data = $this->metricsJson('GET', '/metrics/mini-app-funnel', $token, ['from' => '2026-06-09', 'to' => '2026-06-11'])->assertOk()->json('data');

        $this->assertSame(['from' => '2026-06-09', 'to' => '2026-06-11', 'days' => 3, 'timezone' => 'Asia/Tashkent', 'basis' => 'received_at'], $data['period']);
        $this->assertSame([true, '2026-06-01', '2026-06-12T07:52:03+00:00', 120, 4], [$data['collecting'], $data['data_since'], $data['computed_at'], $data['users_daily_sum'], $data['orders_without_session']]);
        $this->assertSame([
            ['step' => 'app_open', 'sessions' => 150, 'of_previous' => null, 'of_first' => '100.0'],
            ['step' => 'store_view', 'sessions' => 80, 'of_previous' => '53.3', 'of_first' => '53.3'],
            ['step' => 'add_to_cart', 'sessions' => 40, 'of_previous' => '50.0', 'of_first' => '26.7'],
            ['step' => 'checkout_start', 'sessions' => 25, 'of_previous' => '62.5', 'of_first' => '16.7'],
            ['step' => 'order_placed', 'sessions' => 15, 'of_previous' => '60.0', 'of_first' => '10.0'],
            ['step' => 'confirmed', 'sessions' => 14, 'of_previous' => '93.3', 'of_first' => '9.3'],
            ['step' => 'delivered', 'sessions' => 10, 'of_previous' => '71.4', 'of_first' => '6.7'],
        ], $data['steps']);
        $this->assertSame([
            ['date' => '2026-06-09', 'sessions' => 0, 'order_sessions' => 0, 'delivered_sessions' => 0],
            ['date' => '2026-06-10', 'sessions' => 100, 'order_sessions' => 10, 'delivered_sessions' => 8],
            ['date' => '2026-06-11', 'sessions' => 50, 'order_sessions' => 5, 'delivered_sessions' => 2],
        ], $data['series']);
        $this->assertSame([
            ['platform' => 1, 'label' => 'iOS', 'sessions' => 40, 'order_sessions' => 7],
            ['platform' => 2, 'label' => 'Android', 'sessions' => 105, 'order_sessions' => 8],
            ['platform' => 3, 'label' => 'Telegram Desktop', 'sessions' => 0, 'order_sessions' => 0],
            ['platform' => 4, 'label' => 'macOS', 'sessions' => 0, 'order_sessions' => 0],
            ['platform' => 5, 'label' => 'Web', 'sessions' => 0, 'order_sessions' => 0],
            ['platform' => 6, 'label' => 'Web A', 'sessions' => 0, 'order_sessions' => 0],
        ], $data['by_platform']);
    }

    public function test_platform_and_campaign_pick_their_own_rows(): void
    {
        $this->seedRows();
        $token = $this->memberToken(PlatformRole::FINANCE);
        $get = fn (array $query) => $this->metricsJson('GET', '/metrics/mini-app-funnel', $token, ['from' => '2026-06-10', 'to' => '2026-06-10'] + $query)->assertOk()->json('data');

        $ios = $get(['platform' => AnalyticsPlatform::IOS->value]);
        $this->assertSame([40, 7, 35], [$ios['steps'][0]['sessions'], $ios['steps'][4]['sessions'], $ios['users_daily_sum']]);
        $campaign = $get(['campaign_id' => 7]);
        $this->assertSame([30, 4, 4], [$campaign['steps'][0]['sessions'], $campaign['steps'][4]['sessions'], $campaign['steps'][6]['sessions']]);
        $this->assertSame([11, 0], [$campaign['by_platform'][0]['sessions'], $campaign['by_platform'][1]['sessions']], 'by_platform follows the campaign');
        $none = $get(['campaign_id' => 0]);
        $this->assertSame(70, $none['steps'][0]['sessions']);
        $both = $get(['platform' => AnalyticsPlatform::IOS->value, 'campaign_id' => 7]);
        $this->assertSame([11, 2], [$both['steps'][0]['sessions'], $both['steps'][4]['sessions']]);
        // Orders without a session have neither: the filter does not narrow them
        $this->assertSame([3, 3, 3], [$ios['orders_without_session'], $campaign['orders_without_session'], $both['orders_without_session']]);
        // A campaign nobody came by: zeros, not an error
        $this->assertSame(0, $get(['campaign_id' => 999])['steps'][0]['sessions']);
    }

    public function test_the_request_is_validated_and_needs_a_metrics_permission(): void
    {
        $token = $this->memberToken(PlatformRole::FINANCE);
        $get = fn (array $query) => $this->metricsJson('GET', '/metrics/mini-app-funnel', $token, $query);

        $get([])->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $get(['from' => '2026-06-10', 'to' => '2026-06-09'])->assertStatus(422)->assertJsonValidationErrors(['to']);
        $get(['from' => '2026-03-01', 'to' => '2026-06-01'])->assertOk()->assertJsonPath('data.period.days', 93);
        $get(['from' => '2026-03-01', 'to' => '2026-06-02'])->assertStatus(422)->assertJsonValidationErrors(['to']);
        foreach ([0, 7, 'ios', '1 or 1=1'] as $platform) {
            $get(['from' => '2026-06-10', 'to' => '2026-06-10', 'platform' => $platform])->assertStatus(422)->assertJsonValidationErrors(['platform']);
        }
        foreach ([-1, 2147483648, 'abc'] as $campaign) {
            $get(['from' => '2026-06-10', 'to' => '2026-06-10', 'campaign_id' => $campaign])->assertStatus(422)->assertJsonValidationErrors(['campaign_id']);
        }

        $query = ['from' => '2026-06-10', 'to' => '2026-06-10'];
        $this->metricsJson('GET', '/metrics/mini-app-funnel', $this->memberToken(PlatformRole::VIEWER), $query)->assertOk();
        $this->without(PlatformRole::SUPPORT, AdminPermission::FINANCE_VIEW, AdminPermission::STORES_VIEW);
        $this->metricsJson('GET', '/metrics/mini-app-funnel', $this->memberToken(PlatformRole::SUPPORT), $query)->assertStatus(403);
        // A store's owner is not a member of the team
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->assertContains($this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/admin/metrics/mini-app-funnel?from=2026-06-10&to=2026-06-10')->status(), [401, 403]);
    }

    public function test_switched_off_everything_is_zero_and_the_rollup_is_not_read(): void
    {
        $this->seedRows();
        $token = $this->memberToken(PlatformRole::FINANCE);
        config(['analytics.enabled' => false]);
        $reads = 0;
        DB::listen(function (QueryExecuted $query) use (&$reads) {
            $reads += preg_match('/analytics_/', $query->sql);
        });

        $data = $this->metricsJson('GET', '/metrics/mini-app-funnel', $token, ['from' => '2026-06-10', 'to' => '2026-06-11'])->assertOk()->json('data');

        $this->assertSame(0, $reads);
        $this->assertSame([false, null, null, 0, 0], [$data['collecting'], $data['data_since'], $data['computed_at'], $data['users_daily_sum'], $data['orders_without_session']]);
        $this->assertSame(array_fill(0, 7, 0), array_column($data['steps'], 'sessions'));
        $this->assertSame([0, 0], array_column($data['series'], 'sessions'));
        $this->assertCount(6, $data['by_platform']);
    }

    public function test_the_endpoint_shows_what_the_job_counted_with_no_minimum_group(): void
    {
        // One customer, one session: a store would be shown nothing of it; the team sees the platform's count
        $campaign = Campaign::create(['code' => 'yoz26', 'name' => 'Yoz', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true]);
        $session = $this->visit($this->customer, $this->store, [E::STORE_VIEW, E::ADD_TO_CART, E::CHECKOUT_START], '2026-06-10 07:00:00', null, [], $campaign->id);
        $this->orderPlaced($this->customer, $session, $this->placedOrder($this->customer, $this->store, OrderStatus::DELIVERED, '2026-06-10 07:00:00'), '2026-06-10 07:00:00');
        app(FunnelAggregator::class)->day('2026-06-10');
        $reads = [];
        DB::listen(function (QueryExecuted $query) use (&$reads) {
            $reads[] = $query->sql;
        });

        $data = $this->metricsJson('GET', '/metrics/mini-app-funnel', $this->memberToken(PlatformRole::FINANCE), ['from' => '2026-06-10', 'to' => '2026-06-10', 'platform' => AnalyticsPlatform::ANDROID->value, 'campaign_id' => $campaign->id])->assertOk()->json('data');

        $this->assertSame([1, 1, 1, 1, 1, 1, 1], array_column($data['steps'], 'sessions'));
        $this->assertSame('2026-06-10', $data['data_since']);
        $this->assertSame(['platform' => 2, 'label' => 'Android', 'sessions' => 1, 'order_sessions' => 1], $data['by_platform'][1]);
        foreach ($reads as $sql) {
            $this->assertStringNotContainsString('analytics_events', $sql, 'a request never reads raw events');
            if (str_contains($sql, 'analytics_funnel_daily')) {
                $this->assertStringContainsString('"store_id" = ?', $sql);
            }
        }
    }
}
