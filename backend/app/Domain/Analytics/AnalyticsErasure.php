<?php

namespace App\Domain\Analytics;

use App\Domain\Analytics\Attribution\LaunchMarker;
use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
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
     * privacy request does with it. Each table here has a literal DB::table('<table>') statement below.
     *
     * @var array<string, string>
     */
    public const COVERED = [
        'analytics_events' => 'deleted: every stored Mini App event of the user, in every month',
        'user_attributions' => 'deleted: the first-touch row (campaign, store link, friend)',
        'pending_attributions' => "deleted: the bot's parked link of the user's Telegram id",
        // T4 step 13 (T4 design 2, Q5; B0 review outcomes): the copy of the deleted attribution, reset together. The
        // order totals of the row stay (KEPT's reasoning); the next nightly run counts the person as organic. The
        // anonymous cohort cells of older months follow on the Sunday run (forgetAttribution's comment)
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

    /** The user's stored events, attribution rows and the rollup's copy of the attribution (the user card shows it) */
    public function count(int $userId): int
    {
        return DB::table('analytics_events')->where('user_id', $userId)->count()
            + DB::table('user_attributions')->where('user_id', $userId)->count()
            + $this->pending($userId)->count()
            + $this->attributionCopy($userId)->count();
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
     *
     * T4 step 13: the nightly rollup's copy of the first touch (platform_customer_stats: campaign_id,
     * attributed_store_id, acquisition) is reset in the same call; the row's order totals stay (KEPT's reasoning) and
     * the next run, finding no first-touch row, writes the person as organic again. A row that holds no copy is not
     * touched and not counted.
     *
     * Review A S1: the delete and the reset are one transaction that first takes the rollup's own advisory lock
     * (PlatformCustomerRollup::lock). Without it a batch that had read the first-touch row before this delete wrote
     * the campaign back after this reset. With it the two wait for each other: after a batch, this resets what the
     * batch wrote; before a batch, the batch finds no row to copy. The wait is one batch (a second or two; never
     * more than the job's timeout). The launch marker is a cache key: forgotten after the commit.
     *
     * What "at once" covers (review A N1): the person's own row — and with it every report that counts customers by
     * campaign, store link or segment from platform_customer_stats. The cohort CELLS (platform_cohort_stats: counts
     * and sums by month and segment, no person in them) are rewritten by the runs: the previous and the current month
     * the next night, the cells of older order months on Sunday's full run. Until then an older month's
     * `campaign:<id>` cell still includes the person's orders as one anonymous count among the campaign's customers;
     * to move them the same day run `analytics:platform-customers-backfill`. The same holds for campaign_daily_stats
     * (its own section of docs/OPERATIONS.md).
     *
     * Review I-2 (T4 step 17): the campaign rollup's lock (CampaignStatsRollup::lock) is taken in the same transaction,
     * AFTER the customers' one — that order everywhere, so the two cannot deadlock (a campaign run takes only its own).
     * Without it a campaign run that had read the first-touch row before this delete wrote the person's sign-up and
     * orders into the days' counts after it, where they stayed until the next run of those days. With it this waits
     * for a running run (a week of days: seconds) and the next run counts without the person.
     */
    public function forgetAttribution(int $userId): int
    {
        $deleted = (int) DB::transaction(function () use ($userId) {
            PlatformCustomerRollup::lock();
            CampaignStatsRollup::lock();

            return (int) DB::table('user_attributions')->where('user_id', $userId)->delete()
                + (int) $this->pending($userId)->delete()
                + (int) $this->attributionCopy($userId)->update(['campaign_id' => null, 'attributed_store_id' => null, 'acquisition' => Acquisition::ORGANIC->value]);
        });
        LaunchMarker::forget($userId);

        return $deleted;
    }

    /** The user's rollup row while it still holds a copy of their first touch */
    private function attributionCopy(int $userId): Builder
    {
        return DB::table('platform_customer_stats')->where('user_id', $userId)->where(fn (Builder $row) => $row
            ->whereNotNull('campaign_id')->orWhereNotNull('attributed_store_id')->orWhere('acquisition', '<>', Acquisition::ORGANIC->value));
    }

    private function pending(int $userId): Builder
    {
        return DB::table('pending_attributions')->whereIn('telegram_id', DB::table('users')->where('id', $userId)->whereNotNull('telegram_id')->select('telegram_id'));
    }
}
