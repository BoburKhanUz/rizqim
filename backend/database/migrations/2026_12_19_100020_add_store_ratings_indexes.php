<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const BY_STORE = 'store_ratings_store_id_created_at_index';

    private const BY_USER = 'store_ratings_user_id_index';

    private const BY_MODERATOR = 'store_ratings_hidden_by_index';

    /**
     * Wave Q1 review (LOW 5): store_ratings had no index but its primary key and the unique order_id, so every read by
     * store scanned the whole table.
     *
     * - (store_id, created_at): the store page's review list (newest first), the recount of stores.rating under the
     *   store's row lock (StoreRating::recount) and the admin list. Not partial on visible rows: hidden reviews are a
     *   rare exception and the admin list reads them too.
     * - (user_id): "has this account written a review" before an account is deleted or merged (User::hasHistory,
     *   AccountLinkingService) and the ON DELETE SET NULL of a deleted users row.
     * - (hidden_by) WHERE hidden_by IS NOT NULL: the ON DELETE SET NULL of a deleted team member; holds only hidden
     *   reviews.
     *
     * All built CONCURRENTLY (writes go on); an INVALID leftover of an interrupted build is rebuilt. The table is not
     * partitioned. Touches no cache.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::BY_STORE, 'store_ratings', ['store_id', 'created_at']);
        ConcurrentIndex::create(self::BY_USER, 'store_ratings', ['user_id']);

        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('store_ratings', fn (Blueprint $table) => $table->index(['hidden_by'], self::BY_MODERATOR));

            return;
        }
        if (ConcurrentIndex::isInvalid(self::BY_MODERATOR)) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::BY_MODERATOR);
        }
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS ' . self::BY_MODERATOR . ' ON store_ratings (hidden_by) WHERE hidden_by IS NOT NULL');
    }

    public function down(): void
    {
        foreach ([self::BY_STORE, self::BY_USER, self::BY_MODERATOR] as $index) {
            ConcurrentIndex::drop($index, 'store_ratings');
        }
    }
};
