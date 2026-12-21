<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const DEBT = 'store_transactions_store_period_index';

    private const WALLET = 'store_wallet_transactions_store_period_index';

    /**
     * T2 (docs/BILLING.md "Davr akti"): the store's money statement reads one store's ledger rows of a period, in id
     * order, and the last row before / the first row after the period. Neither ledger had an index on store_id (only
     * the primary key, (order_id, type) and the partial keshbek index), so every statement — and the existing ledger
     * and wallet history lists, which filter by store too — scanned every store's rows.
     *
     * (store_id, created_at, id): the period is a range scan, "the last row before the period" one backward step.
     * Built CONCURRENTLY (writes to the ledgers go on, no lock; an INVALID leftover of an interrupted build is rebuilt
     * by ConcurrentIndex). No column is added or changed. Neither table is partitioned. Touches no cache.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::DEBT, 'store_transactions', ['store_id', 'created_at', 'id']);
        ConcurrentIndex::create(self::WALLET, 'store_wallet_transactions', ['store_id', 'created_at', 'id']);
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::WALLET, 'store_wallet_transactions');
        ConcurrentIndex::drop(self::DEBT, 'store_transactions');
    }
};
