<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every step takes its locks in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    /** Children first: the order down() drops them in */
    private const TABLES = ['stock_count_lines', 'stock_counts', 'stock_writeoffs', 'stock_thresholds', 'stock_sweep_cursors'];

    /** When {table}_store_match fires: on insert, and when one of the columns it checks is changed */
    private const STORE_MATCH_EVENTS = [
        'stock_thresholds' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, ingredient_id',
        'stock_counts' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id',
        'stock_count_lines' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, ingredient_id, count_id',
        'stock_writeoffs' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id',
    ];

    private ?float $retryUntil = null;

    /**
     * Wave A3 (nazorat, design 2): stock control beside the A2 ledger.
     *
     * - stock_thresholds: the "kam qoldi" line of an ingredient in a branch (base unit). A plain setting; a row is
     *   deleted to clear it.
     * - stock_counts, stock_count_lines: a stock count of a branch: draft → submitted → posted (or cancelled). Only
     *   posting writes the ledger (`adjust` rows, source `count`). `counted_at` is the server time of the submit: the
     *   instant the count refers to. A line holds what was counted and, from posting on, the frozen figures
     *   (expected, difference, unit cost, the previous posted line of the ingredient, the ledger row). One open count
     *   per branch (partial unique index). A posted or cancelled count and its lines never change (triggers, SQLSTATE
     *   23001).
     * - stock_writeoffs: the header of a manual write-off (reason, who, when). Its lines are its `waste` rows in
     *   stock_movements (source `writeoff`), as a receipt's lines are its `in` rows.
     * - stock_sweep_cursors: how far the cooked-void pass of the sweep has walked through a store's voided lines.
     *
     * All five hold a store's stock figures: under the policy `tenant` (TenantRls::TABLES), every key ON DELETE NO
     * ACTION (tests/Feature/Tenancy/TenantFkActionsTest.php). stock_control_store_match() refuses a row whose branch,
     * ingredient or parent count is another store's (SQLSTATE 23514): the policy looks at store_id only, and a
     * foreign-key check passes for any store's parent. A new function: the A2 one (stock_row_store_match) expects an
     * ingredient or a cash movement on every table it serves. stock_sweep_cursors names its store only.
     *
     * New, empty tables; their keys take a brief lock on stores, branches, ingredients and users, waited for at most
     * half of deadlock_timeout and tried again. Nothing on the sale path reads or writes them. Can be run again: a
     * step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('stock_thresholds')) {
            $this->locked(function () {
                Schema::create('stock_thresholds', function (Blueprint $table) {
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->foreignId('ingredient_id')->constrained()->noActionOnDelete();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->decimal('min_quantity', 16, 6);
                    $table->foreignId('updated_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamps();

                    $table->primary(['branch_id', 'ingredient_id']);
                    $table->index(['store_id', 'branch_id']);
                    $table->index('ingredient_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE stock_thresholds ADD CONSTRAINT stock_thresholds_min_quantity_check CHECK (min_quantity > 0)');
                }
            });
        }

        if (!Schema::hasTable('stock_counts')) {
            $this->locked(function () {
                Schema::create('stock_counts', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->string('status', 12)->default('draft');
                    $table->string('note', 255)->nullable();
                    $table->uuid('idempotency_key');
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('submitted_at')->nullable();
                    $table->foreignId('submitted_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('counted_at')->nullable();
                    $table->timestamp('posted_at')->nullable();
                    $table->foreignId('posted_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('cancelled_at')->nullable();
                    $table->foreignId('cancelled_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('cancel_reason', 255)->nullable();
                    // Why the approver sent a submitted count back to its draft (cleared by the next submit)
                    $table->string('reopen_reason', 255)->nullable();
                    // The ids of everybody who typed or removed a line, kept when their line is gone: none of them
                    // approves the count (StockCounts::post)
                    $table->jsonb('editors')->default('[]');
                    $table->smallInteger('lines_count')->default(0);
                    $table->timestamps();

                    $table->unique(['store_id', 'idempotency_key']);
                    $table->index(['store_id', 'branch_id', 'posted_at']);
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE stock_counts ADD CONSTRAINT stock_counts_status_check CHECK (status IN ('draft', 'submitted', 'posted', 'cancelled'))");
                    // One open count per branch
                    DB::statement("CREATE UNIQUE INDEX stock_counts_open_unique ON stock_counts (branch_id) WHERE status IN ('draft', 'submitted')");
                }
            });
        }

        if (!Schema::hasTable('stock_count_lines')) {
            $this->locked(function () {
                Schema::create('stock_count_lines', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('count_id')->constrained('stock_counts')->noActionOnDelete();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->foreignId('ingredient_id')->constrained()->noActionOnDelete();
                    $table->decimal('counted_quantity', 16, 6);
                    $table->foreignId('entered_by')->nullable()->constrained('users')->noActionOnDelete();
                    // Frozen at posting; NULL before
                    $table->decimal('expected_quantity', 18, 6)->nullable();
                    $table->decimal('difference', 18, 6)->nullable();
                    $table->decimal('unit_cost', 14, 4)->nullable();
                    $table->timestamp('counted_at')->nullable();
                    // No foreign key, as the ledger's source_id: the previous posted line and the `adjust` row
                    $table->unsignedBigInteger('previous_line_id')->nullable();
                    $table->unsignedBigInteger('movement_id')->nullable();
                    $table->timestamps();

                    $table->unique(['count_id', 'ingredient_id']);
                    $table->index(['store_id', 'branch_id']);
                    $table->index('ingredient_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE stock_count_lines ADD CONSTRAINT stock_count_lines_counted_quantity_check CHECK (counted_quantity >= 0)');
                    DB::statement('ALTER TABLE stock_count_lines ADD CONSTRAINT stock_count_lines_unit_cost_check CHECK (unit_cost IS NULL OR unit_cost >= 0)');
                    // The previous posted line of a branch and ingredient
                    DB::statement('CREATE INDEX stock_count_lines_posted_index ON stock_count_lines (branch_id, ingredient_id, counted_at DESC) WHERE counted_at IS NOT NULL');
                }
            });
        }

        if (!Schema::hasTable('stock_writeoffs')) {
            $this->locked(function () {
                Schema::create('stock_writeoffs', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->string('reason', 24);
                    $table->string('note', 255)->nullable();
                    $table->uuid('idempotency_key');
                    $table->timestamp('written_at');
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('voided_at')->nullable();
                    $table->foreignId('voided_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('void_reason', 255)->nullable();
                    $table->timestamps();

                    $table->unique(['store_id', 'idempotency_key']);
                    $table->index(['store_id', 'branch_id', 'written_at']);
                });
                if (DB::getDriverName() === 'pgsql') {
                    // The reasons of the form (StockWasteReason::manual): a cooked void has no header row
                    DB::statement("ALTER TABLE stock_writeoffs ADD CONSTRAINT stock_writeoffs_reason_check CHECK (reason IN ('spoiled', 'expired', 'dropped', 'staff_meal', 'other'))");
                }
            });
        }

        if (!Schema::hasTable('stock_sweep_cursors')) {
            $this->locked(function () {
                Schema::create('stock_sweep_cursors', function (Blueprint $table) {
                    $table->foreignId('store_id')->primary()->constrained()->noActionOnDelete();
                    $table->timestamp('void_cursor_at')->nullable();
                    $table->unsignedBigInteger('void_cursor_id')->nullable();
                    $table->timestamp('updated_at')->nullable();
                });
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // No table lock: the functions only
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_control_store_match() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM branches b WHERE b.id = NEW.branch_id AND b.store_id = NEW.store_id) THEN
                    RAISE EXCEPTION '%: branch % is not a branch of store %', TG_TABLE_NAME, NEW.branch_id, NEW.store_id
                        USING ERRCODE = 'check_violation';
                END IF;
                -- Nested: PL/pgSQL plans a whole condition at once, and NEW has these fields on some of the tables only
                IF TG_TABLE_NAME IN ('stock_thresholds', 'stock_count_lines') THEN
                    IF NOT EXISTS (SELECT 1 FROM ingredients i WHERE i.id = NEW.ingredient_id AND i.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: ingredient % is not an ingredient of store %', TG_TABLE_NAME, NEW.ingredient_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME = 'stock_count_lines' THEN
                    IF NOT EXISTS (SELECT 1 FROM stock_counts c WHERE c.id = NEW.count_id AND c.store_id = NEW.store_id AND c.branch_id = NEW.branch_id) THEN
                        RAISE EXCEPTION 'stock_count_lines: count % is not a count of store % and branch %', NEW.count_id, NEW.store_id, NEW.branch_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION stock_counts_frozen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.status IN ('posted', 'cancelled') THEN
                    RAISE EXCEPTION 'stock_counts: count % is % and never changes', OLD.id, OLD.status
                        USING ERRCODE = 'restrict_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION stock_count_lines_frozen() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                closed record;
            BEGIN
                -- The count the row is in, and on UPDATE also the count it would move to
                SELECT c.id, c.status INTO closed FROM stock_counts c
                 WHERE c.status IN ('posted', 'cancelled')
                   AND ((TG_OP <> 'INSERT' AND c.id = OLD.count_id) OR (TG_OP <> 'DELETE' AND c.id = NEW.count_id))
                 LIMIT 1;
                IF FOUND THEN
                    RAISE EXCEPTION 'stock_count_lines: count % is % and its lines never change', closed.id, closed.status
                        USING ERRCODE = 'restrict_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);

        foreach (array_reverse(self::TABLES) as $table) {
            $this->locked(function () use ($table) {
                if (isset(self::STORE_MATCH_EVENTS[$table]) && !$this->hasTrigger($table, "{$table}_store_match")) {
                    DB::statement("CREATE TRIGGER {$table}_store_match " . self::STORE_MATCH_EVENTS[$table] . " ON {$table} FOR EACH ROW EXECUTE FUNCTION stock_control_store_match()");
                }
                if ($table === 'stock_counts' && !$this->hasTrigger($table, 'stock_counts_frozen')) {
                    DB::statement('CREATE TRIGGER stock_counts_frozen BEFORE UPDATE OR DELETE ON stock_counts FOR EACH ROW EXECUTE FUNCTION stock_counts_frozen()');
                }
                if ($table === 'stock_count_lines' && !$this->hasTrigger($table, 'stock_count_lines_frozen')) {
                    DB::statement('CREATE TRIGGER stock_count_lines_frozen BEFORE INSERT OR UPDATE OR DELETE ON stock_count_lines FOR EACH ROW EXECUTE FUNCTION stock_count_lines_frozen()');
                }
                if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = '{$table}'::regclass AND polname = 'tenant')")) {
                    DB::statement("CREATE POLICY tenant ON {$table} USING (" . self::POLICY . ')');
                }
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS stock_control_store_match(); DROP FUNCTION IF EXISTS stock_counts_frozen(); DROP FUNCTION IF EXISTS stock_count_lines_frozen();');
        }
    }

    private function hasTrigger(string $table, string $name): bool
    {
        return (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = '{$table}'::regclass AND tgname = ? AND NOT tgisinternal)", [$name]);
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                $this->retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if ($e->getCode() !== '55P03' || microtime(true) >= $this->retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
