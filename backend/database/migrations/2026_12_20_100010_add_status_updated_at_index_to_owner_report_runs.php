<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // CREATE/DROP INDEX CONCURRENTLY cannot run inside a transaction
    public $withinTransaction = false;

    private const INDEX = 'owner_report_runs_status_updated_at_index';

    /**
     * Wave H: `reports:dispatch-daily` asks every minute for the nightly report runs the queue lost (status `pending`,
     * no sign of life for half an hour: OwnerDailyReports::requeueStale). Without this index that read every run of
     * every store (one row per store and day, kept 400 days). Built CONCURRENTLY: the reports queue goes on writing
     * its runs meanwhile; nothing on the till's path touches this table.
     */
    public function up(): void
    {
        ConcurrentIndex::create(self::INDEX, 'owner_report_runs', ['status', 'updated_at']);
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::INDEX, 'owner_report_runs');
    }
};
