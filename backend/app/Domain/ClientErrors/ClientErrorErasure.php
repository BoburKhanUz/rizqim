<?php

namespace App\Domain\ClientErrors;

use Illuminate\Support\Facades\DB;

/**
 * A privacy request (docs/OPERATIONS.md "Maxfiylik so'rovlari", §34): the stored error samples of one user are untied
 * from the person. Called next to AnalyticsErasure::forget by the user card's "Statistikasini o'chirish" and by
 * `php artisan analytics:forget-user`; each caller audits the count.
 *
 * - One UPDATE of the partitioned parent by user_id (every month and DEFAULT, each by its partial
 *   client_error_reports_user_id_index): user_id and store_id become NULL. A sample of a user never has a terminal
 *   (device_id is set only by the POS endpoint, which has no user). The row itself stays: its text was scrubbed
 *   before it was stored (ClientErrorScrubber), and the group's count does not change.
 * - Nothing else ties a person to a report: no address, no User-Agent, no name is stored.
 * - No row-level security on the table (not a tenant table); nothing cached, no ETag (RevisionMap NONE).
 */
final class ClientErrorErasure
{
    /** The user's stored samples */
    public function count(int $userId): int
    {
        return DB::table('client_error_reports')->where('user_id', $userId)->count();
    }

    /** Unties every stored sample of the user; returns how many rows it was */
    public function forget(int $userId): int
    {
        return (int) DB::table('client_error_reports')->where('user_id', $userId)->update(['user_id' => null, 'store_id' => null]);
    }
}
