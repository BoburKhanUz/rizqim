<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // CREATE / DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'branches_store_id_index';

    /**
     * Phase 8, H2-F: the storefront's lists read the working branches of every store they name, with their hours
     * (App\Domain\Marketplace\WorkingBranches). `branches` had its primary key only, so each store of a list read the whole
     * table. Built CONCURRENTLY: no lock that blocks a write.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::INDEX, 'branches', ['store_id']);
    }

    public function down(): void
    {
        DB::statement((DB::getDriverName() === 'pgsql' ? 'DROP INDEX CONCURRENTLY' : 'DROP INDEX') . ' IF EXISTS ' . self::INDEX);
    }
};
