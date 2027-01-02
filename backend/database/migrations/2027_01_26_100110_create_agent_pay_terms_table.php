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
     * What decides the field agents' pay, a row for each value and change (App\Domain\Agents\Enums\AgentPayKey), append-only: in force
     * for a month is the newest row with `from_month` not after it, so nothing earned can change. Written when the superadmin
     * saves the settings (App\Domain\Agents\Pay\AgentPayTerms). No value stands in the code: the repository is public.
     *
     * A table of the platform, as agent_contracts. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('agent_pay_terms')) {
            $this->locked(function () {
                Schema::create('agent_pay_terms', function (Blueprint $table) {
                    $table->id();
                    $table->string('key', 40);
                    // Null: taken away, that kind is not earned
                    $table->string('value', 16)->nullable();
                    $table->date('from_month');
                    $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('created_at');

                    $table->index(['key', 'from_month', 'id']);
                    $table->index('created_by');
                });
                DB::statement('ALTER TABLE agent_pay_terms ADD CONSTRAINT agent_pay_terms_month_check CHECK (extract(day FROM from_month) = 1)');
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION agent_pay_terms_kept() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'a % row is never changed: write a new one', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$;
            SQL);
        $this->trigger('agent_pay_terms', 'agent_pay_terms_kept', 'UPDATE OR DELETE');
        $this->shutToTheTenantRole('agent_pay_terms');
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('agent_pay_terms'));
        DB::unprepared('DROP FUNCTION IF EXISTS agent_pay_terms_kept()');
    }

    /**
     * The default privileges of scripts/db-roles.sh gave the tenant role what it gives on every new table: taken away here, and
     * by that script itself on its next run. Without the role (one role for everything: tests, a small server) nothing to do.
     */
    private function shutToTheTenantRole(string $table): void
    {
        $role = (string) config('database.tenant_rls.role', 'rizqim_tenant');
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role) !== 1 || !(bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = ?)', [$role])) {
            return;
        }
        $this->locked(function () use ($table, $role) {
            DB::statement("REVOKE ALL ON TABLE {$table} FROM \"{$role}\"");
            DB::statement("REVOKE ALL ON SEQUENCE {$table}_id_seq FROM \"{$role}\"");
        });
    }

    private function trigger(string $table, string $name, string $when): void
    {
        $this->locked(function () use ($table, $name, $when) {
            if (!(bool) DB::scalar('SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = ?::regclass AND tgname = ?)', [$table, $name])) {
                DB::statement("CREATE TRIGGER {$name} BEFORE {$when} ON {$table} FOR EACH ROW EXECUTE FUNCTION {$name}()");
            }
        });
    }

    /** As locked() of 2027_01_19_100100. */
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
