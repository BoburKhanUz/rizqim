<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Built and dropped CONCURRENTLY: sales go on, no long lock
    public $withinTransaction = false;

    private const ONE_OPEN = 'menu_batches_one_open';

    private const DISH = 'menu_batches_dish_index';

    private const LINES = 'order_items_batch_id_index';

    /**
     * One pot is one cooking: a dish may have several open pots on a branch, so the unique index "one open batch per dish"
     * goes. A plain one keeps the reads of a dish's open (closed_at is null) and last closed pots; the lines of a pot are
     * found by an index too (what it sold: GET /owner/batches `last_yields`, the yield report).
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::DISH, 'menu_batches', ['branch_id', 'product_id', 'closed_at']);
        ConcurrentIndex::create(self::LINES, 'order_items', ['batch_id'], 'batch_id is not null');
        if (DB::getDriverName() === 'pgsql') {
            ConcurrentIndex::drop(self::ONE_OPEN, 'menu_batches');
        }
    }

    /** Fails while a dish has two open pots: close them first. */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            ConcurrentIndex::create(self::ONE_OPEN, 'menu_batches', ['branch_id', 'product_id', 'COALESCE(product_variant_id, 0)'], 'closed_at IS NULL', true);
        }
        ConcurrentIndex::drop(self::LINES, 'order_items');
        ConcurrentIndex::drop(self::DISH, 'menu_batches');
    }
};
