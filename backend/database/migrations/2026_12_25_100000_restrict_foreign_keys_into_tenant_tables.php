<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Every table takes its locks in a short transaction of its own
    public $withinTransaction = false;

    /**
     * child table => [column => [referenced table, the action the key had before this migration]]. The constraint is
     * named `{child}_{column}_foreign` (Laravel's name), references `id` and is ON UPDATE NO ACTION, all of them.
     *
     * 133 keys of the tables under the row-level security policy (App\Support\Tenancy\TenantRls::TABLES when this
     * migration was written: a migration does not follow later changes of the code), and after them the three money
     * records of an order that are not under the policy. Not here, and left ON DELETE SET NULL on purpose (the
     * allowlist of tests/Feature/Tenancy/TenantFkActionsTest.php, with the reason for each): orders.address_id,
     * orders.delivery_zone_id, audit_logs.branch_id, banquet_payment_entries.banquet_payment_id.
     */
    private const KEYS = [
        'orders' => [
            'assembled_by' => ['users', 'SET NULL'],
            'bill_requested_by' => ['users', 'SET NULL'],
            'booking_id' => ['bookings', 'SET NULL'],
            'branch_id' => ['branches', 'SET NULL'],
            'cancelled_by' => ['users', 'SET NULL'],
            'courier_id' => ['users', 'SET NULL'],
            'device_id' => ['devices', 'SET NULL'],
            'discount_by' => ['users', 'SET NULL'],
            'hall_id' => ['halls', 'SET NULL'],
            'manager_id' => ['users', 'SET NULL'],
            'promo_code_id' => ['promo_codes', 'SET NULL'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'table_id' => ['dining_tables', 'SET NULL'],
            'user_id' => ['users', 'CASCADE'],
            'waiter_id' => ['users', 'SET NULL'],
        ],
        'order_bills' => [
            'branch_id' => ['branches', 'SET NULL'],
            'created_by' => ['users', 'SET NULL'],
            'order_id' => ['orders', 'CASCADE'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'waiter_id' => ['users', 'SET NULL'],
        ],
        'payments' => [
            'bill_id' => ['order_bills', 'SET NULL'],
            'device_id' => ['devices', 'SET NULL'],
            'order_id' => ['orders', 'CASCADE'],
            'received_by' => ['users', 'SET NULL'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'pos_shifts' => [
            'branch_id' => ['branches', 'CASCADE'],
            'closed_by' => ['users', 'SET NULL'],
            'device_id' => ['devices', 'SET NULL'],
            'forced_by' => ['users', 'SET NULL'],
            'opened_by' => ['users', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'cash_movements' => [
            'approved_by' => ['users', 'SET NULL'],
            'branch_id' => ['branches', 'CASCADE'],
            'device_id' => ['devices', 'SET NULL'],
            'employee_id' => ['users', 'SET NULL'],
            'payment_id' => ['payments', 'SET NULL'],
            'shift_id' => ['pos_shifts', 'CASCADE'],
            'store_id' => ['stores', 'CASCADE'],
            'user_id' => ['users', 'SET NULL'],
        ],
        'pos_refunds' => [
            'approved_by' => ['users', 'SET NULL'],
            'bill_id' => ['order_bills', 'SET NULL'],
            'branch_id' => ['branches', 'SET NULL'],
            'device_id' => ['devices', 'SET NULL'],
            'order_id' => ['orders', 'CASCADE'],
            'payment_id' => ['payments', 'CASCADE'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'user_id' => ['users', 'SET NULL'],
        ],
        'pos_tips' => [
            'approved_by' => ['users', 'SET NULL'],
            'bill_id' => ['order_bills', 'SET NULL'],
            'branch_id' => ['branches', 'CASCADE'],
            'corrects_id' => ['pos_tips', 'CASCADE'],
            'device_id' => ['devices', 'SET NULL'],
            'order_id' => ['orders', 'SET NULL'],
            'payment_id' => ['payments', 'SET NULL'],
            'recorded_by' => ['users', 'SET NULL'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'staff_id' => ['users', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'pos_qr_payments' => [
            'bill_id' => ['order_bills', 'CASCADE'],
            'branch_id' => ['branches', 'CASCADE'],
            'order_id' => ['orders', 'CASCADE'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'customer_accounts' => [
            'branch_id' => ['branches', 'SET NULL'],
            'created_by' => ['users', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'customer_account_entries' => [
            'approved_by' => ['users', 'SET NULL'],
            'branch_id' => ['branches', 'SET NULL'],
            'customer_account_id' => ['customer_accounts', 'CASCADE'],
            'device_id' => ['devices', 'SET NULL'],
            'member_id' => ['customer_account_members', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'user_id' => ['users', 'SET NULL'],
        ],
        'vouchers' => [
            'blocked_by' => ['users', 'SET NULL'],
            'branch_id' => ['branches', 'SET NULL'],
            'sold_by' => ['users', 'SET NULL'],
            'sold_device_id' => ['devices', 'SET NULL'],
            'sold_shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'voucher_entries' => [
            'branch_id' => ['branches', 'SET NULL'],
            'device_id' => ['devices', 'SET NULL'],
            'payment_id' => ['payments', 'SET NULL'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'user_id' => ['users', 'SET NULL'],
            'voucher_id' => ['vouchers', 'CASCADE'],
        ],
        'booking_payments' => [
            'approved_by' => ['users', 'SET NULL'],
            'booking_id' => ['bookings', 'CASCADE'],
            'branch_id' => ['branches', 'CASCADE'],
            'device_id' => ['devices', 'SET NULL'],
            'order_id' => ['orders', 'SET NULL'],
            'refunded_device_id' => ['devices', 'SET NULL'],
            'refunded_shift_id' => ['pos_shifts', 'SET NULL'],
            'settled_by' => ['users', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'user_id' => ['users', 'SET NULL'],
        ],
        'banquet_payments' => [
            'banquet_event_id' => ['banquet_events', 'CASCADE'],
            'branch_id' => ['branches', 'CASCADE'],
            'device_id' => ['devices', 'SET NULL'],
            'paid_by' => ['users', 'SET NULL'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'banquet_payment_entries' => [
            'approved_by' => ['users', 'SET NULL'],
            'banquet_event_id' => ['banquet_events', 'CASCADE'],
            'branch_id' => ['branches', 'CASCADE'],
            'device_id' => ['devices', 'SET NULL'],
            'shift_id' => ['pos_shifts', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'user_id' => ['users', 'SET NULL'],
        ],
        'staff_pay_statements' => [
            'branch_id' => ['branches', 'CASCADE'],
            'closed_by' => ['users', 'SET NULL'],
            'created_by' => ['users', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'store_transactions' => [
            'order_id' => ['orders', 'SET NULL'],
            'payout_request_id' => ['payout_requests', 'SET NULL'],
            'performed_by' => ['users', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
            'subscription_invoice_id' => ['subscription_invoices', 'SET NULL'],
        ],
        'store_wallet_transactions' => [
            'order_id' => ['orders', 'SET NULL'],
            'payout_request_id' => ['payout_requests', 'SET NULL'],
            'performed_by' => ['users', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        'owner_report_runs' => [
            'store_id' => ['stores', 'CASCADE'],
        ],
        'store_availability_events' => [
            'store_id' => ['stores', 'CASCADE'],
        ],
        'audit_logs' => [
            'device_id' => ['devices', 'SET NULL'],
            'store_id' => ['stores', 'SET NULL'],
            'user_id' => ['users', 'SET NULL'],
        ],
        'fiscal_receipts' => [
            'branch_id' => ['branches', 'SET NULL'],
            'device_id' => ['devices', 'SET NULL'],
            'store_id' => ['stores', 'CASCADE'],
        ],
        // Not under the policy: money records of an order
        'order_ledger_reversals' => [
            'order_id' => ['orders', 'CASCADE'],
        ],
        'order_refund_requests' => [
            'order_id' => ['orders', 'CASCADE'],
        ],
        'banquet_settlements' => [
            'order_id' => ['orders', 'CASCADE'],
        ],
    ];

    /** Partitioned by month (wave M3): a key cannot be added NOT VALID there (PostgreSQL 16 and 17), see journal(). */
    private const JOURNALS = ['audit_logs', 'fiscal_receipts'];

    /** Extended statistics: name => table. A store's branches belong to it alone, which the planner cannot know. */
    private const STATISTICS = [
        'orders_store_branch_dep' => 'orders',
        'order_bills_store_branch_dep' => 'order_bills',
    ];

    /** The three order records after the tables under the policy in KEYS: only the listed key is this migration's. */
    private const NOT_UNDER_POLICY = ['order_ledger_reversals', 'order_refund_requests', 'banquet_settlements'];

    /** `table.column` of the keys left ON DELETE SET NULL (see KEYS). */
    private const KEPT = ['orders.address_id', 'orders.delivery_zone_id', 'audit_logs.branch_id', 'banquet_payment_entries.banquet_payment_id'];

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * Above this many rows in a journal (pg_class.reltuples of its partitions) its keys are not changed here: the
     * validating scan holds ACCESS EXCLUSIVE on the journal and on users / stores / devices / branches, about 0.1 s
     * per million rows and key (measured: 263 ms for 3 000 000 rows). Public for the test.
     */
    public int $journalRowLimit = 20_000_000;

    /** How many times a lock was given up and taken again (55P03, 57014). Public for the test. */
    public int $lockRetries = 0;

    private ?float $retryUntil = null;

    /**
     * Wave T5 part A (the open item of docs/scale/M4_DESIGN.md): no row of a table under the tenant policy disappears
     * (ON DELETE CASCADE) or loses a column (ON DELETE SET NULL) because some other row was deleted, in whichever
     * store that happened. Every such key becomes NO ACTION: deleting a store, user, branch, device, order, payment,
     * bill or shift that a journal row names is refused with 23503. The referential check runs as the child table's
     * owner, so it sees the rows of every store whatever role deletes. NO ACTION rather than RESTRICT: it is what
     * Laravel writes by default, and a transaction may still delete children and parent in any order.
     *
     * Plain tables, two steps. (1) Per child table ONE statement, in a transaction of its own: every key dropped and
     * added again NOT VALID. ACCESS EXCLUSIVE on the child and the tables it references, for milliseconds (catalog
     * only, no scan). All of them are taken by one LOCK TABLE that may wait min(500 ms, deadlock_timeout / 2) in ALL
     * (not per table: a child queued behind one parent after another would keep the tills off it for seconds); given
     * up, everything is released and it is tried again for up to a minute in all (locked()). The key is never absent
     * and new rows are checked at once. (2) Per key VALIDATE
     * CONSTRAINT: SHARE UPDATE EXCLUSIVE on the child, ROW SHARE on the referenced table; the tills go on reading and
     * writing during the scan. A run that died in between goes on: a key that is NO ACTION and not validated is only
     * validated.
     *
     * The two partitioned journals come last (journal()).
     *
     * Also the extended statistics on (store_id, branch_id) of orders and order_bills: under the policy a read by
     * branch_id gets `store_id = ...` added, and without the dependency the planner multiplies the two selectivities
     * (528 rows estimated for 6 270, measured in wave T5).
     *
     * up() ends with a check of the catalog (verify()): a key of these tables that still deletes or clears, under
     * whatever name, fails the migration.
     *
     * down() takes the same path with the old actions: on a journal above the row limit it throws after the plain
     * tables are back as they were, and it always scans the journal (the old keys are not prepared per partition).
     *
     * Runs on the owner connection when the roles are split; constraints and statistics need no grant.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $this->apply(fn (string $old) => 'NO ACTION');
        $this->verify();

        foreach (self::STATISTICS as $name => $table) {
            DB::statement("CREATE STATISTICS IF NOT EXISTS {$name} (dependencies) ON store_id, branch_id FROM {$table}");
            DB::statement("ANALYZE {$table}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (array_keys(self::STATISTICS) as $name) {
            DB::statement("DROP STATISTICS IF EXISTS {$name}");
        }

        $this->apply(fn (string $old) => $old);
    }

    /**
     * Brings every key of KEYS to the action $want gives for its old one.
     *
     * @param  callable(string): string  $want
     */
    private function apply(callable $want): void
    {
        // A journal that is not partitioned (the M3 migration rolled back) is a plain table like the others
        $journals = array_values(array_filter(self::JOURNALS, fn (string $table) => $this->partitioned($table)));

        // Step 1: plain tables, one short exclusive lock per child table
        foreach (self::KEYS as $table => $keys) {
            if (in_array($table, $journals, true)) {
                continue;
            }
            $state = $this->state($table);
            $clauses = [];
            $parents = [];
            foreach ($keys as $column => [$parent, $old]) {
                $name = "{$table}_{$column}_foreign";
                if (($state[$name]['action'] ?? null) !== $want($old)) {
                    $clauses[] = "DROP CONSTRAINT IF EXISTS {$name}";
                    $clauses[] = "ADD CONSTRAINT {$name} " . $this->definition($column, $parent, $want($old)) . ' NOT VALID';
                    $parents[] = $parent;
                }
            }
            if ($clauses !== []) {
                $this->locked(array_merge([$table], $parents), fn () => DB::statement("ALTER TABLE {$table} " . implode(', ', $clauses)));
            }
        }

        // Step 2: the scans, under a lock that stops neither reads nor writes
        foreach (self::KEYS as $table => $keys) {
            if (in_array($table, $journals, true)) {
                continue;
            }
            $state = $this->state($table);
            foreach (array_keys($keys) as $column) {
                $name = "{$table}_{$column}_foreign";
                if (!$state[$name]['validated']) {
                    DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}");
                }
            }
        }

        foreach ($journals as $table) {
            $this->journal($table, $want);
        }
    }

    /**
     * A partitioned journal: `ADD FOREIGN KEY ... NOT VALID` is refused on a partitioned table (lifted in PostgreSQL
     * 18), so each key is dropped and added again validating, in one statement: ACCESS EXCLUSIVE on the journal, every
     * partition and the referenced table for the whole scan. Refused above journalRowLimit, unless every partition
     * already carries a validated key of its own with the wanted action: PostgreSQL then takes those over instead of
     * scanning (5 ms instead of 263 ms on 3 000 000 rows), which is the step for a large journal.
     *
     * @param  callable(string): string  $want
     */
    private function journal(string $table, callable $want): void
    {
        $state = $this->state($table);
        $pending = [];
        foreach (self::KEYS[$table] as $column => [$parent, $old]) {
            $name = "{$table}_{$column}_foreign";
            if (($state[$name]['action'] ?? null) !== $want($old) || !$state[$name]['validated']) {
                $pending[$column] = [$name, $parent, $want($old)];
            }
        }
        if ($pending === []) {
            return;
        }

        // reltuples is -1 for a partition never analyzed or vacuumed: unknown, not empty. Then its size decides, at
        // 50 bytes a row: less than any row of either journal can take (the smallest audit line is about 60 with its
        // header), so the estimate can only err towards refusing, never let a large journal through
        $rows = (int) DB::selectOne(
            'SELECT coalesce(sum(CASE WHEN c.reltuples >= 0 THEN c.reltuples ELSE pg_relation_size(c.oid) / 50.0 END), 0)::bigint AS n
               FROM pg_inherits i JOIN pg_class c ON c.oid = i.inhrelid WHERE i.inhparent = ?::regclass',
            [$table],
        )->n;
        foreach ($pending as $column => [$name, $parent, $action]) {
            if ($rows > $this->journalRowLimit && !$this->partitionsPrepared($table, $column, $parent, $action)) {
                $seconds = max(1, (int) ceil($rows / 10_000_000));
                throw new RuntimeException("{$table} jadvalida taxminan {$rows} qator bor: {$name} kalitini almashtirish tekshiruv tugaguncha (har bir kalit uchun taxminan {$seconds} soniya) {$table} va {$parent} jadvallarini to'liq qulflaydi, shu vaqtda kassalar kutib qoladi. Shuning uchun bu kalit o'zgartirilmadi (boshqa jadvallarning kalitlari bajarildi). Avval har bir bo'limga (oyga) alohida, qulfsiz tekshiriladigan kalit qo'ying: `ALTER TABLE <bo'lim> ADD CONSTRAINT <bo'lim>_{$column}_t5 " . $this->definition($column, $parent, $action) . " NOT VALID; ALTER TABLE <bo'lim> VALIDATE CONSTRAINT <bo'lim>_{$column}_t5;` (docs/OPERATIONS.md, katta jurnallar uchun T5 qadami), so'ng migratsiyani qayta ishga tushiring: u tayyor kalitlarni ko'rib, tekshiruvsiz o'tadi.");
            }
        }

        foreach ($pending as $column => [$name, $parent, $action]) {
            // LOCK TABLE on the journal takes every partition with it
            $this->locked([$table, $parent], fn () => DB::statement(
                "ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}, ADD CONSTRAINT {$name} " . $this->definition($column, $parent, $action),
            ));
        }
    }

    /**
     * Every partition of $table already has a validated key of its own on $column with $action (not the one it
     * inherits from the journal): adding the same key to the journal then scans nothing.
     */
    private function partitionsPrepared(string $table, string $column, string $parent, string $action): bool
    {
        return (bool) DB::selectOne(
            "SELECT NOT EXISTS (
                SELECT 1 FROM pg_inherits i
                 WHERE i.inhparent = ?::regclass
                   AND NOT EXISTS (
                       SELECT 1 FROM pg_constraint c
                         JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
                        WHERE c.conrelid = i.inhrelid AND c.contype = 'f' AND c.conparentid = 0 AND c.convalidated
                          AND array_length(c.conkey, 1) = 1 AND a.attname = ? AND c.confrelid = ?::regclass
                          AND c.confdeltype = ? AND c.confupdtype = 'a')) AS ready",
            [$table, $column, $parent, self::code($action)],
        )->ready;
    }

    private function partitioned(string $table): bool
    {
        return (bool) DB::selectOne("SELECT relkind = 'p' AS p FROM pg_class WHERE oid = ?::regclass", [$table])->p;
    }

    private function definition(string $column, string $parent, string $action): string
    {
        return "FOREIGN KEY ({$column}) REFERENCES {$parent}(id)" . ($action === 'NO ACTION' ? '' : " ON DELETE {$action}");
    }

    /**
     * The table's own foreign keys as they are now: name => action and whether validated.
     *
     * @return array<string, array{action: string, validated: bool}>
     */
    private function state(string $table): array
    {
        $state = [];
        $rows = DB::select(
            "SELECT conname, confdeltype, convalidated FROM pg_constraint WHERE conrelid = ?::regclass AND contype = 'f'",
            [$table],
        );
        foreach ($rows as $row) {
            $state[$row->conname] = [
                'action' => ['a' => 'NO ACTION', 'r' => 'RESTRICT', 'c' => 'CASCADE', 'n' => 'SET NULL', 'd' => 'SET DEFAULT'][$row->confdeltype],
                'validated' => (bool) $row->convalidated,
            ];
        }

        return $state;
    }

    private static function code(string $action): string
    {
        return ['NO ACTION' => 'a', 'CASCADE' => 'c', 'SET NULL' => 'n'][$action];
    }

    /**
     * After up(): what the catalog says, by table and column, whatever the constraints are called. Every foreign key
     * of a table under the policy is NO ACTION (or RESTRICT) except KEPT, the three order records' keys to orders are,
     * and no column carries two keys (a key under another name than Laravel's would otherwise have stayed beside the
     * new one, with its old action).
     */
    private function verify(): void
    {
        $problems = [];
        foreach (array_keys(self::KEYS) as $table) {
            $rows = DB::select(
                "SELECT a.attname AS col, c.conname, c.confdeltype AS del
                   FROM pg_constraint c JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
                  WHERE c.conrelid = ?::regclass AND c.contype = 'f' AND c.conparentid = 0 ORDER BY 1, 2",
                [$table],
            );
            $seen = [];
            foreach ($rows as $row) {
                $mine = !in_array($table, self::NOT_UNDER_POLICY, true) || isset(self::KEYS[$table][$row->col]);
                if (!$mine) {
                    continue;
                }
                $allowed = in_array("{$table}.{$row->col}", self::KEPT, true) ? ['n'] : ['a', 'r'];
                if (!in_array($row->del, $allowed, true)) {
                    $problems[] = "{$table}.{$row->col} ({$row->conname}): confdeltype {$row->del}";
                }
                if (isset($seen[$row->col])) {
                    $problems[] = "{$table}.{$row->col}: ikki kalit ({$seen[$row->col]}, {$row->conname})";
                }
                $seen[$row->col] = $row->conname;
            }
        }
        if ($problems !== []) {
            throw new RuntimeException("Tashqi kalitlar tekshiruvi o'tmadi: quyidagi kalitlar hali ham qatorni o'chiradi yoki ustunini tozalaydi, yoki bir ustunda ikki kalit bor (kutilmagan nomdagi cheklov). Ularni qo'lda to'g'rilang (ortiqchasini olib tashlang) va migratsiyani qayta ishga tushiring: " . implode('; ', $problems));
        }
    }

    /**
     * $step in a transaction of its own, holding ACCESS EXCLUSIVE on $tables (the child first, then the tables it
     * references by name: one order for every caller). They are all taken by ONE statement under a statement_timeout
     * of half of deadlock_timeout (at most 500 ms): lock_timeout alone bounds the wait for each table, and a child
     * already held while the parents are waited for one after another keeps the tills off it for the sum. Past the
     * budget the statement is cancelled (57014), everything is released, and it is tried again after a pause, as a
     * lock timeout is (55P03: usually a reader that holds a table for minutes, the nightly pg_dump), for
     * LOCK_RETRY_SECONDS from the migration's first give-up in all; then it fails (the container restarts and the
     * migration goes on with the keys not done yet). $step itself runs under the session's statement_timeout again.
     *
     * @param  list<string>  $tables
     */
    private function locked(array $tables, callable $step): void
    {
        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $child = array_shift($tables);
        $tables = array_values(array_unique($tables));
        sort($tables);
        $tables = array_values(array_unique(array_merge([$child], $tables)));
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout, $tables) {
                    $session = (string) DB::selectOne("SELECT current_setting('statement_timeout') AS v")->v;
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    DB::statement("SET LOCAL statement_timeout = '{$timeout}'");
                    DB::statement('LOCK TABLE ' . implode(', ', $tables) . ' IN ACCESS EXCLUSIVE MODE');
                    DB::statement("SET LOCAL statement_timeout = '{$session}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                $this->retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if (!in_array($e->getCode(), ['55P03', '57014'], true) || microtime(true) >= $this->retryUntil) {
                    throw $e;
                }
                $this->lockRetries++;
                usleep(500_000);
            }
        }
    }
};
