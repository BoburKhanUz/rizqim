<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'stock_movements_occurred_index';

    /**
     * Wave A3 (nazorat, design 2.3): a stock count and its variance report read the ledger by WHEN A THING HAPPENED,
     * not by when it was posted: "everything of this branch and ingredient that happened after the count" (posting a
     * count) and "between the two counts" (the variance). The A2 indexes are by id and by posted_at.
     *
     * (store_id, branch_id, ingredient_id, occurred_at). Built CONCURRENTLY (the sweeper and the stock-in form keep
     * writing; an INVALID leftover of an interrupted build is rebuilt by ConcurrentIndex). No column is added or
     * changed. Nothing on the sale path reads or writes stock_movements. Can be run again.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::INDEX, 'stock_movements', ['store_id', 'branch_id', 'ingredient_id', 'occurred_at']);
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::INDEX, 'stock_movements');
    }
};
