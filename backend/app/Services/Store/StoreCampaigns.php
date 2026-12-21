<?php

namespace App\Services\Store;

use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\CampaignChannel;
use App\Enums\OrderStatus;
use App\Models\Campaign;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\Marketing\CampaignLinks;
use App\Services\Admin\Marketing\CampaignReports;
use App\Services\Admin\Marketing\Campaigns;
use App\Services\Admin\Marketing\MarketingException;
use App\Services\Admin\Marketing\MarketingTime;
use App\Support\Money;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * T3 step 21 (docs/ANALYTICS_PLAN.md 21-qadam; design 5): a store's own customer link (`s_<uuid>`), its QR code and
 * its own campaigns, with live counts.
 *
 * Tenancy: campaigns and user_attributions are not under row-level security, so every read and write here names the
 * store itself (`where store_id = ?`); another store's campaign is not found. Nothing of another store is read.
 *
 * What a store sees is counts only, and only of its own business:
 * - `signups`: customer accounts whose first touch was this store's link or campaign;
 * - `customers_ordered`, `orders`, `revenue`: THIS store's delivered orders placed by those customers themselves
 *   (the Mini App and the mobile app: StoreCustomerRollup::CHANNELS; an order a till user opened is not a customer's)
 *   — their orders at other stores are never counted or shown. `revenue` is the orders' totals, a decimal string.
 * No user id, name, phone or Telegram id leaves this class. A small count is shown as it is: it comes from the
 * store's own orders, which it already sees one by one (owner decision Q9).
 *
 * A store has at most MAX_ACTIVE campaigns that are switched on and not ended (422 `campaign_limit`): counted under
 * the store's advisory lock both when one is created and when a change brings an ended one back (a new or removed
 * `ends_at`), so the limit cannot be passed by reviving. Campaigns are never deleted, so a store also has at most
 * MAX_TOTAL of them in all (422 `campaign_total_limit`). Codes are made by the server (Campaigns::generateCode:
 * `r<store id base 36>_<5 random>`).
 *
 * T4 step 17: report() is one campaign by day — the same counts for a period, plus the link's visits. RIZQIM's
 * commission, the campaign's cost and anything of another store are not in it (owner decision Q7).
 */
final class StoreCampaigns
{
    public const MAX_ACTIVE = 20;

    public const MAX_TOTAL = 200;

    public const COUNTS = 'array{signups: int, customers_ordered: int, orders: int, revenue: string}';

    public const ROW = 'array{id: int, code: string, name: string, channel: CampaignChannel, channel_label: string, starts_at: string|null, ends_at: string|null, is_active: bool, status: string, status_label: string, links: array{miniapp: string|null, bot: string|null}, counts: ' . self::COUNTS . ', created_at: string|null}';

    public const REPORT_MAX_DAYS = 366;

    public const REPORT = 'array{campaign: array{id: int, code: string, name: string}, period: ' . CampaignReports::PERIOD . ', collecting: bool, '
        . 'totals: array{visits: int, signups: int, customers_ordered: int, orders: int, revenue: string}, '
        . 'series: list<array{date: string, visits: int, signups: int, orders: int, revenue: string}>}';

    public function __construct(
        private readonly Campaigns $campaigns,
        private readonly CampaignLinks $links,
    ) {}

    /**
     * The store's own link: `counts` of customers who came by the bare link, `totals` of everyone the store brought
     * (the link and all of its campaigns).
     *
     * @return array<string, mixed>
     */
    public function link(Store $store): array
    {
        $storeId = (int) $store->id;

        return [
            'links' => $this->links->forStore((string) $store->uuid),
            'counts' => $this->counts($storeId, bare: true),
            'totals' => $this->counts($storeId),
            'collecting' => AttributionRecorder::enabled(),
        ];
    }

    /**
     * The link a QR code is drawn for: the store's own, or one of its campaigns'. Null: no such campaign of this
     * store.
     *
     * @return array{url: string|null, name: string}|null
     */
    public function qrTarget(Store $store, ?int $campaignId): ?array
    {
        if ($campaignId === null) {
            return ['url' => $this->links->forStore((string) $store->uuid)['miniapp'], 'name' => 'rizqim-' . $store->uuid];
        }
        $campaign = $this->find($store, $campaignId);

        return $campaign === null ? null : ['url' => $this->links->forCampaign($campaign)['miniapp'], 'name' => 'rizqim-' . $campaign->code];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(Store $store): array
    {
        $storeId = (int) $store->id;
        $campaigns = Campaign::query()->where('store_id', $storeId)->orderByDesc('id')->limit(500)->get();
        $counts = $this->countsByCampaign($storeId);

        return $campaigns->map(fn (Campaign $campaign) => $this->present($campaign, $counts[(int) $campaign->id] ?? self::emptyCounts()))->values()->all();
    }

    public function find(Store $store, int $id): ?Campaign
    {
        // campaigns.id is a 4-byte integer: a bigger id is no campaign, not a query error
        return $id < 1 || $id > Campaigns::MAX_ID ? null : Campaign::query()->where('store_id', (int) $store->id)->find($id);
    }

    /**
     * @param  array{name: string, channel: string, ends_at?: mixed}  $data
     *
     * @throws MarketingException campaign_limit, campaign_total_limit, invalid_schedule
     */
    public function create(Store $store, array $data, User $actor): Campaign
    {
        $storeId = (int) $store->id;

        return DB::transaction(function () use ($storeId, $data, $actor): Campaign {
            $this->assertRoom($storeId);
            if (Campaign::query()->where('store_id', $storeId)->count() >= self::MAX_TOTAL) {
                throw new MarketingException('Bitta restoranda jami ' . self::MAX_TOTAL . ' tadan ortiq kampaniya yaratib bo\'lmaydi: mavjud kampaniyalardan foydalaning.', 'campaign_total_limit');
            }

            return $this->campaigns->create([
                'name' => $data['name'],
                'channel' => CampaignChannel::from($data['channel']),
                'store_id' => $storeId,
                'ends_at' => $data['ends_at'] ?? null,
            ], $actor);
        });
    }

    /**
     * @param  array<string, mixed>  $data  name and/or ends_at (and is_active, from deactivate)
     *
     * @throws MarketingException campaign_limit, invalid_schedule
     */
    public function update(Campaign $campaign, array $data): Campaign
    {
        $data = array_intersect_key($data, array_flip(['name', 'ends_at', 'is_active']));
        $counted = fn (bool $active, mixed $endsAt): bool => $active && ($endsAt === null || \Carbon\Carbon::parse($endsAt)->gt(now()));
        $after = $counted(
            array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $campaign->is_active,
            array_key_exists('ends_at', $data) ? $data['ends_at'] : $campaign->ends_at,
        );
        // Nothing comes back to life (a rename, switching off, an end moved on a live one): no limit to check
        if (!$after || $counted((bool) $campaign->is_active, $campaign->ends_at)) {
            return $this->campaigns->update($campaign, $data);
        }

        // An ended campaign is being brought back: it takes a place like a new one, under the same lock
        return DB::transaction(function () use ($campaign, $data): Campaign {
            $this->assertRoom((int) $campaign->store_id, (int) $campaign->id);

            return $this->campaigns->update($campaign, $data);
        });
    }

    /**
     * Takes the store's campaign lock (until the caller's transaction ends: two requests at once would count the same
     * campaigns) and refuses when MAX_ACTIVE campaigns, other than $exceptId, are switched on and not ended.
     *
     * @throws MarketingException campaign_limit
     */
    private function assertRoom(int $storeId, ?int $exceptId = null): void
    {
        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['store_campaigns:' . $storeId]);
        $live = Campaign::query()->where('store_id', $storeId)->where('is_active', true)
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->count();
        if ($live >= self::MAX_ACTIVE) {
            throw new MarketingException('Faol kampaniyalar soni ' . self::MAX_ACTIVE . " tadan oshmaydi: avval keraksizini o'chiring.", 'campaign_limit');
        }
    }

    /**
     * @param  array{signups: int, customers_ordered: int, orders: int, revenue: string}|null  $counts
     * @return array<string, mixed>
     */
    public function present(Campaign $campaign, ?array $counts = null): array
    {
        $status = $this->campaigns->status($campaign, now());
        $links = $this->links->forCampaign($campaign);

        return [
            'id' => (int) $campaign->id,
            'code' => (string) $campaign->code,
            'name' => (string) $campaign->name,
            'channel' => $campaign->channel->value,
            'channel_label' => $campaign->channel->label(),
            'starts_at' => MarketingTime::iso($campaign->starts_at),
            'ends_at' => MarketingTime::iso($campaign->ends_at),
            'is_active' => (bool) $campaign->is_active,
            'status' => $status,
            'status_label' => Campaigns::STATUSES[$status],
            'links' => ['miniapp' => $links['miniapp'], 'bot' => $links['bot']],
            'counts' => $counts ?? $this->counts((int) $campaign->store_id, (int) $campaign->id),
            'created_at' => MarketingTime::iso($campaign->created_at),
        ];
    }

    /**
     * What the audit entry keeps.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Campaign $campaign): array
    {
        return [
            'campaign' => (string) $campaign->code,
            'name' => (string) $campaign->name,
            'channel' => $campaign->channel->value,
            'ends_at' => MarketingTime::iso($campaign->ends_at),
            'is_active' => (bool) $campaign->is_active,
        ];
    }

    /**
     * Counts of one store: everyone it brought, one campaign's ($campaignId), or the bare link's ($bare). Two
     * indexed reads: user_attributions by (store_id, created_at), and the store's delivered orders joined to it.
     *
     * @return array{signups: int, customers_ordered: int, orders: int, revenue: string}
     */
    public function counts(int $storeId, ?int $campaignId = null, bool $bare = false): array
    {
        $scope = function ($query) use ($storeId, $campaignId, $bare) {
            $query->where('user_attributions.store_id', $storeId);
            if ($campaignId !== null) {
                $query->where('user_attributions.campaign_id', $campaignId);
            } elseif ($bare) {
                $query->whereNull('user_attributions.campaign_id');
            }
        };

        $signups = DB::table('user_attributions')->where($scope)->count();
        $orders = $this->orders($storeId)->where($scope)
            ->selectRaw('count(*) as orders, count(distinct orders.user_id) as customers, coalesce(sum(orders.total_price), 0) as revenue')
            ->first();

        return [
            'signups' => $signups,
            'customers_ordered' => (int) ($orders->customers ?? 0),
            'orders' => (int) ($orders->orders ?? 0),
            'revenue' => Money::of((string) ($orders->revenue ?? '0'))->toString(),
        ];
    }

    /**
     * The same counts for each of the store's campaigns, in two grouped reads.
     *
     * @return array<int, array{signups: int, customers_ordered: int, orders: int, revenue: string}>
     */
    private function countsByCampaign(int $storeId): array
    {
        $out = [];
        $signups = DB::table('user_attributions')->where('store_id', $storeId)->whereNotNull('campaign_id')
            ->groupBy('campaign_id')->selectRaw('campaign_id, count(*) as signups')->get();
        foreach ($signups as $row) {
            $out[(int) $row->campaign_id] = ['signups' => (int) $row->signups] + self::emptyCounts();
        }
        $orders = $this->orders($storeId)->where('user_attributions.store_id', $storeId)->whereNotNull('user_attributions.campaign_id')
            ->groupBy('user_attributions.campaign_id')
            ->selectRaw('user_attributions.campaign_id as campaign_id, count(*) as orders, count(distinct orders.user_id) as customers, coalesce(sum(orders.total_price), 0) as revenue')
            ->get();
        foreach ($orders as $row) {
            $id = (int) $row->campaign_id;
            $out[$id] = [
                'signups' => $out[$id]['signups'] ?? 0,
                'customers_ordered' => (int) $row->customers,
                'orders' => (int) $row->orders,
                'revenue' => Money::of((string) $row->revenue)->toString(),
            ];
        }

        return $out;
    }

    /**
     * T4 step 17: one campaign of the store by day, for the days `from`..`to` of the store's own calendar.
     *
     * - `signups`: accounts whose first touch was this campaign, by the day they were created;
     * - `orders`, `revenue`, `customers_ordered`: THIS store's delivered orders placed in the period by the campaign's
     *   customers (whenever they signed up), by the day the order was placed; `customers_ordered` is how many
     *   different customers placed them;
     * - `visits`: Mini App sessions opened by the campaign's link (campaign_daily_stats, counted by Asia/Tashkent
     *   days and refreshed hourly), read only for a campaign whose `store_id` is this store.
     * Totals are the sums of the days. Counts only: no customer is named, nothing of another store is read.
     *
     * $campaign must be this store's (find()); every read names the store again all the same. Off (attribution
     * switched off): zeros and `collecting: false`, no query.
     *
     * @return array<string, mixed> self::REPORT
     */
    public function report(Store $store, Campaign $campaign, string $from, string $to): array
    {
        $storeId = (int) $store->id;
        $campaignId = (int) $campaign->id;
        $timezone = StoreTimezone::of($store);
        $period = CampaignReports::period($from, $to, $timezone);
        $collecting = AttributionRecorder::enabled() && (int) $campaign->store_id === $storeId;

        $signups = [];
        $orders = [];
        $visits = [];
        $customers = 0;
        if ($collecting) {
            [$start, $end] = CampaignReports::bounds($from, $to, $timezone);
            // Timestamps are stored in UTC; the day is the store's own (a validated zone name, bound all the same)
            $day = fn (string $column): string => "(({$column} AT TIME ZONE 'UTC') AT TIME ZONE ?)::date";
            $mine = fn ($query) => $query->where('user_attributions.store_id', $storeId)->where('user_attributions.campaign_id', $campaignId);

            $signups = DB::table('user_attributions')->where($mine)
                ->where('user_attributions.created_at', '>=', $start)->where('user_attributions.created_at', '<', $end)
                ->groupByRaw('1')->selectRaw($day('user_attributions.created_at') . ' AS day, count(*) AS signups', [$timezone])
                ->pluck('signups', 'day')->all();

            $placed = fn () => $this->orders($storeId)->where($mine)->where('orders.created_at', '>=', $start)->where('orders.created_at', '<', $end);
            $orders = $placed()->groupByRaw('1')
                ->selectRaw($day('orders.created_at') . ' AS day, count(*) AS orders, coalesce(sum(orders.total_price), 0) AS revenue', [$timezone])
                ->get()->keyBy('day')->all();
            $customers = (int) $placed()->distinct()->count('orders.user_id');

            $visits = DB::table('campaign_daily_stats')
                ->join('campaigns', 'campaigns.id', '=', 'campaign_daily_stats.campaign_id')
                ->where('campaigns.store_id', $storeId)->where('campaigns.id', $campaignId)
                ->whereBetween('campaign_daily_stats.date', [$from, $to])
                ->pluck('campaign_daily_stats.visits', 'campaign_daily_stats.date')->all();
        }

        $series = [];
        $totals = ['visits' => 0, 'signups' => 0, 'customers_ordered' => $customers, 'orders' => 0];
        $revenue = Money::zero();
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC');
        for ($i = 0; $i < $period['days']; $i++) {
            $date = $first->addDays($i)->toDateString();
            $row = [
                'date' => $date,
                'visits' => (int) ($visits[$date] ?? 0),
                'signups' => (int) ($signups[$date] ?? 0),
                'orders' => (int) ($orders[$date]->orders ?? 0),
                'revenue' => Money::of((string) ($orders[$date]->revenue ?? '0'))->toString(),
            ];
            $series[] = $row;
            $totals['visits'] += $row['visits'];
            $totals['signups'] += $row['signups'];
            $totals['orders'] += $row['orders'];
            $revenue = $revenue->plus($row['revenue']);
        }

        return [
            'campaign' => ['id' => $campaignId, 'code' => (string) $campaign->code, 'name' => (string) $campaign->name],
            'period' => $period,
            'collecting' => AttributionRecorder::enabled(),
            'totals' => $totals + ['revenue' => $revenue->toString()],
            'series' => $series,
        ];
    }

    /**
     * This store's delivered, not deleted customer orders joined to their customer's first touch. Only the orders a
     * customer placed themselves (StoreCustomerRollup::CHANNELS): on a till order `user_id` is the cashier or waiter
     * who opened it, never the customer.
     */
    private function orders(int $storeId): \Illuminate\Database\Query\Builder
    {
        return DB::table('orders')
            ->join('user_attributions', 'user_attributions.user_id', '=', 'orders.user_id')
            ->where('orders.store_id', $storeId)
            ->where('orders.status', OrderStatus::DELIVERED->value)
            ->whereIn('orders.channel', StoreCustomerRollup::CHANNELS)
            ->whereNull('orders.deleted_at');
    }

    /**
     * @return array{signups: int, customers_ordered: int, orders: int, revenue: string}
     */
    private static function emptyCounts(): array
    {
        return ['signups' => 0, 'customers_ordered' => 0, 'orders' => 0, 'revenue' => Money::of('0')->toString()];
    }
}
