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

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    private const TABLES = ['fiscal_receipt_revisions', 'fiscal_manual_marks'];

    /**
     * What happened to a receipt the provider did not register (config('fiscal.refused_ways_out')):
     *
     * - fiscal_receipt_revisions: the content a refused receipt had before it was put right (its fiscal data, never
     *   its sums), who replaced it and why the provider had refused it. Append only: a trigger refuses UPDATE and
     *   DELETE.
     * - fiscal_manual_marks: a receipt made on another device, as a manager, the owner or a RIZQIM admin wrote it
     *   down, with what was known of our own receipt then. One paper receipt is written down once in a store.
     *
     * A receipt is named by its uuid, without a foreign key: fiscal_receipts is partitioned by month and has no
     * unique uuid of its own (fiscal_receipt_keys keeps it). A store's rows: NOT NULL store_id, under the policy
     * `tenant` (TenantRls::TABLES), every key ON DELETE NO ACTION.
     *
     * New tables; the foreign keys take a brief SHARE ROW EXCLUSIVE lock on users and stores, waited for at most half
     * of deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (!Schema::hasTable('fiscal_receipt_revisions')) {
            $this->locked(function () {
                Schema::create('fiscal_receipt_revisions', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->uuid('receipt_uuid');
                    // The number of the content that was replaced: 0 is what was sent first
                    $table->smallInteger('revision');
                    $table->jsonb('lines');
                    $table->decimal('vat_total', 12, 2);
                    $table->string('tax_regime', 16)->nullable();
                    $table->string('driver', 32);
                    $table->string('failure_kind', 16)->nullable();
                    $table->text('error')->nullable();
                    $table->unsignedInteger('attempts')->default(0);
                    // null: nobody (the content the provider really holds, put back by an attempt)
                    $table->foreignId('replaced_by_user')->nullable()->constrained('users')->noActionOnDelete();
                    $table->timestamp('replaced_at');

                    $table->unique(['receipt_uuid', 'revision']);
                    $table->index('store_id');
                    $table->index('replaced_by_user');
                });
            });
        }

        if (!Schema::hasTable('fiscal_manual_marks')) {
            $this->locked(function () {
                Schema::create('fiscal_manual_marks', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained()->noActionOnDelete();
                    $table->uuid('receipt_uuid')->unique();
                    $table->string('terminal', 64);
                    $table->string('number', 64);
                    $table->timestamp('issued_at');
                    $table->string('sign', 64)->nullable();
                    $table->string('photo_path', 500)->nullable();
                    $table->string('reason', 500);
                    // Who marked it at the till or in the panel, whose PIN allowed it, or the RIZQIM admin who did it
                    $table->foreignId('marked_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->foreignId('approved_by')->nullable()->constrained('users')->noActionOnDelete();
                    $table->foreignId('admin_id')->nullable()->constrained('users')->noActionOnDelete();
                    // Our own receipt as it was then: null driver when there was none
                    $table->string('previous_driver', 32)->nullable();
                    $table->text('previous_error')->nullable();
                    $table->boolean('may_be_registered')->default(false);
                    $table->timestamp('created_at');

                    $table->unique(['store_id', 'terminal', 'number']);
                    $table->index('marked_by');
                    $table->index('approved_by');
                    $table->index('admin_id');
                });
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fiscal_receipt_revisions_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'fiscal_receipt_revisions is append only' USING ERRCODE = 'check_violation';
            END;
            $$;
            SQL);

        foreach (self::TABLES as $table) {
            $this->locked(function () use ($table) {
                if ($table === 'fiscal_receipt_revisions'
                    && !(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = ?::regclass AND tgname = 'fiscal_receipt_revisions_append_only')", [$table])) {
                    DB::statement('CREATE TRIGGER fiscal_receipt_revisions_append_only BEFORE UPDATE OR DELETE ON fiscal_receipt_revisions FOR EACH ROW EXECUTE FUNCTION fiscal_receipt_revisions_append_only()');
                }
                if (!(bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = ?::regclass AND polname = 'tenant')", [$table])) {
                    DB::statement("CREATE POLICY tenant ON {$table} USING (" . self::POLICY . ')');
                }
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            $this->locked(fn () => Schema::dropIfExists($table));
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS fiscal_receipt_revisions_append_only()');
        }
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS of this step, then it fails the
     * migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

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
