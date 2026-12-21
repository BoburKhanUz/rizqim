<?php

namespace App\Services\Order;

use App\Domain\Analytics\Funnel\FunnelAggregator;
use App\Domain\Analytics\Funnel\FunnelStep;
use App\Models\FunnelDaily;
use App\Models\ProductDaily;
use App\Models\Store;
use App\Support\Quantity;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 16 (docs/ANALYTICS_PLAN.md 4.1; T4 design 2, 5, Q2): a store's own Mini App funnel and menu conversion, read
 * from the rollups (analytics_funnel_daily week rows, analytics_product_daily); a request never reads raw events and
 * never starts a count.
 *
 * The minimum group (config analytics.min_group, 5): the store is shown whole, FINISHED ISO weeks only, and a week
 * only when at least that many different customers had an event at the store in it. With one or two visitors the
 * counts would be a named customer's browsing, which the store never had. So:
 * - the asked period (at most 366 days) is widened to whole weeks (Monday..Sunday of the store's time zone; at most
 *   53 widened weeks): no part of a week can be asked for, so two answers cannot be subtracted to get at a few days;
 * - a week is shown only when it has ended in the store's time zone (week_start + 7 days <= the store's today) AND
 *   its row was counted after it ended (computed_at >= the instant the week ended). A running week is never shown,
 *   whatever is stored: Tuesday's and Wednesday's answers for it are the same (`shown: false`, `reason:
 *   not_finished`), so nobody can subtract one from the other and get Wednesday. The aggregator writes no row for a
 *   running week either (FunnelAggregator::week); the reader does not rely on it;
 * - a finished week below the minimum (also one with no visitor, or one the night run has not counted yet: the hours
 *   after Sunday midnight) is `shown: false`, `reason: below_minimum`, with every count null, and is left out of
 *   `steps` and of the menu conversion: every number in the answer covers a whole week of at least that many
 *   customers. Nothing is rounded. A shown week does not change afterwards (FunnelAggregator, "Final rows");
 * - the menu conversion leaves out a dish with fewer than MENU_MIN_VIEWS viewing sessions in the weeks shown (one
 *   viewing is one customer's glance);
 * - `data_since` is the store's first shown week, whatever period was asked;
 * - the files (ReportController::export `funnel`, `menu_conversion`) are built from these very arrays.
 *
 * Every read names the store (`where store_id = ?`) on top of StoreScope and the policy `tenant`. No personal data:
 * the rollups hold counts only.
 */
final class FunnelReportService
{
    /** The widened period is at most this many ISO weeks */
    public const MAX_WEEKS = 53;

    public const MENU_LIMIT_DEFAULT = 50;

    public const MENU_LIMIT_MAX = 100;

    /** A dish with fewer viewing sessions in the weeks shown is left out of the menu conversion */
    public const MENU_MIN_VIEWS = 2;

    /** Why a week is not shown: it has not ended in the store's time zone */
    public const REASON_NOT_FINISHED = 'not_finished';

    /** Why a week is not shown: fewer customers than the minimum group, none, or not counted yet */
    public const REASON_BELOW_MINIMUM = 'below_minimum';

    /** The name shown for a product that is no longer in the menu */
    public const DELETED_PRODUCT = "O'chirilgan taom";

    public const PERIOD = 'array{from: string, to: string, weeks: int, timezone: string}';

    public const FUNNEL = 'array{period: ' . self::PERIOD . ', collecting: bool, data_since: string|null, min_group: int, suppressed_weeks: int, '
        . 'steps: list<array{step: \App\Domain\Analytics\Funnel\FunnelStep, sessions: int, of_previous: string|null, of_first: string|null}>, '
        . 'weeks: list<array{week_start: string, shown: bool, reason: string|null, sessions: int|null, add_to_cart_sessions: int|null, checkout_sessions: int|null, order_sessions: int|null, confirmed_sessions: int|null, delivered_sessions: int|null, orders_without_session: int|null}>}';

    public const MENU = 'array{period: ' . self::PERIOD . ', collecting: bool, data_since: string|null, min_group: int, suppressed_weeks: int, '
        . 'products: list<array{product_id: int, name: string, view_sessions: int, add_to_cart_sessions: int, ordered_quantity: int|float, cart_rate: string|null}>}';

    /** The week columns a store is shown (`sessions` is the funnel's first step: the store's page) */
    private const WEEK_COLUMNS = ['sessions', 'add_to_cart_sessions', 'checkout_sessions', 'order_sessions', 'confirmed_sessions', 'delivered_sessions', 'orders_without_session'];

    public static function minGroup(): int
    {
        return max(1, (int) config('analytics.min_group', 5));
    }

    /**
     * The asked days widened to whole ISO weeks of the store's time zone.
     *
     * @return array{from: string, to: string, weeks: int, timezone: string}
     */
    public function period(Store $store, string $from, string $to): array
    {
        $first = FunnelAggregator::monday($from);
        $last = CarbonImmutable::createFromFormat('!Y-m-d', FunnelAggregator::monday($to), 'UTC')->addDays(6);

        return [
            'from' => $first,
            'to' => $last->toDateString(),
            'weeks' => intdiv((int) CarbonImmutable::createFromFormat('!Y-m-d', $first, 'UTC')->diffInDays($last) + 1, 7),
            'timezone' => StoreTimezone::of($store),
        ];
    }

    /**
     * @return array<string, mixed> self::FUNNEL
     */
    public function funnel(Store $store, string $from, string $to): array
    {
        $period = $this->period($store, $from, $to);
        $weeks = $this->weeks($store, $period);
        $shown = array_values(array_filter($weeks, fn (array $week) => $week['shown']));

        $steps = [];
        $first = null;
        $previous = null;
        foreach (FunnelStep::ofStore() as $step) {
            // A store's first step is every session that did anything at the store (`sessions`), so no later step can
            // be larger than it
            $column = $step === FunnelStep::STORE_VIEW ? 'sessions' : $step->column();
            $sessions = array_sum(array_column($shown, $column));
            $first ??= $sessions;
            $steps[] = [
                'step' => $step->value,
                'sessions' => $sessions,
                'of_previous' => $previous === null ? null : SalesInsightsService::rate($sessions, $previous),
                'of_first' => SalesInsightsService::rate($sessions, $first),
            ];
            $previous = $sessions;
        }

        return [
            'period' => $period,
            'collecting' => FunnelAggregator::enabled(),
            'data_since' => $this->dataSince($store),
            'min_group' => self::minGroup(),
            'suppressed_weeks' => count($weeks) - count($shown),
            'steps' => $steps,
            'weeks' => $weeks,
        ];
    }

    /**
     * @return array<string, mixed> self::MENU
     */
    public function menuConversion(Store $store, string $from, string $to, int $limit = self::MENU_LIMIT_DEFAULT): array
    {
        $period = $this->period($store, $from, $to);
        $weeks = $this->weeks($store, $period);
        $mondays = array_column(array_filter($weeks, fn (array $week) => $week['shown']), 'week_start');

        $products = [];
        if ($mondays !== []) {
            $storeId = (int) $store->id;
            // Only the days of the weeks shown: every figure covers a week of at least min_group customers
            $rows = ProductDaily::query()
                ->where('analytics_product_daily.store_id', $storeId)
                ->whereBetween('date', [$period['from'], $period['to']])
                ->whereIn(DB::raw("date_trunc('week', date)::date"), $mondays)
                ->groupBy('product_id')
                // One viewing session is one customer's glance: such a dish is not listed
                ->havingRaw('sum(view_sessions) >= ?', [self::MENU_MIN_VIEWS])
                ->selectRaw('product_id, sum(view_sessions) as view_sessions, sum(add_to_cart_sessions) as add_to_cart_sessions, sum(ordered_quantity) as ordered_quantity')
                ->orderByRaw('sum(view_sessions) desc, sum(add_to_cart_sessions) desc, product_id')
                ->limit(max(1, min(self::MENU_LIMIT_MAX, $limit)))
                ->toBase()
                ->get();
            // The store's own menu only (a product row of another store is never written, FunnelAggregator)
            $names = DB::table('products')->where('store_id', $storeId)->whereNull('deleted_at')->whereIn('id', $rows->pluck('product_id')->all())->pluck('name', 'id');
            foreach ($rows as $row) {
                $products[] = [
                    'product_id' => (int) $row->product_id,
                    'name' => (string) ($names[$row->product_id] ?? self::DELETED_PRODUCT),
                    'view_sessions' => (int) $row->view_sessions,
                    'add_to_cart_sessions' => (int) $row->add_to_cart_sessions,
                    'ordered_quantity' => Quantity::of((string) $row->ordered_quantity),
                    'cart_rate' => SalesInsightsService::rate((int) $row->add_to_cart_sessions, (int) $row->view_sessions),
                ];
            }
        }

        return [
            'period' => $period,
            'collecting' => FunnelAggregator::enabled(),
            'data_since' => $this->dataSince($store),
            'min_group' => self::minGroup(),
            'suppressed_weeks' => count($weeks) - count($mondays),
            'products' => $products,
        ];
    }

    /**
     * One row per ISO week of the period, oldest first. A week that has not ended, is below the minimum group or was
     * not counted after its end has `shown` false, a `reason` and nulls.
     *
     * @param  array{from: string, to: string, weeks: int, timezone: string}  $period
     * @return list<array<string, mixed>>
     */
    private function weeks(Store $store, array $period): array
    {
        $rows = [];
        $lastFinished = self::lastFinishedMonday($period['timezone']);
        // Switched off: the same shape, nothing read and nothing shown
        if (FunnelAggregator::enabled()) {
            $rows = $this->shown($this->finishedWeeks($store, $lastFinished)->whereBetween('date', [$period['from'], $period['to']])->toBase()->get(['date', 'computed_at', ...self::WEEK_COLUMNS])->all(), $period['timezone']);
        }

        $weeks = [];
        $monday = CarbonImmutable::createFromFormat('!Y-m-d', $period['from'], 'UTC');
        for ($i = 0; $i < $period['weeks']; $i++) {
            $date = $monday->addWeeks($i)->toDateString();
            $row = $rows[$date] ?? null;
            $week = ['week_start' => $date, 'shown' => $row !== null, 'reason' => match (true) {
                $row !== null => null,
                $date > $lastFinished => self::REASON_NOT_FINISHED,
                default => self::REASON_BELOW_MINIMUM,
            }];
            foreach (self::WEEK_COLUMNS as $column) {
                $week[$column] = $row !== null ? (int) $row->{$column} : null;
            }
            $weeks[] = $week;
        }

        return $weeks;
    }

    /** The Monday of the store's first shown week (null: none yet), whatever period is asked */
    private function dataSince(Store $store): ?string
    {
        if (!FunnelAggregator::enabled()) {
            return null;
        }
        $timezone = StoreTimezone::of($store);
        $rows = $this->shown($this->finishedWeeks($store, self::lastFinishedMonday($timezone))->orderBy('date')->toBase()->get(['date', 'computed_at'])->all(), $timezone);

        return array_key_first($rows);
    }

    /** The Monday (Y-m-d) of the last ISO week that has ended in $timezone: week_start + 7 days <= today there */
    private static function lastFinishedMonday(string $timezone): string
    {
        $today = CarbonImmutable::now($timezone)->toDateString();

        return CarbonImmutable::createFromFormat('!Y-m-d', FunnelAggregator::monday($today), 'UTC')->subDays(7)->toDateString();
    }

    /**
     * The store's week rows of ended weeks with at least the minimum group: nothing else leaves the database.
     *
     * @return \Illuminate\Database\Eloquent\Builder<FunnelDaily>
     */
    private function finishedWeeks(Store $store, string $lastFinished): \Illuminate\Database\Eloquent\Builder
    {
        return FunnelDaily::query()
            ->where('analytics_funnel_daily.store_id', (int) $store->id)
            ->where('grain', FunnelDaily::GRAIN_WEEK)
            ->where('platform', FunnelDaily::ALL_PLATFORMS)
            ->where('campaign_id', FunnelDaily::ALL_CAMPAIGNS)
            ->where('date', '<=', $lastFinished)
            ->where('users', '>=', self::minGroup());
    }

    /**
     * Of the rows of ended weeks, those counted after their week ended (computed_at, UTC, at or after the instant
     * the week ended in the store's time zone), by Monday. A row counted while its week was running holds a part of
     * the week and is never shown.
     *
     * @param  array<int, object>  $rows
     * @return array<string, object>
     */
    private function shown(array $rows, string $timezone): array
    {
        $shown = [];
        foreach ($rows as $row) {
            $monday = substr((string) $row->date, 0, 10);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $monday, $timezone)->addDays(7)->utc()->format('Y-m-d H:i:s');
            if (substr((string) $row->computed_at, 0, 19) >= $end) {
                $shown[$monday] = $row;
            }
        }

        return $shown;
    }
}
