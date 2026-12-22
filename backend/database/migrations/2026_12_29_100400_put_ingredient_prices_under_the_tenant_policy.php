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

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    /**
     * The keys of ingredient_prices that would delete or change its rows: constraint => [column, parent, the action
     * 2026_12_29_100110 created it with]. A table under the policy keeps none (the action runs as the table's owner,
     * past the policy: tests/Feature/Tenancy/TenantFkActionsTest.php): both become NO ACTION, as ingredient_id is.
     */
    private const KEYS = [
        'ingredient_prices_store_id_foreign' => ['store_id', 'stores', 'CASCADE'],
        'ingredient_prices_created_by_foreign' => ['created_by', 'users', 'SET NULL'],
    ];

    private ?float $retryUntil = null;

    /**
     * Wave A1, security review S3: ingredient_prices goes under the row-level security policy `tenant`
     * (App\Support\Tenancy\TenantRls::TABLES). What a store pays for its ingredients is what every cost and the whole
     * profit report are computed from: with TENANT_RLS on, a tenant transaction reads and writes its own store's
     * prices only, whatever the query says. Written by the owner's costing pages (a tenant request, its own store) and
     * read by them and by the sweeper of the `reports` queue (the login role, which the policy does not bind).
     * The dictionary (ingredients) and the recipes (recipes, recipe_lines) stay store settings, guarded by the store
     * scope and the cross-tenant route suite (TenantRlsInventoryTest::NOT_UNDER_RLS).
     *
     * With the policy, the keys that would delete or blank the journal's rows become NO ACTION: a store that has
     * prices, and the account that set one, cannot be hard-deleted from under them (the application retires an
     * employee and never hard-deletes a store that traded).
     *
     * The table is new with wave A1 (2026_12_29_100110), a few rows per ingredient: each step takes its locks
     * (ingredient_prices, and stores / users for the keys) in a short transaction, waited for at most half of
     * deadlock_timeout and tried again. Can be run again: a step already done is skipped.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || !Schema::hasTable('ingredient_prices')) {
            return;
        }

        foreach (self::KEYS as $name => [$column, $parent]) {
            $this->key($name, $column, $parent, 'NO ACTION');
        }

        $this->locked(function () {
            if (!$this->hasPolicy()) {
                DB::statement('CREATE POLICY tenant ON ingredient_prices USING (' . self::POLICY . ')');
            }
            DB::statement('ALTER TABLE ingredient_prices ENABLE ROW LEVEL SECURITY');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql' || !Schema::hasTable('ingredient_prices')) {
            return;
        }

        $this->locked(function () {
            DB::statement('ALTER TABLE ingredient_prices DISABLE ROW LEVEL SECURITY');
            DB::statement('DROP POLICY IF EXISTS tenant ON ingredient_prices');
        });

        foreach (self::KEYS as $name => [$column, $parent, $action]) {
            $this->key($name, $column, $parent, $action);
        }
    }

    private function hasPolicy(): bool
    {
        return (bool) DB::scalar("SELECT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = 'ingredient_prices'::regclass AND polname = 'tenant')");
    }

    /** Puts the key's ON DELETE action to $action (one statement: the key is never missing); nothing when it is that already. */
    private function key(string $name, string $column, string $parent, string $action): void
    {
        $code = ['NO ACTION' => 'a', 'CASCADE' => 'c', 'SET NULL' => 'n'][$action];
        $this->locked(function () use ($name, $column, $parent, $action, $code) {
            $now = DB::scalar("SELECT confdeltype FROM pg_constraint WHERE conrelid = 'ingredient_prices'::regclass AND conname = ? AND contype = 'f'", [$name]);
            if ($now === $code) {
                return;
            }
            DB::statement(
                'ALTER TABLE ingredient_prices ' . ($now === null ? '' : "DROP CONSTRAINT {$name}, ")
                . "ADD CONSTRAINT {$name} FOREIGN KEY ({$column}) REFERENCES {$parent} (id) ON DELETE {$action}",
            );
        });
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
