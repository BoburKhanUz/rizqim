<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // CREATE INDEX CONCURRENTLY (per partition) cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'fiscal_receipts_store_id_number_index';

    /**
     * A receipt marked by hand must not carry the number of a receipt we registered ourselves
     * (App\Domain\Fiscal\FiscalService::assertNumberFree): looked up in every month, by the number without its letter
     * case. Only numbered receipts are in it. Built the partitioned-journal way (ConcurrentIndex::createPartitioned),
     * so tills write on meanwhile; run again after an interruption, it repairs.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        ConcurrentIndex::createPartitioned(self::INDEX, 'fiscal_receipts', ['store_id', 'upper(receipt_number)'], 'receipt_number IS NOT NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // A partitioned index cannot be dropped CONCURRENTLY; dropping the parent index drops every month's with it
        DB::statement('DROP INDEX IF EXISTS ' . self::INDEX);
    }
};
