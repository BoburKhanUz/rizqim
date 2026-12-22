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
     * Wave A1: recipes (App\Domain\Pos\Costing\Recipes).
     *
     * - recipes: ONE ROW IS ONE VERSION. The target is exactly one of product / variant / modifier / prepared
     *   ingredient (App\Enums\RecipeTarget). Saving closes the current row (valid_to = now) and inserts the next one
     *   (valid_from = now); a version is never edited, so the cost of a sale at an instant t is computed from the
     *   version with valid_from <= t < valid_to. At most one current (valid_to IS NULL) version per target (partial
     *   unique indexes), version_no counts from 1 per target. `yield_quantity` in `yield_unit` is what the lines make:
     *   1 portion, 1 kg, 50 portions of a qozon, 3 l of a sauce; unit cost = sum of lines / yield.
     * - recipe_lines: what one version takes. `quantity` in `unit` (App\Enums\RecipeUnit: g, kg, ml, l, piece) as the
     *   cook typed it; `loss_percent` (cleaning and cooking loss): gross = quantity / (1 - loss / 100). A negative
     *   quantity is a modifier that takes something away (checked by the service). It lives and dies with its version
     *   (CASCADE; the application never deletes a version) and carries the version's store_id, with its own CASCADE
     *   from stores: without it a store could not be removed at all. PostgreSQL runs the store's cascades first and
     *   the checks they queue afterwards, so a line that only went through `recipes` would still be there when the
     *   deleted ingredient's key is checked (tests/Support/PurgesStores removes stores this way).
     *
     * Store settings, not under the tenant policy (TenantRlsInventoryTest::NOT_UNDER_RLS, CONFIG). A recipe goes with
     * its store (CASCADE); the keys to the dish, variant, modifier and ingredient refuse the delete, so nothing a
     * version names disappears from under it (products, variants and modifiers are soft-deleted; an ingredient in use
     * is archived). They are ON DELETE NO ACTION, not RESTRICT: RESTRICT is checked at once and would also refuse the
     * store's own cascade (the store's ingredients and dishes are deleted before its recipes), NO ACTION is checked
     * when the statement ends, after every cascade has run.
     *
     * New, empty tables; their foreign keys take a brief lock on the parents (stores, products, product_variants,
     * modifiers, ingredients, users), waited for at most half of deadlock_timeout and tried again. Can be run again.
     */
    public function up(): void
    {
        if (!Schema::hasTable('recipes')) {
            $this->locked(function () {
                Schema::create('recipes', function (Blueprint $table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                    $table->foreignId('product_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('product_variant_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('modifier_id')->nullable()->constrained()->noActionOnDelete();
                    $table->foreignId('ingredient_id')->nullable()->constrained()->noActionOnDelete();
                    $table->unsignedInteger('version_no');
                    $table->timestamp('valid_from');
                    $table->timestamp('valid_to')->nullable();
                    $table->decimal('yield_quantity', 12, 3)->default(1);
                    $table->string('yield_unit', 8);
                    $table->string('source', 16)->default('manual');
                    $table->string('note', 255)->nullable();
                    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                    $table->timestamps();

                    $table->index(['store_id', 'valid_from']);
                    // The versions of one target, and no number twice
                    $table->unique(['product_id', 'version_no']);
                    $table->unique(['product_variant_id', 'version_no']);
                    $table->unique(['modifier_id', 'version_no']);
                    $table->unique(['ingredient_id', 'version_no']);
                });

                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE recipes ADD CONSTRAINT recipes_one_target_check CHECK (num_nonnulls(product_id, product_variant_id, modifier_id, ingredient_id) = 1)');
                    DB::statement('ALTER TABLE recipes ADD CONSTRAINT recipes_yield_quantity_check CHECK (yield_quantity > 0)');
                    DB::statement("ALTER TABLE recipes ADD CONSTRAINT recipes_yield_unit_check CHECK (yield_unit IN ('kg', 'l', 'piece'))");
                    DB::statement('ALTER TABLE recipes ADD CONSTRAINT recipes_valid_range_check CHECK (valid_to IS NULL OR valid_to >= valid_from)');
                    // One current version per target
                    foreach (['product_id', 'product_variant_id', 'modifier_id', 'ingredient_id'] as $column) {
                        DB::statement("CREATE UNIQUE INDEX recipes_current_{$column}_index ON recipes ({$column}) WHERE valid_to IS NULL");
                    }
                }
            });
        }

        if (!Schema::hasTable('recipe_lines')) {
            $this->locked(function () {
                Schema::create('recipe_lines', function (Blueprint $table) {
                    $table->id();
                    // The version's store, repeated here so that the line goes with its store DIRECTLY (see above)
                    $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                    $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
                    $table->foreignId('ingredient_id')->constrained()->noActionOnDelete();
                    $table->decimal('quantity', 12, 3);
                    $table->string('unit', 8);
                    $table->decimal('loss_percent', 5, 2)->default(0);
                    $table->unsignedInteger('sort_order')->default(0);

                    $table->unique(['recipe_id', 'ingredient_id']);
                    $table->index('ingredient_id');
                });

                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE recipe_lines ADD CONSTRAINT recipe_lines_quantity_check CHECK (quantity <> 0)');
                    DB::statement('ALTER TABLE recipe_lines ADD CONSTRAINT recipe_lines_loss_percent_check CHECK (loss_percent >= 0 AND loss_percent <= 95)');
                    DB::statement("ALTER TABLE recipe_lines ADD CONSTRAINT recipe_lines_unit_check CHECK (unit IN ('g', 'kg', 'ml', 'l', 'piece'))");
                }
            });
        }
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('recipe_lines'));
        $this->locked(fn () => Schema::dropIfExists('recipes'));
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
