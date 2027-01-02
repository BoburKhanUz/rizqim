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

    private const TABLE = 'agents';

    /**
     * RIZQIM's field agents (docs/AGENTS.md), people without a store who bring restaurants to RIZQIM. The account (users) carries
     * the name alone: the phone and the Telegram id are here, so that no customer, staff or courier lookup can find an agent.
     *
     * A table of the platform, not of a store: no policy, and no right at all for the tenant role (TenantRls::PLATFORM_ONLY).
     * Whether somebody is invited, works or is blocked is computed (App\Domain\Agents\Models\Agent::state()).
     *
     * A new, empty table. Its foreign keys take a brief SHARE ROW EXCLUSIVE lock on users, regions and districts, waited for at
     * most half of deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            $this->locked(function () {
                Schema::create(self::TABLE, function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('user_id')->unique()->constrained('users')->noActionOnDelete();
                    $table->string('phone', 20);
                    // Set when the invitation is used
                    $table->bigInteger('telegram_id')->nullable()->unique();
                    // For the office only: anybody may change theirs at any time
                    $table->string('telegram_username', 64)->nullable();
                    $table->foreignId('region_id')->constrained()->noActionOnDelete();
                    // Null: the whole region
                    $table->foreignId('district_id')->nullable()->constrained()->noActionOnDelete();
                    // sha256 of the invitation; gone once it is used
                    $table->char('invite_hash', 64)->nullable()->unique();
                    $table->timestamp('invite_expires_at')->nullable();
                    $table->foreignId('invited_by')->constrained('users')->noActionOnDelete();
                    $table->timestamp('joined_at')->nullable();
                    $table->timestamp('consent_at')->nullable();
                    $table->string('consent_version', 32)->nullable();
                    $table->timestamp('blocked_at')->nullable();
                    $table->foreignId('blocked_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->string('block_reason', 500)->nullable();
                    // Written at sign-in only
                    $table->timestamp('last_seen_at')->nullable();
                    $table->timestamps();

                    $table->index('region_id');
                    $table->index('district_id');
                    $table->index('invited_by');
                    $table->index('blocked_by');
                });
                DB::statement('CREATE UNIQUE INDEX agents_phone_unique ON agents (phone) WHERE blocked_at IS NULL');
                DB::statement('ALTER TABLE agents ADD CONSTRAINT agents_invite_check CHECK ((invite_hash IS NULL) = (invite_expires_at IS NULL))');
                DB::statement('ALTER TABLE agents ADD CONSTRAINT agents_consent_check CHECK ((consent_at IS NULL) = (consent_version IS NULL))');
                DB::statement('ALTER TABLE agents ADD CONSTRAINT agents_blocked_check CHECK ((blocked_at IS NULL) = (blocked_by IS NULL))');
                // A joined agent is one whose Telegram is known
                DB::statement('ALTER TABLE agents ADD CONSTRAINT agents_joined_check CHECK (joined_at IS NULL OR telegram_id IS NOT NULL)');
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
