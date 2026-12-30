<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    /**
     * The delivery service of an order is charged once (LedgerService::bookDeliveryService checks it under the store's lock;
     * this is what stands behind the check). By the sign of the charge: what RIZQIM bears of a refund is written off by rows
     * of the other sign, one a refund. Partial: no other ledger row gets an entry. Built without blocking a write.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        ConcurrentIndex::create('store_transactions_delivery_service_unique', 'store_transactions', ['order_id'], "type = 'delivery_service' AND amount > 0", true);
        ConcurrentIndex::create('store_wallet_transactions_delivery_service_unique', 'store_wallet_transactions', ['order_id'], "type = 'delivery_service' AND amount < 0", true);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS store_transactions_delivery_service_unique');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS store_wallet_transactions_delivery_service_unique');
    }
};
