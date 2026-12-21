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
     * T3 step 4 (docs/ANALYTICS_PLAN.md A.1, A.3): user_attributions — the first touch of a customer account: the
     * campaign, the store link and/or the friend that brought it. One row per user, written once when the users row
     * is created (INSERT ... ON CONFLICT DO NOTHING) and never updated; a customer who came by none of them has no
     * row.
     *
     * - `store_id`: the store whose `s_<uuid>` link or own campaign brought the customer (the owner's marketing page
     *   counts by it). `referrer_user_id`: a copy of users.referred_by at creation (no foreign key: a number only).
     * - `start_kind`: StartKind::code() (1 campaign, 2 referral, 3 store); `source`: AttributionSource (1 Mini App
     *   sign-in, 2 bot contact share). `first_seen_at`: when the link was first opened (the bot's parked row), else
     *   the creation moment.
     * - Not under row-level security (written by the sign-in and the bot webhook, which take no tenant role;
     *   TenantRlsInventoryTest PLATFORM). Erased with the user's statistics (AnalyticsErasure).
     * - Foreign keys restrict: users are not hard-deleted (only an invite placeholder is, and it never has a row),
     *   campaigns and stores neither.
     *
     * A new, empty table; nothing is added to users or orders. The foreign keys' brief locks on users, campaigns and
     * stores are waited for at most min(500 ms, deadlock_timeout / 2) and tried again for up to a minute.
     */
    public function up(): void
    {
        if (Schema::hasTable('user_attributions')) {
            return;
        }

        $this->locked(function () {
            Schema::create('user_attributions', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->unsignedInteger('campaign_id')->nullable();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('referrer_user_id')->nullable();
                $table->smallInteger('start_kind');
                $table->smallInteger('source');
                $table->timestamp('first_seen_at');
                $table->timestamp('created_at');

                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('campaign_id')->references('id')->on('campaigns')->restrictOnDelete();
                $table->foreign('store_id')->references('id')->on('stores')->restrictOnDelete();
                $table->index(['campaign_id', 'created_at']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX user_attributions_store_id_created_at_index ON user_attributions (store_id, created_at) WHERE store_id IS NOT NULL');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('user_attributions'));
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
