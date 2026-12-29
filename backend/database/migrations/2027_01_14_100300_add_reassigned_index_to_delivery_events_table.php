<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // Built and dropped CONCURRENTLY
    public $withinTransaction = false;

    private const NAME = 'delivery_events_reassigned_index';

    /**
     * Phase 7, K3-F2 (docs/PHASE7_PLAN.md, "Mijoz kuryerni qachon ko'radi"): the orders a courier was carrying and that went to somebody
     * else, asked for by every page that follows a courier (OrderTracking::trip()). A line per order given on: few, and written rarely.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::NAME, 'delivery_events', ['courier_id', 'occurred_at'], "type = 'reassigned'");
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::NAME, 'delivery_events');
    }
};
