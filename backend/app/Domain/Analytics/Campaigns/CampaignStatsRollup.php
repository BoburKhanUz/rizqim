<?php

namespace App\Domain\Analytics\Campaigns;

use App\Domain\Analytics\AnalyticsEvent;
use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\Customers\OrderCommission;
use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\OrderStatus;
use App\Services\Admin\Today\PlatformStats;
use App\Support\Partitions\PartitionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 17 (docs/ANALYTICS_PLAN.md row 17, 4.2, A.1, A.3; T4 design 3, 4): writes campaign_daily_stats — what
 * happened for a campaign on one Asia/Tashkent day. For the report's chart, the campaign list and the export; a
 * campaign's 30-day money comes from user_attributions x platform_customer_stats (CampaignReports).
 *
 * A row = (day, campaign) with anything to count:
 * - `visits`: Mini App sessions (user, session id) with an `app_open` of the campaign RECEIVED that day
 *   (analytics_events.campaign_id is the campaign the sign-in verified, never the client's claim; ids are checked
 *   against the real campaigns again here). 0 while the Mini App statistics are switched off.
 * - `signups`: customer accounts whose first touch (user_attributions) is the campaign, created that day;
 *   `phone_verified`: those of them with a verified phone now.
 * - `orders`, `gmv`, `commission`: the delivered customer orders (StoreCustomerRollup::CHANNELS, currently
 *   `delivered`, not soft-deleted) placed that day by the campaign's customers, their totals, and RIZQIM's commission
 *   of them read from the ledgers (OrderCommission: the rules of CommissionStats, per order). `first_orders`: those of
 *   them that are the customer's first delivered order on the platform (no earlier one at any store).
 *
 * The first touch is read live (user_attributions), so a customer whose statistics were erased is no longer counted
 * from the next run on, for every day a run rewrites. The nightly run rewrites the last RECENT_DAYS days, which picks
 * up an order delivered, cancelled or refunded soon after its day; the Sunday run rewrites EVERY day since the first
 * sign-up through a campaign (review M2: a refund later than RECENT_DAYS changes which of the customer's orders is the
 * first, and only a run of both days agrees about it again).
 *
 * Visits of a day older than the events (reviews I-1, M1): analytics_events keeps a few months
 * (config partitions.tables.analytics_events.online_months) and a run that counted the visits of an older day again
 * would write 0 over them. For a day that began before the first kept month (eventsKeptFrom) a run therefore never
 * lowers `visits`: it keeps the stored count when that is higher than what the remaining events give. Such a day's
 * other columns are rewritten as any day's (orders, first touches and ledgers are not pruned).
 *
 * A run is idempotent: in one transaction, under pg_advisory_xact_lock('campaign_daily_stats') (lock(); waited for at
 * most LOCK_WAIT), the days' rows are deleted and inserted again with INSERT ... SELECT through the query builder.
 * Nothing is read into PHP but the visits kept as above (the old days' rows with a visit, a week of them at most). At
 * most MAX_DAYS days a run, so no statement reads more than a week of orders and events; the backfill and the Sunday
 * run are the same code over more runs. Off (config analytics.attribution.enabled false): returns at once, no query.
 *
 * Runs in the queue or the console as the login role (it reads every store's orders and ledgers; never inside a
 * tenant transaction). No personal data is written: counts and sums.
 */
final class CampaignStatsRollup
{
    /** The nightly run rewrites this many days before today */
    public const RECENT_DAYS = 35;

    /** The most days one run (one job) rewrites */
    public const MAX_DAYS = 7;

    public const TIMEZONE = PlatformStats::TIMEZONE;

    /** pg_advisory_xact_lock(hashtext(LOCK_KEY)): every writer of the table (lock()) */
    public const LOCK_KEY = 'campaign_daily_stats';

    /** How long a run waits for the lock before it fails (the job is tried again; the next scheduled run repeats it) */
    public const LOCK_WAIT = '60s';

    /** Kept visits are written back this many rows a statement */
    private const KEEP_CHUNK = 500;

    private const COLUMNS = ['date', 'campaign_id', 'visits', 'signups', 'phone_verified', 'first_orders', 'orders', 'gmv', 'commission', 'computed_at'];

    public static function enabled(): bool
    {
        return AttributionRecorder::enabled();
    }

    /** Today, the Asia/Tashkent day (Y-m-d) */
    public static function today(?CarbonImmutable $now = null): string
    {
        return ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->toDateString();
    }

    /**
     * Takes the writers' lock until the end of the caller's transaction (call it inside one). Also for a writer of
     * what the table is counted from: AnalyticsErasure::forgetAttribution deletes a first touch under it, so a run
     * that read the row cannot write the person's sign-up and orders back after the erasure (review I-2).
     *
     * Lock order, everywhere: PlatformCustomerRollup::lock() first, then this one. A run takes only this one.
     *
     * @param  string|null  $wait  SET LOCAL lock_timeout for the rest of the transaction (a constant, never input)
     */
    public static function lock(?string $wait = null): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        if ($wait !== null) {
            DB::statement("SET LOCAL lock_timeout = '" . preg_replace('/[^0-9a-z]/i', '', $wait) . "'");
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
    }

    /**
     * The first Asia/Tashkent day (Y-m-d) all of whose events are still stored: analytics_events keeps whole UTC
     * months (App\Support\Partitions\PartitionManager::archivable uses the same cutoff), so the day in which the first
     * kept month begins has lost its first hours and is not it.
     */
    public static function eventsKeptFrom(?CarbonImmutable $now = null): string
    {
        $months = max(1, (int) PartitionManager::table('analytics_events')['online_months']);
        $start = PartitionManager::monthStart($now ?? CarbonImmutable::now())->subMonths($months - 1)->setTimezone(self::TIMEZONE);

        return ($start->equalTo($start->startOfDay()) ? $start : $start->addDay())->toDateString();
    }

    /**
     * Rewrites the rows of $days Tashkent days starting at $from (Y-m-d).
     *
     * @param  bool  $dryRun  count the rows a run would write, write nothing
     * @return array{from: string, to: string, rows: int}|null null while switched off; `rows`: the rows of those days
     */
    public function refresh(string $from, int $days = 1, bool $dryRun = false, ?CarbonImmutable $now = null): ?array
    {
        if (!self::enabled()) {
            return null;
        }
        $now ??= CarbonImmutable::now();
        $days = max(1, min(self::MAX_DAYS, $days));
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $from, self::TIMEZONE);
        $last = $first->addDays($days - 1);
        $computedAt = $now->utc()->format('Y-m-d H:i:s');
        $rows = $this->rows($first->utc()->format('Y-m-d H:i:s'), $first->addDays($days)->utc()->format('Y-m-d H:i:s'), $computedAt);
        $done = ['from' => $first->toDateString(), 'to' => $last->toDateString()];
        $stored = fn (): Builder => DB::table('campaign_daily_stats')->whereBetween('date', [$done['from'], $done['to']]);

        // The days of this run that began before the first kept month of events: their stored visits are a floor
        $keptFrom = self::eventsKeptFrom($now);
        $old = $done['from'] < $keptFrom
            ? fn (): Builder => $stored()->where('date', '<', $keptFrom)->where('visits', '>', 0)
            : null;

        if ($dryRun) {
            $keys = DB::query()->fromSub($rows, 'r')->select(['r.day', 'r.campaign_id']);
            if ($old !== null) {
                $keys->union($old()->select(['date', 'campaign_id']));
            }

            return $done + ['rows' => (int) DB::query()->fromSub($keys, 'k')->count()];
        }

        return $done + ['rows' => (int) DB::transaction(function () use ($rows, $stored, $old, $computedAt) {
            self::lock(self::LOCK_WAIT);
            $kept = $old === null ? [] : $old()->get(['date', 'campaign_id', 'visits'])->all();
            $stored()->delete();
            DB::table('campaign_daily_stats')->insertUsing(self::COLUMNS, $rows);
            foreach (array_chunk($kept, self::KEEP_CHUNK) as $chunk) {
                DB::table('campaign_daily_stats')->upsert(
                    array_map(fn (object $row): array => [
                        'date' => substr((string) $row->date, 0, 10), 'campaign_id' => (int) $row->campaign_id, 'visits' => (int) $row->visits, 'computed_at' => $computedAt,
                    ], $chunk),
                    ['date', 'campaign_id'],
                    ['visits' => DB::raw('GREATEST(campaign_daily_stats.visits, excluded.visits)')],
                );
            }

            return $stored()->count();
        })];
    }

    /**
     * The first day there is anything to count for: the day of the earliest first touch with a campaign (campaigns did
     * not exist before it). Null: nothing yet.
     */
    public function firstDay(): ?string
    {
        $earliest = DB::table('user_attributions')->whereNotNull('campaign_id')->min('created_at');

        return $earliest === null ? null : CarbonImmutable::parse((string) $earliest, 'UTC')->setTimezone(self::TIMEZONE)->toDateString();
    }

    /**
     * The rows of the days in [$from, $to) (UTC bounds of whole Tashkent days), in the order of COLUMNS.
     */
    private function rows(string $from, string $to, string $computedAt): Builder
    {
        // Timestamps are stored in UTC; the day is the Tashkent date (a class constant, not input)
        $day = fn (string $column): string => "(({$column} AT TIME ZONE 'UTC') AT TIME ZONE '" . self::TIMEZONE . "')::date";

        $visits = DB::table('analytics_events as e')
            ->join('campaigns as c', 'c.id', '=', 'e.campaign_id')
            ->where('e.received_at', '>=', $from)->where('e.received_at', '<', $to)
            ->where('e.event', AnalyticsEvent::APP_OPEN->value)
            ->where('e.source', AnalyticsEvent::SOURCE_MINIAPP)
            ->groupByRaw('1, 2')
            ->selectRaw($day('e.received_at') . ' AS day, e.campaign_id AS campaign_id, COUNT(DISTINCT (e.user_id, e.session_id)) AS visits, '
                . '0 AS signups, 0 AS phone_verified, 0 AS first_orders, 0 AS orders, 0::numeric AS gmv, 0::numeric AS commission');

        $signups = DB::table('user_attributions as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->whereNotNull('a.campaign_id')
            ->where('a.created_at', '>=', $from)->where('a.created_at', '<', $to)
            ->groupByRaw('1, 2')
            ->selectRaw($day('a.created_at') . ' AS day, a.campaign_id AS campaign_id, 0 AS visits, COUNT(*) AS signups, COUNT(u.phone_verified_at) FILTER (WHERE u.phone_verified_via IS DISTINCT FROM \'telegram\') AS phone_verified, '
                . '0 AS first_orders, 0 AS orders, 0::numeric AS gmv, 0::numeric AS commission');

        // The window's delivered customer orders placed by a campaign's customers
        $mine = fn (): Builder => $this->delivered('orders')
            ->join('user_attributions as a', 'a.user_id', '=', 'orders.user_id')
            ->whereNotNull('a.campaign_id')
            ->where('orders.created_at', '>=', $from)->where('orders.created_at', '<', $to);
        // An earlier delivered customer order of the same customer, at any store (read by orders(user_id, created_at, id))
        $earlier = $this->delivered('p', 'orders as p')
            ->whereColumn('p.user_id', 'orders.user_id')
            ->whereRaw('(p.created_at, p.id) < (orders.created_at, orders.id)')
            ->selectRaw('1');
        $orders = $mine()
            ->leftJoinSub(OrderCommission::perOrder($mine()->select('orders.id')), 'k', 'k.order_id', '=', 'orders.id')
            ->groupByRaw('1, 2')
            ->selectRaw($day('orders.created_at') . ' AS day, a.campaign_id AS campaign_id, 0 AS visits, 0 AS signups, 0 AS phone_verified, '
                . "COUNT(*) FILTER (WHERE NOT EXISTS ({$earlier->toSql()})) AS first_orders, "
                . 'COUNT(*) AS orders, COALESCE(SUM(orders.total_price), 0) AS gmv, COALESCE(SUM(k.commission), 0) AS commission', $earlier->getBindings());

        return DB::query()->fromSub($visits->unionAll($signups)->unionAll($orders), 'm')
            ->groupBy('m.day', 'm.campaign_id')
            ->selectRaw('m.day, m.campaign_id, SUM(m.visits)::int, SUM(m.signups)::int, SUM(m.phone_verified)::int, SUM(m.first_orders)::int, SUM(m.orders)::int, '
                . 'SUM(m.gmv), SUM(m.commission), ?::timestamp(0)', [$computedAt]);
    }

    /** Every store's delivered customer orders (as PlatformCustomerRollup), under the alias $alias */
    private function delivered(string $alias, ?string $table = null): Builder
    {
        return DB::table($table ?? $alias)
            ->where("{$alias}.status", OrderStatus::DELIVERED->value)
            ->whereIn("{$alias}.channel", StoreCustomerRollup::CHANNELS)
            ->whereNull("{$alias}.deleted_at")
            ->whereNotNull("{$alias}.created_at");
    }
}
