<?php

namespace App\Services\Admin\Marketing;

use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use App\Enums\CampaignChannel;
use App\Enums\ReportBasis;
use App\Models\Campaign;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 17 (docs/ANALYTICS_PLAN.md 4.2, A.1; T4 design 4, 5): what RIZQIM's campaigns brought, for Marketing ->
 * Kampaniyalar. Counts and sums only: no customer is named, no row or id of a customer leaves this class.
 *
 * Two kinds of figures, both for the Asia/Tashkent days `from`..`to`:
 * - the customers who SIGNED UP in the period with the campaign as their first touch (user_attributions, read live, so
 *   an erased first touch is gone at once): `signups`, `phone_verified` (those with a verified phone now), and their
 *   money from platform_customer_stats (the nightly customer rollup): `gmv_30d` / `commission_30d` — their delivered
 *   orders placed within WINDOW_DAYS days of the sign-up — and `gmv_all` / `commission_all`, without the window.
 *   Commission is the ledgers' (App\Domain\Analytics\Customers\OrderCommission: booked minus given back, per order).
 * - what HAPPENED in the period, from campaign_daily_stats (CampaignStatsRollup; today's rows are rewritten every
 *   hour, `computed_at`): `visits` (Mini App sessions opened by the campaign's link), `first_orders` (first delivered
 *   orders on the platform by the campaign's customers), `orders` (all their delivered orders), and per day `gmv` and
 *   `commission` of that day's orders. `landing_visits`: page views of rizqim.uz with the campaign's code as
 *   `utm_campaign` (landing_daily_visits).
 * `cost_per_first_order` = the campaign's cost / `first_orders` (null without a cost or a first order). The cost is a
 * note typed by the team, not ledger money.
 *
 * The customers' money needs the customer rollup (review M3). While it is switched off (config
 * analytics.customers.enabled) or has not written a row yet, `gmv_30d`, `gmv_all`, `commission_30d` and
 * `commission_all` are NULL — not `0.00`, which would read as "the campaign brought no money" — and
 * `money_computed_at` (the rollup's latest run, null: never) says how old the rows are; the rollup runs at night, so
 * the money of today's orders is in it tomorrow. The days' `gmv` / `commission` and every count do not depend on it.
 *
 * The campaign and the referral reports overlap (a customer invited by a friend who opened a campaign's link is in
 * both): their figures are not to be added up.
 *
 * Off (config analytics.attribution.enabled false): the same shapes with zeros and `collecting: false`, no query on
 * the statistics. Money is a decimal string. Not tenant-bound (the admin API reads every store).
 */
final class CampaignReports
{
    public const MAX_DAYS = 366;

    /** The most campaigns the list answers */
    public const MAX_ROWS = 500;

    /** The window of `gmv_30d` / `commission_30d` (PlatformCustomerRollup writes them by this window) */
    public const WINDOW_DAYS = 30;

    public const TIMEZONE = CampaignStatsRollup::TIMEZONE;

    public const PERIOD = 'array{from: string, to: string, days: int, timezone: string, basis: \App\Enums\ReportBasis}';

    public const TOTALS = 'visits: int, landing_visits: int, signups: int, phone_verified: int, first_orders: int, orders: int, gmv_30d: string|null, gmv_all: string|null, commission_30d: string|null, commission_all: string|null, cost_per_first_order: string|null';

    private const MONEY = ['gmv_30d', 'gmv_all', 'commission_30d', 'commission_all'];

    public const LIST_SHAPE = 'array{period: ' . self::PERIOD . ', collecting: bool, computed_at: string|null, money_computed_at: string|null, rows: list<array{id: int, code: string, name: string, channel: \App\Enums\CampaignChannel, channel_label: string, store: array{id: int, name: string}|null, ' . self::TOTALS . '}>}';

    public const ONE_SHAPE = 'array{campaign: array{id: int, code: string, name: string, channel: \App\Enums\CampaignChannel, channel_label: string, cost: string|null}, period: ' . self::PERIOD . ', collecting: bool, computed_at: string|null, money_computed_at: string|null, window_days: int, '
        . 'totals: array{' . self::TOTALS . '}, series: list<array{date: string, visits: int, landing_visits: int, signups: int, first_orders: int, orders: int, gmv: string, commission: string}>}';

    public static function enabled(): bool
    {
        return CampaignStatsRollup::enabled();
    }

    /**
     * The customer rollup as the money totals need it: `known` — switched on and with rows; `computed_at` — its latest
     * run (ISO 8601, UTC; null: it never wrote a row). One read of platform_customer_stats (no index on computed_at:
     * a scan of the table, a row per customer who ever ordered).
     *
     * @return array{known: bool, computed_at: string|null}
     */
    public static function money(): array
    {
        $latest = DB::table('platform_customer_stats')->max('computed_at');

        return [
            'known' => $latest !== null && (bool) config('analytics.customers.enabled'),
            'computed_at' => $latest === null ? null : CarbonImmutable::parse((string) $latest, 'UTC')->toIso8601String(),
        ];
    }

    /**
     * @return array{from: string, to: string, days: int, timezone: string, basis: string}
     */
    public static function period(string $from, string $to, string $timezone = self::TIMEZONE): array
    {
        $days = (int) CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC')->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $to, 'UTC')) + 1;

        return ['from' => $from, 'to' => $to, 'days' => $days, 'timezone' => $timezone, 'basis' => ReportBasis::CreatedAt->value];
    }

    /**
     * [$from 00:00, the day after $to 00:00) of $timezone, in UTC as the tables store time.
     *
     * @return array{0: string, 1: string}
     */
    public static function bounds(string $from, string $to, string $timezone = self::TIMEZONE): array
    {
        return [
            CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone)->utc()->format('Y-m-d H:i:s'),
            CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone)->addDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * The campaigns the list (and the export) is about, without order or limit.
     *
     * @return EloquentBuilder<Campaign>
     */
    public function query(?int $storeId = null, ?CampaignChannel $channel = null): EloquentBuilder
    {
        return Campaign::query()
            ->when($storeId !== null, fn (EloquentBuilder $query) => $query->where('campaigns.store_id', $storeId))
            ->when($channel !== null, fn (EloquentBuilder $query) => $query->where('campaigns.channel', $channel->value));
    }

    /**
     * Every campaign's figures for the period: at most MAX_ROWS campaigns, those with the most sign-ups in the period
     * first (then the newest).
     *
     * @return array<string, mixed> self::LIST_SHAPE
     */
    public function list(string $from, string $to, ?int $storeId = null, ?CampaignChannel $channel = null): array
    {
        $collecting = self::enabled();
        $rows = [];
        $computedAt = null;
        $moneyAt = null;
        if ($collecting) {
            [$start, $end] = self::bounds($from, $to);
            $signups = DB::table('user_attributions')->whereNotNull('campaign_id')
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->groupBy('campaign_id')->selectRaw('campaign_id, count(*) as signups');
            $campaigns = $this->query($storeId, $channel)
                ->leftJoinSub($signups, 's', 's.campaign_id', '=', 'campaigns.id')
                ->orderByRaw('COALESCE(s.signups, 0) DESC')->orderByDesc('campaigns.id')
                ->limit(self::MAX_ROWS)
                ->select('campaigns.*')
                ->with(['store' => fn ($store) => $store->withTrashed()->select(['id', 'name'])])
                ->get()->all();

            $figures = $this->figures($campaigns, $from, $to);
            $computedAt = $figures['computed_at'];
            $moneyAt = $figures['money_computed_at'];
            foreach ($campaigns as $campaign) {
                $rows[] = self::head($campaign) + [
                    'store' => $campaign->store ? ['id' => (int) $campaign->store->id, 'name' => (string) $campaign->store->name] : null,
                ] + $figures['totals'][(int) $campaign->id];
            }
        }

        return ['period' => self::period($from, $to), 'collecting' => $collecting, 'computed_at' => $computedAt, 'money_computed_at' => $moneyAt, 'rows' => $rows];
    }

    /**
     * One campaign's totals and its days.
     *
     * @return array<string, mixed> self::ONE_SHAPE
     */
    public function one(Campaign $campaign, string $from, string $to): array
    {
        $collecting = self::enabled();
        $id = (int) $campaign->id;
        $figures = $collecting ? $this->figures([$campaign], $from, $to) : ['totals' => [$id => self::emptyTotals()], 'computed_at' => null, 'money_computed_at' => null];

        $daily = [];
        $landing = [];
        if ($collecting) {
            $daily = DB::table('campaign_daily_stats')->where('campaign_id', $id)->whereBetween('date', [$from, $to])->get()
                ->keyBy(fn (object $row) => substr((string) $row->date, 0, 10))->all();
            $landing = DB::table('landing_daily_visits')->where('utm_campaign', (string) $campaign->code)->whereBetween('date', [$from, $to])
                ->groupBy('date')->selectRaw('date, sum(visits) as visits')->get()
                ->mapWithKeys(fn (object $row) => [substr((string) $row->date, 0, 10) => (int) $row->visits])->all();
        }

        $series = [];
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC');
        $period = self::period($from, $to);
        for ($i = 0; $i < $period['days']; $i++) {
            $date = $first->addDays($i)->toDateString();
            $row = $daily[$date] ?? null;
            $series[] = [
                'date' => $date,
                'visits' => (int) ($row->visits ?? 0),
                'landing_visits' => (int) ($landing[$date] ?? 0),
                'signups' => (int) ($row->signups ?? 0),
                'first_orders' => (int) ($row->first_orders ?? 0),
                'orders' => (int) ($row->orders ?? 0),
                'gmv' => Money::of((string) ($row->gmv ?? '0'))->toString(),
                'commission' => Money::of((string) ($row->commission ?? '0'))->toString(),
            ];
        }

        return [
            'campaign' => self::head($campaign) + ['cost' => $campaign->cost === null ? null : Money::of((string) $campaign->cost)->toString()],
            'period' => $period,
            'collecting' => $collecting,
            'computed_at' => $figures['computed_at'],
            'money_computed_at' => $figures['money_computed_at'],
            'window_days' => self::WINDOW_DAYS,
            'totals' => $figures['totals'][$id],
            'series' => $series,
        ];
    }

    /**
     * The totals of each of $campaigns for the period, in three grouped reads (the first touches with the customers'
     * rollup, the daily rows, the site's visits) and the rollup's state (money()). The money totals are null while the
     * rollup is not `known`.
     *
     * @param  array<array-key, Campaign>  $campaigns
     * @return array{totals: array<int, array<string, int|string|null>>, computed_at: string|null, money_computed_at: string|null}
     */
    public function figures(array $campaigns, string $from, string $to): array
    {
        $totals = [];
        $codes = [];
        foreach ($campaigns as $campaign) {
            $totals[(int) $campaign->id] = self::emptyTotals();
            $codes[(string) $campaign->code] = (int) $campaign->id;
        }
        if ($totals === [] || !self::enabled()) {
            return ['totals' => $totals, 'computed_at' => null, 'money_computed_at' => null];
        }
        $money = self::money();
        $ids = array_keys($totals);
        [$start, $end] = self::bounds($from, $to);

        // The customers who signed up in the period, read by user_attributions(campaign_id, created_at)
        $signed = DB::table('user_attributions as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->when($money['known'], fn ($query) => $query->leftJoin('platform_customer_stats as p', 'p.user_id', '=', 'a.user_id'))
            ->whereIntegerInRaw('a.campaign_id', $ids)
            ->where('a.created_at', '>=', $start)->where('a.created_at', '<', $end)
            ->groupBy('a.campaign_id')
            ->selectRaw('a.campaign_id, COUNT(*) AS signups, COUNT(u.phone_verified_at) FILTER (WHERE u.phone_verified_via IS DISTINCT FROM \'telegram\') AS phone_verified' . ($money['known']
                ? ', COALESCE(SUM(p.gmv_30d), 0) AS gmv_30d, COALESCE(SUM(p.gmv), 0) AS gmv_all, COALESCE(SUM(p.commission_30d), 0) AS commission_30d, COALESCE(SUM(p.commission), 0) AS commission_all'
                : ''))
            ->get();
        if (!$money['known']) {
            // Not counted is not zero
            foreach ($ids as $id) {
                foreach (self::MONEY as $column) {
                    $totals[$id][$column] = null;
                }
            }
        }
        foreach ($signed as $row) {
            $id = (int) $row->campaign_id;
            $totals[$id]['signups'] = (int) $row->signups;
            $totals[$id]['phone_verified'] = (int) $row->phone_verified;
            foreach ($money['known'] ? self::MONEY : [] as $column) {
                $totals[$id][$column] = Money::of((string) $row->{$column})->toString();
            }
        }

        // What happened in the period, by campaign_daily_stats(campaign_id, date)
        $computedAt = null;
        $happened = DB::table('campaign_daily_stats')->whereIntegerInRaw('campaign_id', $ids)->whereBetween('date', [$from, $to])
            ->groupBy('campaign_id')
            ->selectRaw('campaign_id, SUM(visits) AS visits, SUM(first_orders) AS first_orders, SUM(orders) AS orders, MAX(computed_at) AS computed_at')
            ->get();
        foreach ($happened as $row) {
            $id = (int) $row->campaign_id;
            $totals[$id]['visits'] = (int) $row->visits;
            $totals[$id]['first_orders'] = (int) $row->first_orders;
            $totals[$id]['orders'] = (int) $row->orders;
            $computedAt = max($computedAt, (string) $row->computed_at);
        }

        // The site's page views with the campaign's code, by landing_daily_visits(utm_campaign, date)
        $visits = DB::table('landing_daily_visits')->whereIn('utm_campaign', array_map('strval', array_keys($codes)))->whereBetween('date', [$from, $to])
            ->groupBy('utm_campaign')->selectRaw('utm_campaign, SUM(visits) AS visits')->get();
        foreach ($visits as $row) {
            $totals[$codes[(string) $row->utm_campaign]]['landing_visits'] = (int) $row->visits;
        }

        foreach ($campaigns as $campaign) {
            $id = (int) $campaign->id;
            $totals[$id]['cost_per_first_order'] = self::costPer($campaign->cost, (int) $totals[$id]['first_orders']);
        }

        return [
            'totals' => $totals,
            'computed_at' => $computedAt === null ? null : CarbonImmutable::parse($computedAt, 'UTC')->toIso8601String(),
            'money_computed_at' => $money['computed_at'],
        ];
    }

    /** The campaign's cost divided by its first orders (so'm, two decimals); null without a cost or a first order */
    public static function costPer(mixed $cost, int $firstOrders): ?string
    {
        if ($cost === null || $firstOrders <= 0) {
            return null;
        }

        return BigDecimal::of((string) $cost)->dividedBy($firstOrders, 2, RoundingMode::HalfUp)->toString();
    }

    /**
     * @return array{id: int, code: string, name: string, channel: string, channel_label: string}
     */
    private static function head(Campaign $campaign): array
    {
        return [
            'id' => (int) $campaign->id,
            'code' => (string) $campaign->code,
            'name' => (string) $campaign->name,
            'channel' => $campaign->channel->value,
            'channel_label' => $campaign->channel->label(),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    private static function emptyTotals(): array
    {
        $zero = Money::zero()->toString();

        return [
            'visits' => 0, 'landing_visits' => 0, 'signups' => 0, 'phone_verified' => 0, 'first_orders' => 0, 'orders' => 0,
            'gmv_30d' => $zero, 'gmv_all' => $zero, 'commission_30d' => $zero, 'commission_all' => $zero, 'cost_per_first_order' => null,
        ];
    }
}
