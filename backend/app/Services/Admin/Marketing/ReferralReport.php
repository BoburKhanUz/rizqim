<?php

namespace App\Services\Admin\Marketing;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\OrderStatus;
use App\Models\User;
use App\Services\Admin\AdminPii;
use App\Services\Finance\Reports\KeshbekLiabilityReport;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 17 (docs/ANALYTICS_PLAN.md 4.2, A.1; T4 design 2, 5): "Do'st taklifi" — what the friend invitations
 * brought in the Asia/Tashkent days `from`..`to`. Read from the accounts (users.referred_by), the orders and the debt
 * ledger; operational data, so no switch gates it.
 *
 * - `referred_signups`: accounts created in the period with a referrer; `referrers`: how many different people
 *   invited them. A removed account (soft-deleted) is not counted on either side: neither an invited account that
 *   was removed nor the people a removed account invited (review I-6; `top` leaves them out the same way, so the
 *   list never adds up to more than the totals).
 * - `referred_first_orders`: how many invited customers placed their FIRST delivered customer order on the platform
 *   (StoreCustomerRollup::CHANNELS, currently `delivered`) in the period, whenever they signed up. While the customer
 *   rollup is switched on and has rows it is read from platform_customer_stats (`first_order_at` in the period, by
 *   its index; review M4) and `first_orders_computed_at` says when the rollup last ran — it runs at night, so a first
 *   order of today is counted tomorrow. Otherwise (`first_orders_computed_at` null) it is counted live from the
 *   orders, each order of the period checked for an earlier one.
 * - `referred_gmv`: the total of the delivered customer orders PLACED in the period by invited customers, live.
 * - `rewards`: the bonus rows of the ledger written in the period, exactly the rows the keshbek report counts
 *   (KeshbekLiabilityReport::LEDGER_ROWS, so both pages show the same money): `platform_paid` — referral_bonus rows
 *   with a positive amount (RIZQIM paid), `legacy_store_paid` — the old commission rows with the referral note (the
 *   store paid), `clawed_back` — referral_bonus rows with a negative amount (taken back after a refund or a merge),
 *   shown apart and not subtracted. `count` / `amount` = platform_paid + legacy_store_paid.
 * - `top`: the TOP people who invited the most accounts in the period, with how many of the period's bonus rows were
 *   theirs (`rewarded`) and their sum less what was taken back (`reward_amount`). A bonus row belongs to the person
 *   who invited the customer of its order (or, without an order, the customer its note names) — the customer's
 *   referrer as it is NOW: after two accounts were merged the friends moved with the account, and so do their rows.
 *   The phone goes through AdminPii: masked without admin.pii.view, revealed and audited (as a reveal of a `user`)
 *   with it.
 *
 * The counts are remembered for CACHE_SECONDS per period (the report reads every order of the period's invited
 * customers). Names and phones are never in the cache: the people of `top` are read by id on every request, after the
 * cache, so the mask and the audit entry are the caller's own.
 *
 * The referral and the campaign reports overlap (an invited customer may also have opened a campaign's link): their
 * figures are not to be added up.
 */
final class ReferralReport
{
    public const MAX_DAYS = 366;

    public const TOP = 20;

    public const CACHE_SECONDS = 120;

    public const SHAPE = 'array{period: ' . CampaignReports::PERIOD . ', referrers: int, referred_signups: int, referred_first_orders: int, first_orders_computed_at: string|null, referred_gmv: string, '
        . 'rewards: array{count: int, amount: string, platform_paid: array{count: int, amount: string}, legacy_store_paid: array{count: int, amount: string}, clawed_back: array{count: int, amount: string}}, '
        . 'top: list<array{user_id: int, name: string|null, phone: string|null, invited: int, rewarded: int, reward_amount: string}>}';

    /** A bonus row's amounts by kind (SQL over store_transactions `t`), as KeshbekLiabilityReport tells them apart */
    private const PLATFORM = "t.type = 'referral_bonus' AND t.amount > 0";

    private const CLAWED = "t.type = 'referral_bonus' AND t.amount < 0";

    private const LEGACY = "t.type = 'commission'";

    public function __construct(
        private readonly AdminPii $pii,
    ) {}

    /**
     * @return array<string, mixed> self::SHAPE
     */
    public function report(string $from, string $to, ?User $viewer): array
    {
        /** @var array<string, mixed> $counts */
        $counts = Cache::remember(
            "admin:marketing:referrals:{$from}:{$to}:" . (int) config('analytics.customers.enabled'),
            self::CACHE_SECONDS,
            fn () => $this->counts($from, $to),
        );

        $counts['top'] = $this->named($counts['top'], $viewer);

        return $counts;
    }

    /**
     * Everything but the people's names and phones (what is cached): `top` holds user ids and numbers only.
     *
     * @return array<string, mixed>
     */
    public function counts(string $from, string $to): array
    {
        [$start, $end] = CampaignReports::bounds($from, $to);
        $inPeriod = fn (Builder $query, string $column): Builder => $query->where($column, '>=', $start)->where($column, '<', $end);

        $signups = $inPeriod($this->invited(), 'i.created_at')->selectRaw('COUNT(*) AS signups, COUNT(DISTINCT i.referred_by) AS referrers')->first();

        $delivered = fn (string $alias): Builder => DB::table("orders as {$alias}")
            ->where("{$alias}.status", OrderStatus::DELIVERED->value)
            ->whereIn("{$alias}.channel", StoreCustomerRollup::CHANNELS)
            ->whereNull("{$alias}.deleted_at")
            ->whereNotNull("{$alias}.created_at");
        // Invited accounts (users_referred_by_index) joined to the period's orders. Both ways in are indexed and the
        // planner picks by the numbers: from the accounts to orders(user_id, created_at, id) while the invited are
        // few, from the period's orders (created_at) once they are many. Measured on 3 M orders / 47 k invited
        // accounts: 55 ms a month, 360 ms a year (the forced account-first plan: 190 ms and 970 ms)
        $placed = fn (): Builder => $inPeriod($delivered('o')->join('users as u', 'u.id', '=', 'o.user_id')->whereNotNull('u.referred_by'), 'o.created_at');
        $gmv = $placed()->selectRaw('COALESCE(SUM(o.total_price), 0) AS gmv')->value('gmv');

        $rollup = CampaignReports::money();
        if ($rollup['known']) {
            $firstOrders = $inPeriod(DB::table('platform_customer_stats as p')->join('users as u', 'u.id', '=', 'p.user_id')->whereNotNull('u.referred_by'), 'p.first_order_at')->count();
        } else {
            $earlier = $delivered('p')->whereColumn('p.user_id', 'o.user_id')->whereRaw('(p.created_at, p.id) < (o.created_at, o.id)')->selectRaw('1');
            $firstOrders = $placed()->whereNotExists($earlier)->count();
        }

        $rewards = $inPeriod($this->bonusRows(), 't.created_at')->selectRaw(
            'COUNT(*) FILTER (WHERE ' . self::PLATFORM . ') AS platform_count, COALESCE(SUM(t.amount) FILTER (WHERE ' . self::PLATFORM . '), 0) AS platform_amount, '
            . 'COUNT(*) FILTER (WHERE ' . self::LEGACY . ') AS legacy_count, COALESCE(SUM(t.amount) FILTER (WHERE ' . self::LEGACY . '), 0) AS legacy_amount, '
            . 'COUNT(*) FILTER (WHERE ' . self::CLAWED . ') AS clawed_count, COALESCE(SUM(-t.amount) FILTER (WHERE ' . self::CLAWED . '), 0) AS clawed_amount'
        )->first();
        $platform = Money::of((string) ($rewards->platform_amount ?? '0'));
        $legacy = Money::of((string) ($rewards->legacy_amount ?? '0'));

        return [
            'period' => CampaignReports::period($from, $to),
            'referrers' => (int) ($signups->referrers ?? 0),
            'referred_signups' => (int) ($signups->signups ?? 0),
            'referred_first_orders' => (int) $firstOrders,
            'first_orders_computed_at' => $rollup['known'] ? $rollup['computed_at'] : null,
            'referred_gmv' => Money::of((string) ($gmv ?? '0'))->toString(),
            'rewards' => [
                'count' => (int) ($rewards->platform_count ?? 0) + (int) ($rewards->legacy_count ?? 0),
                'amount' => $platform->plus($legacy)->toString(),
                'platform_paid' => ['count' => (int) ($rewards->platform_count ?? 0), 'amount' => $platform->toString()],
                'legacy_store_paid' => ['count' => (int) ($rewards->legacy_count ?? 0), 'amount' => $legacy->toString()],
                'clawed_back' => ['count' => (int) ($rewards->clawed_count ?? 0), 'amount' => Money::of((string) ($rewards->clawed_amount ?? '0'))->toString()],
            ],
            'top' => $this->top($start, $end),
        ];
    }

    /** The invited accounts `i` with their referrer `r`, neither of them removed */
    private function invited(): Builder
    {
        return DB::table('users as i')
            ->join('users as r', 'r.id', '=', 'i.referred_by')
            // Said outright for the planner: the invited accounts come from users_referred_by_index
            ->whereNotNull('i.referred_by')
            ->whereNull('i.deleted_at')
            ->whereNull('r.deleted_at');
    }

    /**
     * The people of `top` with their name and phone as $viewer may see them, read now (a person removed since the
     * counts were remembered is left out).
     *
     * @param  list<array{user_id: int, invited: int, rewarded: int, reward_amount: string}>  $top
     * @return list<array{user_id: int, name: string|null, phone: string|null, invited: int, rewarded: int, reward_amount: string}>
     */
    private function named(array $top, ?User $viewer): array
    {
        if ($top === []) {
            return [];
        }
        $people = DB::table('users')->whereIntegerInRaw('id', array_column($top, 'user_id'))->whereNull('deleted_at')->get(['id', 'name', 'phone'])->keyBy('id');

        $named = [];
        foreach ($top as $row) {
            $person = $people[$row['user_id']] ?? null;
            if ($person === null) {
                continue;
            }
            $named[] = [
                'user_id' => $row['user_id'],
                'name' => $person->name === null ? null : (string) $person->name,
                'phone' => $this->pii->phone($viewer, $person->phone === null ? null : (string) $person->phone, 'user', $row['user_id']),
                'invited' => $row['invited'],
                'rewarded' => $row['rewarded'],
                'reward_amount' => $row['reward_amount'],
            ];
        }

        return $named;
    }

    /**
     * @return list<array{user_id: int, invited: int, rewarded: int, reward_amount: string}>
     */
    private function top(string $start, string $end): array
    {
        $invited = $this->invited()
            ->where('i.created_at', '>=', $start)->where('i.created_at', '<', $end)
            ->groupBy('r.id')
            ->orderByRaw('COUNT(*) DESC')->orderBy('r.id')
            ->limit(self::TOP)
            ->selectRaw('r.id, COUNT(*) AS invited')
            ->get();
        if ($invited->isEmpty()) {
            return [];
        }

        // The period's bonus rows of these people: a row's invited customer is its order's, else the one its note names
        $rows = $this->bonusRows()
            ->leftJoin('orders as o', 'o.id', '=', 't.order_id')
            ->where('t.created_at', '>=', $start)->where('t.created_at', '<', $end)
            ->selectRaw("t.type, t.amount, COALESCE(o.user_id, NULLIF(substring(t.notes from 'referred user #([0-9]{1,18})'), '')::bigint) AS invited_id");
        $rewards = DB::query()->fromSub($rows, 't')
            ->join('users as i', 'i.id', '=', 't.invited_id')
            ->whereIntegerInRaw('i.referred_by', $invited->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->groupBy('i.referred_by')
            ->selectRaw('i.referred_by AS referrer_id, COUNT(*) FILTER (WHERE (' . self::PLATFORM . ') OR (' . self::LEGACY . ')) AS rewarded, COALESCE(SUM(t.amount), 0) AS amount')
            ->get()->keyBy('referrer_id');

        $top = [];
        foreach ($invited as $row) {
            $id = (int) $row->id;
            $reward = $rewards[$id] ?? null;
            $top[] = [
                'user_id' => $id,
                'invited' => (int) $row->invited,
                'rewarded' => (int) ($reward->rewarded ?? 0),
                'reward_amount' => Money::of((string) ($reward->amount ?? '0'))->toString(),
            ];
        }

        return $top;
    }

    /** The keshbek bonus rows of the debt ledger (the partial index store_transactions_keshbek_movements_index) */
    private function bonusRows(): Builder
    {
        return DB::table('store_transactions as t')
            ->whereRaw('(' . preg_replace('/\b(type|amount|notes)\b/', 't.$1', KeshbekLiabilityReport::LEDGER_ROWS) . ')');
    }
}
