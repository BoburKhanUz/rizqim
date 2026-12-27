<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Acquisition;
use App\Enums\OrderChannel;
use App\Models\FunnelDaily;
use App\Models\ProductDaily;
use App\Models\StoreCohortStat;
use App\Models\StoreCustomerStat;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AsSchemaOwner;
use Tests\Concerns\WithProcessEnv;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * T4 agent B0 (design section 3): the eight rollup tables of plan rows 13-18 as their migrations
 * (2026_12_24_100000 .. 100070) create them: keys and indexes, the policy `tenant` on the four store tables and on no
 * other, down() and up() again, and what a tenant transaction sees of them.
 */
class RollupTablesTest extends TestCase
{
    use RefreshDatabase;
    use WithProcessEnv;

    /** table => [migration, under the policy `tenant`] */
    private const TABLES = [
        'store_customer_stats' => ['2026_12_24_100000_create_store_customer_stats_table', true],
        'store_cohort_stats' => ['2026_12_24_100010_create_store_cohort_stats_table', true],
        'platform_customer_stats' => ['2026_12_24_100020_create_platform_customer_stats_table', false],
        'platform_cohort_stats' => ['2026_12_24_100030_create_platform_cohort_stats_table', false],
        'analytics_funnel_daily' => ['2026_12_24_100040_create_analytics_funnel_daily_table', true],
        'analytics_product_daily' => ['2026_12_24_100050_create_analytics_product_daily_table', true],
        'campaign_daily_stats' => ['2026_12_24_100060_create_campaign_daily_stats_table', false],
        'keshbek_daily_snapshots' => ['2026_12_24_100070_create_keshbek_daily_snapshots_table', false],
    ];

    /**
     * Migrations that changed a table of the list after it was created, oldest first: rolled back before the table's
     * own migration and run again after it.
     *
     * @var array<string, list<string>>
     */
    private const LATER = [
        // Phase 9 (account deletion): the day's keshbek that left the balances with erased accounts
        'keshbek_daily_snapshots' => ['2027_01_09_100330_account_deletion_add_erased_to_keshbek_daily_snapshots'],
    ];

    /** @return array<string, string> index name => its definition, without the "CREATE ... USING btree" head */
    private function indexes(string $table): array
    {
        $rows = DB::select('SELECT indexname, indexdef FROM pg_indexes WHERE schemaname = current_schema() AND tablename = ? ORDER BY indexname', [$table]);

        return array_column(array_map(fn (object $row) => [$row->indexname, (str_contains($row->indexdef, 'UNIQUE') ? 'unique ' : '') . preg_replace('/^.* USING btree /', '', $row->indexdef)], $rows), 1, 0);
    }

    /** @return array{0: bool, 1: list<string>} row-level security enabled, the policies' names and expressions */
    private function security(string $table): array
    {
        return [
            (bool) DB::scalar('SELECT relrowsecurity AND NOT relforcerowsecurity FROM pg_class WHERE oid = ?::regclass', [$table]),
            array_map(
                fn (object $row) => "{$row->polname}: {$row->qual}",
                DB::select('SELECT polname, pg_get_expr(polqual, polrelid) AS qual FROM pg_policy WHERE polrelid = ?::regclass ORDER BY polname', [$table]),
            ),
        ];
    }

    /** @return array<string, string> column => type, "?" after a nullable one */
    private function columns(string $table): array
    {
        $rows = DB::select("SELECT a.attname AS name, format_type(a.atttypid, a.atttypmod) AS type, a.attnotnull AS required FROM pg_attribute a
            WHERE a.attrelid = ?::regclass AND a.attnum > 0 AND NOT a.attisdropped ORDER BY a.attnum", [$table]);

        return array_column(array_map(fn (object $row) => [$row->name, $row->type . ($row->required ? '' : '?')], $rows), 1, 0);
    }

    private function default(string $table, string $column): ?string
    {
        return DB::scalar('SELECT pg_get_expr(d.adbin, d.adrelid) FROM pg_attribute a JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
            WHERE a.attrelid = ?::regclass AND a.attname = ?', [$table, $column]);
    }

    public function test_the_four_store_tables_are_under_the_tenant_policy_and_the_platform_ones_are_not(): void
    {
        $policy = "tenant: (store_id = (NULLIF(current_setting('app.store_id'::text, true), ''::text))::bigint)";
        foreach (self::TABLES as $table => [, $tenant]) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertSame($tenant ? [true, [$policy]] : [false, []], $this->security($table), $table);
            $this->assertSame($tenant, in_array($table, TenantRls::TABLES, true), "{$table} and TenantRls::TABLES");
            if ($tenant) {
                $this->assertSame('bigint', $this->columns($table)['store_id'], "{$table}.store_id is NOT NULL");
            } else {
                $this->assertArrayNotHasKey('store_id', $this->columns($table), "{$table} has no store_id (TenantRlsInventoryTest would ask for a decision)");
            }
        }
    }

    public function test_the_keys_and_indexes_are_the_designed_ones(): void
    {
        $this->assertSame([
            'store_customer_stats_pkey' => 'unique (store_id, user_id)',
            'store_customer_stats_store_id_first_order_at_index' => '(store_id, first_order_at)',
            'store_customer_stats_store_id_top_index' => '(store_id, delivered_orders DESC, revenue DESC)',
        ], $this->indexes('store_customer_stats'));
        $this->assertSame(['store_cohort_stats_pkey' => 'unique (store_id, cohort_month, month_offset)'], $this->indexes('store_cohort_stats'));
        $this->assertSame([
            'platform_customer_stats_campaign_id_signed_up_at_index' => '(campaign_id, signed_up_at) WHERE (campaign_id IS NOT NULL)',
            'platform_customer_stats_first_order_at_index' => '(first_order_at)',
            'platform_customer_stats_pkey' => 'unique (user_id)',
        ], $this->indexes('platform_customer_stats'));
        $this->assertSame(['platform_cohort_stats_pkey' => 'unique (segment, cohort_month, month_offset)'], $this->indexes('platform_cohort_stats'));
        $this->assertSame([
            // no surrogate id: the designed unique key is the primary key
            'analytics_funnel_daily_pkey' => 'unique (grain, date, store_id, platform, campaign_id)',
            'analytics_funnel_daily_store_id_grain_date_index' => '(store_id, grain, date)',
        ], $this->indexes('analytics_funnel_daily'));
        $this->assertSame([
            'analytics_product_daily_pkey' => 'unique (date, store_id, product_id)',
            'analytics_product_daily_store_id_date_index' => '(store_id, date)',
        ], $this->indexes('analytics_product_daily'));
        $this->assertSame([
            'campaign_daily_stats_campaign_id_date_index' => '(campaign_id, date)',
            'campaign_daily_stats_date_campaign_id_unique' => 'unique (date, campaign_id)',
            'campaign_daily_stats_pkey' => 'unique (id)',
        ], $this->indexes('campaign_daily_stats'));
        $this->assertSame(['keshbek_daily_snapshots_pkey' => 'unique (date)'], $this->indexes('keshbek_daily_snapshots'));

        foreach (['analytics_funnel_daily', 'analytics_product_daily'] as $table) {
            $this->assertArrayNotHasKey('id', $this->columns($table), "{$table} has no surrogate id");
            $this->assertSame(0, (int) DB::scalar("SELECT count(*) FROM pg_class WHERE relkind = 'S' AND relname LIKE ?", ["{$table}%"]), "{$table} has no sequence");
        }
    }

    public function test_money_is_decimal_16_2_times_are_whole_seconds_and_no_rollup_has_a_foreign_key(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            $columns = $this->columns($table);
            $this->assertSame('timestamp(0) without time zone', $columns['computed_at'], "{$table}.computed_at");
            foreach (['revenue', 'gmv', 'gmv_30d', 'commission', 'commission_30d', 'liability', 'issued', 'clawed_back', 'legacy_store_paid', 'redeemed', 'returned'] as $money) {
                if (isset($columns[$money])) {
                    $this->assertSame('numeric(16,2)', $columns[$money], "{$table}.{$money}");
                }
            }
            // Rows are replaced wholesale and store_id 0 exists: no foreign key, so no lock on stores, users or orders
            $this->assertSame(0, (int) DB::scalar("SELECT count(*) FROM pg_constraint WHERE contype = 'f' AND (conrelid = ?::regclass OR confrelid = ?::regclass)", [$table, $table]), "{$table} has no foreign key");
        }

        $customer = $this->columns('store_customer_stats');
        $this->assertSame(['timestamp(0) without time zone', 'timestamp(0) without time zone?', 'character varying(16)', 'bigint?'], [$customer['first_order_at'], $customer['second_order_at'], $customer['first_channel'], $customer['first_branch_id']]);
        $platform = $this->columns('platform_customer_stats');
        $this->assertSame(['timestamp(0) without time zone', 'timestamp(0) without time zone?', 'integer?', 'boolean', 'smallint'], [$platform['signed_up_at'], $platform['second_order_at'], $platform['campaign_id'], $platform['referred'], $platform['stores_count']]);
        // The copies of the first touch: what brought the customer (Acquisition, organic by default) and whose link
        $this->assertSame(['smallint', 'bigint?'], [$platform['acquisition'], $platform['attributed_store_id']]);
        $this->assertSame(['boolean', 'false'], [$this->columns('keshbek_daily_snapshots')['backfilled'], $this->default('keshbek_daily_snapshots', 'backfilled')]);
        $this->assertSame("'" . Acquisition::ORGANIC->value . "'::smallint", $this->default('platform_customer_stats', 'acquisition'));
        $this->assertSame([0, 1, 2, 3], array_map(fn (Acquisition $kind) => $kind->value, [Acquisition::ORGANIC, Acquisition::REFERRAL, Acquisition::CAMPAIGN, Acquisition::STORE_LINK]));
        $this->assertCount(4, Acquisition::cases());
        $this->assertSame(['date', 'smallint', 'character varying(24)'], array_values(array_intersect_key($this->columns('platform_cohort_stats'), array_flip(['cohort_month', 'month_offset', 'segment']))));
        $this->assertSame('numeric(12,3)', $this->columns('analytics_product_daily')['ordered_quantity']);
        // -1 (= every campaign) and 0 (= the platform, every platform, no campaign) are values of these columns
        $funnel = $this->columns('analytics_funnel_daily');
        $this->assertSame(['date', 'smallint', 'bigint', 'smallint', 'integer'], [$funnel['date'], $funnel['grain'], $funnel['store_id'], $funnel['platform'], $funnel['campaign_id']]);
    }

    #[AsSchemaOwner]
    public function test_each_migration_rolls_back_and_runs_again_with_its_indexes_and_policy(): void
    {
        foreach (self::TABLES as $table => [$file]) {
            $migration = require database_path("migrations/{$file}.php");
            $before = [$this->columns($table), $this->indexes($table), $this->security($table)];
            $later = array_map(fn (string $name) => require database_path("migrations/{$name}.php"), self::LATER[$table] ?? []);

            foreach (array_reverse($later) as $change) {
                $change->down();
                $this->assertNotSame($before[0], $this->columns($table), "{$table}: a later migration's change is taken back");
                $change->down(); // nothing left to take back: no error
            }
            $migration->down();
            $this->assertFalse(Schema::hasTable($table), "{$table} is dropped");
            $migration->down(); // nothing left to drop: no error

            $migration->up();
            $migration->up(); // and again: the table is there, nothing to do
            foreach ($later as $change) {
                $change->up();
                $change->up(); // and again: nothing to do
            }
            $this->assertSame($before, [$this->columns($table), $this->indexes($table), $this->security($table)], "{$table} is back as it was");
        }
    }

    public function test_the_models_read_their_tables_with_typed_values(): void
    {
        $now = now()->startOfSecond();
        DB::table('store_customer_stats')->insert(['store_id' => 7, 'user_id' => 9, 'first_order_at' => $now, 'last_order_at' => $now, 'delivered_orders' => 3, 'revenue' => '150000.50', 'first_channel' => OrderChannel::TELEGRAM->value, 'computed_at' => $now]);
        DB::table('store_cohort_stats')->insert(['store_id' => 7, 'cohort_month' => '2026-11-01', 'month_offset' => 1, 'customers' => 4, 'orders' => 6, 'revenue' => '90000', 'computed_at' => $now]);
        DB::table('analytics_funnel_daily')->insert(['date' => '2026-12-14', 'grain' => FunnelDaily::GRAIN_WEEK, 'store_id' => 7, 'platform' => FunnelDaily::ALL_PLATFORMS, 'campaign_id' => FunnelDaily::ALL_CAMPAIGNS, 'sessions' => 12, 'users' => 5, 'computed_at' => $now]);
        DB::table('analytics_product_daily')->insert(['date' => '2026-12-14', 'store_id' => 7, 'product_id' => 3, 'view_sessions' => 8, 'ordered_quantity' => '2.5', 'computed_at' => $now]);

        $customer = StoreCustomerStat::query()->where('store_id', 7)->where('user_id', 9)->firstOrFail();
        $this->assertSame([3, '150000.50', 0, null, true], [$customer->delivered_orders, $customer->revenue, $customer->canceled_orders, $customer->second_order_at, $customer->first_order_at->equalTo($now)]);
        $cohort = StoreCohortStat::query()->where('store_id', 7)->firstOrFail();
        $this->assertSame(['2026-11-01', 1, 4, '90000.00'], [$cohort->cohort_month->toDateString(), $cohort->month_offset, $cohort->customers, $cohort->revenue]);
        $funnel = FunnelDaily::query()->where('store_id', 7)->firstOrFail();
        $this->assertSame(['2026-12-14', 2, -1, 5, 0], [$funnel->date->toDateString(), $funnel->grain, $funnel->campaign_id, $funnel->users, $funnel->delivered_sessions]);
        $product = ProductDaily::query()->where('store_id', 7)->firstOrFail();
        $this->assertSame([8, 0, '2.500'], [$product->view_sessions, $product->add_to_cart_sessions, $product->ordered_quantity]);

        // Keyless: the three models with a composite primary key have no key of their own and no id attribute
        foreach ([$customer, $funnel, $product] as $model) {
            $this->assertNull($model->getKeyName(), $model::class);
            $this->assertFalse($model->getIncrementing(), $model::class);
            $this->assertArrayNotHasKey('id', $model->getAttributes(), $model::class);
        }
        // The customer's id is readable in code and never serialized
        $this->assertSame(9, $customer->user_id);
        $this->assertArrayNotHasKey('user_id', $customer->toArray());
        $this->assertStringNotContainsString('user_id', (string) json_encode($customer));
        $this->assertSame(OrderChannel::TELEGRAM->value, $customer->first_channel);

        DB::table('platform_customer_stats')->insert(['user_id' => 9, 'signed_up_at' => $now, 'first_order_at' => $now, 'last_order_at' => $now, 'first_store_id' => 7, 'first_channel' => OrderChannel::TELEGRAM->value, 'computed_at' => $now]);
        DB::table('keshbek_daily_snapshots')->insert(['date' => '2026-12-14', 'liability' => '0', 'computed_at' => $now]);
        $platform = DB::table('platform_customer_stats')->where('user_id', 9)->first();
        $this->assertSame([Acquisition::ORGANIC->value, null, null, false], [$platform->acquisition, $platform->attributed_store_id, $platform->campaign_id, $platform->referred]);
        $this->assertFalse(DB::table('keshbek_daily_snapshots')->value('backfilled'));
    }

    /**
     * Design section 8, "Tenancy": inside store A's tenant transaction the four tables show no row of store B and none
     * of store_id 0 (the platform's funnel rows), and accept no row for either. Needs the tenant role (split roles):
     * runs in the CI job tests-app-role; TenantRlsPolicyTest walks the same tables with the world's rows.
     */
    public function test_a_tenant_transaction_sees_and_writes_only_its_own_stores_rollup_rows(): void
    {
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null) {
            $this->markTestSkipped('Needs the tenant role (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }

        [$a, $b, $platform] = [501, 502, FunnelDaily::PLATFORM_STORE];
        $now = now();
        $rows = [
            'store_customer_stats' => fn (int $store) => ['store_id' => $store, 'user_id' => 9, 'first_order_at' => $now, 'last_order_at' => $now, 'first_channel' => OrderChannel::TELEGRAM->value, 'computed_at' => $now],
            'store_cohort_stats' => fn (int $store) => ['store_id' => $store, 'cohort_month' => '2026-11-01', 'month_offset' => 0, 'computed_at' => $now],
            'analytics_funnel_daily' => fn (int $store) => ['date' => '2026-12-14', 'grain' => FunnelDaily::GRAIN_DAY, 'store_id' => $store, 'platform' => 0, 'campaign_id' => $store === 0 ? 0 : -1, 'computed_at' => $now],
            'analytics_product_daily' => fn (int $store) => ['date' => '2026-12-14', 'store_id' => $store, 'product_id' => 3, 'computed_at' => $now],
        ];
        foreach ($rows as $table => $row) {
            // The login role (the queue's writer) writes every store's rows and the platform's
            DB::table($table)->insert([$row($a), $row($b), $row($platform)]);
        }

        foreach ($rows as $table => $row) {
            DB::beginTransaction();
            try {
                DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$a}', true)");

                $this->assertSame([$a], DB::table($table)->distinct()->pluck('store_id')->all(), "{$table}: store A's tenant sees its own rows only");
                foreach ([$b, $platform] as $other) {
                    $this->assertSame(0, DB::table($table)->where('store_id', $other)->update(['computed_at' => $now]), "{$table}: no update of store {$other}");
                    $this->assertSame(0, DB::table($table)->where('store_id', $other)->delete(), "{$table}: no delete of store {$other}");
                    DB::beginTransaction();
                    try {
                        DB::table($table)->insert($this->fresh($table, $row($other)));
                        $this->fail("{$table}: store A's tenant inserted a row of store {$other}");
                    } catch (QueryException $e) {
                        $this->assertSame('42501', $e->getCode(), "{$table}: refused by the policy");
                        $this->assertStringContainsString('row-level security', $e->getMessage());
                    } finally {
                        DB::rollBack();
                    }
                }
            } finally {
                DB::rollBack();
            }
            $this->assertSame(3, DB::table($table)->count(), "{$table}: nothing was changed");
        }
        $this->assertSame(DB::scalar('SELECT session_user'), DB::scalar('SELECT current_user'));
    }

    /**
     * The same row on a key no row has yet, so a refusal is the policy's and not a unique index's.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function fresh(string $table, array $row): array
    {
        return match ($table) {
            'store_customer_stats' => ['user_id' => 10] + $row,
            'store_cohort_stats' => ['cohort_month' => '2026-12-01'] + $row,
            default => ['date' => '2026-12-15'] + $row,
        };
    }

    public function test_the_customer_reports_flag_follows_the_main_flag_and_is_off_by_default(): void
    {
        // Both keys unset unless given, whatever the process has
        $config = fn (array $env): array => $this->withEnv(
            $env + ['ANALYTICS_ENABLED' => null, 'ANALYTICS_CUSTOMERS_ENABLED' => null],
            fn () => require config_path('analytics.php'),
        );

        $this->assertFalse($config([])['customers']['enabled'], 'off by default');
        $this->assertTrue($config(['ANALYTICS_ENABLED' => 'true'])['customers']['enabled'], 'follows ANALYTICS_ENABLED');
        $this->assertFalse($config(['ANALYTICS_ENABLED' => 'true', 'ANALYTICS_CUSTOMERS_ENABLED' => 'false'])['customers']['enabled'], 'its own key wins: off');
        $on = $config(['ANALYTICS_CUSTOMERS_ENABLED' => 'true']);
        $this->assertTrue($on['customers']['enabled'], 'its own key wins: on');
        $this->assertFalse($on['enabled'], 'and switches nothing else on');
        $this->assertFalse($on['attribution']['enabled']);
        $this->assertSame(5, $config([])['min_group']);
        $this->assertSame(5, config('analytics.min_group'));
    }
}
