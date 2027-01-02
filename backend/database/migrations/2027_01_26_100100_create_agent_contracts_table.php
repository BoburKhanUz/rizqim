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
     * The days RIZQIM pays a field agent for (docs/AGENTS.md): typed by the office from the signed paper. On a day no contract covers
     * nothing is earned. One without an end at a time; that none overlap is held by App\Domain\Agents\Pay\AgentContracts under
     * the agent's lock. Cancelled: it ends on the day before it begins.
     *
     * A table of the platform: no policy, and no right at all for the tenant role (TenantRls::PLATFORM_ONLY).
     *
     * A new, empty table. Its foreign keys take a brief SHARE ROW EXCLUSIVE lock on agents and users, waited for at most half of
     * deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('agent_contracts')) {
            $this->locked(function () {
                Schema::create('agent_contracts', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('agent_id')->constrained()->noActionOnDelete();
                    // gpx | yatt (App\Domain\Agents\Enums\AgentContractKind)
                    $table->string('kind', 8);
                    $table->string('number', 40);
                    // Days of Tashkent, both covered
                    $table->date('starts_on');
                    $table->date('ends_on')->nullable();
                    $table->foreignId('created_by')->constrained('users')->noActionOnDelete();
                    // Who changed `starts_on` last, and when: it may be typed for days gone by, and whoever approves the pay sees that
                    $table->foreignId('start_changed_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('start_changed_at')->nullable();
                    $table->timestamps();

                    $table->index(['agent_id', 'starts_on']);
                    $table->index('created_by');
                    $table->index('start_changed_by');
                });
                DB::statement("ALTER TABLE agent_contracts ADD CONSTRAINT agent_contracts_kind_check CHECK (kind IN ('gpx', 'yatt'))");
                DB::statement('ALTER TABLE agent_contracts ADD CONSTRAINT agent_contracts_days_check CHECK (ends_on IS NULL OR ends_on >= starts_on - 1)');
                DB::statement('CREATE UNIQUE INDEX agent_contracts_running_unique ON agent_contracts (agent_id) WHERE ends_on IS NULL');
            });
        }

        $this->shutToTheTenantRole('agent_contracts');
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('agent_contracts'));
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
