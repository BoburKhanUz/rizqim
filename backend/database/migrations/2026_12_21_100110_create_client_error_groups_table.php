<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The table is created in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.3): one row per distinct error of an app (Monitoring → Ilova
     * xatolari). `fingerprint` is sha1(app | type | the first five normalised stack frames); `type` and `message` are
     * the first report's, scrubbed (App\Domain\ClientErrors\ClientErrorScrubber); `total` counts every report, also
     * the ones whose sample was not stored. `status`: open, resolved, muted.
     *
     * Platform-level: no store_id (docs/ANALYTICS_PLAN.md A.2), read only by the RIZQIM team. A new, empty table: the
     * only lock on an existing table is the brief SHARE ROW EXCLUSIVE the foreign key takes on users; the table is
     * created in a transaction that waits at most min(500 ms, deadlock_timeout / 2) for it and is tried again for up
     * to a minute. Can be run again.
     */
    public function up(): void
    {
        if (Schema::hasTable('client_error_groups')) {
            return;
        }

        $this->locked(fn () => Schema::create('client_error_groups', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 40);
            $table->string('app', 24);
            $table->string('type', 120);
            $table->string('message', 500);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->string('last_release', 32)->nullable();
            $table->integer('total')->default(0);
            $table->string('status', 12)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();

            // The ingestion's upsert
            $table->unique(['app', 'fingerprint']);
            // The list: a status, newest report first
            $table->index(['status', 'last_seen_at', 'id']);
            // The alert: groups an app opened in the rule's window
            $table->index(['app', 'first_seen_at']);
        }));
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('client_error_groups'));
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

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
                $this->retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if ($e->getCode() !== '55P03' || microtime(true) >= $this->retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
