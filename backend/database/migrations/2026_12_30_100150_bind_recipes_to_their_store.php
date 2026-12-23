<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every step takes its locks in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** table => constraint: a parent row is named together with its store */
    private const UNIQUES = [
        'recipes' => 'recipes_id_store_id_unique',
        'ingredients' => 'ingredients_id_store_id_unique',
    ];

    /** constraint => [child, its columns, parent]: the child row and the parent row are of ONE store */
    private const KEYS = [
        'recipe_lines_recipe_store_foreign' => ['recipe_lines', 'recipe_id, store_id', 'recipes'],
        'recipe_lines_ingredient_store_foreign' => ['recipe_lines', 'ingredient_id, store_id', 'ingredients'],
        'recipes_ingredient_store_foreign' => ['recipes', 'ingredient_id, store_id', 'ingredients'],
    ];

    /** what breaks the rule => the query of the offending ids */
    private const OFFENDERS = [
        'recipe_lines of another store than their recipe' => 'SELECT l.id FROM recipe_lines l JOIN recipes r ON r.id = l.recipe_id WHERE l.store_id <> r.store_id',
        'recipe_lines naming another store\'s ingredient' => 'SELECT l.id FROM recipe_lines l JOIN ingredients i ON i.id = l.ingredient_id WHERE l.store_id <> i.store_id',
        'recipes of another store\'s prepared ingredient' => 'SELECT r.id FROM recipes r JOIN ingredients i ON i.id = r.ingredient_id WHERE r.store_id <> i.store_id',
        'recipes of another store\'s dish' => 'SELECT r.id FROM recipes r JOIN products p ON p.id = r.product_id WHERE r.store_id <> p.store_id',
        'recipes of another store\'s variant' => 'SELECT r.id FROM recipes r JOIN product_variants v ON v.id = r.product_variant_id JOIN products p ON p.id = v.product_id WHERE r.store_id <> p.store_id',
        'recipes of another store\'s modifier' => 'SELECT r.id FROM recipes r JOIN modifiers m ON m.id = r.modifier_id JOIN modifier_groups g ON g.id = m.modifier_group_id WHERE r.store_id <> g.store_id',
    ];

    private ?float $retryUntil = null;

    /**
     * Wave A2, guarantee S4 (the gap the A1 security review left): a recipe, its lines and everything they name
     * belong to ONE store, in the database and not only in App\Domain\Pos\Costing\Recipes. Since A2 a recipe line
     * moves stock: a line that named another store's ingredient would write that store's ledger.
     *
     * - UNIQUE (id, store_id) on recipes and on ingredients, and composite keys on top of the existing single ones:
     *   recipe_lines (recipe_id, store_id) -> recipes, recipe_lines (ingredient_id, store_id) -> ingredients,
     *   recipes (ingredient_id, store_id) -> ingredients. ON DELETE NO ACTION (checked when the statement ends, so a
     *   store's own cascade and a version's own cascade still pass). Added NOT VALID and validated in a second step:
     *   the validation reads the child under a lock that lets writes through.
     * - The other three targets of a recipe have no store column to key on (a variant and a modifier have none of
     *   their own): the trigger recipes_target_store refuses a version whose dish, variant (through its dish) or
     *   modifier (through its group) is another store's, SQLSTATE 23514. It fires on INSERT and on an UPDATE of a
     *   target column or store_id only; closing a version (valid_to) does not run it.
     *
     * The rows that already break the rule are counted FIRST and the migration stops with their ids: it never
     * validates over them and never changes them (a person decides what such a row was meant to be).
     *
     * recipes and recipe_lines stay store settings, not under the tenant policy. Small tables (a few rows per dish);
     * each step takes its locks in a short transaction, waited for at most half of deadlock_timeout and tried again.
     * Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || !Schema::hasTable('recipes')) {
            return;
        }

        $found = [];
        foreach (self::OFFENDERS as $what => $query) {
            $ids = array_map(fn (object $row) => (int) $row->id, DB::select("{$query} ORDER BY 1 LIMIT 50"));
            if ($ids !== []) {
                $found[] = "{$what}: " . implode(', ', $ids);
            }
        }
        if ($found !== []) {
            throw new RuntimeException("Recipes that cross stores must be corrected by hand before they can be bound to their store (nothing was changed). " . implode('; ', $found));
        }

        foreach (self::UNIQUES as $table => $name) {
            $this->locked(function () use ($table, $name) {
                if ($this->constraint($table, $name) === null) {
                    DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} UNIQUE (id, store_id)");
                }
            });
        }

        foreach (self::KEYS as $name => [$child, $columns, $parent]) {
            $this->locked(function () use ($name, $child, $columns, $parent) {
                if ($this->constraint($child, $name) === null) {
                    DB::statement("ALTER TABLE {$child} ADD CONSTRAINT {$name} FOREIGN KEY ({$columns}) REFERENCES {$parent} (id, store_id) ON DELETE NO ACTION NOT VALID");
                }
            });
            $this->locked(function () use ($name, $child) {
                if ($this->constraint($child, $name) === false) {
                    DB::statement("ALTER TABLE {$child} VALIDATE CONSTRAINT {$name}");
                }
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION recipes_target_store() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                owner bigint;
            BEGIN
                IF NEW.product_id IS NOT NULL THEN
                    SELECT p.store_id INTO owner FROM products p WHERE p.id = NEW.product_id;
                ELSIF NEW.product_variant_id IS NOT NULL THEN
                    SELECT p.store_id INTO owner FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = NEW.product_variant_id;
                ELSIF NEW.modifier_id IS NOT NULL THEN
                    SELECT g.store_id INTO owner FROM modifiers m JOIN modifier_groups g ON g.id = m.modifier_group_id WHERE m.id = NEW.modifier_id;
                ELSE
                    -- A prepared ingredient: the composite key recipes_ingredient_store_foreign holds it
                    RETURN NEW;
                END IF;
                IF owner IS DISTINCT FROM NEW.store_id THEN
                    RAISE EXCEPTION 'recipes: the target of a recipe of store % belongs to another store', NEW.store_id
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);
        $this->locked(function () {
            if (!$this->hasTrigger()) {
                DB::statement('CREATE TRIGGER recipes_target_store BEFORE INSERT OR UPDATE OF product_id, product_variant_id, modifier_id, store_id ON recipes FOR EACH ROW EXECUTE FUNCTION recipes_target_store()');
            }
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql' || !Schema::hasTable('recipes')) {
            return;
        }

        $this->locked(fn () => DB::statement('DROP TRIGGER IF EXISTS recipes_target_store ON recipes'));
        DB::unprepared('DROP FUNCTION IF EXISTS recipes_target_store()');
        foreach (self::KEYS as $name => [$child]) {
            $this->locked(fn () => DB::statement("ALTER TABLE {$child} DROP CONSTRAINT IF EXISTS {$name}"));
        }
        foreach (self::UNIQUES as $table => $name) {
            $this->locked(fn () => DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}"));
        }
    }

    /** null: no such constraint; otherwise whether it is validated. */
    private function constraint(string $table, string $name): ?bool
    {
        $row = DB::selectOne("SELECT convalidated FROM pg_constraint WHERE conrelid = '{$table}'::regclass AND conname = ?", [$name]);

        return $row === null ? null : (bool) $row->convalidated;
    }

    private function hasTrigger(): bool
    {
        return (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = 'recipes'::regclass AND tgname = 'recipes_target_store' AND NOT tgisinternal)");
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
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
