<?php

namespace Tests\Feature\Stock\Domain;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\StockReceipt;
use App\Models\Store;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\Stock\Api\StockApiFixtures;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * A2 security review, S4 (migration 2026_12_30_100100): the database keeps a stock row inside ONE store not only
 * when it is inserted but also when it is changed. The policy `tenant` looks at store_id alone and a foreign key is
 * satisfied by any store's parent, so without the trigger an UPDATE could point a store's receipt or balance at
 * another store's branch, ingredient or cash movement.
 */
class StockStoreMatchTest extends TestCase
{
    use RefreshDatabase;
    use StockApiFixtures;

    private const MIGRATION = 'migrations/2026_12_30_100100_create_stock_ledger_tables.php';

    private Ingredient $meat;

    private StockReceipt $receipt;

    private Store $other;

    private Branch $theirBranch;

    private Ingredient $theirMeat;

    private CashMovement $theirExpense;

    private function seedStock(): void
    {
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->receipt = $this->received($this->receive([[$this->meat, '10', 'kg', '900000']]));

        $this->other = $this->makeStore('Other Store');
        $this->theirBranch = $this->makeBranch($this->other, 'Their Branch');
        $this->theirMeat = $this->ingredient("Begona go'sht", 'kg', null, 'raw', $this->other);
        $this->theirExpense = $this->expense('meat', '100000', $this->theirBranch);
    }

    /**
     * @param  list<string>  $codes
     */
    private function assertRefused(array $codes, string $table, array $where, array $set, string $label): void
    {
        try {
            // A savepoint: the refusal undoes this statement only
            DB::transaction(fn () => DB::table($table)->where($where)->update($set));
            $this->fail("{$label}: not refused");
        } catch (QueryException $e) {
            $this->assertContains((string) $e->getCode(), $codes, "{$label}: {$e->getMessage()}");
        }
    }

    /**
     * Every way a stock row could be moved out of its store, and the changes that stay allowed.
     */
    private function assertStockRowsStayInTheirStore(string $who): void
    {
        $receipt = ['id' => $this->receipt->id];
        $balance = ['branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id];
        $this->assertSame(1, DB::table('ingredient_stocks')->where($balance)->count(), $who);

        // 23514: the trigger. Under the tenant role a new store_id may be refused by the policy first (42501)
        $this->assertRefused(['23514'], 'stock_receipts', $receipt, ['branch_id' => $this->theirBranch->id], "{$who}: a receipt to their branch");
        $this->assertRefused(['23514'], 'stock_receipts', $receipt, ['cash_movement_id' => $this->theirExpense->id], "{$who}: a receipt to their expense");
        $this->assertRefused(['23514', '42501'], 'stock_receipts', $receipt, ['store_id' => $this->other->id], "{$who}: a receipt to their store");
        $this->assertRefused(['23514'], 'ingredient_stocks', $balance, ['branch_id' => $this->theirBranch->id], "{$who}: a balance to their branch");
        $this->assertRefused(['23514'], 'ingredient_stocks', $balance, ['ingredient_id' => $this->theirMeat->id], "{$who}: a balance to their ingredient");
        $this->assertRefused(['23514', '42501'], 'ingredient_stocks', $balance, ['store_id' => $this->other->id], "{$who}: a balance to their store");
        // The ledger takes no UPDATE at all (append-only, SQLSTATE 23001)
        $this->assertRefused(['23001'], 'stock_movements', ['source_type' => 'receipt', 'source_id' => $this->receipt->id], ['branch_id' => $this->theirBranch->id], "{$who}: a ledger row to their branch");
        $this->assertRefused(['23001'], 'stock_movements', ['source_type' => 'receipt', 'source_id' => $this->receipt->id], ['ingredient_id' => $this->theirMeat->id], "{$who}: a ledger row to their ingredient");

        // Nothing moved
        $this->assertSame([$this->store->id, $this->branch->id, null], array_values((array) DB::table('stock_receipts')->where($receipt)->first(['store_id', 'branch_id', 'cash_movement_id'])), $who);
        $this->assertSame(1, DB::table('ingredient_stocks')->where($balance)->where('store_id', $this->store->id)->count(), $who);

        // What the application does is not in the way: a void marks the header, the ledger's writer moves the balance,
        // and a row may go to another branch of its OWN store
        $this->assertSame(1, DB::table('stock_receipts')->where($receipt)->update(['void_reason' => 'Sinov']), $who);
        $this->assertSame(1, DB::table('ingredient_stocks')->where($balance)->update(['quantity' => '9.5']), $who);
        $this->assertSame(1, DB::table('stock_receipts')->where($receipt)->update(['branch_id' => $this->otherBranch->id]), $who);
        $this->assertSame(1, DB::table('stock_receipts')->where($receipt)->update(['branch_id' => $this->branch->id, 'void_reason' => null]), $who);
    }

    public function test_a_stock_row_cannot_be_moved_to_another_stores_branch_ingredient_or_expense(): void
    {
        $this->seedStock();
        $this->assertStockRowsStayInTheirStore('login role');

        // As the role every tenant request's transaction runs in (CI job tests-app-role): the policy lets a store
        // change its own rows, so here the trigger is the only thing between a row and another store's parent
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null) {
            return;
        }
        DB::beginTransaction();
        try {
            DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$this->store->id}', true)");
            $this->assertSame($role, DB::scalar('SELECT current_user'));
            $this->assertStockRowsStayInTheirStore('tenant role');
        } finally {
            DB::rollBack();
        }
    }

    #[AsSchemaOwner]
    public function test_the_migration_makes_the_store_match_triggers_fire_on_update_too(): void
    {
        $migration = require database_path(self::MIGRATION);
        $definition = fn (string $table) => (string) DB::scalar("SELECT pg_get_triggerdef(oid) FROM pg_trigger WHERE tgrelid = '{$table}'::regclass AND tgname = '{$table}_store_match'");
        $assertTriggers = function () use ($definition): void {
            $this->assertStringContainsString('BEFORE INSERT OR UPDATE OF store_id, branch_id, cash_movement_id ON', $definition('stock_receipts'));
            $this->assertStringContainsString('BEFORE INSERT OR UPDATE OF store_id, branch_id, ingredient_id ON', $definition('ingredient_stocks'));
            // Append-only: its other trigger refuses every UPDATE
            $this->assertStringContainsString('BEFORE INSERT ON', $definition('stock_movements'));
            $this->assertStringContainsString('BEFORE DELETE OR UPDATE ON', (string) DB::scalar("SELECT pg_get_triggerdef(oid) FROM pg_trigger WHERE tgrelid = 'stock_movements'::regclass AND tgname = 'stock_movements_append_only'"));
        };

        // From nothing. Rolled back in order: the imports from photos came later and name the receipts they made
        (require database_path('migrations/2027_01_21_100100_create_stock_import_tables.php'))->down();
        $migration->down();
        $migration->up();
        $assertTriggers();

        // A database that ran the migration as it was first written (triggers on INSERT only) is brought up by a rerun
        foreach (['stock_receipts', 'ingredient_stocks'] as $table) {
            DB::statement("DROP TRIGGER {$table}_store_match ON {$table}");
            DB::statement("CREATE TRIGGER {$table}_store_match BEFORE INSERT ON {$table} FOR EACH ROW EXECUTE FUNCTION stock_row_store_match()");
        }
        $migration->up();
        $assertTriggers();
        $migration->up();
        $assertTriggers();

        // And the triggers it made do refuse
        $this->seedStock();
        $this->assertStockRowsStayInTheirStore('schema owner');
    }
}
