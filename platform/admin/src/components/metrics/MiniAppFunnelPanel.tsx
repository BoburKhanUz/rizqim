'use client';

import { useState } from 'react';
import { Info } from 'lucide-react';
import { Card, CardSkeletons, Field, fieldClass, formatNumber, InlineError } from '@rizqim/ui';
import { MINI_APP_MAX_DAYS, MINI_APP_PLATFORMS, useMiniAppFunnel, type MiniAppFunnel, type MiniAppFunnelQuery } from '@/lib/api/metrics';
import { errorText } from '@/lib/errors';
import { day, todayInTashkent } from '../stores/storesModel';
import { useT } from '../I18nProvider';
import { CampaignSelect, CollectingOff, ComputedNote, pct } from './AnalyticsParts';
import { BarChart, type BarPoint } from './BarChart';
import { DataTable, Td, Th } from './DataTable';

const count = (value: number) => formatNumber(value, 'uz');
const DAY_MS = 86_400_000;
const shift = (date: string, days: number) => new Date(Date.parse(`${date}T00:00:00Z`) + days * DAY_MS).toISOString().slice(0, 10);
// Days of the range, both ends counted
export const rangeDays = (from: string, to: string): number => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / DAY_MS) + 1;

// Voronka (T4, 16-qadam): Mini App sessions by step (opened the app → store → cart → "order" → placed → confirmed → delivered),
// both percents (of the previous step and of the first). Sessions are counted on the day their events were received.
export function MiniAppFunnelPanel({ enabled }: { enabled: boolean }) {
  const t = useT();
  const today = todayInTashkent();
  const [from, setFrom] = useState(shift(today, -29));
  const [to, setTo] = useState(today);
  const [platform, setPlatform] = useState('');
  const [campaign, setCampaign] = useState('');
  const days = Number.isNaN(rangeDays(from, to)) ? 0 : rangeDays(from, to);
  const rangeError = !from || !to ? t('metrics_rangeEmpty') : days < 1 ? t('metrics_rangeOrder') : days > MINI_APP_MAX_DAYS ? t('metrics_rangeTooLong', { days: MINI_APP_MAX_DAYS }) : null;
  const query: MiniAppFunnelQuery = { from, to, platform: platform === '' ? null : Number(platform), campaign_id: campaign === '' ? null : Number(campaign) };
  const funnel = useMiniAppFunnel(query, enabled && rangeError === null);
  const data = rangeError ? undefined : funnel.data;

  return (
    <>
      <p className="max-w-prose text-footnote text-fg-muted">{t('metrics_miniText')}</p>
      <div className="flex flex-wrap items-end gap-2">
        <Field label={t('metrics_from')} className="w-full sm:w-40">
          {(control) => <input {...control} type="date" className={fieldClass} value={from} min="2020-01-01" max={to || today} onChange={(event) => setFrom(event.target.value)} />}
        </Field>
        <Field label={t('metrics_to')} className="w-full sm:w-40">
          {(control) => <input {...control} type="date" className={fieldClass} value={to} min={from || '2020-01-01'} max={today} onChange={(event) => setTo(event.target.value)} />}
        </Field>
        <Field label={t('metrics_platform')} className="w-full sm:w-48">
          {(control) => (
            <select {...control} className={fieldClass} value={platform} onChange={(event) => setPlatform(event.target.value)}>
              <option value="">{t('metrics_platformAll')}</option>
              {MINI_APP_PLATFORMS.map((item) => (
                <option key={item.value} value={item.value}>
                  {item.label}
                </option>
              ))}
            </select>
          )}
        </Field>
        <CampaignSelect
          value={campaign}
          onChange={setCampaign}
          enabled={enabled}
          label={t('metrics_campaign')}
          minId={0}
          extra={[
            { value: '', label: t('metrics_campaignAll') },
            { value: '0', label: t('metrics_campaignNone') },
          ]}
        />
      </div>
      {rangeError && (
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2.5 text-footnote font-bold text-danger-soft-fg">
          {rangeError}
        </p>
      )}

      {rangeError ? null : funnel.isError && !data ? (
        <InlineError title={t('metrics_miniLoadError')} message={errorText(funnel.error, t)} retryLabel={t('retry')} retrying={funnel.isFetching} onRetry={() => void funnel.refetch()} />
      ) : !data ? (
        <CardSkeletons count={3} lines={3} label={t('loading')} />
      ) : !data.collecting ? (
        <CollectingOff />
      ) : (
        <FunnelBody data={data} from={from} />
      )}
    </>
  );
}

function FunnelBody({ data, from }: { data: MiniAppFunnel; from: string }) {
  const t = useT();
  const first = data.steps[0]?.sessions ?? 0;
  const seriesPoints: BarPoint[] = data.series.map((row) => ({
    key: row.date,
    short: day(row.date).slice(0, 5),
    value: row.sessions,
    read: t('metrics_seriesRead', { date: day(row.date), sessions: count(row.sessions), orders: count(row.order_sessions) }),
  }));

  return (
    <>
      <Card className="flex flex-col gap-3" aria-labelledby="metrics-mini-title">
        <div className="flex flex-col gap-0.5">
          <h2 id="metrics-mini-title" className="text-headline font-bold text-fg">
            {t('metrics_miniTitle')}
          </h2>
          <p className="max-w-prose text-footnote text-fg-muted">{t('metrics_miniStepsText', { from: day(data.period.from), to: day(data.period.to) })}</p>
        </div>
        <ol aria-label={t('metrics_miniStepsList')} className="flex flex-col gap-2.5">
          {data.steps.map((step) => {
            const width = first > 0 ? Math.min(100, (step.sessions / first) * 100) : 0;
            return (
              <li key={step.step} className="flex flex-col gap-1">
                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                  <span className="text-footnote font-bold text-fg">{t(`metrics_step_${step.step}`)}</span>
                  <span className="text-footnote text-fg-muted">
                    {t('metrics_stepRead', { count: count(step.sessions), previous: pct(step.of_previous), first: pct(step.of_first) })}
                  </span>
                </div>
                <div aria-hidden="true" className="h-2.5 overflow-hidden rounded-full bg-surface-2">
                  <div className="h-full rounded-full bg-brand" style={{ width: `${width}%` }} />
                </div>
              </li>
            );
          })}
        </ol>
        <p className="text-caption text-fg-muted">{t('metrics_miniStepsNote')}</p>
        <p className="flex items-start gap-1.5 rounded-control bg-surface-2 px-3 py-2 text-footnote text-fg-muted">
          <Info aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          <span>
            <strong className="font-bold text-fg">{t('metrics_ordersWithoutSession', { count: count(data.orders_without_session) })}</strong> {t('metrics_ordersWithoutSessionNote')}
          </span>
        </p>
        <p className="text-caption text-fg-muted">{t('metrics_usersDailySum', { count: count(data.users_daily_sum) })}</p>
        {data.data_since && <p className="text-caption text-fg-muted">{t('metrics_dataSince', { date: day(data.data_since) })}</p>}
        {data.data_since && from < data.data_since && (
          <p role="status" className="rounded-control bg-warning-soft px-3 py-2 text-footnote font-bold text-warning-soft-fg">
            {t('metrics_dataSinceWarn', { date: day(data.data_since) })}
          </p>
        )}
      </Card>

      <BarChart
        title={t('metrics_seriesTitle')}
        points={seriesPoints}
        unit="day"
        top={count(Math.max(0, ...seriesPoints.map((point) => point.value)))}
        tableHeaders={[t('metrics_colDate'), t('metrics_colSessions'), t('metrics_colOrderSessions'), t('metrics_colDeliveredSessions')]}
        tableRows={data.series.map((row) => [day(row.date), count(row.sessions), count(row.order_sessions), count(row.delivered_sessions)])}
      />

      <Card className="flex flex-col gap-3">
        <h2 className="text-headline font-bold text-fg">{t('metrics_byPlatform')}</h2>
        <DataTable caption={t('metrics_byPlatform')}>
          <thead>
            <tr>
              <Th>{t('metrics_platform')}</Th>
              <Th numeric>{t('metrics_colSessions')}</Th>
              <Th numeric>{t('metrics_colOrderSessions')}</Th>
            </tr>
          </thead>
          <tbody>
            {data.by_platform.map((row) => (
              <tr key={row.platform}>
                <Th row>{row.label ?? MINI_APP_PLATFORMS.find((item) => item.value === row.platform)?.label ?? t('metrics_platformOther')}</Th>
                <Td numeric>{count(row.sessions)}</Td>
                <Td numeric>{count(row.order_sessions)}</Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
        <p className="text-caption text-fg-muted">{t('metrics_byPlatformNote')}</p>
      </Card>
      <ComputedNote computedAt={data.computed_at} />
    </>
  );
}
