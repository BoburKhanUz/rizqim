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

    private ?float $retryUntil = null;

    /**
     * Wave A1: ingredient_prices, the append-only price journal of raw ingredients (so'm per base unit, 4 decimals:
     * docs/INVENTORY_ANALYSIS.md 6.9). App\Domain\Pos\Costing\IngredientPrices writes it.
     *
     * The current price is the latest row; the price at an instant t is the latest row with effective_from <= t
     * (ties by id). A row is never updated or deleted: a wrong price is corrected by a new row. `source` is `manual`
     * in A1; the warehouse (A2) adds `receipt` and `average`. A prepared ingredient has no rows here.
     *
     * As created here: not under the tenant policy, going with its store (CASCADE). Since the security review of the
     * wave (2026_12_29_100400_put_ingredient_prices_under_the_tenant_policy) the journal IS under the policy and its
     * keys to stores and users are NO ACTION; what follows describes this migration's own shape. An
     * ingredient that has a price cannot be deleted from under it: the application archives it. That key is ON DELETE
     * NO ACTION, not RESTRICT: both refuse the delete, but RESTRICT is checked at once and would also refuse the
     * store's own cascade (stores -> ingredients is deleted before stores -> ingredient_prices), NO ACTION is checked
     * when the statement ends, after every cascade has run.
     *
     * A new, empty table; its foreign keys take a brief lock on stores, ingredients and users, waited for at most
     * half of deadlock_timeout and tried again. Can be run again.
     */
    public function up(): void
    {
        if (Schema::hasTable('ingredient_prices')) {
            return;
        }

        $this->locked(function () {
            Schema::create('ingredient_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained()->noActionOnDelete();
                $table->decimal('price', 14, 4);
                $table->timestamp('effective_from');
                $table->string('source', 16)->default('manual');
                $table->string('note', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->nullable();

                $table->index(['store_id', 'effective_from']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX ingredient_prices_ingredient_effective_index ON ingredient_prices (ingredient_id, effective_from DESC, id DESC)');
                DB::statement('ALTER TABLE ingredient_prices ADD CONSTRAINT ingredient_prices_price_check CHECK (price >= 0)');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('ingredient_prices'));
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
