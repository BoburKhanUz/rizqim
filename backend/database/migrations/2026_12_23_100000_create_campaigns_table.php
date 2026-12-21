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
     * T3 step 4 (docs/ANALYTICS_PLAN.md A.3): campaigns — a link RIZQIM (store_id NULL) or a store (step 21) shows
     * somewhere, told apart by its code: `c_<code>` as the Mini App's or the bot's start parameter, `utm_campaign` on
     * the public site.
     *
     * - `code`: ^[a-z0-9_]{3,32}$, unique, never changes (a printed QR code carries it). A store's codes are made by
     *   the server. `store_id` never changes either.
     * - Never deleted: switched off (`is_active`) or ended (`ends_at`), so user_attributions.campaign_id always points
     *   at a row.
     * - No personal data. Not under row-level security: store_id NULL rows are the platform's (TenantRlsInventoryTest
     *   MIXED); the owner API reads with an explicit `where store_id`.
     *
     * A new, empty table: the only locks on existing tables are the brief ones its foreign keys take on stores and
     * users, each waited for at most min(500 ms, deadlock_timeout / 2) and tried again for up to a minute. Can be run
     * again.
     */
    public function up(): void
    {
        if (Schema::hasTable('campaigns')) {
            return;
        }

        $this->locked(function () {
            Schema::create('campaigns', function (Blueprint $table) {
                // integer: analytics_events.campaign_id and the aggregates of step 17 keep it as int
                $table->increments('id');
                $table->uuid('uuid')->unique();
                $table->string('code', 32)->unique();
                $table->string('name', 120);
                $table->string('channel', 24);
                $table->foreignId('store_id')->nullable()->constrained('stores')->restrictOnDelete();
                $table->timestamp('starts_at');
                $table->timestamp('ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->decimal('cost', 16, 2)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index('store_id');
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE campaigns ADD CONSTRAINT campaigns_code_format CHECK (code ~ '^[a-z0-9_]{3,32}$')");
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('campaigns'));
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
