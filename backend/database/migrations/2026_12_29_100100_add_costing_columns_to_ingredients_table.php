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
     * Wave A1 (tannarx kartasi, docs/INVENTORY_ANALYSIS.md stage 2): the stop-list's ingredient dictionary becomes the
     * masalliq list of recipes and costing. Additive: the stop-list keeps reading name and unit as before.
     *
     * - base_unit: the unit the ingredient is bought and priced in (App\Enums\MenuUnit: kg, l, piece). NULL: an old
     *   stop-list row nobody has priced yet (the costing screen asks once). Backfilled from the free-text `unit` where
     *   it is unambiguous (kg, l/litr, dona/piece/ta); anything else stays NULL.
     * - kind: raw (bought, priced by the journal ingredient_prices) or prepared (semi-finished, priced by its own
     *   recipe): App\Enums\IngredientKind.
     * - supplier_note: free text ("Chorsu, Akmal aka"). No suppliers table in A1.
     * - archived_at: an ingredient a recipe line or a price row names is archived, never deleted.
     *
     * Nullable columns and one with a constant default are metadata only (no rewrite); the two CHECKs are added NOT
     * VALID and validated in a second step, so `ingredients` is never locked for longer than an instant. Every step
     * can be run again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('ingredients', function (Blueprint $table) {
                $table->string('base_unit', 8)->nullable();
                $table->string('kind', 16)->default('raw');
                $table->string('supplier_note', 255)->nullable();
                $table->timestamp('archived_at')->nullable();
            });

            return;
        }

        $this->locked(function () {
            DB::statement('ALTER TABLE ingredients ADD COLUMN IF NOT EXISTS base_unit varchar(8)');
            DB::statement("ALTER TABLE ingredients ADD COLUMN IF NOT EXISTS kind varchar(16) NOT NULL DEFAULT 'raw'");
            DB::statement('ALTER TABLE ingredients ADD COLUMN IF NOT EXISTS supplier_note varchar(255)');
            DB::statement('ALTER TABLE ingredients ADD COLUMN IF NOT EXISTS archived_at timestamp(0) without time zone');
        });

        // The one-time mapping of the old free-text unit (a statement of the migration, not of the application)
        foreach (['kg' => ['kg', 'kilo', 'kilogramm'], 'l' => ['l', 'litr', 'litre', 'liter'], 'piece' => ['dona', 'piece', 'ta', 'sht', 'шт']] as $base => $spellings) {
            $this->locked(fn () => DB::table('ingredients')->whereNull('base_unit')
                ->whereIn(DB::raw("lower(btrim(unit, ' .'))"), $spellings)
                ->update(['base_unit' => $base]));
        }

        foreach ([
            'ingredients_kind_check' => "kind IN ('raw', 'prepared')",
            'ingredients_base_unit_check' => "base_unit IS NULL OR base_unit IN ('kg', 'l', 'piece')",
        ] as $name => $expression) {
            if (DB::selectOne("SELECT 1 AS found FROM pg_constraint WHERE conname = ? AND conrelid = 'ingredients'::regclass", [$name]) === null) {
                $this->locked(fn () => DB::statement("ALTER TABLE ingredients ADD CONSTRAINT {$name} CHECK ({$expression}) NOT VALID"));
            }
            $this->locked(fn () => DB::statement("ALTER TABLE ingredients VALIDATE CONSTRAINT {$name}"));
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('ingredients', fn (Blueprint $table) => $table->dropColumn(['base_unit', 'kind', 'supplier_note', 'archived_at']));

            return;
        }

        $this->locked(function () {
            DB::statement('ALTER TABLE ingredients DROP CONSTRAINT IF EXISTS ingredients_kind_check');
            DB::statement('ALTER TABLE ingredients DROP CONSTRAINT IF EXISTS ingredients_base_unit_check');
            DB::statement('ALTER TABLE ingredients DROP COLUMN IF EXISTS base_unit, DROP COLUMN IF EXISTS kind, DROP COLUMN IF EXISTS supplier_note, DROP COLUMN IF EXISTS archived_at');
        });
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
