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
    private const TABLES = ['order_alert_subscriptions', 'order_alert_deliveries', 'order_alerts'];

    /** When {table}_store_match fires: on insert, and when one of the columns it checks is changed */
    private const STORE_MATCH_EVENTS = [
        'order_alerts' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, order_id',
        'order_alert_deliveries' => 'BEFORE INSERT OR UPDATE OF store_id, alert_id',
        'order_alert_subscriptions' => 'BEFORE INSERT OR UPDATE OF store_id, branch_id, user_id',
    ];

    /**
     * Phase 8, wave H0 (docs/PHASE8_PLAN.md 4.3, 4.4, 6.1): the alarm of a new marketplace order on the staff's phones.
     *
     * - order_alerts: at most one row per order, its state machine (4.3) and the escalation's place in time. The id is
     *   the `alert_id` of the pushes: a sequence, never given out twice. 180 days.
     * - order_alert_deliveries: one row per ring handed to a phone, per reminder in Telegram and per SMS, with what the
     *   phone reported back (4.7). Never a phone number: an SMS names the user, or the number of the store's extra
     *   phone. The row of a push with `seq` 0 is no ring: it is the mark "this phone muted this alert" (a phone may
     *   mute before its first ring, e.g. from the open app). 30 days.
     * - order_alert_subscriptions: what a person changed about who rings; no row: the default of their role. The row
     *   without a branch also holds "not at work" (away_until).
     *
     * All three are a store's rows: NOT NULL store_id, under the policy `tenant` (TenantRls::TABLES), every key ON
     * DELETE NO ACTION. partner_row_store_match() refuses a row whose branch, order, alert or subscriber is another
     * store's (SQLSTATE 23514): the policy looks at store_id only, and a foreign-key check passes for any store's
     * parent. Not checked on purpose: the user and the device of a delivery (5.3: the phone of the same person's
     * account in another store rings too) and `acked_by` (a listener that closes an alert must never fail an order).
     *
     * New, empty tables. No column and no index is added to orders, users or branches; the foreign keys into them take
     * a brief SHARE ROW EXCLUSIVE lock on the parent (nothing to validate: the child is empty), waited for at most half
     * of deadlock_timeout and tried again, as 2027_01_10_100100 does. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('order_alerts')) {
            $this->locked(function () {
                Schema::create('order_alerts', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('order_id')->unique()->constrained()->noActionOnDelete();
                    $table->string('kind', 8);
                    $table->string('state', 8);
                    $table->timestamp('started_at');
                    // The planned first ring of the phones: started_at, or later when the till goes first (4.6)
                    $table->timestamp('phone_ring_at');
                    $table->timestamp('ring_until');
                    $table->timestamp('next_ring_at')->nullable();
                    $table->unsignedSmallInteger('tier')->default(0);
                    // Also the `seq` of the last ring: grows for the whole life of the alert, the same for every phone
                    $table->unsignedInteger('rings_sent')->default(0);
                    $table->timestamp('acked_at')->nullable();
                    // null with acked_at: the system
                    $table->foreignId('acked_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('ack_via', 16)->nullable();
                    $table->string('ack_reason', 8)->nullable();
                    // When it left `ringing`, whatever the state it went to
                    $table->timestamp('closed_at')->nullable();
                    $table->unsignedInteger('version')->default(1);
                    $table->timestamps();

                    $table->index(['store_id', 'branch_id', 'state']);
                    $table->index('branch_id');
                    $table->index('acked_by');
                    // The 180-day prune
                    $table->index('created_at');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_kind_check CHECK (kind IN ('accept', 'seen'))");
                    DB::statement("ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_state_check CHECK (state IN ('ringing', 'acked', 'void', 'expired'))");
                    DB::statement("ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_ack_via_check CHECK (ack_via IS NULL OR ack_via IN ('partner_app', 'pos', 'web', 'miniapp', 'telegram', 'system', 'unknown'))");
                    DB::statement("ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_ack_reason_check CHECK (ack_reason IS NULL OR ack_reason IN ('accepted', 'rejected', 'seen'))");
                    // Rings and has a next ring, or is closed and has the moment it closed: nothing in between
                    DB::statement("ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_ringing_check CHECK ((state = 'ringing') = (next_ring_at IS NOT NULL) AND (state = 'ringing') = (closed_at IS NULL))");
                    // Who answered, when, how and what are one fact; only an answered or an expired alert (a late
                    // answer) has it
                    DB::statement('ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_acked_check CHECK ((acked_at IS NULL) = (ack_via IS NULL) AND (acked_at IS NULL) = (ack_reason IS NULL)'
                        . " AND (acked_by IS NULL OR acked_at IS NOT NULL) AND (state <> 'acked' OR acked_at IS NOT NULL) AND (state NOT IN ('ringing', 'void') OR acked_at IS NULL))");
                    // "Seen" is the answer to a paid order only, "accepted" to one that waited for a decision only
                    DB::statement("ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_kind_reason_check CHECK (ack_reason IS NULL OR ack_reason = 'rejected' OR (ack_reason = 'seen') = (kind = 'seen'))");
                    DB::statement('ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_times_check CHECK (phone_ring_at >= started_at AND ring_until > started_at'
                        . ' AND (acked_at IS NULL OR acked_at >= started_at) AND (closed_at IS NULL OR closed_at >= started_at))');
                    DB::statement('ALTER TABLE order_alerts ADD CONSTRAINT order_alerts_ranges_check CHECK (tier BETWEEN 0 AND 4 AND rings_sent >= 0 AND version >= 1)');
                    // alerts:sweep, every minute
                    DB::statement("CREATE INDEX order_alerts_next_ring_at_index ON order_alerts (next_ring_at) WHERE state = 'ringing'");
                    // The centre's list: paid orders nobody has seen (UnseenPaidOrdersSource)
                    DB::statement("CREATE INDEX order_alerts_unseen_index ON order_alerts (started_at) WHERE kind = 'seen' AND acked_at IS NULL AND state IN ('ringing', 'expired')");
                } else {
                    Schema::table('order_alerts', fn (Blueprint $table) => $table->index(['state', 'next_ring_at']));
                }
            });
        }

        if (!Schema::hasTable('order_alert_deliveries')) {
            $this->locked(function () {
                Schema::create('order_alert_deliveries', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('alert_id')->constrained('order_alerts')->noActionOnDelete();
                    // null: the store's Telegram group, or an SMS to one of the store's extra phones
                    $table->foreignId('user_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('device_id')->nullable()->constrained()->noActionOnDelete();
                    $table->string('channel', 8);
                    $table->unsignedSmallInteger('tier');
                    // Push: the ring's number, 0 the mute mark. null for Telegram and SMS
                    $table->unsignedBigInteger('seq')->nullable();
                    // SMS: which of the store's extra phones (1, 2); never the number itself
                    $table->unsignedSmallInteger('extra_phone_no')->nullable();
                    // Milliseconds: the delay of a ring is received_at - sent_at
                    $table->timestamp('sent_at', 3)->nullable();
                    // OrderAlertDeliveryStatus; null until the provider answered. `dropped`: never sent (answered or
                    // too late by then, or over a cap): the only row besides the mute mark without sent_at
                    $table->string('provider_status', 16)->nullable();
                    $table->timestamp('received_at', 3)->nullable();
                    // `phone`: the phone's own wall clock, not to be used for a delay
                    $table->string('received_clock', 12)->nullable();
                    $table->boolean('shown')->nullable();
                    $table->string('priority_delivered', 8)->nullable();
                    $table->boolean('dnd')->nullable();
                    $table->timestamp('muted_at')->nullable();
                    $table->timestamp('created_at');

                    // Telegram and SMS rows have no device: PostgreSQL keeps nulls apart, they have a key of their own
                    $table->unique(['alert_id', 'device_id', 'seq']);
                    $table->index('store_id');
                    $table->index('user_id');
                    $table->index('device_id');
                    // The 30-day prune
                    $table->index('created_at');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_channel_check CHECK (channel IN ('push', 'telegram', 'sms'))");
                    DB::statement("ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_provider_status_check CHECK (provider_status IS NULL OR provider_status IN ('sent', 'disabled', 'invalid_token', 'retry', 'failed', 'dropped'))");
                    DB::statement("ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_received_clock_check CHECK (received_clock IS NULL OR received_clock IN ('corrected', 'phone'))");
                    DB::statement("ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_priority_check CHECK (priority_delivered IS NULL OR priority_delivered IN ('high', 'normal', 'unknown'))");
                    // Who it went to: a push to a person's phone, a reminder to a person or the store's group, an SMS to
                    // a person or to an extra phone
                    DB::statement("ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_recipient_check CHECK (CASE channel"
                        . " WHEN 'push' THEN device_id IS NOT NULL AND user_id IS NOT NULL AND seq IS NOT NULL AND extra_phone_no IS NULL"
                        . " WHEN 'sms' THEN device_id IS NULL AND seq IS NULL AND (user_id IS NULL) <> (extra_phone_no IS NULL)"
                        . ' ELSE device_id IS NULL AND seq IS NULL AND extra_phone_no IS NULL END)');
                    // The mute mark (seq 0) and what was dropped were never sent; everything else was, and is not muted
                    // afterwards
                    DB::statement('ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_mute_check CHECK (COALESCE(seq = 0, false) = (muted_at IS NOT NULL) AND (muted_at IS NOT NULL OR COALESCE(provider_status = \'dropped\', false)) = (sent_at IS NULL)'
                        . ' AND (muted_at IS NULL OR provider_status IS NULL))');
                    // A receipt is whole or absent, and only a ring has one
                    DB::statement('ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_receipt_check CHECK ((received_at IS NULL) = (received_clock IS NULL) AND (received_at IS NULL) = (shown IS NULL)'
                        . ' AND (received_at IS NULL) = (priority_delivered IS NULL) AND (received_at IS NULL) = (dnd IS NULL) AND (received_at IS NULL OR (COALESCE(seq > 0, false) AND sent_at IS NOT NULL)))');
                    DB::statement('ALTER TABLE order_alert_deliveries ADD CONSTRAINT order_alert_deliveries_ranges_check CHECK (tier BETWEEN 0 AND 4 AND (seq IS NULL OR seq >= 0) AND (extra_phone_no IS NULL OR extra_phone_no BETWEEN 1 AND 9))');
                    // A step of the escalation reaches a chat or a number once, whichever worker runs it
                    DB::statement("CREATE UNIQUE INDEX order_alert_deliveries_message_unique ON order_alert_deliveries (alert_id, channel, tier, COALESCE(user_id, 0), COALESCE(extra_phone_no, 0)) WHERE channel <> 'push'");
                    // The caps of the SMS step: a store's day, the platform's hour
                    DB::statement("CREATE INDEX order_alert_deliveries_sms_index ON order_alert_deliveries (created_at, store_id) WHERE channel = 'sms'");
                }
            });
        }

        if (!Schema::hasTable('order_alert_subscriptions')) {
            $this->locked(function () {
                Schema::create('order_alert_subscriptions', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('user_id')->constrained()->noActionOnDelete();
                    // null: every branch of the person's scope that has no row of its own
                    $table->foreignId('branch_id')->nullable()->constrained()->noActionOnDelete();
                    // null: the default of the role (4.4)
                    $table->string('mode', 12)->nullable();
                    $table->timestamp('away_until')->nullable();
                    $table->timestamps();

                    $table->index('store_id');
                    $table->index('user_id');
                    $table->index('branch_id');
                });
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("ALTER TABLE order_alert_subscriptions ADD CONSTRAINT order_alert_subscriptions_mode_check CHECK (mode IS NULL OR mode IN ('ring', 'escalation', 'off'))");
                    DB::statement('ALTER TABLE order_alert_subscriptions ADD CONSTRAINT order_alert_subscriptions_away_check CHECK (away_until IS NULL OR branch_id IS NULL)');
                    // Two keys, not UNIQUE (user_id, branch_id): nulls are kept apart there. The row without a branch is
                    // unique per store: a person who moved to another store must not collide with a row of the old one
                    // that row-level security hides from the new one
                    DB::statement('CREATE UNIQUE INDEX order_alert_subscriptions_all_unique ON order_alert_subscriptions (store_id, user_id) WHERE branch_id IS NULL');
                    DB::statement('CREATE UNIQUE INDEX order_alert_subscriptions_branch_unique ON order_alert_subscriptions (user_id, branch_id) WHERE branch_id IS NOT NULL');
                }
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // No table lock: the function only
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION partner_row_store_match() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                -- Nested: PL/pgSQL plans a whole condition at once, and NEW has these fields on some of the tables only
                IF TG_TABLE_NAME IN ('order_alerts', 'order_alert_subscriptions') THEN
                    IF NEW.branch_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM branches b WHERE b.id = NEW.branch_id AND b.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: branch % is not a branch of store %', TG_TABLE_NAME, NEW.branch_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME = 'order_alerts' THEN
                    IF NOT EXISTS (SELECT 1 FROM orders o WHERE o.id = NEW.order_id AND o.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: order % is not an order of store %', TG_TABLE_NAME, NEW.order_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME = 'order_alert_deliveries' THEN
                    IF NOT EXISTS (SELECT 1 FROM order_alerts a WHERE a.id = NEW.alert_id AND a.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: alert % is not an alert of store %', TG_TABLE_NAME, NEW.alert_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_TABLE_NAME = 'order_alert_subscriptions' THEN
                    IF NOT EXISTS (SELECT 1 FROM users u WHERE u.id = NEW.user_id AND u.store_id = NEW.store_id) THEN
                        RAISE EXCEPTION '%: user % is not of the staff of store %', TG_TABLE_NAME, NEW.user_id, NEW.store_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);

        foreach (array_reverse(self::TABLES) as $table) {
            $this->locked(function () use ($table) {
                if (!$this->hasTrigger($table, "{$table}_store_match")) {
                    DB::statement("CREATE TRIGGER {$table}_store_match " . self::STORE_MATCH_EVENTS[$table] . " ON {$table} FOR EACH ROW EXECUTE FUNCTION partner_row_store_match()");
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
            DB::unprepared('DROP FUNCTION IF EXISTS partner_row_store_match();');
        }
    }

    private function hasTrigger(string $table, string $name): bool
    {
        return (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = '{$table}'::regclass AND tgname = ? AND NOT tgisinternal)", [$name]);
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS of this step, then it fails the
     * migration.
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
