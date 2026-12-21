<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Acquisition;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\Campaign;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Services\Admin\Metrics\CustomerMetrics;
use Carbon\CarbonImmutable;
use Tests\Feature\AdminMetrics\MetricsFixtures;
use Tests\Feature\Analytics\Customers\CustomerRollupFixtures;
use Tests\TestCase;

/**
 * T4 step 15 (T4 design 5): GET /admin/metrics/customers, /admin/metrics/cohorts and /admin/exports/cohorts read the
 * platform's customer rollups (platform_customer_stats, platform_cohort_stats) as counts and sums only.
 */
class AdminCustomerMetricsTest extends TestCase
{
    use CustomerRollupFixtures;
    use MetricsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-12 08:00:00');
        config(['analytics.customers.enabled' => true, 'admin.export.per_minute' => 1000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function customer(int $id, string $firstOrder, ?string $secondOrder, int $orders, string $gmv, string $commission, int $stores, string $channel, Acquisition $acquisition, array $attributes = []): void
    {
        DB::table('platform_customer_stats')->insert($attributes + [
            'user_id' => $id, 'signed_up_at' => $firstOrder, 'first_order_at' => $firstOrder, 'second_order_at' => $secondOrder,
            'last_order_at' => $secondOrder ?? $firstOrder, 'first_store_id' => 1, 'first_channel' => $channel, 'delivered_orders' => $orders,
            'gmv' => $gmv, 'gmv_30d' => $gmv, 'commission' => $commission, 'commission_30d' => $commission, 'stores_count' => $stores,
            'referred' => false, 'acquisition' => $acquisition->value, 'computed_at' => '2026-06-12 01:50:00',
        ]);
    }

    private function cell(string $segment, string $month, int $offset, int $customers, int $orders, string $gmv, string $commission): void
    {
        DB::table('platform_cohort_stats')->insert([
            'segment' => $segment, 'cohort_month' => $month, 'month_offset' => $offset, 'customers' => $customers, 'orders' => $orders,
            'gmv' => $gmv, 'commission' => $commission, 'computed_at' => '2026-06-12 01:55:00',
        ]);
    }

    private function seedCustomers(): void
    {
        $this->customer(1, '2026-04-05 10:00:00', '2026-04-20 10:00:00', 2, '200000', '20000', 1, 'telegram', Acquisition::ORGANIC);
        $this->customer(2, '2026-04-10 10:00:00', '2026-05-20 10:00:00', 3, '300000', '30000', 2, 'mobile', Acquisition::CAMPAIGN, ['campaign_id' => 7]);
        $this->customer(3, '2026-04-15 10:00:00', null, 1, '100000', '10000', 1, 'telegram', Acquisition::REFERRAL, ['referred' => true]);
        // 2026-04-30 19:30 UTC is already May 1 in Tashkent: a May customer
        $this->customer(4, '2026-04-30 19:30:00', '2026-05-10 10:00:00', 12, '1200000', '120000', 4, 'telegram', Acquisition::STORE_LINK);
        $this->customer(5, '2026-06-01 10:00:00', null, 5, '500000', '50000', 3, 'mobile', Acquisition::CAMPAIGN, ['campaign_id' => 7]);

        $all = fn (string $month, int $offset, int $customers, int $orders, string $gmv, string $commission) => $this->cell('all', $month, $offset, $customers, $orders, $gmv, $commission);
        $all('2026-04-01', 0, 10, 12, '1000000', '100000');
        $all('2026-04-01', 1, 4, 5, '400000', '40000');
        $all('2026-04-01', 2, 3, 3, '300000', '30000');
        $all('2026-05-01', 0, 8, 9, '400000', '40000');
        $all('2026-05-01', 1, 2, 2, '100000', '10000');
        $all('2026-06-01', 0, 5, 5, '250000', '25000');
    }

    public function test_the_customers_report_reads_the_rollups(): void
    {
        $this->seedCustomers();

        $data = $this->metricsJson('GET', '/metrics/customers?months=3', $this->memberToken(PlatformRole::FINANCE))->assertOk()->json('data');

        $this->assertSame(['Asia/Tashkent', true, '2026-06-12T01:55:00+00:00'], [$data['timezone'], $data['collecting'], $data['computed_at']]);
        $months = array_column($data['months'], null, 'month');
        $this->assertSame(['2026-04', '2026-05', '2026-06'], array_keys($months));
        $this->assertSame(
            ['month' => '2026-05', 'new' => 8, 'returning' => 4, 'active' => 12, 'repeat_rate' => '33.3', 'returned_30d' => null, 'orders' => 14, 'frequency' => '1.2', 'gmv' => '800000.00'],
            $months['2026-05'],
        );
        // April: customers 1 and 3 and 2 are new (customer 4 is a May customer in Tashkent); only 1 ordered again within 30 days
        $this->assertSame([10, 0, 10, '0.0', '33.3', 12], [$months['2026-04']['new'], $months['2026-04']['returning'], $months['2026-04']['active'], $months['2026-04']['repeat_rate'], $months['2026-04']['returned_30d'], $months['2026-04']['orders']]);
        $this->assertSame([5, 5, 10, '50.0', null], [$months['2026-06']['new'], $months['2026-06']['returning'], $months['2026-06']['active'], $months['2026-06']['repeat_rate'], $months['2026-06']['returned_30d']]);

        $this->assertSame(
            ['customers' => 5, 'repeat_customers' => 3, 'gmv' => '2300000.00', 'commission' => '230000.00', 'ltv_gmv' => '460000.00', 'ltv_commission' => '46000.00'],
            $data['totals'],
        );
        $this->assertSame([['1', 1], ['2', 1], ['3-4', 1], ['5-9', 1], ['10+', 1]], array_map(fn (array $row) => [$row['bucket'], $row['customers']], $data['histogram']));
        $this->assertSame([['1', 2], ['2', 1], ['3+', 2]], array_map(fn (array $row) => [$row['bucket'], $row['customers']], $data['stores_per_customer']));
        $this->assertSame([['telegram', 'Telegram', 3], ['mobile', 'Mobil ilova', 2]], array_map(fn (array $row) => [$row['channel'], $row['label'], $row['customers']], $data['first_channel']));
        $this->assertSame(
            [['organic', 1, '200000.00'], ['referral', 1, '100000.00'], ['campaign', 2, '800000.00'], ['store_link', 1, '1200000.00']],
            array_map(fn (array $row) => [$row['kind'], $row['customers'], $row['gmv']], $data['acquisition']),
        );
    }

    public function test_the_response_holds_counts_only(): void
    {
        $this->seedCustomers();

        $json = $this->metricsJson('GET', '/metrics/customers', $this->memberToken(PlatformRole::FINANCE))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/"(user_id|telegram_id|phone|name|email|first_store_id)"/', $json);
        $json = $this->metricsJson('GET', '/metrics/cohorts', $this->memberToken(PlatformRole::FINANCE))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/"(user_id|telegram_id|phone|email)"/', $json);
    }

    public function test_switched_off_the_shape_stays_with_zeros_and_no_query(): void
    {
        $this->seedCustomers();
        config(['analytics.customers.enabled' => false]);
        $token = $this->memberToken(PlatformRole::FINANCE);

        $tables = [];
        DB::listen(function (QueryExecuted $query) use (&$tables) {
            if (preg_match('/platform_(customer|cohort)_stats/', $query->sql, $match)) {
                $tables[] = $match[0];
            }
        });
        $data = $this->metricsJson('GET', '/metrics/customers?months=3', $token)->assertOk()->json('data');
        $cohorts = $this->metricsJson('GET', '/metrics/cohorts?months=3', $token)->assertOk()->json('data');

        $this->assertSame([], $tables);
        $this->assertFalse($data['collecting']);
        $this->assertNull($data['computed_at']);
        $this->assertCount(3, $data['months']);
        $this->assertSame([0, 0, 0], [$data['months'][0]['new'], $data['months'][0]['returning'], $data['months'][0]['active']]);
        $this->assertSame(['customers' => 0, 'repeat_customers' => 0, 'gmv' => '0.00', 'commission' => '0.00', 'ltv_gmv' => null, 'ltv_commission' => null], $data['totals']);
        $this->assertCount(5, $data['histogram']);
        $this->assertSame([0, 0, 0, 0, 0], array_column($data['histogram'], 'customers'));
        $this->assertCount(4, $data['acquisition']);
        $this->assertSame([], $data['first_channel']);
        $this->assertFalse($cohorts['collecting']);
        $this->assertSame([], $cohorts['cohorts']);
    }

    public function test_an_empty_platform_answers_zeros(): void
    {
        $data = $this->metricsJson('GET', '/metrics/customers', $this->memberToken(PlatformRole::FINANCE))->assertOk()->json('data');

        $this->assertTrue($data['collecting']);
        $this->assertNull($data['computed_at']);
        $this->assertCount(12, $data['months']);
        $this->assertSame(0, $data['totals']['customers']);
        $this->assertNull($data['months'][11]['repeat_rate']);
    }

    public function test_the_cohort_table(): void
    {
        $this->seedCustomers();

        $data = $this->metricsJson('GET', '/metrics/cohorts?months=3', $this->memberToken(PlatformRole::FINANCE))->assertOk()->json('data');

        $this->assertSame(['all', null, true, '2026-06-12T01:55:00+00:00'], [$data['segment'], $data['campaign'], $data['collecting'], $data['computed_at']]);
        $this->assertSame(
            [
                ['cohort' => '2026-04', 'customers' => 10, 'retention' => ['100.0', '40.0', '30.0'], 'ltv_gmv' => ['100000.00', '140000.00', '170000.00'], 'ltv_commission' => ['10000.00', '14000.00', '17000.00']],
                ['cohort' => '2026-05', 'customers' => 8, 'retention' => ['100.0', '25.0', null], 'ltv_gmv' => ['50000.00', '62500.00', null], 'ltv_commission' => ['5000.00', '6250.00', null]],
                ['cohort' => '2026-06', 'customers' => 5, 'retention' => ['100.0', null, null], 'ltv_gmv' => ['50000.00', null, null], 'ltv_commission' => ['5000.00', null, null]],
            ],
            $data['cohorts'],
        );
    }

    public function test_a_segment_reads_its_own_cells_and_a_campaign_names_itself(): void
    {
        $this->seedCustomers();
        $this->cell('organic', '2026-05-01', 0, 3, 3, '90000', '9000');
        $this->cell('store_link', '2026-05-01', 0, 2, 2, '60000', '6000');
        $campaign = Campaign::create(['code' => 'yoz_2026', 'name' => 'Yoz aksiyasi', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true]);
        $this->cell('campaign:' . $campaign->id, '2026-06-01', 0, 4, 4, '80000', '8000');
        $this->cell('campaign:' . ($campaign->id + 1), '2026-06-01', 0, 9, 9, '9', '9');
        $token = $this->memberToken(PlatformRole::FINANCE);

        $organic = $this->metricsJson('GET', '/metrics/cohorts?months=3&segment=organic', $token)->assertOk()->json('data');
        $this->assertSame([['cohort' => '2026-05', 'customers' => 3]], array_map(fn (array $row) => array_intersect_key($row, ['cohort' => 1, 'customers' => 1]), $organic['cohorts']));

        $link = $this->metricsJson('GET', '/metrics/cohorts?months=3&segment=store_link', $token)->assertOk()->json('data');
        $this->assertSame([2], array_column($link['cohorts'], 'customers'));

        $one = $this->metricsJson('GET', "/metrics/cohorts?months=3&segment=campaign&campaign_id={$campaign->id}", $token)->assertOk()->json('data');
        $this->assertSame(['id' => $campaign->id, 'name' => 'Yoz aksiyasi'], $one['campaign']);
        $this->assertSame([4], array_column($one['cohorts'], 'customers'));
        $this->assertSame([['20000.00', null, null]], array_column($one['cohorts'], 'ltv_gmv'));
    }

    public function test_validation_and_permissions(): void
    {
        $finance = $this->memberToken(PlatformRole::FINANCE);

        $this->metricsJson('GET', '/metrics/customers?months=2', $finance)->assertStatus(422);
        $this->metricsJson('GET', '/metrics/customers?months=25', $finance)->assertStatus(422);
        $this->metricsJson('GET', '/metrics/cohorts?months=1', $finance)->assertStatus(422);
        $this->metricsJson('GET', '/metrics/cohorts?segment=nope', $finance)->assertStatus(422);
        $this->metricsJson('GET', '/metrics/cohorts?segment=campaign', $finance)->assertStatus(422);
        $this->metricsJson('GET', '/metrics/cohorts?segment=campaign&campaign_id=999999', $finance)->assertStatus(422);

        $this->metricsJson('GET', '/metrics/customers', '')->assertUnauthorized();
        $this->metricsJson('GET', '/metrics/customers', $this->memberToken(PlatformRole::VIEWER))->assertOk();
        $this->metricsJson('GET', '/metrics/cohorts', $this->memberToken(PlatformRole::VIEWER))->assertOk();
    }

    /**
     * @return array<string, list<list<mixed>>>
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

    public function test_the_cohort_export_is_audited_and_holds_no_personal_data(): void
    {
        $this->seedCustomers();
        $finance = $this->memberToken(PlatformRole::FINANCE);

        $response = $this->metricsJson('GET', '/exports/cohorts?months=3&segment=all', $finance)->assertOk();
        $sheets = $this->sheets($response);
        $rows = array_slice(array_values($sheets)[0], 1);

        $this->assertCount(6, $rows);
        $this->assertSame('2026-04', $rows[0][0]);
        $this->assertSame([0, 10], [$rows[0][1], $rows[0][2]]);
        $this->assertSame([1, 4], [$rows[1][1], $rows[1][2]]);
        $this->assertSame('40.0', $rows[1][5]);
        $this->assertSame('2026-06', $rows[5][0]);
        $this->assertSame('6', $response->headers->get('X-Export-Rows'));
        $entry = AuditLog::where('action', 'admin.exports.cohorts')->sole();
        $this->assertSame(6, $entry->payload_json['rows']);
        $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}/', json_encode($sheets));
    }

    public function test_the_cohort_export_needs_export_and_a_view_permission(): void
    {
        $this->metricsJson('GET', '/exports/cohorts', $this->memberToken(PlatformRole::VIEWER))->assertForbidden();
        $this->metricsJson('GET', '/exports/cohorts?segment=campaign', $this->memberToken(PlatformRole::FINANCE))->assertStatus(422);
        $this->metricsJson('GET', '/exports/cohorts', $this->memberToken(PlatformRole::SUPERADMIN))->assertOk();
    }

    public function test_a_campaign_id_beyond_the_integer_range_is_a_validation_error(): void
    {
        $finance = $this->memberToken(PlatformRole::FINANCE);

        $this->metricsJson('GET', '/metrics/cohorts?segment=campaign&campaign_id=99999999999', $finance)->assertStatus(422)->assertJsonValidationErrors('campaign_id');
        $this->metricsJson('GET', '/exports/cohorts?segment=campaign&campaign_id=99999999999', $finance)->assertStatus(422)->assertJsonValidationErrors('campaign_id');
    }

    public function test_the_screens_agree_with_a_real_rollup_of_orders(): void
    {
        $store = $this->rollupStore('Kogorta do\'koni');
        $a = $this->rollupCustomer();
        $b = $this->rollupCustomer();
        $c = $this->rollupCustomer();
        $this->placed($store, $a, '2026-04-05 10:00:00', '100000.00');
        $this->placed($store, $a, '2026-04-20 10:00:00', '50000.00');
        $this->placed($store, $b, '2026-04-10 10:00:00', '70000.00');
        $this->placed($store, $b, '2026-05-12 10:00:00', '30000.00');
        $this->placed($store, $c, '2026-05-03 10:00:00', '40000.00');
        $this->moveTo('2026-06-12 13:00:00');

        $rollup = app(PlatformCustomerRollup::class);
        $now = CarbonImmutable::now();
        $after = 0;
        do {
            $batch = $rollup->refreshBatch(true, $after, $now, 2);
            $after = $batch['next'] ?? 0;
        } while ($batch['next'] !== null);
        foreach ($rollup->cohortMonths(true, $now) as $month) {
            $rollup->refreshCohortMonth($month, $now);
        }
        $token = $this->memberToken(PlatformRole::FINANCE);

        $customers = $this->metricsJson('GET', '/metrics/customers?months=3', $token)->assertOk()->json('data');
        $cohorts = $this->metricsJson('GET', '/metrics/cohorts?months=3', $token)->assertOk()->json('data');

        $distinct = DB::table('platform_customer_stats')->count();
        $this->assertSame(3, $distinct);
        $this->assertSame($distinct, $customers['totals']['customers']);
        $this->assertSame($distinct, array_sum(array_column($cohorts['cohorts'], 'customers')));
        $months = array_column($customers['months'], null, 'month');
        $this->assertSame([2, 0, 3], [$months['2026-04']['new'], $months['2026-04']['returning'], $months['2026-04']['orders']]);
        $this->assertSame([1, 1, 2], [$months['2026-05']['new'], $months['2026-05']['returning'], $months['2026-05']['orders']]);
        $this->assertSame('50.0', $months['2026-05']['repeat_rate']);
        $this->assertSame('50.0', $months['2026-04']['returned_30d']);
        $this->assertSame('290000.00', $customers['totals']['gmv']);
        $this->assertSame(['2026-04', '2026-05'], array_column($cohorts['cohorts'], 'cohort'));
        $this->assertSame([2, 1], array_column($cohorts['cohorts'], 'customers'));
        $this->assertSame(['100.0', '50.0', '0.0'], $cohorts['cohorts'][0]['retention']);
    }

    public function test_returned_30d_boundaries_and_the_closing_instant(): void
    {
        // March new customers: one returns at exactly 30 days (not counted), one at 29 days 23 hours (counted)
        $this->customer(1, '2026-03-05 10:00:00', '2026-04-04 10:00:00', 2, '1', '1', 1, 'telegram', Acquisition::ORGANIC);
        $this->customer(2, '2026-03-06 10:00:00', '2026-04-05 09:00:00', 2, '1', '1', 1, 'telegram', Acquisition::ORGANIC);
        $metrics = new CustomerMetrics();
        $march = fn (CarbonImmutable $now) => array_column($metrics->report(3, $now)['months'], null, 'month')['2026-03']['returned_30d'];

        // March closes at Apr 1 00:00 + 30 days = May 1 00:00 Tashkent
        $this->assertNull($march(CarbonImmutable::parse('2026-04-30 23:59:59', 'Asia/Tashkent')));
        $this->assertSame('50.0', $march(CarbonImmutable::parse('2026-05-01 00:00:00', 'Asia/Tashkent')));
    }

    public function test_a_month_without_cells_and_the_window_sizes(): void
    {
        $this->cell('all', '2026-04-01', 0, 4, 4, '40000', '4000');
        $token = $this->memberToken(PlatformRole::FINANCE);

        $three = $this->metricsJson('GET', '/metrics/customers?months=3', $token)->assertOk()->json('data');
        $this->assertSame(['2026-04', '2026-05', '2026-06'], array_column($three['months'], 'month'));
        $may = $three['months'][1];
        $this->assertSame([0, 0, 0, null, null, 0, null, '0.00'], [$may['new'], $may['returning'], $may['active'], $may['repeat_rate'], $may['returned_30d'], $may['orders'], $may['frequency'], $may['gmv']]);

        $max = $this->metricsJson('GET', '/metrics/customers?months=24', $token)->assertOk()->json('data');
        $this->assertCount(24, $max['months']);
        $this->assertSame('2024-07', $max['months'][0]['month']);
        $this->assertSame('2026-06', $max['months'][23]['month']);

        $cohorts = $this->metricsJson('GET', '/metrics/cohorts?months=24', $token)->assertOk()->json('data');
        $this->assertCount(24, $cohorts['cohorts'][0]['retention']);
        $cohorts = $this->metricsJson('GET', '/metrics/cohorts?months=3', $token)->assertOk()->json('data');
        $this->assertCount(3, $cohorts['cohorts'][0]['retention']);
    }

    public function test_the_customers_report_is_cached_and_reads_the_big_table_few_times(): void
    {
        $this->seedCustomers();
        $count = 0;
        DB::listen(function (QueryExecuted $query) use (&$count) {
            if (str_contains($query->sql, 'platform_customer_stats')) {
                $count++;
            }
        });
        $token = $this->memberToken(PlatformRole::FINANCE);

        $this->metricsJson('GET', '/metrics/customers?months=3', $token)->assertOk();
        $first = $count;
        $this->metricsJson('GET', '/metrics/customers?months=3', $token)->assertOk();

        $this->assertLessThanOrEqual(3, $first);
        $this->assertSame($first, $count);
    }

    public function test_switched_off_the_export_does_not_touch_the_rollup(): void
    {
        $this->seedCustomers();
        config(['analytics.customers.enabled' => false]);
        $token = $this->memberToken(PlatformRole::FINANCE);
        $tables = [];
        DB::listen(function (QueryExecuted $query) use (&$tables) {
            if (str_contains($query->sql, 'platform_cohort_stats')) {
                $tables[] = $query->sql;
            }
        });

        $response = $this->metricsJson('GET', '/exports/cohorts?months=3', $token)->assertOk();

        $this->assertSame([], $tables);
        $this->assertSame('0', $response->headers->get('X-Export-Rows'));
    }

    public function test_the_export_retention_uses_offset_zero_and_names_the_campaign(): void
    {
        $campaign = Campaign::create(['code' => 'qish', 'name' => 'Qish aksiyasi', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true]);
        $segment = 'campaign:' . $campaign->id;
        $this->cell($segment, '2026-04-01', 0, 10, 10, '1', '1');
        $this->cell($segment, '2026-04-01', 1, 5, 5, '1', '1');
        // A cohort without an offset-0 cell is not shown
        $this->cell($segment, '2026-05-01', 1, 3, 3, '1', '1');

        $sheets = $this->sheets($this->metricsJson('GET', "/exports/cohorts?months=3&segment=campaign&campaign_id={$campaign->id}", $this->memberToken(PlatformRole::FINANCE))->assertOk());
        $rows = array_slice(array_values($sheets)[0], 1);

        $this->assertSame([['2026-04', 0, 10], ['2026-04', 1, 5]], array_map(fn (array $r) => array_slice($r, 0, 3), $rows));
        $this->assertSame('50.0', $rows[1][5]);
        $this->assertStringContainsString('Qish aksiyasi', json_encode($sheets, JSON_UNESCAPED_UNICODE));
    }
}
