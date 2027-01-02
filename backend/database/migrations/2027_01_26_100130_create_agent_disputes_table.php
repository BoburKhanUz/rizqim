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
     * "Xato haqida yozish": a field agent says what is wrong with their pay of a month, and the office answers. One open at a time of
     * the same thing. It stops no payment.
     *
     * A table of the platform, as agent_contracts. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('agent_disputes')) {
            $this->locked(function () {
                Schema::create('agent_disputes', function (Blueprint $table) {
                    $table->id();
                    // Made on the phone: the same message sent twice is one
                    $table->uuid('uuid')->unique();
                    $table->foreignId('agent_id')->constrained()->noActionOnDelete();
                    $table->foreignId('place_id')->nullable()->constrained('agent_places')->noActionOnDelete();
                    $table->date('month');
                    // orders | opening | other
                    $table->string('kind', 12);
                    $table->string('text', 500)->nullable();
                    $table->timestamp('created_at');
                    $table->string('answer', 1000)->nullable();
                    $table->foreignId('answered_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('answered_at')->nullable();

                    $table->index(['agent_id', 'id']);
                    $table->index('place_id');
                    $table->index('answered_by');
                });
                DB::statement("ALTER TABLE agent_disputes ADD CONSTRAINT agent_disputes_kind_check CHECK (kind IN ('orders', 'opening', 'other') AND (kind <> 'other' OR text IS NOT NULL))");
                DB::statement('ALTER TABLE agent_disputes ADD CONSTRAINT agent_disputes_month_check CHECK (extract(day FROM month) = 1)');
                DB::statement('ALTER TABLE agent_disputes ADD CONSTRAINT agent_disputes_answer_check CHECK (num_nulls(answer, answered_by, answered_at) IN (0, 3))');
                DB::statement('CREATE UNIQUE INDEX agent_disputes_open_unique ON agent_disputes (agent_id, month, kind, coalesce(place_id, 0)) WHERE answered_at IS NULL');
                DB::statement('CREATE INDEX agent_disputes_open_index ON agent_disputes (created_at) WHERE answered_at IS NULL');
            });
        }

        $this->shutToTheTenantRole('agent_disputes');
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('agent_disputes'));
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
