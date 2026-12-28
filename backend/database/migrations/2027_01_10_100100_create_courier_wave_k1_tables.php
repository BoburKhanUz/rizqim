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
    private const TABLES = [
        'telegram_order_messages', 'courier_sync_issues', 'courier_ops', 'delivery_declines', 'delivery_events', 'deliveries',
        'courier_shifts', 'courier_settings',
    ];

    /** When {table}_store_match fires: on insert, and when one of the columns it checks is changed */
    private const STORE_MATCH_EVENTS = [
        'courier_shifts' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id',
        'deliveries' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, order_id',
        'delivery_events' => 'BEFORE INSERT OR UPDATE OF store_id, delivery_id',
        'delivery_declines' => 'BEFORE INSERT OR UPDATE OF store_id, delivery_id',
        'courier_ops' => 'BEFORE INSERT OR UPDATE OF store_id, delivery_id',
        'courier_sync_issues' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, delivery_id',
        'telegram_order_messages' => 'BEFORE INSERT OR UPDATE OF store_id, order_id',
    ];

    /**
     * Phase 7, wave K1 (docs/PHASE7_PLAN.md section 6): the courier app's shifts and deliveries.
     *
     * - courier_settings: one row per store that changed a setting; a store without a row reads the column defaults
     *   (the same figures as config/courier.php `settings`).
     * - courier_shifts: a courier's shift; one open shift per courier (partial unique index).
     * - deliveries: one row per order, reused when the order is assigned again after a release. `state` is the
     *   delivery's own state machine (5.2); orders.status does not change its vocabulary.
     * - delivery_events: the journal of a delivery (no code, no coordinate in `payload`), 180 days.
     * - delivery_declines: who declined which delivery (or let its offer expire: `no_answer`), one row each with the
     *   last reason and a count; 180 days.
     * - courier_ops: the op_id registry of POST /courier/sync (applied, duplicate or rejected; a `retry` is never
     *   stored), 30 days.
     * - courier_sync_issues: what the staff must decide about (a queued action that came too late, a cancelled order
     *   that was delivered, an unpaid online order).
     * - telegram_order_messages: the Telegram messages that carry an order's customer data to a courier, so that they
     *   can be edited when the order ends; 30 days.
     *
     * All eight are a store's rows: NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key
     * ON DELETE NO ACTION. courier_row_store_match() refuses a row whose branch, order or delivery is another
     * store's (SQLSTATE 23514): the policy looks at store_id only, and a foreign-key check passes for any store's
     * parent.
     *
     * New, empty tables. No column and no index is added to orders, users, branches or devices; the foreign keys
     * into them take a brief SHARE ROW EXCLUSIVE lock on the parent (nothing to validate: the child is empty), waited
     * for at most half of deadlock_timeout and tried again, as 2026_12_25_100000 does. Can be run again: a step
     * already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('courier_settings')) {
            $this->locked(function () {
                Schema::create('courier_settings', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->unique()->constrained()->noActionOnDelete();
                    $table->string('offer_mode', 8)->default('offer');
                    $table->unsignedSmallInteger('offer_timeout_s')->default(180);
                    $table->boolean('decline_enabled')->default(true);
                    $table->string('confirmation', 8)->default('none');
                    $table->boolean('pickup_requires_ready')->default(false);
                    $table->unsignedSmallInteger('max_active')->default(3);
                    $table->unsignedSmallInteger('fail_wait_s')->default(600);
                    $table->unsignedSmallInteger('fail_return_after_s')->default(1200);
                    $table->unsignedSmallInteger('arrival_radius_m')->default(150);
                    $table->boolean('tracking_required')->default(true);
                    $table->boolean('track_idle')->default(false);
                    $table->string('end_shift_with_cash', 8)->default('warn');
                    $table->string('pay_mode', 16)->default('none');
                    $table->decimal('pay_amount', 12, 2)->default(0);
                    $table->decimal('cash_limit', 12, 2)->default(0);
                    $table->timestamps();
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE courier_settings ADD CONSTRAINT courier_settings_offer_mode_check CHECK (offer_mode IN ('assign', 'offer'))");
                    DB::statement("ALTER TABLE courier_settings ADD CONSTRAINT courier_settings_confirmation_check CHECK (confirmation IN ('none', 'code'))");
                    DB::statement("ALTER TABLE courier_settings ADD CONSTRAINT courier_settings_end_shift_with_cash_check CHECK (end_shift_with_cash IN ('warn', 'block'))");
                    DB::statement("ALTER TABLE courier_settings ADD CONSTRAINT courier_settings_pay_mode_check CHECK (pay_mode IN ('none', 'per_delivery', 'delivery_fee'))");
                    DB::statement('ALTER TABLE courier_settings ADD CONSTRAINT courier_settings_ranges_check CHECK (offer_timeout_s BETWEEN 60 AND 900 AND max_active BETWEEN 1 AND 10'
                        . ' AND fail_wait_s BETWEEN 300 AND 1200 AND fail_return_after_s BETWEEN 300 AND 3600 AND arrival_radius_m BETWEEN 50 AND 1000 AND pay_amount >= 0 AND cash_limit >= 0)');
                }
            });
        }

        if (!Schema::hasTable('courier_shifts')) {
            $this->locked(function () {
                Schema::create('courier_shifts', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('device_id')->nullable()->constrained()->noActionOnDelete();
                    $table->timestamp('started_at');
                    $table->timestamp('ended_at')->nullable();
                    $table->string('end_reason', 12)->nullable();
                    $table->boolean('needs_reassign')->default(false);
                    $table->unsignedInteger('deliveries_count')->default(0);
                    $table->decimal('cash_collected', 12, 2)->default(0);
                    $table->decimal('earnings', 12, 2)->default(0);
                    $table->timestamps();

                    $table->index(['store_id', 'ended_at']);
                    $table->index('branch_id');
                    $table->index('device_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE courier_shifts ADD CONSTRAINT courier_shifts_end_reason_check CHECK (end_reason IS NULL OR end_reason IN ('manual', 'forced', 'stale', 'max', 'signed_out'))");
                    DB::statement('ALTER TABLE courier_shifts ADD CONSTRAINT courier_shifts_ended_check CHECK ((ended_at IS NULL) = (end_reason IS NULL))');
                    // One open shift per courier; also the courier's shift history (courier_id leads)
                    DB::statement('CREATE UNIQUE INDEX courier_shifts_open_unique ON courier_shifts (courier_id) WHERE ended_at IS NULL');
                    DB::statement('CREATE INDEX courier_shifts_courier_id_index ON courier_shifts (courier_id, id)');
                } else {
                    Schema::table('courier_shifts', fn (Blueprint $table) => $table->index(['courier_id', 'id']));
                }
            });
        }

        if (!Schema::hasTable('deliveries')) {
            $this->locked(function () {
                Schema::create('deliveries', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('order_id')->unique()->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('courier_kind', 8)->default('own');
                    $table->string('state', 16);
                    $table->timestamp('offer_expires_at')->nullable();
                    $table->unsignedSmallInteger('offers_count')->default(0);
                    // Who chose the courier by hand; NULL = chosen automatically (the dispatcher's own offer, or a move
                    // whose courier DeliveryMove::courierAutoPicked says was picked for it). A decline of a hand-made
                    // assignment releases the order at once; only an automatic one is passed on (5.2)
                    $table->foreignId('assigned_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->unsignedInteger('sequence')->default(0);
                    // Written at each assignment (offer or direct), cleared at release: `times.assigned_at`
                    $table->timestamp('assigned_at')->nullable();
                    $table->timestamp('accepted_at')->nullable();
                    $table->timestamp('picked_up_at')->nullable();
                    $table->timestamp('arrived_at')->nullable();
                    $table->timestamp('failed_at')->nullable();
                    $table->timestamp('completed_at')->nullable();
                    $table->timestamp('returned_at')->nullable();
                    // When the delivery became final (delivered or canceled), else NULL: the two-hour privacy, the
                    // history's days and the 30-day clearing of the coordinates read it
                    $table->timestamp('ended_at')->nullable();
                    // Reassigned on the way and not confirmed by the new courier yet: until then the food (and
                    // cash_held_by) stays with the former courier
                    $table->boolean('handover_pending')->default(false);
                    $table->boolean('return_pending')->default(false);
                    $table->decimal('cash_to_collect', 12, 2)->default(0);
                    $table->timestamp('cash_booked_at')->nullable();
                    // Who holds the food, from the pickup until it is handed over or taken back, written also when
                    // the amount is 0 (a prepaid order): during a hand-over on the way it is the former courier
                    $table->foreignId('cash_held_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->decimal('cash_held_amount', 12, 2)->nullable();
                    $table->string('pay_mode', 16)->nullable();
                    $table->string('confirm_mode', 8)->default('none');
                    $table->string('confirm_result', 16)->nullable();
                    $table->unsignedSmallInteger('code_attempts')->default(0);
                    $table->boolean('disputed')->default(false);
                    $table->boolean('unpaid_online')->default(false);
                    // The two points kept of a courier (section 6): where they arrived and where they handed over
                    // (or failed). Cleared after 30 days; the distance stays
                    $table->decimal('arrived_lat', 10, 7)->nullable();
                    $table->decimal('arrived_lng', 10, 7)->nullable();
                    // Metres from the address when the courier said "I am there", and whether they confirmed it
                    // from further than the store's arrival_radius_m (`far` of the arrived op). Both stay after the
                    // coordinates are cleared; dropoff_distance_m is the same for the done point
                    $table->unsignedInteger('arrived_distance_m')->nullable();
                    $table->boolean('arrived_far')->default(false);
                    $table->decimal('done_lat', 10, 7)->nullable();
                    $table->decimal('done_lng', 10, 7)->nullable();
                    $table->unsignedInteger('done_accuracy_m')->nullable();
                    $table->unsignedInteger('dropoff_distance_m')->nullable();
                    $table->string('fail_reason', 16)->nullable();
                    $table->string('fail_note', 255)->nullable();
                    $table->decimal('earning_amount', 12, 2)->nullable();
                    $table->unsignedInteger('version')->default(1);
                    $table->timestamps();

                    $table->index(['courier_id', 'state']);
                    // A courier's history: final deliveries by the day they ended
                    $table->index(['courier_id', 'ended_at']);
                    $table->index(['store_id', 'branch_id', 'state']);
                    $table->index('branch_id');
                    $table->index('assigned_by');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_state_check CHECK (state IN ('offered', 'accepted', 'picked_up', 'at_customer', 'failed', 'delivered', 'canceled', 'released'))");
                    // `fleet` is 7B's (RIZQIM's own couriers): the value is reserved here, nothing writes it yet
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_courier_kind_check CHECK (courier_kind IN ('own', 'fleet'))");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_confirm_mode_check CHECK (confirm_mode IN ('none', 'code'))");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_confirm_result_check CHECK (confirm_result IS NULL OR confirm_result IN ('none', 'code_ok', 'code_mismatch', 'override'))");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_pay_mode_check CHECK (pay_mode IS NULL OR pay_mode IN ('none', 'per_delivery', 'delivery_fee'))");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_fail_reason_check CHECK (fail_reason IS NULL OR fail_reason IN ('absent', 'refused', 'wrong_address'))");
                    // 5.4: who holds the goods and for how much are written and cleared together
                    DB::statement('ALTER TABLE deliveries ADD CONSTRAINT deliveries_cash_held_check CHECK ((cash_held_by IS NULL) = (cash_held_amount IS NULL))');
                    DB::statement('ALTER TABLE deliveries ADD CONSTRAINT deliveries_amounts_check CHECK (cash_to_collect >= 0 AND (cash_held_amount IS NULL OR cash_held_amount >= 0) AND (earning_amount IS NULL OR earning_amount >= 0))');
                    // The row cannot contradict its state (5.2). Cancelled may have no courier (cancelled while released)
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_courier_check CHECK (state IN ('released', 'canceled') OR courier_id IS NOT NULL)");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_released_check CHECK (state <> 'released' OR courier_id IS NULL)");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_offered_check CHECK (state <> 'offered' OR offer_expires_at IS NOT NULL)");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_delivered_check CHECK (state <> 'delivered' OR completed_at IS NOT NULL)");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_failed_check CHECK (state <> 'failed' OR (fail_reason IS NOT NULL AND failed_at IS NOT NULL))");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_return_pending_check CHECK (NOT return_pending OR state = 'canceled')");
                    DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_ended_check CHECK ((state IN ('delivered', 'canceled')) = (ended_at IS NOT NULL))");
                    // The 30-day clearing of the two points (retention.coordinates_days)
                    DB::statement('CREATE INDEX deliveries_coordinates_index ON deliveries (ended_at) WHERE done_lat IS NOT NULL OR arrived_lat IS NOT NULL');
                    // K2 RetryCourierCashBookings: delivered and the money not booked yet
                    DB::statement("CREATE INDEX deliveries_cash_unbooked_index ON deliveries (id) WHERE state = 'delivered' AND cash_booked_at IS NULL");
                    // The offers ExpireDeliveryOffers looks for every minute
                    DB::statement("CREATE INDEX deliveries_offer_expires_at_index ON deliveries (offer_expires_at) WHERE state = 'offered'");
                    // H of 5.4: the goods a courier holds
                    DB::statement('CREATE INDEX deliveries_cash_held_by_index ON deliveries (cash_held_by) WHERE cash_held_by IS NOT NULL');
                } else {
                    Schema::table('deliveries', function (Blueprint $table) {
                        $table->index('offer_expires_at');
                        $table->index('cash_held_by');
                    });
                }
            });
        }

        if (!Schema::hasTable('delivery_events')) {
            $this->locked(function () {
                Schema::create('delivery_events', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('delivery_id')->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->nullable()->constrained('users')->noActionOnDelete();
                    $table->foreignId('actor_id')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('type', 24);
                    $table->string('source', 12);
                    $table->timestamp('occurred_at');
                    $table->timestamp('received_at');
                    $table->uuid('op_id')->nullable();
                    // Never a confirmation code, a coordinate, a phone or an address
                    $table->jsonb('payload')->default('{}');

                    $table->index(['delivery_id', 'id']);
                    $table->index('store_id');
                    $table->index('courier_id');
                    $table->index('actor_id');
                    // The 180-day prune
                    $table->index('received_at');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE delivery_events ADD CONSTRAINT delivery_events_source_check CHECK (source IN ('app', 'legacy', 'dispatch', 'system'))");
                    // One journal row per applied op of POST /courier/sync: the row of the op itself. The rows of the
                    // steps an op fills in (a `delivered` from `accepted` writes picked_up too) carry op_id NULL
                    DB::statement('CREATE UNIQUE INDEX delivery_events_store_id_op_id_unique ON delivery_events (store_id, op_id) WHERE op_id IS NOT NULL');
                } else {
                    Schema::table('delivery_events', fn (Blueprint $table) => $table->unique(['store_id', 'op_id']));
                }
            });
        }

        if (!Schema::hasTable('delivery_declines')) {
            $this->locked(function () {
                Schema::create('delivery_declines', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('delivery_id')->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->string('reason', 24);
                    $table->string('note', 255)->nullable();
                    // One row per courier and delivery, written as an upsert (DeliveryDecline::record): the last
                    // reason, note and time, and how many times
                    $table->unsignedSmallInteger('count')->default(1);
                    $table->timestamp('created_at');
                    $table->timestamp('declined_at');

                    $table->unique(['delivery_id', 'courier_id']);
                    $table->index('store_id');
                    $table->index('courier_id');
                    // The 180-day prune
                    $table->index('declined_at');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE delivery_declines ADD CONSTRAINT delivery_declines_reason_check CHECK (reason IN ('too_far', 'too_many_orders', 'vehicle_problem', 'personal', 'other', 'no_answer'))");
                    DB::statement('ALTER TABLE delivery_declines ADD CONSTRAINT delivery_declines_count_check CHECK (count >= 1)');
                }
            });
        }

        if (!Schema::hasTable('courier_ops')) {
            $this->locked(function () {
                Schema::create('courier_ops', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->uuid('op_id');
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('device_id')->nullable()->constrained()->noActionOnDelete();
                    $table->unsignedBigInteger('seq');
                    $table->string('type', 16);
                    $table->foreignId('delivery_id')->nullable()->constrained()->noActionOnDelete();
                    $table->string('status', 12);
                    $table->string('reason', 32)->nullable();
                    // The `data` of the stored result (wait_s, attempts_left, due), so that the same op_id sent again
                    // answers the same. Never a confirmation code, a coordinate, a phone or an address
                    $table->jsonb('result_data')->nullable();
                    $table->timestamp('occurred_at');
                    $table->timestamp('received_at');

                    $table->unique(['store_id', 'op_id']);
                    $table->index(['courier_id', 'id']);
                    $table->index('device_id');
                    $table->index('delivery_id');
                    // The 30-day prune
                    $table->index('received_at');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE courier_ops ADD CONSTRAINT courier_ops_type_check CHECK (type IN ('picked_up', 'arrived', 'delivered', 'failed', 'returned'))");
                    // A `retry` answer is never stored: the app sends the same op_id again
                    DB::statement("ALTER TABLE courier_ops ADD CONSTRAINT courier_ops_status_check CHECK (status IN ('applied', 'duplicate', 'rejected'))");
                    DB::statement("ALTER TABLE courier_ops ADD CONSTRAINT courier_ops_reason_check CHECK ((status = 'rejected') = (reason IS NOT NULL))");
                }
            });
        }

        if (!Schema::hasTable('courier_sync_issues')) {
            $this->locked(function () {
                Schema::create('courier_sync_issues', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('delivery_id')->nullable()->constrained()->noActionOnDelete();
                    $table->uuid('op_id')->nullable();
                    $table->string('type', 16);
                    $table->string('reason', 32);
                    // Never a confirmation code
                    $table->jsonb('payload')->default('{}');
                    $table->foreignId('resolved_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('resolved_at')->nullable();
                    $table->string('decision', 16)->nullable();
                    $table->timestamps();

                    $table->index(['store_id', 'resolved_at']);
                    $table->index('branch_id');
                    $table->index('courier_id');
                    $table->index('delivery_id');
                    $table->index('resolved_by');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE courier_sync_issues ADD CONSTRAINT courier_sync_issues_type_check CHECK (type IN ('picked_up', 'arrived', 'delivered', 'failed', 'returned'))");
                    DB::statement("ALTER TABLE courier_sync_issues ADD CONSTRAINT courier_sync_issues_decision_check CHECK (decision IS NULL OR decision IN ('mark_delivered', 'dismiss', 'cash_kept', 'cash_returned'))");
                    DB::statement('ALTER TABLE courier_sync_issues ADD CONSTRAINT courier_sync_issues_resolved_check CHECK ((resolved_at IS NULL) = (decision IS NULL))');
                    // One open issue per delivery and reason: a second op with the same outcome joins it (the writer
                    // updates the open row: its type and op_id become the later op's)
                    DB::statement('CREATE UNIQUE INDEX courier_sync_issues_open_unique ON courier_sync_issues (delivery_id, reason) WHERE resolved_at IS NULL');
                }
            });
        }

        if (!Schema::hasTable('telegram_order_messages')) {
            $this->locked(function () {
                Schema::create('telegram_order_messages', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('order_id')->constrained()->noActionOnDelete();
                    $table->foreignId('user_id')->constrained()->noActionOnDelete();
                    $table->bigInteger('chat_id');
                    $table->bigInteger('message_id');
                    $table->string('kind', 16);
                    $table->timestamp('created_at');

                    $table->unique(['chat_id', 'message_id']);
                    $table->index(['order_id', 'user_id']);
                    $table->index('store_id');
                    $table->index('user_id');
                    // The 30-day prune
                    $table->index('created_at');
                });
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // No table lock: the function only
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION courier_row_store_match() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                -- Nested: PL/pgSQL plans a whole condition at once, and NEW has these fields on some of the tables only
                IF TG_TABLE_NAME IN ('courier_shifts', 'deliveries', 'courier_sync_issues') THEN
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
                IF TG_TABLE_NAME IN ('delivery_events', 'delivery_declines', 'courier_ops', 'courier_sync_issues') THEN
                    IF NEW.delivery_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM deliveries d WHERE d.id = NEW.delivery_id AND d.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: delivery % is not a delivery of store %', TG_TABLE_NAME, NEW.delivery_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);

        foreach (array_reverse(self::TABLES) as $table) {
            $this->locked(function () use ($table) {
                if (isset(self::STORE_MATCH_EVENTS[$table]) && !$this->hasTrigger($table, "{$table}_store_match")) {
                    DB::statement("CREATE TRIGGER {$table}_store_match " . self::STORE_MATCH_EVENTS[$table] . " ON {$table} FOR EACH ROW EXECUTE FUNCTION courier_row_store_match()");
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
            DB::unprepared('DROP FUNCTION IF EXISTS courier_row_store_match();');
        }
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
