<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9, C0-S3 (account deletion): keshbek_daily_snapshots.erased — the day's keshbek that left the balances with
 * erased accounts (forfeited keshbek, less debts written off; KeshbekLiabilityReport::ERASED_REASONS), a movement
 * column like the five beside it. Restated for every stored day by the next nightly run, like them.
 *
 * NOT NULL DEFAULT 0 with a constant default: PostgreSQL stores the default in the catalogue and rewrites nothing, so
 * the statement is instant; it still needs a moment's exclusive lock on the (small, admin-only) table, taken with a
 * short lock wait and retried, so a nightly run in progress is never queued behind for long. Can be run again.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const TABLE = 'keshbek_daily_snapshots';

    private const ATTEMPTS = 30;

    public function up(): void
    {
        if (Schema::hasColumn(self::TABLE, 'erased')) {
            return;
        }
        $this->locked('ALTER TABLE ' . self::TABLE . ' ADD COLUMN IF NOT EXISTS erased numeric(16, 2) NOT NULL DEFAULT 0');
    }

    public function down(): void
    {
        $this->locked('ALTER TABLE ' . self::TABLE . ' DROP COLUMN IF EXISTS erased');
    }

    /** The statement in a transaction of its own with a 500 ms lock wait; a lock timeout (55P03) is tried again. */
    private function locked(string $statement): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            DB::statement(str_replace(['IF NOT EXISTS ', 'IF EXISTS '], '', $statement));

            return;
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                DB::transaction(function () use ($statement) {
                    DB::statement("SET LOCAL lock_timeout = '500ms'");
                    DB::statement($statement);
                });

                return;
            } catch (QueryException $e) {
                if ($e->getCode() !== '55P03' || $attempt >= self::ATTEMPTS) {
                    throw $e;
                }
                usleep(2_000_000);
            }
        }
    }
};
