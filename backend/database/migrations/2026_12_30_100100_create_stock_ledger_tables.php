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

    private const TABLES = ['stock_movements', 'ingredient_stocks', 'stock_receipts'];

    /**
     * When {table}_store_match fires. stock_movements is append-only (its other trigger refuses every UPDATE), so
     * its rows are checked when they are inserted only.
     */
    private const STORE_MATCH_EVENTS = [
        'stock_movements' => 'BEFORE INSERT',
        'ingredient_stocks' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, ingredient_id',
        'stock_receipts' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, cash_movement_id',
    ];

    private ?float $retryUntil = null;

    /**
     * Wave A2 (ombor daftari, design 1): the stock ledger of a store's raw ingredients.
     *
     * - stock_receipts: the header of one stock-in ("kirim"): who, when, which branch, what was paid in all, and the
     *   bozorlik expense it came from (cash_movement_id; several receipts may share one expense). Its lines are its
     *   `in` rows in stock_movements. Never edited: a wrong receipt is voided (voided_at) and its rows reversed.
     * - stock_movements: the append-only ledger, one row per ingredient and event, in the ingredient's BASE unit with
     *   six decimals (a 0.5 g line is 0.0005 kg). `quantity` is signed: in and return > 0, sale and batch_open < 0, a
     *   reversal has the opposite sign of its kind. `quantity_after` is the branch's balance after the row and
     *   `avg_cost_after` the moving average after it (set on the `in` rows that priced the ingredient). The source
     *   (`order_item`, `menu_batch`, `receipt`) has NO foreign key, as order_item_costs: a ledger row never blocks or
     *   slows a write on the order tables. UNIQUE (source_type, source_id, kind, ingredient_id, seq) makes a second
     *   posting of the same event impossible. A trigger refuses UPDATE and DELETE (as audit_logs).
     * - ingredient_stocks: the balance and the average of each ingredient in each branch, kept beside the ledger by
     *   its one writer (App\Domain\Pos\Stock\StockLedger) and rebuildable from it (`stock:rebuild`). The quantity may
     *   be negative: a store that sells without entering its purchases is shown the minus, never stopped.
     *
     * All three hold what a store bought and paid: under the policy `tenant` (TenantRls::TABLES), every key
     * ON DELETE NO ACTION (tests/Feature/Tenancy/TenantFkActionsTest.php). A trigger on each refuses a row whose
     * branch, ingredient or cash movement is another store's (SQLSTATE 23514): the policy looks at store_id only, and
     * a foreign-key check passes for any store's parent. It fires BEFORE INSERT, and on stock_receipts and
     * ingredient_stocks also BEFORE UPDATE OF the columns it checks (a row could otherwise be pointed at another
     * store's parent after it was made); stock_movements takes no UPDATE at all.
     *
     * New, empty tables; their keys take a brief lock on stores, branches, ingredients, users and cash_movements,
     * waited for at most half of deadlock_timeout and tried again. Nothing on the sale path reads or writes them.
     * Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('stock_receipts')) {
            $this->locked(function () {
                Schema::create('stock_receipts', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->foreignId('cash_movement_id')->nullable()->constrained('cash_movements')->noActionOnDelete();
                    $table->decimal('total_amount', 14, 2)->default(0);
                    $table->string('note', 255)->nullable();
                    $table->uuid('idempotency_key');
                    $table->timestamp('received_at');
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('voided_at')->nullable();
                    $table->foreignId('voided_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('void_reason', 255)->nullable();
                    $table->timestamps();

                    $table->unique(['store_id', 'idempotency_key']);
                    $table->index(['store_id', 'branch_id', 'received_at']);
                    $table->index('cash_movement_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE stock_receipts ADD CONSTRAINT stock_receipts_total_amount_check CHECK (total_amount >= 0)');
                }
            });
        }

        if (!Schema::hasTable('stock_movements')) {
            $this->locked(function () {
                Schema::create('stock_movements', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->foreignId('ingredient_id')->constrained()->noActionOnDelete();
                    $table->string('kind', 16);
                    $table->decimal('quantity', 16, 6);
                    $table->decimal('unit_cost', 14, 4)->nullable();
                    $table->decimal('amount', 14, 2)->nullable();
                    $table->decimal('quantity_after', 18, 6);
                    $table->decimal('avg_cost_after', 14, 4)->nullable();
                    $table->string('source_type', 16);
                    $table->unsignedBigInteger('source_id');
                    $table->smallInteger('seq')->default(0);
                    $table->decimal('source_quantity', 12, 3)->nullable();
                    $table->timestamp('occurred_at');
                    $table->timestamp('posted_at');
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('note', 255)->nullable();

                    $table->unique(['source_type', 'source_id', 'kind', 'ingredient_id', 'seq'], 'stock_movements_source_unique');
                    $table->index(['store_id', 'branch_id', 'posted_at']);
                    $table->index('ingredient_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_kind_check CHECK (kind IN ('in', 'sale', 'batch_open', 'return', 'adjust', 'waste'))");
                    DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_source_type_check CHECK (source_type IN ('order_item', 'menu_batch', 'receipt'))");
                    DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_check CHECK (quantity <> 0)');
                    DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_unit_cost_check CHECK (unit_cost IS NULL OR unit_cost >= 0)');
                    DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_avg_cost_after_check CHECK (avg_cost_after IS NULL OR avg_cost_after >= 0)');
                    // The history of an ingredient in a branch, newest first
                    DB::statement('CREATE INDEX stock_movements_history_index ON stock_movements (store_id, branch_id, ingredient_id, id DESC)');
                    // The average in force at an instant (CostBooks): only the rows that set one
                    DB::statement('CREATE INDEX stock_movements_average_index ON stock_movements (store_id, branch_id, ingredient_id, posted_at DESC, id DESC) WHERE avg_cost_after IS NOT NULL');
                }
            });
        }

        if (!Schema::hasTable('ingredient_stocks')) {
            $this->locked(function () {
                Schema::create('ingredient_stocks', function (Blueprint $table) {
                    $table->foreignId('branch_id')->constrained()->noActionOnDelete();
                    $table->foreignId('ingredient_id')->constrained()->noActionOnDelete();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    // No CHECK on the sign: a balance may be negative
                    $table->decimal('quantity', 18, 6)->default(0);
                    $table->decimal('avg_cost', 14, 4)->nullable();
                    $table->timestamp('last_in_at')->nullable();
                    $table->unsignedBigInteger('last_movement_id')->nullable();
                    $table->timestamp('updated_at')->nullable();

                    $table->primary(['branch_id', 'ingredient_id']);
                    $table->index(['store_id', 'branch_id']);
                    $table->index('ingredient_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE ingredient_stocks ADD CONSTRAINT ingredient_stocks_avg_cost_check CHECK (avg_cost IS NULL OR avg_cost >= 0)');
                }
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // No table lock: the functions only
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_movements_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'stock_movements is append-only: a row is corrected by a reversal row, never changed or deleted'
                    USING ERRCODE = 'restrict_violation';
            END
            $$;

            CREATE OR REPLACE FUNCTION stock_row_store_match() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM branches b WHERE b.id = NEW.branch_id AND b.store_id = NEW.store_id) THEN
                    RAISE EXCEPTION '%: branch % is not a branch of store %', TG_TABLE_NAME, NEW.branch_id, NEW.store_id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_TABLE_NAME = 'stock_receipts' THEN
                    IF NEW.cash_movement_id IS NOT NULL
                        AND NOT EXISTS (SELECT 1 FROM cash_movements m WHERE m.id = NEW.cash_movement_id AND m.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION 'stock_receipts: cash movement % is not of store %', NEW.cash_movement_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF NOT EXISTS (SELECT 1 FROM ingredients i WHERE i.id = NEW.ingredient_id AND i.store_id = NEW.store_id) THEN
                    RAISE EXCEPTION '%: ingredient % is not an ingredient of store %', TG_TABLE_NAME, NEW.ingredient_id, NEW.store_id
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);

        foreach (self::TABLES as $table) {
            $this->locked(function () use ($table) {
                $events = self::STORE_MATCH_EVENTS[$table];
                // A trigger left by a run of this migration as it was first written (BEFORE INSERT only) is replaced
                if ($this->hasTrigger($table, "{$table}_store_match") && !str_contains($this->triggerDefinition($table, "{$table}_store_match"), " {$events} ON ")) {
                    DB::statement("DROP TRIGGER {$table}_store_match ON {$table}");
                }
                if (!$this->hasTrigger($table, "{$table}_store_match")) {
                    DB::statement("CREATE TRIGGER {$table}_store_match {$events} ON {$table} FOR EACH ROW EXECUTE FUNCTION stock_row_store_match()");
                }
                if ($table === 'stock_movements' && !$this->hasTrigger($table, 'stock_movements_append_only')) {
                    DB::statement('CREATE TRIGGER stock_movements_append_only BEFORE UPDATE OR DELETE ON stock_movements FOR EACH ROW EXECUTE FUNCTION stock_movements_append_only()');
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
        foreach (['ingredient_stocks', 'stock_movements', 'stock_receipts'] as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS stock_row_store_match(); DROP FUNCTION IF EXISTS stock_movements_append_only();');
        }
    }

    private function hasTrigger(string $table, string $name): bool
    {
        return (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = '{$table}'::regclass AND tgname = ? AND NOT tgisinternal)", [$name]);
    }

    private function triggerDefinition(string $table, string $name): string
    {
        return (string) DB::scalar("SELECT pg_get_triggerdef(oid) FROM pg_trigger WHERE tgrelid = '{$table}'::regclass AND tgname = ? AND NOT tgisinternal", [$name]);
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
