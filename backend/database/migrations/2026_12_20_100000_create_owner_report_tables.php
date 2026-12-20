<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each table is created in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    private ?float $retryUntil = null;

    /**
     * Wave H (docs/H_DESIGN.md 3): the owner's nightly Telegram report.
     *
     * - owner_report_settings: one row per store — on or off, the local send time, who receives it (`owners`: the
     *   owners' private chats, the default; `store_chat`: the store's group), which branches, one message or one per
     *   branch, and `next_due_at` (UTC), the moment the dispatcher (`reports:dispatch-daily`) takes the store next.
     *   No money: not under row-level security (TenantRlsInventoryTest holds the reason).
     * - owner_report_runs: one row per store and business day — the report's state and the figures it was sent with
     *   (`totals`). UNIQUE (store_id, business_date) is what makes "never sent twice" true: the dispatcher inserts
     *   the row first and queues the job only when the insert took. `correction_due_at`: when the one late-sales
     *   correction is looked at (an hour into the next business day), until `corrected_at` is set. A copy of money:
     *   under the policy `tenant` (TenantRls::TABLES).
     *
     * Both have store_id NOT NULL. New, empty tables: the only locks on existing tables are the brief SHARE ROW
     * EXCLUSIVE ones the foreign keys take on stores and users; each table is created in a transaction that waits at
     * most min(500 ms, deadlock_timeout / 2) for them and is tried again for up to a minute, so a till transaction
     * never waits behind this migration for longer than that. Nothing is added to any till table, and no trigger or
     * listener: the sale path is untouched. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (!Schema::hasTable('owner_report_settings')) {
            $this->locked(fn () => Schema::create('owner_report_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->unique()->constrained('stores')->cascadeOnDelete();
                $table->boolean('enabled')->default(true);
                // HH:MM, the store's local time
                $table->string('send_time', 5)->default('23:30');
                $table->string('recipients', 16)->default('owners');
                // null: every branch
                $table->jsonb('branch_ids')->nullable();
                $table->boolean('per_branch')->default(false);
                $table->timestamp('next_due_at')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                // reports:dispatch-daily: enabled AND next_due_at <= now()
                $table->index('next_due_at');
            }));
        }

        if (!Schema::hasTable('owner_report_runs')) {
            $this->locked(function () {
                Schema::create('owner_report_runs', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                    $table->date('business_date');
                    $table->string('status', 20)->default('pending');
                    $table->timestamp('due_at');
                    $table->timestamp('sent_at')->nullable();
                    $table->jsonb('totals')->nullable();
                    $table->timestamp('correction_due_at')->nullable();
                    $table->timestamp('corrected_at')->nullable();
                    $table->string('error', 500)->nullable();
                    $table->timestamps();

                    $table->unique(['store_id', 'business_date']);
                });

                if (DB::getDriverName() === 'pgsql') {
                    // reports:dispatch-daily: the sent reports whose one correction is due (a new, empty table)
                    DB::statement('CREATE INDEX owner_report_runs_correction_due_index ON owner_report_runs (correction_due_at) WHERE corrected_at IS NULL AND correction_due_at IS NOT NULL');
                    DB::statement('CREATE POLICY tenant ON owner_report_runs USING (' . self::POLICY . ')');
                    DB::statement('ALTER TABLE owner_report_runs ENABLE ROW LEVEL SECURITY');
                }
            });
        }
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('owner_report_runs'));
        $this->locked(fn () => Schema::dropIfExists('owner_report_settings'));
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
