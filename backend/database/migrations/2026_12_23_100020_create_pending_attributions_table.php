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
     * T3 step 4 (docs/ANALYTICS_PLAN.md A.3): pending_attributions — a campaign or store link opened in the bot
     * (`/start c_<code>`, `/start s_<uuid>`) by a Telegram account that has no users row yet, kept until the person
     * registers (30 days, `expires_at`). First touch: an unexpired row is never replaced. Consumed (deleted) when the
     * account is created; expired rows go with the daily `model:prune` (PendingAttribution, MassPrunable).
     *
     * In the database and not in Redis, so a cache flush loses no attribution. Not under row-level security
     * (TenantRlsInventoryTest PLATFORM). `store_id` has no foreign key: rows live 30 days at most and the store is
     * looked up again when the row is consumed.
     */
    public function up(): void
    {
        if (Schema::hasTable('pending_attributions')) {
            return;
        }

        $this->locked(fn () => Schema::create('pending_attributions', function (Blueprint $table) {
            $table->string('telegram_id', 32)->primary();
            $table->unsignedInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('expires_at');

            $table->foreign('campaign_id')->references('id')->on('campaigns')->restrictOnDelete();
            // The daily prune (expires_at < now)
            $table->index('expires_at');
            // A campaign card's "pending" count: unexpired rows of one campaign
            $table->index(['campaign_id', 'expires_at']);
        }));
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('pending_attributions'));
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
