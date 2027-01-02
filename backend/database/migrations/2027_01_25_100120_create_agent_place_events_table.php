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

    private const TABLE = 'agent_place_events';

    /**
     * What happened to a place an agent brings, append-only: "Tarix" in the app, and who held the place at each moment
     * (`agent_id`), which a later move of the place must not rewrite. `data` never holds a phone or a name of a person:
     * of a phone that said no, a keyed hash.
     *
     * A table of the platform: no policy, and no right at all for the tenant role (TenantRls::PLATFORM_ONLY).
     *
     * A new, empty table. Its foreign keys take a brief SHARE ROW EXCLUSIVE lock on agent_places, agents and users, waited for
     * at most half of deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            $this->locked(function () {
                Schema::create(self::TABLE, function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('place_id')->constrained('agent_places')->noActionOnDelete();
                    $table->foreignId('agent_id')->constrained()->noActionOnDelete();
                    // Who did it; null: the owner's own answer, or the server by itself
                    $table->foreignId('user_id')->nullable()->constrained()->noActionOnDelete();
                    $table->string('kind', 24);
                    $table->jsonb('data')->nullable();
                    $table->timestamp('created_at');

                    $table->index(['place_id', 'id']);
                    $table->index(['agent_id', 'created_at']);
                    $table->index('user_id');
                });
                DB::statement("ALTER TABLE agent_place_events ADD CONSTRAINT agent_place_events_kind_check CHECK (kind IN ('created', 'consented', 'denied', 'submitted', 'returned', 'approved', 'test_passed', 'opened', 'moved', 'released', 'rejected', 'contacted', 'pos_wanted'))");
                // Whether somebody at this phone has said "Bu men emasman" (OwnerConsent::denied)
                DB::statement("CREATE INDEX agent_place_events_denied_index ON agent_place_events ((data->>'phone')) WHERE kind = 'denied'");
            });
        }

        $this->shutToTheTenantRole();
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists(self::TABLE));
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
        $this->locked(function () use ($role) {
            DB::statement('REVOKE ALL ON TABLE ' . self::TABLE . " FROM \"{$role}\"");
            DB::statement('REVOKE ALL ON SEQUENCE ' . self::TABLE . "_id_seq FROM \"{$role}\"");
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
