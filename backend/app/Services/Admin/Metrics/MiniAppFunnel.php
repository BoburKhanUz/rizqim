<?php

namespace App\Services\Admin\Metrics;

use App\Domain\Analytics\AnalyticsPlatform;
use App\Domain\Analytics\Funnel\FunnelAggregator;
use App\Domain\Analytics\Funnel\FunnelStep;
use App\Enums\ReportBasis;
use App\Models\FunnelDaily;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Order\SalesInsightsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 16 (docs/ANALYTICS_PLAN.md 4.1; T4 design 5): the platform's Mini App funnel for Ko'rsatkichlar → "Voronka",
 * read from the platform rows of analytics_funnel_daily (store_id 0, grain day, Asia/Tashkent days). Counts only; a
 * request never reads raw events and never starts a count. The RIZQIM team's view is not limited by the stores'
 * minimum group.
 *
 * - A day's row for "every platform" (platform 0) and "every campaign" (campaign_id -1) is a row of its own, written by
 *   the job: this reader picks the row the filter names and never adds rows up across platforms or campaigns. Days
 *   are added up: a session open across midnight is in both days, and `users_daily_sum` is the sum of the days'
 *   distinct customers (not the period's distinct customers).
 * - `campaign_id` 0 asks for the sessions that came by no campaign.
 * - `orders_without_session` is the customer orders of the period from the Mini App or the mobile app (channel
 *   telegram / mobile; staff accounts' orders left out) whose `order_placed` event never came. It is not narrowed by
 *   the filter (such an order has neither a platform nor a campaign).
 * - The steps are cumulative (FunnelAggregator): no step is larger than the one before. `confirmed` is an online
 *   payment that is paid, or any other order the restaurant accepted.
 * - `by_platform` leaves out sessions whose platform Telegram did not name (they are in the totals only).
 */
final class MiniAppFunnel
{
    public const MAX_DAYS = 93;

    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: \App\Enums\ReportBasis}, collecting: bool, data_since: string|null, computed_at: string|null, users_daily_sum: int, orders_without_session: int, '
        . 'steps: list<array{step: \App\Domain\Analytics\Funnel\FunnelStep, sessions: int, of_previous: string|null, of_first: string|null}>, '
        . 'series: list<array{date: string, sessions: int, order_sessions: int, delivered_sessions: int}>, '
        . 'by_platform: list<array{platform: \App\Domain\Analytics\AnalyticsPlatform, label: string, sessions: int, order_sessions: int}>}';

    private const LABELS = [
        AnalyticsPlatform::IOS->value => 'iOS',
        AnalyticsPlatform::ANDROID->value => 'Android',
        AnalyticsPlatform::TDESKTOP->value => 'Telegram Desktop',
        AnalyticsPlatform::MACOS->value => 'macOS',
        AnalyticsPlatform::WEB->value => 'Web',
        AnalyticsPlatform::WEBA->value => 'Web A',
    ];

    /**
     * @param  string  $from  first Tashkent day (Y-m-d)
     * @param  string  $to  last Tashkent day (Y-m-d), both included
     * @param  AnalyticsPlatform|null  $platform  null: every platform
     * @param  int|null  $campaignId  null: every campaign; 0: no campaign
     * @return array<string, mixed> self::SHAPE
     */
    public function report(string $from, string $to, ?AnalyticsPlatform $platform = null, ?int $campaignId = null): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC');
        $days = (int) $first->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $to, 'UTC')) + 1;
        $collecting = FunnelAggregator::enabled();
        $campaign = $campaignId ?? FunnelDaily::ALL_CAMPAIGNS;

        $rows = [];
        $unlinked = 0;
        $byPlatform = [];
        $since = null;
        $computedAt = null;
        if ($collecting) {
            $rows = $this->rows($from, $to)
                ->where('platform', $platform !== null ? $platform->value : FunnelDaily::ALL_PLATFORMS)
                ->where('campaign_id', $campaign)
                ->get()
                ->keyBy(fn (object $row) => substr((string) $row->date, 0, 10))
                ->all();
            $unlinked = (int) $this->rows($from, $to)->where('platform', FunnelDaily::ALL_PLATFORMS)->where('campaign_id', FunnelDaily::ALL_CAMPAIGNS)->sum('orders_without_session');
            $byPlatform = $this->rows($from, $to)
                ->where('platform', '!=', FunnelDaily::ALL_PLATFORMS)
                ->where('campaign_id', $campaign)
                ->groupBy('platform')
                ->selectRaw('platform, sum(sessions) as sessions, sum(order_sessions) as order_sessions')
                ->get()
                ->keyBy('platform')
                ->all();
            $since = $this->platformRows()->min('date');
            $computedAt = $this->rows($from, $to)->max('computed_at');
        }

        $steps = [];
        $firstStep = null;
        $previous = null;
        foreach (FunnelStep::cases() as $step) {
            $sessions = (int) array_sum(array_map(fn (object $row) => (int) $row->{$step->column()}, $rows));
            $firstStep ??= $sessions;
            $steps[] = [
                'step' => $step->value,
                'sessions' => $sessions,
                'of_previous' => $previous === null ? null : SalesInsightsService::rate($sessions, $previous),
                'of_first' => SalesInsightsService::rate($sessions, $firstStep),
            ];
            $previous = $sessions;
        }

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $first->addDays($i)->toDateString();
            $row = $rows[$date] ?? null;
            $series[] = [
                'date' => $date,
                'sessions' => (int) ($row->sessions ?? 0),
                'order_sessions' => (int) ($row->order_sessions ?? 0),
                'delivered_sessions' => (int) ($row->delivered_sessions ?? 0),
            ];
        }

        $platforms = [];
        foreach (self::LABELS as $value => $label) {
            $platforms[] = [
                'platform' => $value,
                'label' => $label,
                'sessions' => (int) ($byPlatform[$value]->sessions ?? 0),
                'order_sessions' => (int) ($byPlatform[$value]->order_sessions ?? 0),
            ];
        }

        return [
            'period' => ['from' => $from, 'to' => $to, 'days' => $days, 'timezone' => PlatformStats::TIMEZONE, 'basis' => ReportBasis::ReceivedAt->value],
            'collecting' => $collecting,
            'data_since' => $since === null ? null : substr((string) $since, 0, 10),
            'computed_at' => $computedAt === null ? null : CarbonImmutable::parse((string) $computedAt, 'UTC')->toIso8601String(),
            'users_daily_sum' => (int) array_sum(array_map(fn (object $row) => (int) $row->users, $rows)),
            'orders_without_session' => $unlinked,
            'steps' => $steps,
            'series' => $series,
            'by_platform' => $platforms,
        ];
    }

    /** The platform's day rows (never a store's) */
    private function platformRows(): Builder
    {
        return DB::table('analytics_funnel_daily')->where('store_id', FunnelDaily::PLATFORM_STORE)->where('grain', FunnelDaily::GRAIN_DAY);
    }

    private function rows(string $from, string $to): Builder
    {
        return $this->platformRows()->whereBetween('date', [$from, $to]);
    }
}
