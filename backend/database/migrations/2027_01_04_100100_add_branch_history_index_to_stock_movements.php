<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'stock_movements_branch_history_index';

    /**
     * Wave V (docs/scale/RESULTS_A.md section 10): "Harakatlar" of a branch without an ingredient
     * (StockView::movements: WHERE store_id = ? AND branch_id = ? [AND id < cursor] ORDER BY id DESC LIMIT 51, also
     * with kind = 'sale' or with dates) had no index of its own. PostgreSQL walked the primary key backwards through
     * EVERY store's rows and threw away what was not this branch's: the more stores keep stock, the more rows a page
     * costs (kit M spread over 300 branches: 15 092 rows read and thrown away for 51, 348 buffers), and a branch that
     * has not moved for a while pays for everything written since (a quiet second branch: all 507 840 rows of the
     * ledger, 11 600 buffers, 42 ms; the request p95 172 ms against 80 ms).
     *
     * (store_id, branch_id, id): a page is 51 neighbouring index entries of the branch, whatever the other stores
     * wrote (the same reads: 56 buffers and 0.1-0.3 ms, 4 buffers and 0.04 ms). store_id leads, although a branch
     * names its store, for the second reader: StockView::movements bounds its page by the branch's newest id,
     * `id <= (SELECT max(id) ... WHERE store_id = ? AND branch_id = ?)`, and that must be answered from the index
     * alone (also when the tenant policy adds its own store_id condition). With (branch_id, id) the store condition
     * needed the row, and the planner then preferred the primary key for the bound itself.
     *
     * No index is dropped for it: the primary key is the key, (store_id, branch_id, posted_at) serves the go-live
     * reads of the sweep and of low stock, and stock_movements_other_kinds_index (the same columns, WHERE kind <>
     * 'sale') stays the page of a rare kind (this index would read the branch's sales to find them).
     *
     * Cost: one more index entry per ledger row, written at the right edge of the branch's range (0.5 million rows:
     * 19 MB next to a 69 MB heap and 117 MB of other indexes).
     *
     * Built CONCURRENTLY: SHARE UPDATE EXCLUSIVE on the ledger, which blocks no read and no insert (the sweeper and
     * the stock-in form keep writing); it waits for the transactions open when it starts, twice. The build reads the
     * ledger once (0.5 million rows: about 0.3 s). An INVALID leftover of an interrupted build is dropped and
     * rebuilt by ConcurrentIndex. No column is added or changed. Nothing on the sale path reads or writes
     * stock_movements. Can be run again.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::INDEX, 'stock_movements', ['store_id', 'branch_id', 'id']);
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::INDEX, 'stock_movements');
    }
};
