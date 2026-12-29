<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every step takes its locks in a short transaction of its own (locked()); the indexes of `deliveries` are built
    // and dropped CONCURRENTLY
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    /** Children first: the order down() drops them in */
    private const TABLES = ['courier_earnings', 'courier_cash_entries', 'courier_cash_handovers', 'courier_cash_accounts'];

    /** The journal and the hand-overs it stands on: nothing but `note` is ever taken out of a row */
    private const APPEND_ONLY = ['courier_cash_entries', 'courier_cash_handovers'];

    /** When {table}_store_match fires: on insert, and when one of the columns it checks is changed */
    private const STORE_MATCH_EVENTS = [
        'courier_cash_handovers' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, shift_id, cash_movement_id',
        'courier_cash_entries' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, order_id, delivery_id, handover_id, issue_id, reverses_id',
        'courier_earnings' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, delivery_id, courier_shift_id',
    ];

    private const DECISIONS = ['mark_delivered', 'dismiss', 'cash_kept', 'cash_returned'];

    /**
     * Phase 7, wave K2 (docs/PHASE7_K2_PLAN.md 2.1): the courier's cash, their limit and their earnings.
     *
     * - courier_cash_accounts: one row per store and courier: what they owe the store (`balance`; below zero the store
     *   owes them, a cash order paid for before the pickup). Its row lock is the lock of the account.
     * - courier_cash_entries: the account's journal, numbered without a gap (`seq`). Append only: the trigger refuses every
     *   DELETE and every UPDATE but one that empties `note` (an account erasure).
     * - courier_cash_handovers: cash that changed hands (`in` from the courier, `out` to them), once per request key. Append
     *   only by the same trigger: a row is written whole (the till's cash movement before it) and never changed.
     * - courier_earnings: what a courier earned with a delivery, once per delivery.
     * - deliveries.cash_booking: where the cash of a delivered order stands: `due` (to be booked again by the job),
     *   `booked`, `review` (a person decides); null: nothing is to be booked. A delivery from before this wave stays null.
     * - which food (docs/PHASE7_K2_PLAN.md, the last section): deliveries.food_no and food_gone_at, delivery_events.food_no,
     *   courier_cash_entries.food_no and reverses_id. A row on its way from before this wave has 0, which reads as its first food.
     * - courier_sync_issues: one more decision, `cash_settled`; one open issue per delivery, reason and courier (K1: per delivery and
     *   reason), for the word of a second courier is another question.
     *
     * All four tables are a store's rows: NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key
     * ON DELETE NO ACTION, and courier_row_store_match() (K1) refuses a row that points at another store's branch, order,
     * delivery, hand-over, issue or shift (23514).
     *
     * On a live database: the tables are new and empty; `deliveries` and `delivery_events` get columns that are nullable or have a
     * constant default (no rewrite); the CHECKs of the tables that exist are added NOT VALID and validated apart (no write waits); nothing is
     * added to orders, users, pos_shifts, cash_movements, stores or courier_settings. Code from before this wave never
     * names what is new here. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('courier_cash_accounts')) {
            $this->locked(function () {
                Schema::create('courier_cash_accounts', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    // What the courier owes the store; below zero the store owes them
                    $table->decimal('balance', 12, 2)->default(0);
                    // The courier's own limit; NULL = the store's (courier_settings.cash_limit)
                    $table->decimal('cash_limit', 12, 2)->nullable();
                    // The `seq` of the account's last entry
                    $table->unsignedInteger('entries_count')->default(0);
                    $table->timestamps();

                    $table->unique(['store_id', 'courier_id']);
                    $table->index('courier_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE courier_cash_accounts ADD CONSTRAINT courier_cash_accounts_limit_check CHECK (cash_limit IS NULL OR cash_limit >= 0)');
                    DB::statement('ALTER TABLE courier_cash_accounts ADD CONSTRAINT courier_cash_accounts_entries_check CHECK (entries_count >= 0)');
                }
            });
        }

        if (!Schema::hasTable('courier_cash_handovers')) {
            $this->locked(function () {
                Schema::create('courier_cash_handovers', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->string('direction', 4);
                    $table->decimal('balance_before', 12, 2);
                    $table->decimal('counted_amount', 12, 2);
                    $table->string('source', 8);
                    $table->foreignId('received_by')->constrained('users')->noActionOnDelete();
                    $table->foreignId('shift_id')->nullable()->constrained('pos_shifts')->noActionOnDelete();
                    $table->foreignId('cash_movement_id')->nullable()->constrained()->noActionOnDelete();
                    // One key, one hand-over, whichever of the store's screens sent it (till, Mini App, Telegram)
                    $table->string('request_key', 64);
                    $table->string('note', 255)->nullable();
                    $table->timestamp('created_at');

                    $table->unique(['store_id', 'request_key']);
                    $table->index(['courier_id', 'id']);
                    $table->index('shift_id');
                    $table->index('received_by');
                    $table->index('branch_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('CREATE UNIQUE INDEX courier_cash_handovers_cash_movement_id_unique ON courier_cash_handovers (cash_movement_id) WHERE cash_movement_id IS NOT NULL');
                    // When somebody last took money from a courier (CashPages::lastReceived, on every opening of the list)
                    DB::statement("CREATE INDEX courier_cash_handovers_received_index ON courier_cash_handovers (store_id, courier_id, created_at) WHERE direction = 'in' AND source <> 'self'");
                    DB::statement("ALTER TABLE courier_cash_handovers ADD CONSTRAINT courier_cash_handovers_direction_check CHECK (direction IN ('in', 'out'))");
                    DB::statement("ALTER TABLE courier_cash_handovers ADD CONSTRAINT courier_cash_handovers_source_check CHECK (source IN ('till', 'staff', 'self'))");
                    DB::statement('ALTER TABLE courier_cash_handovers ADD CONSTRAINT courier_cash_handovers_amount_check CHECK (counted_amount > 0)');
                    // Money of the till is in a shift, as one movement of its drawer; any other money never is
                    DB::statement("ALTER TABLE courier_cash_handovers ADD CONSTRAINT courier_cash_handovers_till_check CHECK ((source = 'till') = (shift_id IS NOT NULL AND cash_movement_id IS NOT NULL) AND (shift_id IS NULL) = (cash_movement_id IS NULL))");
                    // Nobody receives their own money, but a manager who delivers (`self`: the money is with the store already)
                    DB::statement("ALTER TABLE courier_cash_handovers ADD CONSTRAINT courier_cash_handovers_self_check CHECK ((received_by <> courier_id OR source = 'self') AND (source <> 'self' OR direction = 'in'))");
                } else {
                    Schema::table('courier_cash_handovers', fn (Blueprint $table) => $table->unique('cash_movement_id'));
                }
            });
        }

        if (!Schema::hasTable('courier_cash_entries')) {
            $this->locked(function () {
                Schema::create('courier_cash_entries', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->unsignedInteger('seq');
                    $table->string('type', 16);
                    // Above zero: the courier owes more
                    $table->decimal('amount', 12, 2);
                    $table->decimal('balance_before', 12, 2);
                    $table->decimal('balance_after', 12, 2);
                    $table->foreignId('order_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('delivery_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('handover_id')->nullable()->constrained('courier_cash_handovers')->noActionOnDelete();
                    $table->foreignId('issue_id')->nullable()->constrained('courier_sync_issues')->noActionOnDelete();
                    $table->foreignId('performed_by')->nullable()->constrained('users')->noActionOnDelete();
                    // Which food of the order (deliveries.food_no)
                    $table->unsignedSmallInteger('food_no')->nullable();
                    // The line this one takes back, to the tiyin
                    $table->foreignId('reverses_id')->nullable()->constrained('courier_cash_entries')->noActionOnDelete();
                    $table->string('note', 255)->nullable();
                    $table->timestamp('created_at');

                    $table->unique(['store_id', 'courier_id', 'seq']);
                    $table->index(['courier_id', 'id']);
                    $table->index('order_id');
                    $table->index('delivery_id');
                    $table->index('issue_id');
                    $table->index('performed_by');
                    $table->index('branch_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_type_check CHECK (type IN ('collected', 'handover', 'payout', 'fee_kept', 'goods_lost', 'shortage', 'non_cash', 'adjustment'))");
                    DB::statement('ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_amount_check CHECK (amount <> 0 AND balance_after = balance_before + amount)');
                    DB::statement("ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_sign_check CHECK ((type NOT IN ('collected', 'goods_lost', 'payout') OR amount > 0) AND (type NOT IN ('handover', 'fee_kept', 'shortage', 'non_cash') OR amount < 0))");
                    DB::statement("ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_handover_check CHECK ((type IN ('handover', 'payout')) = (handover_id IS NOT NULL))");
                    DB::statement('ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_seq_check CHECK (seq >= 1)');
                    // What goes back to an order, or is charged for one, names its delivery: the unique index below counts by it
                    DB::statement("ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_reversed_check CHECK (type NOT IN ('non_cash', 'adjustment') OR order_id IS NULL OR delivery_id IS NOT NULL)");
                    DB::statement("ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_reverses_check CHECK (reverses_id IS NULL OR (type = 'adjustment' AND delivery_id IS NOT NULL AND reverses_id <> id))");
                    DB::statement("ALTER TABLE courier_cash_entries ADD CONSTRAINT courier_cash_entries_food_check CHECK (CASE WHEN food_no IS NULL THEN type <> 'goods_lost' OR delivery_id IS NULL ELSE food_no >= 1 AND delivery_id IS NOT NULL END)");
                    // A line is taken back once; what took it back may be taken back in turn, and the line holds again. So each of these is
                    // written once: a courier's cash of a delivery, its fee, the loss of one food, a courier's non-cash, and one charge by
                    // hand per order, whoever it is of (App\Domain\Courier\Cash\CashLines)
                    DB::statement('CREATE UNIQUE INDEX courier_cash_entries_reverses_id_unique ON courier_cash_entries (reverses_id) WHERE reverses_id IS NOT NULL');
                    DB::statement("CREATE UNIQUE INDEX courier_cash_entries_collected_unique ON courier_cash_entries (delivery_id, courier_id) WHERE type = 'collected'");
                    DB::statement("CREATE UNIQUE INDEX courier_cash_entries_fee_kept_unique ON courier_cash_entries (delivery_id) WHERE type = 'fee_kept'");
                    DB::statement("CREATE UNIQUE INDEX courier_cash_entries_goods_lost_unique ON courier_cash_entries (delivery_id, food_no) WHERE type = 'goods_lost'");
                    DB::statement("CREATE UNIQUE INDEX courier_cash_entries_non_cash_unique ON courier_cash_entries (delivery_id, courier_id) WHERE type = 'non_cash'");
                    DB::statement("CREATE UNIQUE INDEX courier_cash_entries_charged_unique ON courier_cash_entries (delivery_id) WHERE type = 'adjustment' AND reverses_id IS NULL AND delivery_id IS NOT NULL");
                    DB::statement('CREATE UNIQUE INDEX courier_cash_entries_handover_id_unique ON courier_cash_entries (handover_id) WHERE handover_id IS NOT NULL');
                } else {
                    Schema::table('courier_cash_entries', fn (Blueprint $table) => $table->unique('handover_id'));
                }
            });
        }

        if (!Schema::hasTable('courier_earnings')) {
            $this->locked(function () {
                Schema::create('courier_earnings', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('courier_shift_id')->nullable()->constrained()->noActionOnDelete();
                    $table->string('kind', 12);
                    $table->decimal('amount', 12, 2);
                    $table->foreignId('delivery_id')->nullable()->constrained()->noActionOnDelete();
                    // The pay rule of the moment (pay_mode, pay_amount): figures and codes only
                    $table->jsonb('rule')->default('{}');
                    // Asia/Tashkent
                    $table->date('business_date');
                    $table->timestamp('created_at');

                    $table->index(['courier_id', 'business_date']);
                    $table->index('delivery_id');
                    $table->index('courier_shift_id');
                    $table->index('store_id');
                    $table->index('branch_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE courier_earnings ADD CONSTRAINT courier_earnings_kind_check CHECK (kind IN ('delivery', 'adjustment'))");
                    DB::statement("ALTER TABLE courier_earnings ADD CONSTRAINT courier_earnings_delivery_check CHECK (kind <> 'delivery' OR (delivery_id IS NOT NULL AND amount >= 0))");
                    DB::statement("CREATE UNIQUE INDEX courier_earnings_delivery_unique ON courier_earnings (delivery_id) WHERE kind = 'delivery'");
                }
            });
        }

        if (!Schema::hasColumn('deliveries', 'cash_booking')) {
            $this->locked(fn () => Schema::table('deliveries', fn (Blueprint $table) => $table->string('cash_booking', 8)->nullable()));
        }

        if (!Schema::hasColumn('deliveries', 'food_no')) {
            $this->locked(fn () => Schema::table('deliveries', function (Blueprint $table) {
                // Which food of the order left the store last; 0: none yet
                $table->unsignedSmallInteger('food_no')->default(0);
                // When that food was written off: what leaves next is another
                $table->timestamp('food_gone_at')->nullable();
            }));
        }
        if (!Schema::hasColumn('delivery_events', 'food_no')) {
            // Which food a pickup, a return and a `delivered` were about
            $this->locked(fn () => Schema::table('delivery_events', fn (Blueprint $table) => $table->unsignedSmallInteger('food_no')->nullable()));
        }

        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('deliveries', fn (Blueprint $table) => $table->index('cash_booking', 'deliveries_cash_due_index'));

            return;
        }

        $this->check('deliveries', 'deliveries_cash_booking_check', "(cash_booking IS NULL OR cash_booking IN ('due', 'booked', 'review')) AND (cash_booking IS DISTINCT FROM 'booked' OR cash_booked_at IS NOT NULL)");
        // Under a name of its own: the old CHECK holds until this one stands
        $this->check('courier_sync_issues', 'courier_sync_issues_decisions_check', $this->decisions([...self::DECISIONS, 'cash_settled']));
        $this->locked(fn () => DB::statement('ALTER TABLE courier_sync_issues DROP CONSTRAINT IF EXISTS courier_sync_issues_decision_check'));

        // RetryCourierCashBookings: only what is due. K1's index held every delivered row for good
        ConcurrentIndex::create('deliveries_cash_due_index', 'deliveries', ['id'], "cash_booking = 'due'");
        ConcurrentIndex::drop('deliveries_cash_unbooked_index', 'deliveries');
        // Under a name of its own: K1's holds until this one stands
        ConcurrentIndex::create('courier_sync_issues_open_courier_unique', 'courier_sync_issues', ['delivery_id', 'reason', 'courier_id'], 'resolved_at IS NULL', unique: true);
        ConcurrentIndex::drop('courier_sync_issues_open_unique', 'courier_sync_issues');

        $this->storeMatch(true);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION courier_cash_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.note IS NULL THEN
                    -- An account erasure takes the staff's words out, and nothing else
                    OLD.note := NULL;
                    IF NEW IS NOT DISTINCT FROM OLD THEN
                        RETURN NEW;
                    END IF;
                END IF;
                RAISE EXCEPTION '% is append only', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END
            $$;
            SQL);

        foreach (array_reverse(self::TABLES) as $table) {
            $this->locked(function () use ($table) {
                if (isset(self::STORE_MATCH_EVENTS[$table]) && !$this->hasTrigger($table, "{$table}_store_match")) {
                    DB::statement("CREATE TRIGGER {$table}_store_match " . self::STORE_MATCH_EVENTS[$table] . " ON {$table} FOR EACH ROW EXECUTE FUNCTION courier_row_store_match()");
                }
                if (in_array($table, self::APPEND_ONLY, true) && !$this->hasTrigger($table, "{$table}_append_only")) {
                    DB::statement("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION courier_cash_append_only()");
                }
                if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = '{$table}'::regclass AND polname = 'tenant')")) {
                    DB::statement("CREATE POLICY tenant ON {$table} USING (" . self::POLICY . ')');
                }
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            });
        }
    }

    /**
     * Refused, before anything is changed, once the wave holds money: an entry of an account, an issue decided with `cash_settled`
     * (which the CHECK of K1 does not know), what a courier earned, a delivery whose cash is still to be booked or decided about, a
     * courier's own limit, two couriers' open issues where K1 has room for one. None of it is thrown away or rewritten here.
     */
    public function down(): void
    {
        $this->refuseToLoseMoney();

        $pgsql = DB::getDriverName() === 'pgsql';
        if ($pgsql) {
            $this->check('courier_sync_issues', 'courier_sync_issues_decision_check', $this->decisions(self::DECISIONS));
            $this->locked(fn () => DB::statement('ALTER TABLE courier_sync_issues DROP CONSTRAINT IF EXISTS courier_sync_issues_decisions_check'));
            ConcurrentIndex::create('deliveries_cash_unbooked_index', 'deliveries', ['id'], "state = 'delivered' AND cash_booked_at IS NULL");
        }
        ConcurrentIndex::drop('deliveries_cash_due_index', 'deliveries');
        if ($pgsql) {
            ConcurrentIndex::create('courier_sync_issues_open_unique', 'courier_sync_issues', ['delivery_id', 'reason'], 'resolved_at IS NULL', unique: true);
            ConcurrentIndex::drop('courier_sync_issues_open_courier_unique', 'courier_sync_issues');
        }

        foreach (self::TABLES as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
        if ($pgsql) {
            DB::unprepared('DROP FUNCTION IF EXISTS courier_cash_append_only();');
            $this->storeMatch(false);
        }
        foreach (['deliveries' => ['cash_booking', 'food_no', 'food_gone_at'], 'delivery_events' => ['food_no']] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    // Its CHECK goes with it
                    $this->locked(fn () => Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column)));
                }
            }
        }
    }

    /** A second down() after one that stopped halfway finds the tables gone, and goes on. */
    private function refuseToLoseMoney(): void
    {
        $settled = DB::table('courier_sync_issues')->where('decision', 'cash_settled')->count();
        $entries = Schema::hasTable('courier_cash_entries') ? DB::table('courier_cash_entries')->count() : 0;
        $earnings = Schema::hasTable('courier_earnings') ? DB::table('courier_earnings')->count() : 0;
        $limits = Schema::hasTable('courier_cash_accounts') ? DB::table('courier_cash_accounts')->whereNotNull('cash_limit')->count() : 0;
        $open = Schema::hasColumn('deliveries', 'cash_booking') ? DB::table('deliveries')->whereIn('cash_booking', ['due', 'review'])->count() : 0;
        $issues = DB::query()->fromSub(DB::table('courier_sync_issues')->whereNull('resolved_at')->groupBy('delivery_id', 'reason')->havingRaw('count(*) > 1')->select('delivery_id'), 'twice')->count();
        if ($settled + $entries + $earnings + $limits + $open + $issues > 0) {
            throw new RuntimeException("Wave K2 is not rolled back: courier_cash_entries has {$entries} row(s) and {$settled} issue(s) were decided with cash_settled; "
                . "courier_earnings has {$earnings} row(s); there are {$open} delivery(s) whose cash is to be booked or decided about, {$limits} courier(s) with a limit of their own and {$issues} delivery(s) with open issues of two couriers. "
                . 'That is money between couriers and stores. Nothing was changed; go forward with a new migration (docs/OPERATIONS.md).');
        }
    }

    /**
     * @param  list<string>  $values
     */
    private function decisions(array $values): string
    {
        return "decision IS NULL OR decision IN ('" . implode("', '", $values) . "')";
    }

    /** A CHECK of a table that has rows: added without reading them, then validated while writes go on. */
    private function check(string $table, string $name, string $condition): void
    {
        $valid = DB::table('pg_constraint')->whereRaw("conrelid = '{$table}'::regclass")->where('conname', $name)->value('convalidated');
        if ($valid === null) {
            $this->locked(fn () => DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition}) NOT VALID"));
        }
        if ($valid !== true) {
            $this->locked(fn () => DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}"));
        }
    }

    /**
     * courier_row_store_match() of K1; with $k2 the tables of this wave too (`down()` puts K1's back). No table lock: the
     * function only.
     */
    private function storeMatch(bool $k2): void
    {
        $branch = $k2 ? ", 'courier_cash_handovers', 'courier_cash_entries', 'courier_earnings'" : '';
        $delivery = $k2 ? ", 'courier_cash_entries', 'courier_earnings'" : '';
        $more = $k2 ? <<<'SQL'
                IF TG_TABLE_NAME = 'courier_cash_entries' THEN
                    IF NEW.order_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.id = NEW.order_id AND o.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: order % is not an order of store %', TG_TABLE_NAME, NEW.order_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.handover_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM courier_cash_handovers h WHERE h.id = NEW.handover_id AND h.store_id = NEW.store_id AND h.courier_id = NEW.courier_id) THEN
                        RAISE EXCEPTION '%: hand-over % is not one of courier % in store %', TG_TABLE_NAME, NEW.handover_id, NEW.courier_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.issue_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM courier_sync_issues i WHERE i.id = NEW.issue_id AND i.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: issue % is not an issue of store %', TG_TABLE_NAME, NEW.issue_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.reverses_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM courier_cash_entries e WHERE e.id = NEW.reverses_id AND e.store_id = NEW.store_id
                        AND e.courier_id = NEW.courier_id AND e.delivery_id = NEW.delivery_id AND e.amount = -NEW.amount) THEN
                        RAISE EXCEPTION '%: line % is not one of this courier and delivery, or not the same sum', TG_TABLE_NAME, NEW.reverses_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME = 'courier_cash_handovers' THEN
                    IF NEW.shift_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM pos_shifts s WHERE s.id = NEW.shift_id AND s.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: shift % is not a shift of store %', TG_TABLE_NAME, NEW.shift_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.cash_movement_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM cash_movements m WHERE m.id = NEW.cash_movement_id AND m.shift_id = NEW.shift_id) THEN
                        RAISE EXCEPTION '%: cash movement % is not one of shift %', TG_TABLE_NAME, NEW.cash_movement_id, NEW.shift_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME = 'courier_earnings' THEN
                    IF NEW.courier_shift_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM courier_shifts s WHERE s.id = NEW.courier_shift_id AND s.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: shift % is not a courier shift of store %', TG_TABLE_NAME, NEW.courier_shift_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
            SQL : '';

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION courier_row_store_match() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                -- Nested: PL/pgSQL plans a whole condition at once, and NEW has these fields on some of the tables only
                IF TG_TABLE_NAME IN ('courier_shifts', 'deliveries', 'courier_sync_issues'{$branch}) THEN
                    IF NEW.branch_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM branches b WHERE b.id = NEW.branch_id AND b.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: branch % is not a branch of store %', TG_TABLE_NAME, NEW.branch_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME IN ('deliveries', 'telegram_order_messages') THEN
                    IF NOT EXISTS (SELECT 1 FROM orders o WHERE o.id = NEW.order_id AND o.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: order % is not an order of store %', TG_TABLE_NAME, NEW.order_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME IN ('delivery_events', 'delivery_declines', 'courier_ops', 'courier_sync_issues'{$delivery}) THEN
                    IF NEW.delivery_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM deliveries d WHERE d.id = NEW.delivery_id AND d.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: delivery % is not a delivery of store %', TG_TABLE_NAME, NEW.delivery_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
            {$more}
                RETURN NEW;
            END
            \$\$;
            SQL);
    }

    private function hasTrigger(string $table, string $name): bool
    {
        return (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = '{$table}'::regclass AND tgname = ? AND NOT tgisinternal)", [$name]);
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS per step, then it fails the migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $retryUntil = null;
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                $retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if ($e->getCode() !== '55P03' || microtime(true) >= $retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
