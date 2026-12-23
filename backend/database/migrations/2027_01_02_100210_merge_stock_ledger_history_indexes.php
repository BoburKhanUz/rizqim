<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const HISTORY = 'stock_movements_ingredient_history_index';

    private const OTHER_KINDS = 'stock_movements_other_kinds_index';

    private const STATISTICS = 'stock_movements_scope_statistics';

    /**
     * Wave S (speed, docs/scale/RESULTS_A.md section 6 item 2): the ledger's indexes were twice its heap (L profile:
     * 550 MB against 260 MB), and every ledger row a sale writes paid for seven of them.
     *
     * 1. stock_movements_history_index (store_id, branch_id, ingredient_id, id DESC) and
     *    stock_movements_ingredient_id_index (ingredient_id) become ONE index (ingredient_id, id). An ingredient
     *    belongs to one store, so the leading column alone names the store; the index serves what the two served:
     *    "Harakatlar" of one ingredient, newest first, a page at a time (StockView::movements, read backwards), the
     *    foreign key check when an ingredient is deleted, and Ingredient::isReferenced. It is a third of the size of
     *    the two (kit M: 15 MB against 42 + 4 MB). In a store with several branches the page of one branch skips the
     *    rows the other branches wrote for the same ingredient.
     * 2. Extended statistics (dependencies) on (store_id, branch_id, ingredient_id): the three columns are not
     *    independent (an ingredient names its store, a branch names its store), and without this the planner took
     *    an ingredient of a branch for about forty times fewer rows than it has, and so chose to read ALL of them
     *    and sort over reading one page of the new index. The ANALYZE fills the statistics now; autovacuum keeps them.
     * 3. stock_movements_other_kinds_index (store_id, branch_id, id) WHERE kind <> 'sale': "Harakatlar" of one kind
     *    (kirim, tuzatish, isrof, qaytarish...) without an ingredient. Nearly every row of a ledger is a `sale`, so
     *    the page of any other kind had to read the whole branch to find its fifty rows (kit M: 78 888 rows read and
     *    thrown away for 51). The index holds only the rows that are not sales: a few pages per store, and a sale
     *    never writes to it.
     * 4. order_item_costs_store_id_sold_at_index goes: nothing filters or orders cost rows by sold_at (reports go by
     *    business_date or by the line's id).
     *
     * Order: the new indexes and the statistics first, then the drops, so no read is ever without an index.
     * Locks: CREATE / DROP INDEX CONCURRENTLY and ANALYZE take SHARE UPDATE EXCLUSIVE (no read and no insert waits;
     * each CONCURRENTLY step waits for the transactions open when it starts); CREATE STATISTICS takes the same lock
     * for an instant. An INVALID leftover of an interrupted build is rebuilt by ConcurrentIndex. Can be run again.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::HISTORY, 'stock_movements', ['ingredient_id', 'id']);
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE STATISTICS IF NOT EXISTS ' . self::STATISTICS . ' (dependencies) ON store_id, branch_id, ingredient_id FROM stock_movements');
            if (ConcurrentIndex::isInvalid(self::OTHER_KINDS)) {
                DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::OTHER_KINDS);
            }
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS ' . self::OTHER_KINDS . " ON stock_movements (store_id, branch_id, id) WHERE kind <> 'sale'");
            DB::statement('ANALYZE stock_movements');
        }
        ConcurrentIndex::drop('stock_movements_history_index', 'stock_movements');
        ConcurrentIndex::drop('stock_movements_ingredient_id_index', 'stock_movements');
        ConcurrentIndex::drop('order_item_costs_store_id_sold_at_index', 'order_item_costs');
    }

    public function down(): void
    {
        ConcurrentIndex::create('order_item_costs_store_id_sold_at_index', 'order_item_costs', ['store_id', 'sold_at']);
        ConcurrentIndex::create('stock_movements_ingredient_id_index', 'stock_movements', ['ingredient_id']);
        ConcurrentIndex::create('stock_movements_history_index', 'stock_movements', ['store_id', 'branch_id', 'ingredient_id', DB::getDriverName() === 'pgsql' ? 'id DESC' : 'id']);
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP STATISTICS IF EXISTS ' . self::STATISTICS);
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::OTHER_KINDS);
        }
        ConcurrentIndex::drop(self::HISTORY, 'stock_movements');
    }
};
