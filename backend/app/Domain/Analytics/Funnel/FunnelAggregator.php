<?php

namespace App\Domain\Analytics\Funnel;

use App\Domain\Analytics\AnalyticsEvent;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\FunnelDaily;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Admin\Today\PlatformStats;
use App\Support\Partitions\PartitionManager;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 16 (docs/ANALYTICS_PLAN.md 4.1, row 16; T4 design 3, 4): counts the Mini App funnel of one local day, or of
 * one ended ISO week, from analytics_events into analytics_funnel_daily and analytics_product_daily. Run by
 * App\Jobs\AggregateFunnelJob on the `reports` queue, never by a request.
 *
 * What is counted:
 * - A session is (user_id, session_id). It did a step when it has at least one event of it in the window, so a
 *   repeated event (a page opened again, a resent batch) changes nothing. The window is the day the event was
 *   RECEIVED (received_at: partition pruning and the BRIN index): a session across midnight counts in both days.
 * - The steps are cumulative: a session that did a later step did every earlier one, also when the earlier event is
 *   not in the window (a cart kept from yesterday, a session open across midnight, an old client that sends no
 *   store_view). So store_view = store_view or any later step, add_to_cart = add_to_cart or checkout or ordered,
 *   checkout = checkout or ordered, confirmed = confirmed or delivered: no step is ever larger than the one before.
 * - The ids in an event are what the app sent. An event about a store that does not exist is dropped; a
 *   product_view / add_to_cart is dropped unless the product is that store's (the join to the real stores and
 *   products). Staff and blocked accounts were dropped at ingestion (EventIngestor::excluded).
 * - order_placed names an order the ingestion verified (the caller's own); here it is joined to the order again
 *   (same user, same store) and one order counts once (the first event of the order). The last two steps are the
 *   order's state NOW. `confirmed` is not the same test for every payment method: an online method (OrderSla::
 *   onlineMethods) is confirmed when it is paid (payment_status paid, or refunded after it), whatever the store did;
 *   any other method (cash, a card at the door) is confirmed when the store took the order (any status but new,
 *   canceled, rejected), paid or not. `delivered` = status delivered (and always counts as confirmed). The night
 *   runs of D-1 and D-2 pick up what changed after the day.
 * - orders_without_session: customer orders of the Mini App and the mobile app (OrderChannel::customerValues: channel
 *   telegram / mobile) placed in the window whose order_placed event never came (the app was closed, an old client,
 *   the mobile app, which sends no events). Orders of accounts whose events are never stored (staff, store-bound,
 *   platform and blocked accounts: the rule of EventIngestor::excluded, in SQL) are left out: they cannot have an
 *   event. They are in every order report, only not in the funnel's steps.
 *
 * Rows (FunnelDaily):
 * - platform rows (store_id 0, grain day, the Asia/Tashkent day): one per platform (0 = all) and campaign (0 = none,
 *   -1 = all), written by one GROUPING SETS pass, so "all" is a row of its own and never a sum. A session's platform
 *   is the largest code of its events in the day (one client sends one), its campaign the verified campaign of its
 *   app_open. A session of an unknown platform (code 0) is in the "all" rows only. orders_without_session is in the
 *   (all, all) row only (an order without a session has neither a platform nor a campaign). The (all, all) row is
 *   written also for a day with no event.
 * - store rows (platform 0, campaign -1), at WEEK grain only, the store's own ISO week (nobody reads a store's day:
 *   the owner is shown whole weeks, the team the platform rows): `users` = distinct customers with any event of the
 *   store (the owner's minimum group size is checked against it), `sessions` and the steps from the store's own
 *   events and orders, where one customer adds at most SESSIONS_PER_USER sessions to each count (one account opening
 *   the app fifty times is not fifty visitors' worth of funnel). A week row is a count of its own over the week's
 *   events (a session of two days is one session), never a sum of days. Written only once the week has ended in the
 *   store's time zone: a running week has no row, so no part of a week can be read or subtracted.
 * - product rows (analytics_product_daily, the store's local day): sessions that viewed the product, sessions that
 *   added it to the cart, and the quantity of it in the Mini App orders placed that day that are delivered now (the
 *   line's variant names the product; a combo counts as the combo, as OwnerAnalyticsService::topProductRows; a line
 *   without a variant, or of a variant that is no longer this store's, is left out).
 *
 * Final rows (the erasure rule): a day, or a zone's week, that was counted after it ended and ended FINAL_AFTER_DAYS
 * or more days ago is final: a run leaves its rows as they are (`skipped: final`). So once the night runs of D-1 and
 * D-2 are over, a number a store has seen never changes again: deleting one customer's events (AnalyticsErasure)
 * cannot be read off as "last week lost one session". To count a final day or week again its rows are deleted by
 * hand first (docs/OPERATIONS.md 40).
 *
 * Retention: a window that starts before the first month analytics_events still keeps (config partitions.tables.
 * analytics_events.online_months) is refused (`skipped: retention`): its events are gone, a count would write zeros
 * over real numbers.
 *
 * How it is written: one transaction per run under pg_advisory_xact_lock; the scope's rows are deleted and written
 * again with INSERT ... SELECT through the query builder (RevisionQueryBuilder; both tables are RevisionMap NONE), so
 * a run is idempotent and two runs of one day are serialised. No row comes to PHP. Readers see the old rows until the
 * commit. Runs as the login role (a queue worker is never tenant-bound), which the policy `tenant` does not bind.
 * A day reads its events twice (the platform rows: every event; the product rows: the product events), a week once
 * per time zone. No temporary table: the login role does no DDL.
 *
 * Off (config analytics.enabled false): returns at once, no query.
 */
final class FunnelAggregator
{
    private const FUNNEL_COLUMNS = [
        'date', 'grain', 'store_id', 'platform', 'campaign_id', 'sessions', 'users', 'store_view_sessions', 'add_to_cart_sessions',
        'checkout_sessions', 'order_sessions', 'confirmed_sessions', 'delivered_sessions', 'orders_without_session', 'computed_at',
    ];

    private const PRODUCT_COLUMNS = ['date', 'store_id', 'product_id', 'view_sessions', 'add_to_cart_sessions', 'ordered_quantity', 'computed_at'];

    /**
     * An order_placed is received at most a day after its order was made (EventIngestor::resolveOrders), plus the
     * margin for the clocks of two app containers: the months an order's event can be in.
     */
    private const ORDER_EVENT_HOURS = 25;

    /**
     * The steps of a session (`sess` left joined to its orders `so`), cumulative: a later step implies every earlier
     * one, so no count is larger than the one before it.
     */
    private const STEPS = '(sess.store_view or sess.add_to_cart or sess.checkout or so.user_id is not null) as store_view,
                       (sess.add_to_cart or sess.checkout or so.user_id is not null) as add_to_cart,
                       (sess.checkout or so.user_id is not null) as checkout,
                       (so.user_id is not null) as ordered,
                       coalesce(so.confirmed or so.delivered, false) as confirmed,
                       coalesce(so.delivered, false) as delivered';

    /** A day or week that ended this many days ago, and was counted after it ended, is never written again */
    public const FINAL_AFTER_DAYS = 2;

    /** The most sessions one customer adds to each count of a store's week row */
    public const SESSIONS_PER_USER = 3;

    public const SKIPPED_RETENTION = 'retention';

    public const SKIPPED_FINAL = 'final';

    public const SKIPPED_NOT_ENDED = 'not_ended';

    public static function enabled(): bool
    {
        return (bool) config('analytics.enabled');
    }

    /**
     * The platform rows and the product rows of the local day $date (Y-m-d). `skipped`: null when written, else why
     * nothing was (SKIPPED_RETENTION, SKIPPED_FINAL).
     *
     * @return array{date: string, platform_rows: int, product_rows: int, skipped: string|null}|null null while switched off
     */
    public function day(string $date): ?array
    {
        if (!self::enabled()) {
            return null;
        }
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
        $date = $day->toDateString();
        $now = CarbonImmutable::now('UTC');
        $skipped = fn (string $why): array => ['date' => $date, 'platform_rows' => 0, 'product_rows' => 0, 'skipped' => $why];
        if (!self::retained($date)) {
            return $skipped(self::SKIPPED_RETENTION);
        }

        return DB::transaction(function () use ($date, $now, $skipped): array {
            self::lock("analytics_funnel_daily:day:{$date}");
            [$from, $to] = self::window($date, PlatformStats::TIMEZONE, 1);
            // Final: the (all, all) platform row is written by every run of the day, so it tells when the last one was
            if (self::closed($to, $now) && $this->dayRow($date)->where('store_id', FunnelDaily::PLATFORM_STORE)->where('computed_at', '>=', $to)->exists()) {
                return $skipped(self::SKIPPED_FINAL);
            }
            $zones = [];
            foreach ($this->timezones() as $timezone => $stored) {
                $zones[] = [...self::window($date, $timezone, 1), $stored];
                // A zone east of Tashkent starts its day earlier
                if (!self::kept($zones[array_key_last($zones)][0], $now)) {
                    return $skipped(self::SKIPPED_RETENTION);
                }
            }

            $this->dayRow($date)->delete();
            DB::table('analytics_product_daily')->where('date', $date)->delete();
            $stamp = $now->format('Y-m-d H:i:s');
            $platform = $this->insertFunnel($this->platformSql($date, $from, $to, $stamp));
            $products = 0;
            foreach ($zones as [$zoneFrom, $zoneTo, $stored]) {
                $products += $this->insertProducts($this->productSql($date, $zoneFrom, $zoneTo, $stored, $stamp));
            }

            return ['date' => $date, 'platform_rows' => $platform, 'product_rows' => $products, 'skipped' => null];
        });
    }

    /**
     * The stores' week rows of the ISO week $date (Y-m-d) is in; the row's date is the week's Monday. Per time zone:
     * written only when the week has ended there, its events are all still kept and it is not final. `skipped`: null
     * when at least one zone was written, else why none was (SKIPPED_NOT_ENDED, SKIPPED_RETENTION, SKIPPED_FINAL).
     *
     * @return array{week: string, store_rows: int, skipped: string|null}|null null while switched off
     */
    public function week(string $date): ?array
    {
        if (!self::enabled()) {
            return null;
        }
        $monday = self::monday($date);
        $now = CarbonImmutable::now('UTC');

        return DB::transaction(function () use ($monday, $now): array {
            self::lock("analytics_funnel_daily:week:{$monday}");

            $stores = 0;
            $written = false;
            $skipped = null;
            foreach ($this->timezones() as $timezone => $stored) {
                [$from, $to] = self::window($monday, $timezone, 7);
                $zoneStores = fn () => DB::table('stores')->whereIn('timezone', $stored)->select('id');
                $why = match (true) {
                    $to > $now->format('Y-m-d H:i:s') => self::SKIPPED_NOT_ENDED,
                    !self::kept($from, $now) => self::SKIPPED_RETENTION,
                    self::closed($to, $now) && $this->weekRow($monday)->whereIn('store_id', $zoneStores())->where('computed_at', '>=', $to)->exists() => self::SKIPPED_FINAL,
                    default => null,
                };
                if ($why !== null) {
                    $skipped ??= $why;

                    continue;
                }
                $this->weekRow($monday)->whereIn('store_id', $zoneStores())->delete();
                $stores += $this->insertFunnel($this->storeSql($monday, FunnelDaily::GRAIN_WEEK, $from, $to, $stored, $now->format('Y-m-d H:i:s')));
                $written = true;
            }

            return ['week' => $monday, 'store_rows' => $stores, 'skipped' => $written ? null : $skipped];
        });
    }

    /**
     * Whether the events of the local day $date (Asia/Tashkent), or of the $days days from it, are all still kept:
     * the window does not start before the first month analytics_events keeps.
     */
    public static function retained(string $date, int $days = 1): bool
    {
        return self::kept(self::window($date, PlatformStats::TIMEZONE, $days)[0], CarbonImmutable::now('UTC'));
    }

    /** Whether the ISO week of Monday $monday has ended in $timezone */
    public static function weekEnded(string $monday, string $timezone = PlatformStats::TIMEZONE): bool
    {
        return self::window($monday, $timezone, 7)[1] <= CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
    }

    /** Whether a window that starts at $from (UTC, Y-m-d H:i:s) is inside the months analytics_events keeps */
    private static function kept(string $from, CarbonImmutable $now): bool
    {
        $months = max(1, (int) PartitionManager::table('analytics_events')['online_months']);

        return $from >= PartitionManager::monthStart($now)->subMonths($months - 1)->format('Y-m-d H:i:s');
    }

    /** Whether a window that ended at $to (UTC, Y-m-d H:i:s) ended FINAL_AFTER_DAYS or more days ago */
    private static function closed(string $to, CarbonImmutable $now): bool
    {
        return $to <= $now->subDays(self::FINAL_AFTER_DAYS)->format('Y-m-d H:i:s');
    }

    private function dayRow(string $date): Builder
    {
        return DB::table('analytics_funnel_daily')->where('grain', FunnelDaily::GRAIN_DAY)->where('date', $date);
    }

    private function weekRow(string $monday): Builder
    {
        return DB::table('analytics_funnel_daily')->where('grain', FunnelDaily::GRAIN_WEEK)->where('date', $monday);
    }

    /** The Monday (Y-m-d) of the ISO week the day is in */
    public static function monday(string $date): string
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');

        return $day->subDays($day->dayOfWeekIso - 1)->toDateString();
    }

    private static function lock(string $key): void
    {
        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    /**
     * [$from, $to) in UTC of $days local days of $timezone starting at $date.
     *
     * @return array{0: string, 1: string}
     */
    private static function window(string $date, string $timezone, int $days): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);

        return [$start->utc()->format('Y-m-d H:i:s'), $start->addDays($days)->utc()->format('Y-m-d H:i:s')];
    }

    /**
     * The stores' time zones: the zone every date filter uses (StoreTimezone) => the stored values that mean it (a
     * value PHP does not know means Asia/Tashkent). One pass per zone; one zone today.
     *
     * @return array<string, list<string>>
     */
    private function timezones(): array
    {
        $zones = [];
        foreach (DB::table('stores')->distinct()->pluck('timezone') as $stored) {
            $zones[StoreTimezone::orDefault($stored)][] = (string) $stored;
        }

        return $zones;
    }

    /**
     * @param  array{0: string, 1: list<mixed>}  $select
     */
    private function insertFunnel(array $select): int
    {
        return DB::table('analytics_funnel_daily')->insertUsing(self::FUNNEL_COLUMNS, DB::query()->fromRaw("({$select[0]}) as r", $select[1])->select('r.*'));
    }

    /**
     * @param  array{0: string, 1: list<mixed>}  $select
     */
    private function insertProducts(array $select): int
    {
        return DB::table('analytics_product_daily')->insertUsing(self::PRODUCT_COLUMNS, DB::query()->fromRaw("({$select[0]}) as r", $select[1])->select('r.*'));
    }

    /**
     * The window's Mini App events with the ids checked against the real stores and products. $stores narrows it to
     * the events of the stores of one time zone (an SQL condition on the alias `s`).
     *
     * @param  list<mixed>  $storeBindings
     * @return array{0: string, 1: list<mixed>}
     */
    private static function events(string $from, string $to, string $stores = '', array $storeBindings = []): array
    {
        $productEvents = AnalyticsEvent::PRODUCT_VIEW->value . ', ' . AnalyticsEvent::ADD_TO_CART->value;
        $sql = <<<SQL
            select e.id, e.user_id, e.session_id, e.event, e.platform, e.campaign_id, e.store_id, e.product_id, e.order_id
              from analytics_events e
              left join stores s on s.id = e.store_id
              left join products p on p.id = e.product_id and p.store_id = e.store_id
             where e.received_at >= ? and e.received_at < ?
               and e.source = ? and e.user_id is not null
               and (e.store_id is null or s.id is not null)
               and (e.event not in ({$productEvents}) or p.id is not null)
               {$stores}
            SQL;

        return [$sql, [$from, $to, AnalyticsEvent::SOURCE_MINIAPP, ...$storeBindings]];
    }

    /**
     * `confirmed` and `delivered` of the order `o`, as it is now.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private static function orderState(): array
    {
        $online = OrderSla::onlineMethods();
        $notOnline = $online === [] ? 'true' : 'o.payment_method not in (' . self::marks($online) . ')';
        $sql = "(o.payment_status in (?, ?) or ({$notOnline} and o.status not in (?, ?, ?))) as confirmed, (o.status = ?) as delivered";

        return [$sql, [
            PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value, ...$online,
            OrderStatus::NEW->value, OrderStatus::CANCELED->value, OrderStatus::REJECTED->value, OrderStatus::DELIVERED->value,
        ]];
    }

    /**
     * Customer orders `o` of the Mini App and the mobile app placed in the window that have no order_placed event.
     * Only orders of accounts whose events are stored at all: EventIngestor::excluded, in SQL (a staff, store-bound,
     * platform or blocked account never has an event, so its order would always be "without a session").
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private static function unlinkedOrders(string $from, string $to): array
    {
        $channels = OrderChannel::customerValues();
        $sql = 'o.created_at >= ? and o.created_at < ? and o.deleted_at is null and o.channel in (' . self::marks($channels) . ')
            and exists (select 1 from users cu where cu.id = o.user_id and cu.role = ? and cu.store_id is null and cu.blocked_at is null
                and cu.platform_role is null and (cu.platform_roles is null or jsonb_typeof(cu.platform_roles) <> \'array\' or jsonb_array_length(cu.platform_roles) = 0))
            and not exists (select 1 from analytics_events x where x.order_id = o.id and x.user_id = o.user_id and x.event = ? and x.received_at >= ? and x.received_at < ?)';
        $eventsFrom = CarbonImmutable::parse($from, 'UTC')->subMinutes(5)->format('Y-m-d H:i:s');
        $eventsTo = CarbonImmutable::parse($to, 'UTC')->addHours(self::ORDER_EVENT_HOURS)->format('Y-m-d H:i:s');

        return [$sql, [$from, $to, ...$channels, UserRole::CUSTOMER->value, AnalyticsEvent::ORDER_PLACED->value, $eventsFrom, $eventsTo]];
    }

    /**
     * @param  list<mixed>  $values
     */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    /**
     * The platform rows of the Tashkent day: every (platform, campaign) pair that had a session, and the "all" rows.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function platformSql(string $date, string $from, string $to, string $now): array
    {
        [$events, $eventBindings] = self::events($from, $to);
        [$state, $stateBindings] = self::orderState();
        [$unlinked, $unlinkedBindings] = self::unlinkedOrders($from, $to);
        $storeView = AnalyticsEvent::STORE_VIEW->value;
        $addToCart = AnalyticsEvent::ADD_TO_CART->value;
        $checkout = AnalyticsEvent::CHECKOUT_START->value;
        $orderPlaced = AnalyticsEvent::ORDER_PLACED->value;
        $allPlatforms = FunnelDaily::ALL_PLATFORMS;
        $allCampaigns = FunnelDaily::ALL_CAMPAIGNS;
        $noCampaign = FunnelDaily::NO_CAMPAIGN;
        $platformStore = FunnelDaily::PLATFORM_STORE;
        $grain = FunnelDaily::GRAIN_DAY;
        $steps = self::STEPS;

        $sql = <<<SQL
            with ev as ({$events}),
            sess as (
                select user_id, session_id, max(platform) as platform, coalesce(max(campaign_id), {$noCampaign}) as campaign_id,
                       bool_or(event = {$storeView}) as store_view, bool_or(event = {$addToCart}) as add_to_cart, bool_or(event = {$checkout}) as checkout
                  from ev group by user_id, session_id
            ),
            ord as (
                select distinct on (x.order_id) x.user_id, x.session_id, {$state}
                  from ev x join orders o on o.id = x.order_id and o.user_id = x.user_id
                 where x.event = {$orderPlaced}
                 order by x.order_id, x.id
            ),
            so as (select user_id, session_id, bool_or(confirmed) as confirmed, bool_or(delivered) as delivered from ord group by user_id, session_id),
            f as (
                select sess.user_id, sess.platform, sess.campaign_id, {$steps}
                  from sess left join so on so.user_id = sess.user_id and so.session_id = sess.session_id
            )
            select ?::date as date, {$grain} as grain, {$platformStore} as store_id,
                   case when grouping(f.platform) = 1 then {$allPlatforms} else f.platform end as platform,
                   case when grouping(f.campaign_id) = 1 then {$allCampaigns} else f.campaign_id end as campaign_id,
                   count(*) as sessions, count(distinct f.user_id) as users,
                   count(*) filter (where f.store_view) as store_view_sessions,
                   count(*) filter (where f.add_to_cart) as add_to_cart_sessions,
                   count(*) filter (where f.checkout) as checkout_sessions,
                   count(*) filter (where f.ordered) as order_sessions,
                   count(*) filter (where f.confirmed) as confirmed_sessions,
                   count(*) filter (where f.delivered) as delivered_sessions,
                   case when grouping(f.platform) = 1 and grouping(f.campaign_id) = 1 then (select count(*) from orders o where {$unlinked}) else 0 end as orders_without_session,
                   ?::timestamp as computed_at
              from f
             group by grouping sets ((), (f.platform), (f.campaign_id), (f.platform, f.campaign_id))
            having grouping(f.platform) = 1 or f.platform <> {$allPlatforms}
            SQL;

        return [$sql, [...$eventBindings, ...$stateBindings, $date, ...$unlinkedBindings, $now]];
    }

    /**
     * The rows of the stores of one time zone for a window of their local time (their ISO week). One customer adds at
     * most SESSIONS_PER_USER sessions to each count (`u`); least() keeps the steps in order.
     *
     * @param  list<string>  $stored  the stores.timezone values of the zone
     * @return array{0: string, 1: list<mixed>}
     */
    private function storeSql(string $date, int $grain, string $from, string $to, array $stored, string $now): array
    {
        $zone = 'in (' . self::marks($stored) . ')';
        [$events, $eventBindings] = self::events($from, $to, "and e.store_id is not null and s.timezone {$zone}", $stored);
        [$state, $stateBindings] = self::orderState();
        [$unlinked, $unlinkedBindings] = self::unlinkedOrders($from, $to);
        $storeView = AnalyticsEvent::STORE_VIEW->value;
        $addToCart = AnalyticsEvent::ADD_TO_CART->value;
        $checkout = AnalyticsEvent::CHECKOUT_START->value;
        $orderPlaced = AnalyticsEvent::ORDER_PLACED->value;
        $allPlatforms = FunnelDaily::ALL_PLATFORMS;
        $allCampaigns = FunnelDaily::ALL_CAMPAIGNS;
        $steps = self::STEPS;
        $cap = self::SESSIONS_PER_USER;

        $sql = <<<SQL
            with ev as ({$events}),
            sess as (
                select store_id, user_id, session_id,
                       bool_or(event = {$storeView}) as store_view, bool_or(event = {$addToCart}) as add_to_cart, bool_or(event = {$checkout}) as checkout
                  from ev group by store_id, user_id, session_id
            ),
            ord as (
                select distinct on (x.order_id) x.store_id, x.user_id, x.session_id, {$state}
                  from ev x join orders o on o.id = x.order_id and o.user_id = x.user_id and o.store_id = x.store_id
                 where x.event = {$orderPlaced}
                 order by x.order_id, x.id
            ),
            so as (select store_id, user_id, session_id, bool_or(confirmed) as confirmed, bool_or(delivered) as delivered from ord group by store_id, user_id, session_id),
            f as (
                select sess.store_id, sess.user_id, {$steps}
                  from sess left join so on so.store_id = sess.store_id and so.user_id = sess.user_id and so.session_id = sess.session_id
            ),
            u as (
                select store_id,
                       least(count(*), {$cap}) as sessions,
                       least(count(*) filter (where store_view), {$cap}) as store_view_sessions,
                       least(count(*) filter (where add_to_cart), {$cap}) as add_to_cart_sessions,
                       least(count(*) filter (where checkout), {$cap}) as checkout_sessions,
                       least(count(*) filter (where ordered), {$cap}) as order_sessions,
                       least(count(*) filter (where confirmed), {$cap}) as confirmed_sessions,
                       least(count(*) filter (where delivered), {$cap}) as delivered_sessions
                  from f group by store_id, user_id
            ),
            agg as (
                select store_id, sum(sessions) as sessions, count(*) as users,
                       sum(store_view_sessions) as store_view_sessions, sum(add_to_cart_sessions) as add_to_cart_sessions,
                       sum(checkout_sessions) as checkout_sessions, sum(order_sessions) as order_sessions,
                       sum(confirmed_sessions) as confirmed_sessions, sum(delivered_sessions) as delivered_sessions
                  from u group by store_id
            ),
            nos as (
                select o.store_id, count(*) as orders
                  from orders o join stores st on st.id = o.store_id and st.timezone {$zone}
                 where {$unlinked}
                 group by o.store_id
            )
            select ?::date as date, {$grain} as grain, coalesce(agg.store_id, nos.store_id) as store_id, {$allPlatforms} as platform, {$allCampaigns} as campaign_id,
                   coalesce(agg.sessions, 0) as sessions, coalesce(agg.users, 0) as users,
                   coalesce(agg.store_view_sessions, 0) as store_view_sessions, coalesce(agg.add_to_cart_sessions, 0) as add_to_cart_sessions,
                   coalesce(agg.checkout_sessions, 0) as checkout_sessions, coalesce(agg.order_sessions, 0) as order_sessions,
                   coalesce(agg.confirmed_sessions, 0) as confirmed_sessions, coalesce(agg.delivered_sessions, 0) as delivered_sessions,
                   coalesce(nos.orders, 0) as orders_without_session, ?::timestamp as computed_at
              from agg full join nos on nos.store_id = agg.store_id
            SQL;

        return [$sql, [...$eventBindings, ...$stateBindings, ...$stored, ...$unlinkedBindings, $date, $now]];
    }

    /**
     * The product rows of the stores of one time zone for their local day.
     *
     * @param  list<string>  $stored  the stores.timezone values of the zone
     * @return array{0: string, 1: list<mixed>}
     */
    private function productSql(string $date, string $from, string $to, array $stored, string $now): array
    {
        $zone = 'in (' . self::marks($stored) . ')';
        $view = AnalyticsEvent::PRODUCT_VIEW->value;
        $addToCart = AnalyticsEvent::ADD_TO_CART->value;
        [$events, $eventBindings] = self::events($from, $to, "and e.event in ({$view}, {$addToCart}) and s.timezone {$zone}", $stored);
        $channels = OrderChannel::customerValues();
        $channelMarks = self::marks($channels);

        $sql = <<<SQL
            with ev as ({$events}),
            seen as (
                select store_id, product_id,
                       count(distinct (user_id, session_id)) filter (where event = {$view}) as view_sessions,
                       count(distinct (user_id, session_id)) filter (where event = {$addToCart}) as add_to_cart_sessions
                  from ev group by store_id, product_id
            ),
            sold as (
                select o.store_id, p.id as product_id, sum(i.quantity) as quantity
                  from orders o
                  join stores st on st.id = o.store_id and st.timezone {$zone}
                  join order_items i on i.order_id = o.id
                  join product_variants v on v.id = i.product_variant_id
                  join products p on p.id = v.product_id and p.store_id = o.store_id
                 where o.created_at >= ? and o.created_at < ? and o.deleted_at is null and o.channel in ({$channelMarks}) and o.status = ?
                   and i.deleted_at is null and i.combo_parent_id is null
                 group by o.store_id, p.id
            )
            select ?::date as date, coalesce(seen.store_id, sold.store_id) as store_id, coalesce(seen.product_id, sold.product_id) as product_id,
                   coalesce(seen.view_sessions, 0) as view_sessions, coalesce(seen.add_to_cart_sessions, 0) as add_to_cart_sessions,
                   coalesce(sold.quantity, 0) as ordered_quantity, ?::timestamp as computed_at
              from seen full join sold on sold.store_id = seen.store_id and sold.product_id = seen.product_id
            SQL;

        return [$sql, [...$eventBindings, ...$stored, $from, $to, ...$channels, OrderStatus::DELIVERED->value, $date, $now]];
    }
}
