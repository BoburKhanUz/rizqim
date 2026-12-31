<?php

namespace Tests\Feature\Tenancy;

use App\Support\Database\OwnerConnection;
use App\Support\Tenancy\TenantRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * M4 stage 3: the migration 2026_11_28_100000_enable_tenant_row_level_security itself: down() and up() again, the
 * refusal when the application's role would be bound by the policies, and waiting for a table a reader holds.
 */
class TenantRlsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_28_100000_enable_tenant_row_level_security.php';

    /** Tables of TenantRls::TABLES whose own migration puts the policy on them (not the one tested here). */
    private const CREATED_UNDER_THE_POLICY = [
        'owner_report_runs', 'store_availability_events',
        // T4 (2026_12_24_100000 .. 100050)
        'store_customer_stats', 'store_cohort_stats', 'analytics_funnel_daily', 'analytics_product_daily',
        // Wave F (2026_12_26_100000)
        'ofd_marketplace_receipts',
        // Wave A1 (2026_12_29_100300)
        'order_item_costs',
        // Wave A1, security review S3 (2026_12_29_100400 puts the policy on the table 2026_12_29_100110 created)
        'ingredient_prices',
        // Wave A2 (2026_12_30_100100): the stock ledger
        'stock_receipts', 'stock_movements', 'ingredient_stocks',
        // Wave A3 (2026_12_31_100100): stock control
        'stock_thresholds', 'stock_counts', 'stock_count_lines', 'stock_writeoffs', 'stock_sweep_cursors',
        // Phase 7, K1 (2027_01_10_100100): the courier app
        'courier_settings', 'courier_shifts', 'deliveries', 'delivery_events', 'delivery_declines', 'courier_ops', 'courier_sync_issues',
        'telegram_order_messages',
        // Phase 7, K2 (2027_01_12_100100): the couriers' cash and earnings
        'courier_cash_accounts', 'courier_cash_entries', 'courier_cash_handovers', 'courier_earnings',
        // Phase 8, H0 (2027_01_11_100100): the order alarm
        'order_alerts', 'order_alert_deliveries', 'order_alert_subscriptions',
        // Phase 8, H2 (2027_01_13_100100): a branch's pauses and its SMS settings
        'branch_pauses', 'partner_alert_settings',
        // 2027_01_15_171000: who left a store
        'staff_departures',
        // 2027_01_16_100200: the ways out of a refused receipt
        'fiscal_receipt_revisions', 'fiscal_manual_marks',
        // 2027_01_18_100210: a branch's delivery prices by the kilometre
        'branch_delivery_tariffs',
        // 2027_01_20_100100: a menu entered from photos
        'menu_imports', 'menu_import_photos',
        // 2027_01_21_100100: a stock receipt entered from a photo
        'stock_imports', 'stock_import_photos', 'stock_paper_names',
        // 2027_01_22_100100: when a dish was off sale
        'stop_list_history',
    ];

    private function state(): array
    {
        return [
            (int) DB::scalar("SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = current_schema() AND c.relrowsecurity"),
            (int) DB::scalar("SELECT count(*) FROM pg_policy WHERE polname = 'tenant'"),
            // Third review L1 (2026_12_09_100200): the store lookup lives in the trigger function itself, which reads
            // every order as its owner whatever this migration does; the callable helper it used to adjust is gone
            (bool) DB::scalar("SELECT prosecdef FROM pg_proc WHERE oid = to_regprocedure('payments_store_id()')"),
            (string) DB::scalar("SELECT coalesce(array_to_string(proconfig, ','), '') FROM pg_proc WHERE oid = to_regprocedure('payments_store_id()')"),
            DB::scalar("SELECT to_regprocedure('payments_parent_store(bigint, jsonb)')"),
        ];
    }

    #[AsSchemaOwner]
    public function test_down_takes_everything_back_and_up_puts_it_again(): void
    {
        $migration = require database_path(self::MIGRATION);
        $n = count(TenantRls::TABLES);
        $this->assertSame([$n, $n, true, 'search_path=pg_catalog, pg_temp', null], $this->state());

        $migration->down();
        // What is left belongs to later migrations that create their table under the policy themselves (wave H:
        // owner_report_runs, 2026_12_20_100000): this migration's down() only takes back its own list
        $later = count(self::CREATED_UNDER_THE_POLICY);
        $this->assertSame([$later, $later, true, 'search_path=pg_catalog, pg_temp', null], $this->state());

        $migration->up();
        $migration->up(); // and again: nothing to do, no error
        $this->assertSame([$n, $n, true, 'search_path=pg_catalog, pg_temp', null], $this->state());
    }

    /**
     * Roles split but the application's role without BYPASSRLS (scripts/db-roles.sh of this stage not run): with the
     * policies on, every queue worker, webhook and report would see no row of these tables. Refused before anything
     * is changed. Shown with the tenant role named as the application's.
     */
    #[AsSchemaOwner]
    public function test_up_refuses_when_the_applications_role_would_be_bound_by_the_policies(): void
    {
        $role = TenantRls::role();
        if (!OwnerConnection::configured() || !DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = ? AND NOT rolbypassrls AND NOT rolsuper)', [$role])) {
            $this->markTestSkipped('Needs the tenant role (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        config(['database.connections.pgsql.username' => $role]);

        try {
            $migration->up();
            $this->fail('the policies were put on although the application role is bound by them');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("ilova roli {$role} da BYPASSRLS yo'q", $e->getMessage());
        }
        $later = count(self::CREATED_UNDER_THE_POLICY);
        $this->assertSame([$later, $later], array_slice($this->state(), 0, 2), 'nothing was changed');
    }

    /**
     * A reader holds a table (in production: the nightly pg_dump, ACCESS SHARE on every table for its whole run). The
     * migration's lock wait is short on purpose (a till must never queue behind it), so it gives up, pauses and tries
     * again until the reader is gone, instead of failing the deploy at once. Real sessions and committed DDL: the
     * holder is a second connection that keeps its lock for 3 seconds on its own (libpq, asynchronously).
     */
    public function test_up_waits_for_a_table_a_reader_holds_and_then_completes(): void
    {
        if (!OwnerConnection::prepare() || !function_exists('pg_send_query')) {
            $this->markTestSkipped('Needs the owner connection (DB_OWNER_USERNAME) and ext-pgsql: runs in the CI job tests-app-role.');
        }
        $config = config('database.connections.' . OwnerConnection::NAME);
        $owner = DB::connection(OwnerConnection::NAME);
        $holder = pg_connect(sprintf("host=%s port=%s dbname=%s user=%s password='%s'", $config['host'], $config['port'], $config['database'], $config['username'], addslashes((string) $config['password'])), PGSQL_CONNECT_FORCE_NEW);
        $this->assertNotFalse($holder);
        $held = fn (): bool => (bool) $owner->scalar("SELECT EXISTS (SELECT 1 FROM pg_locks WHERE relation = 'vouchers'::regclass AND mode = 'AccessShareLock' AND granted AND pid <> pg_backend_pid())");

        try {
            $owner->unprepared('DROP POLICY tenant ON vouchers; ALTER TABLE vouchers DISABLE ROW LEVEL SECURITY'); // not done yet
            pg_send_query($holder, 'BEGIN; LOCK TABLE vouchers IN ACCESS SHARE MODE; SELECT pg_sleep(3); COMMIT');
            for ($i = 0; $i < 100 && !$held(); $i++) {
                usleep(20_000);
            }
            $this->assertTrue($held(), 'the reader holds the table');

            $started = microtime(true);
            OwnerConnection::run(fn () => (require database_path(self::MIGRATION))->up());

            $this->assertFalse($held(), 'the migration got through only after the reader had gone');
            $this->assertGreaterThan(0.5, microtime(true) - $started);
            $this->assertTrue((bool) $owner->scalar("SELECT relrowsecurity AND EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'tenant') FROM pg_class c WHERE c.oid = 'vouchers'::regclass"));
        } finally {
            pg_close($holder);
            OwnerConnection::run(fn () => (require database_path(self::MIGRATION))->up());
            DB::disconnect(OwnerConnection::NAME);
        }
    }
}
