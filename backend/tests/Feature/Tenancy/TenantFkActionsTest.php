<?php

namespace Tests\Feature\Tenancy;

use App\Models\AuditLog;
use App\Support\Database\OwnerConnection;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * Wave T5 part A, from the migrated schema: no row of a table under the tenant policy (TenantRls::TABLES) is deleted
 * or changed because ANOTHER row was deleted. Every foreign key of such a table is ON DELETE NO ACTION (or RESTRICT),
 * except the four of KEPT. Closed world: a new table under the policy, or a later migration, with cascadeOnDelete() /
 * nullOnDelete() fails here until somebody decides (make it NO ACTION, or add it to KEPT with the reason).
 *
 * Also the migration 2026_12_25_100000_restrict_foreign_keys_into_tenant_tables itself (down and up, the refusal for
 * a large partitioned journal, waiting for a table a reader holds) and the journals as PartitionConverter rebuilds them.
 */
class TenantFkActionsTest extends TestCase
{
    use RefreshDatabase;
    use TenancyWorld;

    private const MIGRATION = 'migrations/2026_12_25_100000_restrict_foreign_keys_into_tenant_tables.php';

    /** `table.column` of the only keys that keep ON DELETE SET NULL, each with the reason. */
    public const KEPT = [
        'orders.address_id' => 'a customer deletes their own address (AddressController::destroy); the order keeps shipping_address as text',
        'orders.delivery_zone_id' => 'DeliveryZoneManageController::destroy: past orders keep their copy of the zone (name, price), only the link is cleared',
        'audit_logs.branch_id' => 'nearly every branch has audit lines naming it, and BranchService::delete relies on the line surviving with the store and a snapshot',
        'banquet_payment_entries.banquet_payment_id' => 'schedule rows in status DUE are really deleted inside money flows that must not fail (BanquetSchedule, cancellation, settlement); the entry keeps event, amounts and tender',
    ];

    /** Money records of an order that are not under the policy: `table.column`, NO ACTION as well. */
    private const ORDER_RECORDS = ['banquet_settlements.order_id', 'order_ledger_reversals.order_id', 'order_refund_requests.order_id'];

    private const STATISTICS = ['orders_store_branch_dep' => 'orders', 'order_bills_store_branch_dep' => 'order_bills'];

    private const ACTIONS = ['a' => 'NO ACTION', 'r' => 'RESTRICT', 'c' => 'CASCADE', 'n' => 'SET NULL', 'd' => 'SET DEFAULT'];

    /**
     * Every foreign key in the schema whose table is one of $tables or a partition of one.
     *
     * @param  list<string>  $tables
     * @return list<object{child: string, root: string, col: string, parent: string, conname: string, del: string, upd: string, validated: bool, inherited: bool, width: int}>
     */
    private function keys(array $tables = TenantRls::TABLES): array
    {
        $rows = DB::select(
            "SELECT t.relname AS child, coalesce(p.relname, t.relname) AS root, a.attname AS col, f.relname AS parent, c.conname,
                    c.confdeltype AS del, c.confupdtype AS upd, c.convalidated AS validated, c.conparentid <> 0 AS inherited,
                    array_length(c.conkey, 1) AS width
               FROM pg_constraint c
               JOIN pg_class t ON t.oid = c.conrelid
               JOIN pg_namespace n ON n.oid = t.relnamespace AND n.nspname = current_schema()
               LEFT JOIN pg_inherits i ON i.inhrelid = t.oid
               LEFT JOIN pg_class p ON p.oid = i.inhparent
               JOIN pg_class f ON f.oid = c.confrelid
               JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
              WHERE c.contype = 'f'
              ORDER BY 2, 1, 3",
        );

        return array_values(array_filter($rows, fn (object $row) => in_array($row->root, $tables, true)));
    }

    /**
     * What breaks the rule right now: `table.column -> parent: why`, for the tables under the policy and their partitions.
     *
     * @return list<string>
     */
    private function problems(): array
    {
        $problems = [];
        foreach ($this->keys() as $key) {
            $at = "{$key->child}.{$key->col} -> {$key->parent}";
            $expected = isset(self::KEPT["{$key->root}.{$key->col}"]) ? ['n'] : ['a', 'r'];
            if (!in_array($key->del, $expected, true)) {
                $problems[] = "{$at}: ON DELETE " . self::ACTIONS[$key->del];
            }
            if (!in_array($key->upd, ['a', 'r'], true)) {
                $problems[] = "{$at}: ON UPDATE " . self::ACTIONS[$key->upd];
            }
            if (!$key->validated) {
                $problems[] = "{$at}: not validated";
            }
            if ((int) $key->width !== 1) {
                $problems[] = "{$at}: a key of several columns (this test reads only the first: extend it)";
            }
        }

        return $problems;
    }

    /**
     * The keys of the tables themselves (not of partitions), counted by ON DELETE action.
     *
     * @return array<string, int>
     */
    private function actions(): array
    {
        $own = array_filter($this->keys(), fn (object $key) => !$key->inherited);
        $counts = array_count_values(array_map(fn (object $key) => self::ACTIONS[$key->del], $own));
        ksort($counts);

        return $counts;
    }

    /** @return array<string, string> `table.column` => action, for ORDER_RECORDS */
    private function orderRecords(): array
    {
        $found = [];
        foreach ($this->keys(['order_ledger_reversals', 'order_refund_requests', 'banquet_settlements']) as $key) {
            if ($key->parent === 'orders') {
                $found["{$key->child}.{$key->col}"] = self::ACTIONS[$key->del] . ($key->validated ? '' : ' (not validated)');
            }
        }
        ksort($found);

        return $found;
    }

    /** @return array<string, string> statistics name => table */
    private function statistics(): array
    {
        $found = [];
        $rows = DB::select(
            "SELECT s.stxname, s.stxrelid::regclass::text AS on_table, s.stxkind::text AS kinds,
                    (SELECT string_agg(a.attname, ',' ORDER BY a.attname) FROM pg_attribute a WHERE a.attrelid = s.stxrelid AND a.attnum = ANY (s.stxkeys)) AS columns
               FROM pg_statistic_ext s WHERE s.stxname IN ('orders_store_branch_dep', 'order_bills_store_branch_dep') ORDER BY 1 DESC",
        );
        foreach ($rows as $row) {
            $this->assertSame('{f}', $row->kinds, "{$row->stxname}: functional dependencies only");
            $this->assertSame('branch_id,store_id', $row->columns);
            $found[$row->stxname] = $row->on_table;
        }

        return $found;
    }

    public function test_no_foreign_key_of_a_table_under_the_policy_deletes_or_changes_its_rows(): void
    {
        $keys = $this->keys();
        // The catalog was really read: 137 keys when this was written (133 changed by the migration and the 4 kept)
        $this->assertGreaterThanOrEqual(137, count(array_filter($keys, fn (object $key) => !$key->inherited)));

        $this->assertSame([], $this->problems());

        // The allowlist has no entry that is no longer true
        $kept = [];
        foreach ($keys as $key) {
            if ($key->del === 'n' && !$key->inherited) {
                $kept[] = "{$key->root}.{$key->col}";
            }
        }
        sort($kept);
        $expected = array_keys(self::KEPT);
        sort($expected);
        $this->assertSame($expected, $kept);
    }

    public function test_every_partition_of_a_journal_carries_the_journals_keys(): void
    {
        $own = [];
        $partitions = [];
        foreach ($this->keys(['audit_logs', 'fiscal_receipts']) as $key) {
            if ($key->inherited) {
                $partitions[$key->child]["{$key->root}.{$key->col}"] = $key->del;
            } else {
                $own["{$key->root}.{$key->col}"] = $key->del;
            }
        }
        ksort($own);
        $this->assertSame(
            ['audit_logs.branch_id' => 'n', 'audit_logs.device_id' => 'a', 'audit_logs.store_id' => 'a', 'audit_logs.user_id' => 'a', 'fiscal_receipts.branch_id' => 'a', 'fiscal_receipts.device_id' => 'a', 'fiscal_receipts.store_id' => 'a'],
            $own,
        );

        $names = array_column(DB::select("SELECT i.inhrelid::regclass::text AS name FROM pg_inherits i WHERE i.inhparent IN ('audit_logs'::regclass, 'fiscal_receipts'::regclass)"), 'name');
        $this->assertGreaterThan(2, count($names));
        foreach ($names as $name) {
            $root = str_starts_with($name, 'audit_logs') ? 'audit_logs' : 'fiscal_receipts';
            $expected = array_filter($own, fn (string $at) => str_starts_with($at, "{$root}."), ARRAY_FILTER_USE_KEY);
            $got = $partitions[$name] ?? [];
            ksort($got);
            $this->assertSame($expected, $got, $name);
        }
    }

    public function test_the_other_money_records_of_an_order_do_not_go_with_it_either(): void
    {
        $this->assertSame(array_fill_keys(self::ORDER_RECORDS, 'NO ACTION'), $this->orderRecords());
    }

    public function test_the_planner_knows_that_a_branch_belongs_to_one_store(): void
    {
        $this->assertSame(self::STATISTICS, $this->statistics());
    }

    #[AsSchemaOwner]
    public function test_the_migration_rolls_back_and_forward(): void
    {
        $migration = require database_path(self::MIGRATION);
        $this->assertSame(['NO ACTION' => 263, 'SET NULL' => 4], $this->actions());

        $migration->down();
        // The NO ACTION left are not this migration's list: ingredient_prices' three (A1, 2026_12_29_100400) and the
        // twelve of the stock ledger's tables, created with them (A2, 2026_12_30_100100), and the twenty of the stock
        // control tables (A3, 2026_12_31_100100), and the thirty of the courier app's tables (Phase 7 K1,
        // 2027_01_10_100100), and the eleven of the order alarm's (Phase 8 H0, 2027_01_11_100100),
        // and the twenty-two of the couriers' cash (Phase 7 K2, 2027_01_12_100100), the two of staff_departures and
        // courier_earnings.paid_by, the six of the refused receipts' two tables (2027_01_16_100200), the
        // three of the delivery tariffs (2027_01_18_100210), the three of the menu imports (2027_01_20_100100), the nine
        // of the stock receipts from photos (2027_01_21_100100) and the two of the stop-list's history (2027_01_22_100100)
        $this->assertSame(['CASCADE' => 43, 'NO ACTION' => 130, 'SET NULL' => 94], $this->actions());
        $this->assertSame(array_fill_keys(self::ORDER_RECORDS, 'CASCADE'), $this->orderRecords());
        $this->assertSame([], $this->statistics());
        $this->assertSame([], array_filter($this->keys(), fn (object $key) => !$key->validated));

        $migration->up();
        $migration->up(); // and again: nothing to do, no error
        $this->assertSame(['NO ACTION' => 263, 'SET NULL' => 4], $this->actions());
        $this->assertSame([], $this->problems());
        $this->assertSame(array_fill_keys(self::ORDER_RECORDS, 'NO ACTION'), $this->orderRecords());
        $this->assertSame(self::STATISTICS, $this->statistics());
    }

    /**
     * A key cannot be added NOT VALID to a partitioned table, so the journals' keys are validated under an exclusive
     * lock on the journal and on users / stores / devices. Above the row limit the migration refuses them (everything
     * else is done) and names the step: a validated key per partition first, which PostgreSQL then takes over without
     * a scan. Shown with the limit at 0 and one audit line.
     */
    #[AsSchemaOwner]
    public function test_a_large_journal_is_refused_until_every_partition_has_the_key_already(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        AuditLog::create(['action' => 'tenant_fk.journal']);
        DB::statement('ANALYZE audit_logs');
        $migration->journalRowLimit = 0;
        $journal = fn (): array => array_column(array_filter($this->keys(['audit_logs']), fn (object $key) => !$key->inherited), 'del', 'col');

        try {
            $migration->up();
            $this->fail('the keys of a journal above the limit were changed under an exclusive lock');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('audit_logs jadvalida taxminan', $e->getMessage());
            $this->assertStringContainsString('FOREIGN KEY (device_id) REFERENCES devices(id) NOT VALID', $e->getMessage());
        }
        $this->assertSame(['branch_id' => 'n', 'device_id' => 'n', 'store_id' => 'n', 'user_id' => 'n'], $journal(), 'the journal is as it was');
        $this->assertSame('a', collect($this->keys(['orders']))->firstWhere('col', 'store_id')->del, 'the plain tables are done');

        // The step the message names, per partition: no lock that stops a till, and resumable. For both journals:
        // with the limit at 0 any estimate above nothing refuses, and a partition of fiscal_receipts that was never
        // analyzed is estimated from its size (one page left by an earlier test's rolled-back rows is enough)
        $pending = [
            'audit_logs' => ['device_id' => 'devices', 'store_id' => 'stores', 'user_id' => 'users'],
            'fiscal_receipts' => ['branch_id' => 'branches', 'device_id' => 'devices', 'store_id' => 'stores'],
        ];
        foreach ($pending as $table => $columns) {
            $partitions = array_column(DB::select('SELECT i.inhrelid::regclass::text AS name FROM pg_inherits i WHERE i.inhparent = ?::regclass', [$table]), 'name');
            $this->assertNotSame([], $partitions);
            foreach ($partitions as $partition) {
                foreach ($columns as $column => $parent) {
                    DB::statement("ALTER TABLE {$partition} ADD CONSTRAINT {$partition}_{$column}_t5 FOREIGN KEY ({$column}) REFERENCES {$parent}(id) NOT VALID");
                    DB::statement("ALTER TABLE {$partition} VALIDATE CONSTRAINT {$partition}_{$column}_t5");
                }
            }
        }

        $migration->up();
        $this->assertSame(['branch_id' => 'n', 'device_id' => 'a', 'store_id' => 'a', 'user_id' => 'a'], $journal());
        $this->assertSame([], $this->problems());
        // The partitions' own keys became the journal's (no second key on the same column)
        $perColumn = array_count_values(array_map(fn (object $key) => "{$key->child}.{$key->col}", $this->keys(['audit_logs', 'fiscal_receipts'])));
        $this->assertSame([1], array_values(array_unique($perColumn)));
    }

    /**
     * The journals rebuilt by PartitionConverter (the M3 migration's down() and up()) come back with the same actions:
     * its definitions carry the keys as text.
     */
    #[AsSchemaOwner]
    public function test_a_journal_rebuilt_by_the_partition_converter_keeps_the_rule(): void
    {
        // As PartitionMigrationTest: the fiscal keys migration (2026_11_25_100300) is not there before M3
        (require database_path('migrations/2026_11_25_100300_create_fiscal_receipt_keys_table.php'))->down();
        $m3 = require database_path('migrations/2026_11_25_100000_partition_journals.php');

        $m3->down();
        $this->assertSame('r', DB::scalar("SELECT relkind FROM pg_class WHERE oid = 'audit_logs'::regclass"));
        $this->assertSame([], $this->problems(), 'the plain journals');
        // Plain again, fiscal_receipts has its old key to itself back
        $this->assertSame(['NO ACTION' => 264, 'SET NULL' => 4], $this->actions());

        $m3->up();
        $this->assertSame('p', DB::scalar("SELECT relkind FROM pg_class WHERE oid = 'audit_logs'::regclass"));
        $this->assertSame([], $this->problems(), 'the partitioned journals');
        $this->assertSame(['NO ACTION' => 263, 'SET NULL' => 4], $this->actions());

        // And the T5 migration finds nothing to do on them, whichever shape they are in
        (require database_path(self::MIGRATION))->up();
        $this->assertSame(['NO ACTION' => 263, 'SET NULL' => 4], $this->actions());
    }

    /**
     * What the keys mean for a delete, with the application out of the way: a store, a user, a branch or a device that
     * a journal row names cannot be deleted (SQLSTATE 23503), by the login role and by the tenant role of ANOTHER
     * store alike: the referential check runs as the child table's owner and sees every store's rows.
     */
    public function test_a_row_that_a_journal_names_cannot_be_deleted_whoever_asks(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::preventStrayRequests();
        Http::fake();
        $this->buildTenancyWorld();
        $a = (int) $this->world['A']['store']->id;
        $b = (int) $this->world['B']['store']->id;
        $shift = DB::table('pos_shifts')->where('store_id', $b)->whereNotNull('device_id')->first();
        $this->assertNotNull($shift, 'store B has a shift opened on a device');
        $targets = ['stores' => $b, 'users' => (int) $shift->opened_by, 'branches' => (int) $shift->branch_id, 'devices' => (int) $shift->device_id];
        $before = array_map(fn (string $table) => (int) DB::table($table)->where('store_id', $b)->count(), array_combine(TenantRls::TABLES, TenantRls::TABLES));

        $roles = [null];
        if (($tenant = TenantRlsPolicyTest::tenantRole()) !== null) {
            $roles[] = $tenant; // split roles (CI job tests-app-role)
        }
        foreach ($roles as $role) {
            foreach ($targets as $table => $id) {
                DB::beginTransaction();
                try {
                    if ($role !== null) {
                        DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$a}', true)");
                    }
                    DB::table($table)->where('id', $id)->delete();
                    $this->fail("{$table} {$id} of store B was deleted as " . ($role ?? 'the login role'));
                } catch (QueryException $e) {
                    $this->assertSame('23503', $e->getCode(), "{$table} as " . ($role ?? 'the login role') . ': ' . $e->getMessage());
                } finally {
                    DB::rollBack();
                }
            }
        }

        foreach ($before as $table => $count) {
            $this->assertSame($count, (int) DB::table($table)->where('store_id', $b)->count(), $table);
        }
    }

    /**
     * One table's change needs ACCESS EXCLUSIVE on the child and on every table it references. lock_timeout bounds the
     * wait for EACH of them, so a child already locked while two parents are waited for one after the other kept the
     * tills off it for the sum (here 0.8 s, past the 500 ms budget, without any timeout). The migration takes them all
     * in one statement with one budget: it gives up after 500 ms, releases the child and tries again. Shown with two
     * readers that hold `branches` for 0.4 s and `users` for 0.8 s, and a third session that reads `vouchers` 0.6 s
     * in: it gets its lock. Real sessions and committed DDL, on a connection beside the test's transaction.
     */
    public function test_the_locks_of_one_table_share_one_budget_and_the_child_is_released_meanwhile(): void
    {
        if (!function_exists('pg_send_query')) {
            $this->markTestSkipped('Needs ext-pgsql.');
        }
        // The schema owner's session when the roles are split, else a second session of the one role
        $side = OwnerConnection::prepare() ? OwnerConnection::NAME : 'pgsql_fk_actions_side';
        if ($side !== OwnerConnection::NAME) {
            config(["database.connections.{$side}" => config('database.connections.' . DB::getDefaultConnection())]);
        }
        $config = config("database.connections.{$side}");
        $owner = DB::connection($side);
        $session = fn () => pg_connect(sprintf("host=%s port=%s dbname=%s user=%s password='%s'", $config['host'], $config['port'], $config['database'], $config['username'], addslashes((string) $config['password'])), PGSQL_CONNECT_FORCE_NEW);
        $held = fn (string $table): bool => (bool) $owner->scalar("SELECT EXISTS (SELECT 1 FROM pg_locks WHERE relation = '{$table}'::regclass AND mode = 'AccessShareLock' AND granted AND pid <> pg_backend_pid())");
        $actions = fn (): array => array_column($owner->select("SELECT conname, confdeltype FROM pg_constraint WHERE conrelid = 'vouchers'::regclass AND conname IN ('vouchers_branch_id_foreign', 'vouchers_sold_by_foreign') AND convalidated ORDER BY 1"), 'confdeltype', 'conname');
        $migrate = function () use ($side): object {
            $migration = require database_path(self::MIGRATION);
            $previous = DB::getDefaultConnection();
            DB::setDefaultConnection($side);
            try {
                $migration->up();
            } finally {
                DB::setDefaultConnection($previous);
            }

            return $migration;
        };
        $this->assertSame(1000, (int) $owner->scalar("SELECT setting::int FROM pg_settings WHERE name = 'deadlock_timeout'"), 'the timings below assume the default deadlock_timeout (a budget of 500 ms)');
        [$first, $second, $reader] = [$session(), $session(), $session()];

        try {
            // Not done yet: two keys of vouchers as they were before the migration, to two different tables
            $owner->unprepared('ALTER TABLE vouchers DROP CONSTRAINT vouchers_branch_id_foreign, ADD CONSTRAINT vouchers_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL, DROP CONSTRAINT vouchers_sold_by_foreign, ADD CONSTRAINT vouchers_sold_by_foreign FOREIGN KEY (sold_by) REFERENCES users(id) ON DELETE SET NULL');
            pg_send_query($first, 'BEGIN; LOCK TABLE branches IN ACCESS SHARE MODE; SELECT pg_sleep(0.4); COMMIT');
            pg_send_query($second, 'BEGIN; LOCK TABLE users IN ACCESS SHARE MODE; SELECT pg_sleep(0.8); COMMIT');
            for ($i = 0; $i < 100 && !($held('branches') && $held('users')); $i++) {
                usleep(10_000);
            }
            $this->assertTrue($held('branches') && $held('users'), 'both readers hold their table');
            pg_send_query($reader, "SELECT pg_sleep(0.6); SET lock_timeout = '150ms'; BEGIN; LOCK TABLE vouchers IN ACCESS SHARE MODE; COMMIT");

            $started = microtime(true);
            $migration = $migrate();
            $elapsed = microtime(true) - $started;

            $refused = [];
            while (($result = pg_get_result($reader)) !== false) {
                $refused[] = (string) pg_result_error($result);
            }
            $this->assertSame([], array_values(array_filter($refused)), 'a reader of vouchers was kept waiting while the migration waited for the parents');
            $this->assertGreaterThanOrEqual(1, $migration->lockRetries, 'the wait for both parents went past one budget: given up and taken again');
            $this->assertGreaterThan(0.8, $elapsed, 'it got through only after both readers had gone');
            $this->assertSame(['vouchers_branch_id_foreign' => 'a', 'vouchers_sold_by_foreign' => 'a'], $actions());
        } finally {
            array_map('pg_close', [$first, $second, $reader]);
            $migrate();
            DB::disconnect($side);
        }
    }

    /**
     * A reader holds a table (in production: the nightly pg_dump). The migration's lock wait is short on purpose (a
     * till must never queue behind it), so it gives up, pauses and tries again until the reader is gone. Real sessions
     * and committed DDL, as TenantRlsMigrationTest: the holder keeps its lock for 3 seconds on its own.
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
        $action = fn (): string => (string) $owner->scalar("SELECT confdeltype FROM pg_constraint WHERE conrelid = 'vouchers'::regclass AND conname = 'vouchers_sold_by_foreign' AND convalidated");

        try {
            // Not done yet: one key of vouchers as it was before the migration
            $owner->unprepared('ALTER TABLE vouchers DROP CONSTRAINT vouchers_sold_by_foreign, ADD CONSTRAINT vouchers_sold_by_foreign FOREIGN KEY (sold_by) REFERENCES users(id) ON DELETE SET NULL');
            pg_send_query($holder, 'BEGIN; LOCK TABLE vouchers IN ACCESS SHARE MODE; SELECT pg_sleep(3); COMMIT');
            for ($i = 0; $i < 100 && !$held(); $i++) {
                usleep(20_000);
            }
            $this->assertTrue($held(), 'the reader holds the table');

            $started = microtime(true);
            OwnerConnection::run(fn () => (require database_path(self::MIGRATION))->up());

            $this->assertFalse($held(), 'the migration got through only after the reader had gone');
            $this->assertGreaterThan(0.5, microtime(true) - $started);
            $this->assertSame('a', $action());
        } finally {
            pg_close($holder);
            OwnerConnection::run(fn () => (require database_path(self::MIGRATION))->up());
            DB::disconnect(OwnerConnection::NAME);
        }
    }
}
