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

    /** Children first */
    private const TABLES = ['fleet_ops', 'fleet_assignments', 'fleet_shifts', 'fleet_couriers'];

    /** fleet_assignments.state while the courier is busy with it (App\Domain\Fleet\Enums\FleetAssignmentState::live()) */
    private const LIVE = "state IN ('offered', 'accepted', 'carrying', 'returning')";

    /**
     * Stage 2 of docs/PHASE8_COURIERS_PLAN.md (11.1): RIZQIM's own couriers, people without a store.
     *
     * - fleet_couriers: whether the person may work (new, approved, blocked) and the consent they gave. `courier_id` is
     *   users.id here and in every table below; the name and the phone live on users.
     * - fleet_shifts: their shift; one open shift per courier (partial unique index).
     * - fleet_assignments: which delivery of which store is with whom. The delivery itself is the store's row (`deliveries`,
     *   under its policy); this is how the platform finds the store of it. One busy row per courier and per delivery.
     * - fleet_ops: the op_id registry of POST /fleet/courier/sync, as courier_ops. `op_id` is unique for all stores: the
     *   phone makes it, and nothing it sends says which store the delivery is of.
     *
     * Tables of the platform, not of a store: no policy, and no right at all for the tenant role (TenantRls::PLATFORM_ONLY),
     * so that no statement of a store's request can read where else a courier is. Nothing in them says anything of a customer.
     *
     * New, empty tables. The foreign keys take a brief SHARE ROW EXCLUSIVE lock on users, stores and devices, waited for at
     * most half of deadlock_timeout and tried again. `delivery_uuid` and `delivery_id` have no key: a key would need a lock
     * of the store's row from the platform's side. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('fleet_couriers')) {
            $this->locked(function () {
                Schema::create('fleet_couriers', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('courier_id')->unique()->constrained('users')->noActionOnDelete();
                    $table->string('state', 12)->default('new');
                    $table->timestamp('consent_at')->nullable();
                    $table->string('consent_version', 32)->nullable();
                    $table->timestamp('approved_at')->nullable();
                    $table->foreignId('approved_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('blocked_at')->nullable();
                    $table->foreignId('blocked_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamps();

                    $table->index('state');
                    $table->index('approved_by');
                    $table->index('blocked_by');
                });
                DB::statement("ALTER TABLE fleet_couriers ADD CONSTRAINT fleet_couriers_state_check CHECK (state IN ('new', 'approved', 'blocked'))");
                DB::statement('ALTER TABLE fleet_couriers ADD CONSTRAINT fleet_couriers_consent_check CHECK ((consent_at IS NULL) = (consent_version IS NULL))');
            });
        }

        if (!Schema::hasTable('fleet_shifts')) {
            $this->locked(function () {
                Schema::create('fleet_shifts', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('device_id')->nullable()->constrained()->noActionOnDelete();
                    $table->timestamp('started_at');
                    // The last time the phone was heard from, a minute exact
                    $table->timestamp('seen_at');
                    $table->timestamp('ended_at')->nullable();
                    $table->string('end_reason', 12)->nullable();
                    $table->timestamps();

                    $table->index(['courier_id', 'id']);
                    $table->index('device_id');
                });
                DB::statement('CREATE UNIQUE INDEX fleet_shifts_open_unique ON fleet_shifts (courier_id) WHERE ended_at IS NULL');
                DB::statement("ALTER TABLE fleet_shifts ADD CONSTRAINT fleet_shifts_end_check CHECK ((ended_at IS NULL) = (end_reason IS NULL) AND (end_reason IS NULL OR end_reason IN ('manual', 'forced', 'stale', 'max', 'signed_out')))");
            });
        }

        if (!Schema::hasTable('fleet_assignments')) {
            $this->locked(function () {
                Schema::create('fleet_assignments', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('delivery_uuid');
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->string('state', 12);
                    // While offered: when the offer runs out
                    $table->timestamp('expires_at')->nullable();
                    $table->timestamp('ended_at')->nullable();
                    $table->timestamps();

                    $table->index(['courier_id', 'id']);
                    $table->index('delivery_uuid');
                    $table->index('store_id');
                });
                DB::statement('CREATE UNIQUE INDEX fleet_assignments_delivery_live_unique ON fleet_assignments (delivery_uuid) WHERE ' . self::LIVE);
                DB::statement('CREATE UNIQUE INDEX fleet_assignments_courier_live_unique ON fleet_assignments (courier_id) WHERE ' . self::LIVE);
                DB::statement("CREATE INDEX fleet_assignments_expiring_index ON fleet_assignments (expires_at) WHERE state = 'offered'");
                DB::statement("ALTER TABLE fleet_assignments ADD CONSTRAINT fleet_assignments_state_check CHECK (state IN ('offered', 'accepted', 'carrying', 'returning', 'delivered', 'returned', 'canceled', 'released'))");
                DB::statement("ALTER TABLE fleet_assignments ADD CONSTRAINT fleet_assignments_offer_check CHECK ((state = 'offered') = (expires_at IS NOT NULL))");
                DB::statement('ALTER TABLE fleet_assignments ADD CONSTRAINT fleet_assignments_ended_check CHECK ((ended_at IS NULL) = (' . self::LIVE . '))');
            });
        }

        if (!Schema::hasTable('fleet_ops')) {
            $this->locked(function () {
                Schema::create('fleet_ops', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('op_id')->unique();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('device_id')->nullable()->constrained()->noActionOnDelete();
                    $table->unsignedBigInteger('seq');
                    $table->string('type', 16);
                    $table->unsignedBigInteger('delivery_id')->nullable();
                    $table->string('status', 12);
                    $table->string('reason', 32)->nullable();
                    // The `data` of the stored result (wait_s, attempts_left): never a code, a coordinate, a phone or an address
                    $table->jsonb('result_data')->nullable();
                    $table->timestamp('occurred_at');
                    $table->timestamp('received_at');

                    $table->index(['delivery_id', 'courier_id']);
                    $table->index('courier_id');
                    $table->index('store_id');
                    $table->index('device_id');
                    $table->index('received_at');
                });
                DB::statement("ALTER TABLE fleet_ops ADD CONSTRAINT fleet_ops_type_check CHECK (type IN ('picked_up', 'arrived', 'delivered', 'failed', 'returned'))");
                DB::statement("ALTER TABLE fleet_ops ADD CONSTRAINT fleet_ops_status_check CHECK (status IN ('applied', 'duplicate', 'rejected') AND (status = 'rejected') = (reason IS NOT NULL))");
            });
        }

        $this->shutToTheTenantRole();
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
    }

    /**
     * The default privileges of scripts/db-roles.sh gave the tenant role what it gives on every new table: taken away here, and
     * by that script itself on its next run. Without the role (one role for everything: tests, a small server) nothing to do.
     */
    private function shutToTheTenantRole(): void
    {
        $role = (string) config('database.tenant_rls.role', 'rizqim_tenant');
        if (DB::getDriverName() !== 'pgsql' || preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role) !== 1 || !(bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = ?)', [$role])) {
            return;
        }
        foreach (self::TABLES as $table) {
            $this->locked(function () use ($table, $role) {
                DB::statement("REVOKE ALL ON TABLE {$table} FROM \"{$role}\"");
                DB::statement("REVOKE ALL ON SEQUENCE {$table}_id_seq FROM \"{$role}\"");
            });
        }
    }

    /** As locked() of 2027_01_18_100210. */
    private function locked(callable $step): void
    {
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
