'use client';

import { Card, cx, CardSkeletons, InlineError, formatNumber } from '@rizqim/ui';
import { useLandingReport } from '@/lib/api/marketing';
import { errorText } from '@/lib/errors';
import { useT } from '../I18nProvider';
import { BarChart } from '../metrics/BarChart';
import { CountTable, NotCollecting, RangeFields, useReportRange } from './ReportParts';

// "Sayt" (T4 step 17): visits of the landing page by day, path, source, campaign, referrer and language. A visit is a PAGE VIEW from
// a counter that keeps no cookie, id or address: it is never a person. While the counter is off (`collecting` false) what was
// counted before still shows; the screen says so.

const n = (value: number) => formatNumber(value, 'uz');

export function LandingTab() {
  const t = useT();
  const { range, setRange, problem, valid } = useReportRange();
  const report = useLandingReport(range, valid);
  const data = report.data;
  const head = (first: string) => [first, t('marketing_land_views')] as const;

  return (
    <div aria-busy={report.isPlaceholderData || undefined} className={cx('flex max-w-5xl flex-col gap-3', report.isPlaceholderData && 'opacity-60')}>
      <Card className="flex flex-col gap-2">
        <RangeFields range={range} onChange={setRange} problem={problem} />
        <p className="text-caption text-fg-muted">{t('marketing_land_note')}</p>
      </Card>
      {!valid ? null : report.isError ? (
        <InlineError title={t('marketing_loadError')} message={errorText(report.error, t)} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
      ) : !data ? (
        <CardSkeletons count={3} lines={3} label={t('loading')} />
      ) : (
        <>
          {!data.collecting && <NotCollecting message={data.total > 0 ? t('marketing_land_oldShown') : undefined} />}
          <Card className="flex flex-col gap-1">
            <span className="text-footnote font-bold text-fg-muted">{t('marketing_land_total')}</span>
            <span className="text-title font-bold text-fg tabular-nums" data-testid="landing-total">
              {data.collecting || data.total > 0 ? n(data.total) : '—'}
            </span>
          </Card>
          {data.series.length > 0 && (
            <BarChart
              title={t('marketing_land_daily')}
              points={data.series.map((day) => ({ key: day.date, short: day.date.slice(5), value: day.visits, read: `${day.date}: ${n(day.visits)} ${t('marketing_land_viewsShort')}` }))}
              top={n(Math.max(0, ...data.series.map((day) => day.visits)))}
              tableHeaders={[t('marketing_rep_date'), t('marketing_land_views')]}
              tableRows={data.series.map((day) => [day.date, n(day.visits)])}
              unit="day"
            />
          )}
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <CountTable caption={t('marketing_land_byPath')} head={head(t('marketing_land_path'))} rows={data.by_path.map((row) => [row.path === 'other' ? t('marketing_land_other') : row.path, row.visits])} />
            <CountTable caption={t('marketing_land_bySource')} head={head(t('marketing_land_source'))} rows={data.by_source.map((row) => [row.utm_source === 'other' ? t('marketing_land_other') : `${row.utm_source} / ${row.utm_medium}`, row.visits])} />
            <CountTable
              caption={t('marketing_land_byCampaign')}
              head={head(t('marketing_land_campaign'))}
              rows={data.by_campaign.map((row) => [row.campaign ? `${row.campaign.name} (${row.utm_campaign})` : row.utm_campaign === 'other' ? t('marketing_land_other') : row.utm_campaign, row.visits])}
            />
            <CountTable caption={t('marketing_land_byReferrer')} head={head(t('marketing_land_referrer'))} rows={data.by_referrer.map((row) => [row.host === 'other' ? t('marketing_land_other') : row.host, row.visits])} />
            <CountTable caption={t('marketing_land_byLang')} head={head(t('marketing_land_lang'))} rows={data.by_lang.map((row) => [row.lang === 'other' ? t('marketing_land_other') : row.lang, row.visits])} />
          </div>
        </>
      )}
    </div>
  );
}
