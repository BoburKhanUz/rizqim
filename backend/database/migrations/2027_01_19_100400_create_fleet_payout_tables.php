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

    private const TABLES = ['fleet_payout_lists', 'fleet_payouts', 'fleet_payout_entries'];

    /**
     * Paying RIZQIM's couriers (App\Domain\Fleet\Payouts\FleetPayouts), tables of the platform as fleet_entries:
     *
     * - fleet_payout_lists: one a week, made by one person and approved or rejected by another. One that was not rejected per week;
     * - fleet_payouts: what one courier gets by a list, and how it was sent;
     * - fleet_payout_entries: which earnings a payout is of. An earning is in one payout, for ever; a rejected list lets go of its
     *   own (`released_at`), the row stays.
     *
     * A trigger keeps the rest as it was written: nothing is deleted, a decided list, a paid payout and a sum never change.
     * New tables; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on users and fleet_entries. Can be run again.
     */
    public function up(): void
    {
        if (!Schema::hasTable('fleet_payout_lists')) {
            $this->locked(function () {
                Schema::create('fleet_payout_lists', function (Blueprint $table) {
                    $table->id();
                    // Monday and Sunday of the week, Asia/Tashkent
                    $table->date('period_from');
                    $table->date('period_to');
                    // pending | approved | rejected
                    $table->string('state', 16)->default('pending');
                    $table->foreignId('created_by')->constrained('users')->noActionOnDelete();
                    $table->foreignId('decided_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('decided_at')->nullable();
                    $table->string('reject_reason', 500)->nullable();
                    $table->timestamps();

                    $table->index('created_by');
                    $table->index('decided_by');
                });
                DB::statement("ALTER TABLE fleet_payout_lists ADD CONSTRAINT fleet_payout_lists_state_check CHECK (state IN ('pending', 'approved', 'rejected')"
                    . " AND (state = 'pending') = (decided_by IS NULL) AND (state = 'pending') = (decided_at IS NULL) AND (state <> 'approved' OR decided_by <> created_by))");
                DB::statement("CREATE UNIQUE INDEX fleet_payout_lists_week_unique ON fleet_payout_lists (period_from) WHERE state <> 'rejected'");
            });
        }

        if (!Schema::hasTable('fleet_payouts')) {
            $this->locked(function () {
                Schema::create('fleet_payouts', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('list_id')->constrained('fleet_payout_lists')->noActionOnDelete();
                    $table->foreignId('courier_id')->constrained('users')->noActionOnDelete();
                    $table->decimal('amount', 12, 2);
                    $table->unsignedInteger('deliveries');
                    $table->unsignedInteger('failed_trips');
                    $table->timestamp('paid_at')->nullable();
                    $table->foreignId('paid_by')->nullable()->constrained('users')->noActionOnDelete();
                    // card | bank: sent by hand, never by this program
                    $table->string('paid_way', 16)->nullable();
                    $table->string('paid_ref', 40)->nullable();
                    $table->timestamps();

                    $table->unique(['list_id', 'courier_id']);
                    $table->index('courier_id');
                    $table->index('paid_by');
                });
                DB::statement('ALTER TABLE fleet_payouts ADD CONSTRAINT fleet_payouts_paid_check CHECK (amount > 0 AND num_nulls(paid_at, paid_by, paid_way, paid_ref) IN (0, 4))');
            });
        }

        if (!Schema::hasTable('fleet_payout_entries')) {
            $this->locked(function () {
                Schema::create('fleet_payout_entries', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('payout_id')->constrained('fleet_payouts')->noActionOnDelete();
                    $table->foreignId('entry_id')->constrained('fleet_entries')->noActionOnDelete();
                    $table->timestamp('released_at')->nullable();

                    $table->index('payout_id');
                    $table->index('entry_id');
                });
                DB::statement('CREATE UNIQUE INDEX fleet_payout_entries_once_unique ON fleet_payout_entries (entry_id) WHERE released_at IS NULL');
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fleet_payout_rows_kept() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF TG_TABLE_NAME = 'fleet_payout_lists' THEN
                        IF OLD.state = 'pending' AND (NEW.id, NEW.period_from, NEW.period_to, NEW.created_by) = (OLD.id, OLD.period_from, OLD.period_to, OLD.created_by) THEN
                            RETURN NEW;
                        END IF;
                    ELSIF TG_TABLE_NAME = 'fleet_payouts' THEN
                        IF OLD.paid_at IS NULL AND (NEW.id, NEW.list_id, NEW.courier_id, NEW.amount, NEW.deliveries, NEW.failed_trips)
                            = (OLD.id, OLD.list_id, OLD.courier_id, OLD.amount, OLD.deliveries, OLD.failed_trips) THEN
                            RETURN NEW;
                        END IF;
                    ELSIF OLD.released_at IS NULL AND (NEW.id, NEW.payout_id, NEW.entry_id) = (OLD.id, OLD.payout_id, OLD.entry_id)
                        AND EXISTS (SELECT 1 FROM fleet_payouts p JOIN fleet_payout_lists l ON l.id = p.list_id WHERE p.id = OLD.payout_id AND l.state IN ('pending', 'rejected')) THEN
                        RETURN NEW;
                    END IF;
                END IF;
                RAISE EXCEPTION 'a % row is kept as it was decided', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$;
            SQL);
        foreach (self::TABLES as $table) {
            $this->locked(function () use ($table) {
                if (!(bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = ?::regclass AND tgname = ?)', [$table, "{$table}_kept"])) {
                    DB::statement("CREATE TRIGGER {$table}_kept BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION fleet_payout_rows_kept()");
                }
            });
        }

        // db-roles gives the tenant role every new table by default privileges
        $role = (string) config('database.tenant_rls.role', 'rizqim_tenant');
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role) === 1 && (bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = ?)', [$role])) {
            foreach (self::TABLES as $table) {
                $this->locked(function () use ($table, $role) {
                    DB::statement("REVOKE ALL ON TABLE {$table} FROM \"{$role}\"");
                    DB::statement("REVOKE ALL ON SEQUENCE {$table}_id_seq FROM \"{$role}\"");
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
        DB::unprepared('DROP FUNCTION IF EXISTS fleet_payout_rows_kept()');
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
