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

    private const TABLE = 'agent_places';

    private const CHECKS = [
        'agent_places_point_check' => '(lat IS NULL) = (lng IS NULL)',
        'agent_places_seen_check' => '(seen_lat IS NULL) = (seen_lng IS NULL) AND (seen_lat IS NULL) = (seen_at IS NULL)',
        'agent_places_menu_check' => "menu IS NULL OR jsonb_typeof(menu) = 'array'",
        'agent_places_work_check' => "work IS NULL OR jsonb_typeof(work) = 'object'",
        'agent_places_photo_check' => '(photo_path IS NULL) = (photo_at IS NULL) AND (stand_photo_path IS NULL) = (stand_photo_at IS NULL)',
        'agent_places_via_check' => "consent_via IS NULL OR consent_via IN ('bot', 'sms')",
        'agent_places_submitted_check' => 'submitted_at IS NULL OR consent_at IS NOT NULL',
        'agent_places_released_check' => "(released_at IS NULL) = (release_reason IS NULL) AND (release_reason IS NULL OR release_reason IN ('given_up', 'expired', 'denied', 'rejected', 'office'))",
    ];

    /**
     * A place an agent brings (docs/AGENTS.md): everything about it until RIZQIM's office approves it and the store is made.
     * `uuid` is made on the phone. The step is never stored: App\Domain\Agents\Models\AgentPlace::step() reads it from the
     * application's stage and the dates here. Nor is the store: it is the application's.
     *
     * One verified consent per phone number of an owner, decided by PostgreSQL (agent_places_owner_unique).
     *
     * A table of the platform: no policy, and no right at all for the tenant role (TenantRls::PLATFORM_ONLY). `test_order_id`
     * has no key for that reason: orders is a table under a policy, and a key would lock a store's row from the platform's side.
     *
     * A new, empty table. Its foreign keys take a brief SHARE ROW EXCLUSIVE lock on agents, store_applications and districts,
     * waited for at most half of deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            $this->locked(function () {
                Schema::create(self::TABLE, function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    // Who holds it today; who held it when is in agent_place_events
                    $table->foreignId('agent_id')->constrained()->noActionOnDelete();
                    $table->foreignId('application_id')->nullable()->constrained('store_applications')->noActionOnDelete();
                    $table->string('name', 120);
                    $table->string('name_key', 160);
                    $table->string('kind', 20);
                    $table->decimal('lat', 10, 7)->nullable();
                    $table->decimal('lng', 10, 7)->nullable();
                    $table->string('address', 255)->nullable();
                    $table->foreignId('district_id')->nullable()->constrained()->noActionOnDelete();
                    // Where the agent's phone was when the point was set
                    $table->decimal('seen_lat', 10, 7)->nullable();
                    $table->decimal('seen_lng', 10, 7)->nullable();
                    $table->unsignedInteger('seen_accuracy_m')->nullable();
                    $table->timestamp('seen_at')->nullable();
                    $table->string('owner_name', 120)->nullable();
                    $table->string('owner_phone', 20)->nullable();
                    $table->string('tin', 9)->nullable();
                    $table->jsonb('menu')->nullable();
                    $table->jsonb('work')->nullable();
                    $table->string('photo_path', 255)->nullable();
                    $table->timestamp('photo_at')->nullable();
                    $table->string('stand_photo_path', 255)->nullable();
                    $table->timestamp('stand_photo_at')->nullable();
                    $table->timestamp('consent_asked_at')->nullable();
                    $table->string('consent_via', 8)->nullable();
                    $table->timestamp('consent_at')->nullable();
                    // The words that were sent, the commission in them and the agent's name
                    $table->jsonb('consent_terms')->nullable();
                    $table->timestamp('consent_denied_at')->nullable();
                    $table->timestamp('reserved_until')->nullable();
                    $table->timestamp('submitted_at')->nullable();
                    $table->timestamp('returned_at')->nullable();
                    $table->string('return_reason', 500)->nullable();
                    $table->timestamp('staff_trained_at')->nullable();
                    $table->unsignedBigInteger('test_order_id')->nullable()->unique();
                    $table->timestamp('test_passed_at')->nullable();
                    $table->timestamp('released_at')->nullable();
                    $table->string('release_reason', 12)->nullable();
                    // Optimistic lock of the draft: the phone sends the one it read
                    $table->unsignedInteger('version')->default(1);
                    $table->timestamps();

                    $table->index(['agent_id', 'id']);
                    $table->index('application_id');
                    $table->index('name_key');
                    $table->index(['lat', 'lng']);
                    $table->index('district_id');
                    $table->index('owner_phone');
                    $table->index('tin');
                });
                DB::statement('CREATE UNIQUE INDEX agent_places_owner_unique ON agent_places (owner_phone) WHERE consent_at IS NOT NULL AND released_at IS NULL');
                // A released place keeps its application; an application from the site then goes to another agent
                DB::statement('CREATE UNIQUE INDEX agent_places_application_unique ON agent_places (application_id) WHERE application_id IS NOT NULL AND released_at IS NULL');
                DB::statement('CREATE INDEX agent_places_reserved_index ON agent_places (reserved_until) WHERE released_at IS NULL AND reserved_until IS NOT NULL');
                DB::statement('CREATE INDEX agent_places_submitted_index ON agent_places (submitted_at) WHERE submitted_at IS NOT NULL AND released_at IS NULL');
                foreach (self::CHECKS as $name => $check) {
                    DB::statement('ALTER TABLE ' . self::TABLE . " ADD CONSTRAINT {$name} CHECK ({$check})");
                }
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
