<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'order_assignments_current_index';

    /**
     * Phase 7, review of K1-S2: every minute CheckUnacceptedAssignmentsJob asks for the running assignments of the last
     * 24 hours that are 15 minutes old, of every store, in parts of (assigned_at, id). The table had its primary key only,
     * so each run read all of it.
     *
     * Cost: one index entry per assignment, another when it is closed (it leaves this index). Built CONCURRENTLY: no lock
     * that blocks an assignment. An INVALID leftover of an interrupted build is rebuilt by running the migration again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (ConcurrentIndex::isInvalid(self::INDEX)) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
        }
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS ' . self::INDEX . ' ON order_assignments (assigned_at, id) WHERE is_current');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
    }
};
