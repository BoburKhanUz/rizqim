<?php

namespace App\Services\Admin\Marketing;

use App\Domain\Landing\LandingVisits;
use App\Enums\ReportBasis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 17 (docs/ANALYTICS_PLAN.md 4.2; T4 design 0 C8, 5): "Sayt" — page views of rizqim.uz in the Asia/Tashkent
 * days `from`..`to`, from the daily counter landing_daily_visits (App\Domain\Landing\LandingVisits). Nothing personal
 * is in that table: no cookie, identifier, address or User-Agent, so a view is a page load, not a person.
 *
 * `series` has every day of the period. The breakdowns are the LIMIT biggest groups each: `by_path`; `by_source`
 * (`utm_source`, `utm_medium`; both empty = a visit without utm marks); `by_campaign` (`utm_campaign`, with RIZQIM's
 * campaign when its code is one); `by_referrer` (the host the visitor came from); `by_lang`. A value `other` is the
 * counter's own bucket for a day's values past its limit (never a campaign: the code is reserved). `collecting`: whether the counter is switched on now
 * (ANALYTICS_LANDING_ENABLED / ANALYTICS_ENABLED); what was counted while it was on is shown either way.
 */
final class LandingReport
{
    public const MAX_DAYS = 366;

    public const LIMIT = 50;

    public const SHAPE = 'array{period: ' . CampaignReports::PERIOD . ', collecting: bool, total: int, series: list<array{date: string, visits: int}>, '
        . 'by_path: list<array{path: string, visits: int}>, by_source: list<array{utm_source: string, utm_medium: string, visits: int}>, '
        . 'by_campaign: list<array{utm_campaign: string, campaign: array{id: int, name: string}|null, visits: int}>, '
        . 'by_referrer: list<array{host: string, visits: int}>, by_lang: list<array{lang: string, visits: int}>}';

    /**
     * @return array<string, mixed> self::SHAPE
     */
    public function report(string $from, string $to): array
    {
        $rows = fn (): Builder => DB::table('landing_daily_visits')->whereBetween('date', [$from, $to]);
        $top = fn (array $columns, ?string $notEmpty = null): array => $rows()
            ->when($notEmpty !== null, fn (Builder $query) => $query->where($notEmpty, '!=', ''))
            ->groupBy($columns)->select($columns)->selectRaw('SUM(visits) AS visits')
            ->orderByRaw('SUM(visits) DESC')->orderBy($columns[0])
            ->limit(self::LIMIT)->get()->all();

        $byDay = $rows()->groupBy('date')->selectRaw('date, SUM(visits) AS visits')->get()
            ->mapWithKeys(fn (object $row) => [substr((string) $row->date, 0, 10) => (int) $row->visits])->all();
        $period = CampaignReports::period($from, $to);
        $series = [];
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC');
        for ($i = 0; $i < $period['days']; $i++) {
            $date = $first->addDays($i)->toDateString();
            $series[] = ['date' => $date, 'visits' => (int) ($byDay[$date] ?? 0)];
        }

        $campaigns = $top(['utm_campaign'], 'utm_campaign');
        // Never the counter's bucket: `other` is a reserved code (Campaigns::create), and a campaign that had it before
        // the rule is not shown the bucket's page views as its own
        $codes = array_values(array_diff(array_map(fn (object $row) => (string) $row->utm_campaign, $campaigns), [LandingVisits::OTHER]));
        $known = DB::table('campaigns')->whereIn('code', $codes)->get(['id', 'code', 'name'])->keyBy('code');

        return [
            // A page view is counted on the day the server received it
            'period' => ['basis' => ReportBasis::ReceivedAt->value] + $period,
            'collecting' => LandingVisits::enabled(),
            'total' => (int) array_sum($byDay),
            'series' => $series,
            'by_path' => array_map(fn (object $row) => ['path' => (string) $row->path, 'visits' => (int) $row->visits], $top(['path'])),
            'by_source' => array_map(fn (object $row) => ['utm_source' => (string) $row->utm_source, 'utm_medium' => (string) $row->utm_medium, 'visits' => (int) $row->visits], $top(['utm_source', 'utm_medium'])),
            'by_campaign' => array_map(function (object $row) use ($known) {
                $campaign = $known[(string) $row->utm_campaign] ?? null;

                return [
                    'utm_campaign' => (string) $row->utm_campaign,
                    'campaign' => $campaign === null ? null : ['id' => (int) $campaign->id, 'name' => (string) $campaign->name],
                    'visits' => (int) $row->visits,
                ];
            }, $campaigns),
            'by_referrer' => array_map(fn (object $row) => ['host' => (string) $row->referrer_host, 'visits' => (int) $row->visits], $top(['referrer_host'], 'referrer_host')),
            'by_lang' => array_map(fn (object $row) => ['lang' => (string) $row->lang, 'visits' => (int) $row->visits], $top(['lang'])),
        ];
    }
}
