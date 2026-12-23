<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'stock_movements_waste_index';

    /**
     * Wave S (speed, docs/scale/RESULTS_A.md section 6 item 1): the waste report (Chiqit, WasteReport::ingredients)
     * reads the `waste` rows of a branch in a period by when they happened. `waste` rows are a few in a hundred
     * thousand (a store's ledger is `sale` rows), and no index named the kind: the cooked-void half read every row of
     * the branch in the period and threw all of them away (L profile: 99 969 rows read, 0 returned, 75 389 buffers,
     * 45 ms mean and 123 ms at most); the write-off half walked the `waste` rows of EVERY store's write-offs on the
     * ledger's unique key.
     *
     * (store_id, branch_id, occurred_at) WHERE kind = 'waste': both halves of the report read their branch's rows of
     * the period and nothing else. The index holds only the `waste` rows, so it costs a sale nothing (a `sale` row
     * is not in it) and stays a few pages per store.
     *
     * Built CONCURRENTLY: SHARE UPDATE EXCLUSIVE on the ledger, which blocks no read and no insert (the sweeper and
     * the stock-in form keep writing); it waits for the transactions open when it starts, twice. An INVALID leftover
     * of an interrupted build is dropped and rebuilt. No column is added or changed. Nothing on the sale path reads
     * or writes stock_movements. Can be run again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('stock_movements', fn (Blueprint $table) => $table->index(['store_id', 'branch_id', 'occurred_at'], self::INDEX));

            return;
        }
        if (ConcurrentIndex::isInvalid(self::INDEX)) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
        }
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS ' . self::INDEX . " ON stock_movements (store_id, branch_id, occurred_at) WHERE kind = 'waste'");
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::INDEX, 'stock_movements');
    }
};
