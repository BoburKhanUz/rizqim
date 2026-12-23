<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'payments_shift_store_order_index';

    /**
     * Wave S (speed fixes, docs/scale/RESULTS_A.md 6.2): "has this order a paid or refunded payment on a shift?" is
     * what tells an online sale from a till sale (DayReport::paidOnAShift) in the profit report, the day report, the
     * hourly sales and the accountant's workbook. Asked for a month of a store's orders, PostgreSQL answered it by
     * reading the payments of EVERY store (a hash anti join over a sequential scan: 153 657 rows read, 130 893 thrown
     * away, three times per view of the profit report), so one owner's report grew with everybody's payments.
     *
     * This partial index holds exactly the payments the question is about (on a shift, paid or refunded), by store and
     * order; the query names the store, so it reads this store's entries alone, from the index, without the table.
     *
     * Cost on the payment path: one more index entry per till payment (those have a shift), none for an online
     * payment (no shift). Built CONCURRENTLY: no lock that blocks a till's insert or update; the build reads the table
     * once (about a second per million payments) and waits for the transactions open at that moment to end. An
     * INVALID leftover of an interrupted build is rebuilt by running the migration again. payments is not
     * partitioned. Touches no cache.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (ConcurrentIndex::isInvalid(self::INDEX)) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
        }
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS ' . self::INDEX . " ON payments (store_id, order_id) WHERE shift_id IS NOT NULL AND status IN ('paid', 'refunded')");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
    }
};
