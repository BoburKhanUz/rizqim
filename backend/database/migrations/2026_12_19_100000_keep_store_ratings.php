<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every table lock is taken in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Wave Q1 (e-commerce law O'RQ-1173 art. 13: a platform keeps reviews and does not alter them). Until now both
     * foreign keys of store_ratings were ON DELETE CASCADE: deleting a users row or a stores row took the reviews
     * with it.
     *
     * - user_id: nullable, ON DELETE SET NULL. A review whose author's account is gone stays, without an author (shown
     *   as "O'chirilgan foydalanuvchi", App\Models\StoreRating::DELETED_AUTHOR).
     * - store_id: ON DELETE RESTRICT. Stores are only ever soft-deleted; a hard delete of a store that has reviews is
     *   now refused by the database instead of silently erasing them.
     * - hidden_at, hidden_by, hidden_reason: a review a team member hid on legal grounds (admin.reviews.moderate).
     *   The row, its stars and its text are never changed. hidden_by is ON DELETE SET NULL (the audit journal keeps who).
     *
     * Locks: the column changes are metadata only (ACCESS EXCLUSIVE on store_ratings for an instant). Each foreign key
     * is replaced in one statement as NOT VALID (SHARE ROW EXCLUSIVE on store_ratings and on users / stores, no scan)
     * and validated on its own (SHARE UPDATE EXCLUSIVE on store_ratings, ROW SHARE on the parent: tills go on). Every
     * lock is waited for at most min(500 ms, deadlock_timeout / 2) and tried again for up to a minute, so a till
     * transaction holding stores or users makes the migration wait, never the till. Each step can be run again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('store_ratings', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropForeign(['store_id']);
            });
            Schema::table('store_ratings', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->timestamp('hidden_at')->nullable();
                $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('hidden_reason')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('store_id')->references('id')->on('stores')->restrictOnDelete();
            });

            return;
        }

        $this->locked(fn () => DB::statement(<<<'SQL'
            ALTER TABLE store_ratings
                ALTER COLUMN user_id DROP NOT NULL,
                ADD COLUMN IF NOT EXISTS hidden_at timestamp(0) without time zone,
                ADD COLUMN IF NOT EXISTS hidden_by bigint,
                ADD COLUMN IF NOT EXISTS hidden_reason text
        SQL));

        $this->replaceForeignKey('store_ratings_user_id_foreign', 'user_id', 'users', 'SET NULL');
        $this->replaceForeignKey('store_ratings_store_id_foreign', 'store_id', 'stores', 'RESTRICT');
        $this->replaceForeignKey('store_ratings_hidden_by_foreign', 'hidden_by', 'users', 'SET NULL');
    }

    /**
     * Back to ON DELETE CASCADE, without the moderation columns (which reviews were hidden is lost: the audit journal
     * still says). user_id is NOT NULL again only when no review has lost its author; otherwise it stays nullable,
     * because no review is deleted to roll a migration back.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('store_ratings', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropForeign(['store_id']);
                $table->dropForeign(['hidden_by']);
            });
            Schema::table('store_ratings', function (Blueprint $table) {
                $table->dropColumn(['hidden_at', 'hidden_by', 'hidden_reason']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            });

            return;
        }

        $this->locked(fn () => DB::statement(<<<'SQL'
            ALTER TABLE store_ratings
                DROP COLUMN IF EXISTS hidden_at,
                DROP COLUMN IF EXISTS hidden_by,
                DROP COLUMN IF EXISTS hidden_reason
        SQL));
        $this->replaceForeignKey('store_ratings_user_id_foreign', 'user_id', 'users', 'CASCADE');
        $this->replaceForeignKey('store_ratings_store_id_foreign', 'store_id', 'stores', 'CASCADE');

        // SET NOT NULL scans the table under its lock, which a rollback may take
        if (!DB::table('store_ratings')->whereNull('user_id')->exists()) {
            $this->locked(fn () => DB::statement('ALTER TABLE store_ratings ALTER COLUMN user_id SET NOT NULL'));
        }
    }

    /**
     * Drops the constraint (when it is there) and adds it again with the given ON DELETE action, NOT VALID, in one
     * statement; then validates it. Run again, it does the same.
     */
    private function replaceForeignKey(string $name, string $column, string $parent, string $onDelete): void
    {
        $this->locked(fn () => DB::statement(
            "ALTER TABLE store_ratings DROP CONSTRAINT IF EXISTS {$name}, "
            . "ADD CONSTRAINT {$name} FOREIGN KEY ({$column}) REFERENCES {$parent} (id) ON DELETE {$onDelete} NOT VALID"
        ));
        $this->locked(fn () => DB::statement("ALTER TABLE store_ratings VALIDATE CONSTRAINT {$name}"));
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all, as
     * 2026_12_12_100000_make_product_variant_stock_nullable does.
     */
    private function locked(callable $step): void
    {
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
