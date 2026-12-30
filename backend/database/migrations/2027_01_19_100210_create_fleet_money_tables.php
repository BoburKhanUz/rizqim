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

    /**
     * RIZQIM's own tables (no store_id, no policy, no rights for the tenant role: App\Support\Tenancy\TenantRls):
     *
     * - fleet_zones: where RIZQIM's couriers work, a circle or a polygon (App\Domain\Fleet\FleetZones keeps it to 3 km);
     * - fleet_tariffs: the prices of a zone. A row is never changed (a trigger refuses it), every save is a new version;
     * - fleet_entries: what each courier earned. Append only (a trigger refuses UPDATE and DELETE), each `op_id` once.
     *
     * New tables; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on users, orders and deliveries. Can be run again.
     */
    public function up(): void
    {
        if (!Schema::hasTable('fleet_zones')) {
            $this->locked(function () {
                Schema::create('fleet_zones', function (Blueprint $table) {
                    $table->id();
                    $table->string('name', 100);
                    $table->decimal('center_lat', 10, 7)->nullable();
                    $table->decimal('center_lng', 10, 7)->nullable();
                    $table->unsignedInteger('radius_m')->nullable();
                    $table->jsonb('geometry')->nullable();
                    $table->boolean('is_open')->default(false);
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamps();

                    $table->index('created_by');
                });
                DB::statement('ALTER TABLE fleet_zones ADD CONSTRAINT fleet_zones_shape_check CHECK ('
                    . '(geometry IS NULL AND center_lat IS NOT NULL AND center_lng IS NOT NULL AND radius_m IS NOT NULL AND radius_m BETWEEN 100 AND 3000)'
                    . ' OR (geometry IS NOT NULL AND center_lat IS NULL AND center_lng IS NULL AND radius_m IS NULL))');
            });
        }

        if (!Schema::hasTable('fleet_tariffs')) {
            $this->locked(function () {
                Schema::create('fleet_tariffs', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('zone_id')->constrained('fleet_zones')->noActionOnDelete();
                    $table->unsignedInteger('version');
                    $table->decimal('base_fee', 12, 2);
                    $table->decimal('included_km', 5, 1);
                    $table->decimal('per_km_fee', 12, 2);
                    $table->decimal('max_fee', 12, 2);
                    // How much dearer a busy hour is, and when: [{"from": "12:00", "to": "14:00"}] (Asia/Tashkent)
                    $table->decimal('busy_factor', 4, 2)->default(1);
                    $table->jsonb('busy_hours')->nullable();
                    // Of the fee, in percent; the owner's decision of 30.12.2026
                    $table->decimal('courier_share', 5, 2)->default(85);
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('created_at');

                    $table->unique(['zone_id', 'version']);
                    $table->index('created_by');
                });
                DB::statement('ALTER TABLE fleet_tariffs ADD CONSTRAINT fleet_tariffs_numbers_check CHECK ('
                    . 'base_fee > 0 AND included_km >= 0 AND per_km_fee >= 0 AND max_fee >= base_fee AND mod(base_fee, 500) = 0 AND mod(max_fee, 500) = 0'
                    . ' AND busy_factor BETWEEN 1 AND 3 AND courier_share BETWEEN 0 AND 100)');
            });
        }

        if (!Schema::hasTable('fleet_entries')) {
            $this->locked(function () {
                Schema::create('fleet_entries', function (Blueprint $table) {
                    $table->id();
                    $table->string('op_id', 80)->unique();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->foreignId('order_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('delivery_id')->nullable()->constrained()->noActionOnDelete();
                    // delivery | failed_trip
                    $table->string('type', 16);
                    // + = RIZQIM owes the courier
                    $table->decimal('amount', 12, 2);
                    $table->timestamp('created_at');

                    $table->index(['courier_id', 'id']);
                    $table->index('order_id');
                    $table->index('delivery_id');
                    $table->index('created_at');
                });
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fleet_rows_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'a % row is never changed: write a new one', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$;
            SQL);
        foreach (['fleet_tariffs', 'fleet_entries'] as $table) {
            $this->locked(function () use ($table) {
                if (!(bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = ?::regclass AND tgname = ?)', [$table, "{$table}_append_only"])) {
                    DB::statement("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION fleet_rows_append_only()");
                }
            });
        }

        // db-roles gives the tenant role every new table by default privileges
        $role = (string) config('database.tenant_rls.role', 'rizqim_tenant');
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role) === 1 && (bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = ?)', [$role])) {
            foreach (['fleet_zones', 'fleet_tariffs', 'fleet_entries'] as $table) {
                $this->locked(function () use ($table, $role) {
                    DB::statement("REVOKE ALL ON TABLE {$table} FROM \"{$role}\"");
                    DB::statement("REVOKE ALL ON SEQUENCE {$table}_id_seq FROM \"{$role}\"");
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['fleet_entries', 'fleet_tariffs', 'fleet_zones'] as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
        DB::unprepared('DROP FUNCTION IF EXISTS fleet_rows_append_only()');
    }

    /** As locked() of 2027_01_19_100200. */
    private function locked(callable $step): void
    {
        $until = microtime(true) + self::LOCK_RETRY_SECONDS;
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
                if ($e->getCode() !== '55P03' || microtime(true) >= $until) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
