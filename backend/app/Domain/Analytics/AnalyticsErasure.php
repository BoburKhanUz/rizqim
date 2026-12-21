<?php

namespace App\Domain\Analytics;

use App\Domain\Analytics\Attribution\LaunchMarker;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A privacy request (docs/OPERATIONS.md "Maxfiylik so'rovlari: statistikani o'chirish"): every stored Mini App event of
 * one user. Used by the user card's "Statistikasini o'chirish" (POST /admin/users/{id}/forget-analytics) and by
 * `php artisan analytics:forget-user`; each caller audits it.
 *
 * - One DELETE of the partitioned parent by user_id: every month and DEFAULT (not pruned by received_at, a user's rows
 *   can be in any month), each read by its analytics_events_user_id_index. Writes nothing else: no other table, no
 *   cache, no ETag (analytics_events is RevisionMap NONE).
 * - analytics_events has no row-level security (not a tenant table, TenantRlsInventoryTest MIXED): no tenant role and
 *   no TenantRls::asApp are needed.
 * - Events are never anonymous: the ingestion stores only a token's user (EventIngestor), so these are all of the
 *   person's rows. The daily aggregates of step 16 are anonymous counts and are not touched.
 * - T3 step 4: also the person's attribution — the user_attributions row (which campaign, store link or friend
 *   brought the account), any pending_attributions row of their Telegram id and the launch marker in the cache
 *   (forgetAttribution). count() and forget() include those rows.
 * - Backups and point-in-time recovery keep the deleted rows until they age out (docs/OPERATIONS.md).
 */
final class AnalyticsErasure
{
    /**
     * The statistics tables that name a person and are cleared by forget(): table => what happens to the person's
     * rows. tests/Feature/Analytics/AnalyticsErasureInventoryTest compares the schema with this list, KEPT and its own
     * list of the tables that are not statistics: every table with a person column (user_id, telegram_id, phone, ...)
     * must be in exactly one of the three, so a new table with a person in it cannot be added without deciding what a
     * privacy request does with it. Each table here has a literal DB::table('<table>') statement below
     * (platform_customer_stats: from T4 step 13, until then the test holds it as pending).
     *
     * @var array<string, string>
     */
    public const COVERED = [
        'analytics_events' => 'deleted: every stored Mini App event of the user, in every month',
        'user_attributions' => 'deleted: the first-touch row (campaign, store link, friend)',
        'pending_attributions' => "deleted: the bot's parked link of the user's Telegram id",
        // T4 step 13 (T4 design 2, Q5; B0 review outcomes): the copy of the deleted attribution, reset together. The
        // order totals of the row stay (KEPT's reasoning); the next nightly run counts the person as organic
        'platform_customer_stats' => 'the copy of the deleted attribution is reset: campaign_id and attributed_store_id set NULL, acquisition set to organic (0); the order totals stay',
    ];

    /**
     * The statistics tables that name a person and are NOT touched by forget(): table => why.
     *
     * @var array<string, string>
     */
    public const KEPT = [
        // T4 design 2, Q5 (the lawyer confirms the sentence with privacy policy 1.1)
        'store_customer_stats' => "a total of the customer's orders at one store, kept on the orders' own basis (receipts, money) for as long as the orders; a deleted row would be rebuilt from them the same night",
        'client_error_reports' => "not statistics: the apps' error samples; the same privacy request unlinks them from the person (ClientErrorErasure sets user_id and store_id NULL)",
    ];

    /** The user's stored events and attribution rows (the user card shows it) */
    public function count(int $userId): int
    {
        return DB::table('analytics_events')->where('user_id', $userId)->count()
            + DB::table('user_attributions')->where('user_id', $userId)->count()
            + $this->pending($userId)->count();
    }

    /** Deletes every stored event and the attribution of the user; returns how many rows went */
    public function forget(int $userId): int
    {
        return (int) DB::table('analytics_events')->where('user_id', $userId)->delete() + $this->forgetAttribution($userId);
    }

    /**
     * Deletes the user's first-touch row, the links parked for their Telegram id and the launch marker; returns how
     * many rows went. The users row itself (referred_by, the referral bonus rule) is not statistics and stays; the
     * copy of it in the deleted row (user_attributions.referrer_user_id) goes with the row. On the other side, when
     * the person erased is somebody's REFERRER, their id stays in those other customers' rows
     * (user_attributions.referrer_user_id) exactly as it stays in their users.referred_by: it is the friend's
     * first touch and the bonus rule's record, not statistics about the person erased.
     */
    public function forgetAttribution(int $userId): int
    {
        $deleted = (int) DB::table('user_attributions')->where('user_id', $userId)->delete() + (int) $this->pending($userId)->delete();
        LaunchMarker::forget($userId);

        return $deleted;
    }

    private function pending(int $userId): Builder
    {
        return DB::table('pending_attributions')->whereIn('telegram_id', DB::table('users')->where('id', $userId)->whereNotNull('telegram_id')->select('telegram_id'));
    }
}
