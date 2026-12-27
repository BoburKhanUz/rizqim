'use client';

import { useId } from 'react';
import { TriangleAlert } from 'lucide-react';
import { Card, CardSkeletons, InlineError, cx, formatNumber } from '@rizqim/ui';
import { useKeshbekDaily, type KeshbekDay } from '@/lib/api/finance';
import { errorText } from '@/lib/errors';
import { useT } from '../I18nProvider';
import { DataTable, Td, Th } from '../metrics/DataTable';
import { uzs } from './financeModel';

// Keshbek, day by day (T4 step 18): "Balanslar jami" (the sum of every balance at the end of the day, debts taken off: not the
// net liability) as an inline SVG line, and the same numbers as a table. A day the nightly job measured is a solid point; a
// BACKFILLED day was calculated backwards from the next day, so it is drawn hollow with a dashed line and named in the legend.
// holders / unexplained are null when not known ("—"); a non-zero `unexplained` is a balance that changed without a record (red).

const isZero = (amount: string) => /^-?0+(?:\.0+)?$/.test(amount.trim());

// The days of a month "YYYY-MM": first and last as "YYYY-MM-DD"
export function monthRange(period: string): { from: string; to: string } | null {
  const match = /^(\d{4})-(\d{2})$/.exec(period);
  if (!match) return null;
  const year = Number(match[1]);
  const month = Number(match[2]);
  if (month < 1 || month > 12) return null;
  const last = new Date(Date.UTC(year, month, 0)).getUTCDate();
  return { from: `${period}-01`, to: `${period}-${String(last).padStart(2, '0')}` };
}

const nextDay = (date: string) => new Date(Date.parse(`${date}T00:00:00Z`) + 86_400_000).toISOString().slice(0, 10);

const W = 640;
const H = 180;
const PAD = { left: 8, right: 8, top: 12, bottom: 12 };

// The plotted positions: a display scale only, every printed figure is the server's string
export function plotPoints(days: readonly Pick<KeshbekDay, 'liability'>[]): Array<{ x: number; y: number }> {
  const values = days.map((day) => Number(day.liability));
  const min = Math.min(...values);
  const max = Math.max(...values);
  const span = max - min || 1;
  return values.map((value, index) => ({
    x: days.length === 1 ? W / 2 : PAD.left + (index / (days.length - 1)) * (W - PAD.left - PAD.right),
    y: max === min ? H / 2 : PAD.top + (1 - (value - min) / span) * (H - PAD.top - PAD.bottom),
  }));
}

function LiabilityChart({ days }: { days: readonly KeshbekDay[] }) {
  const t = useT();
  const titleId = useId();
  const points = plotPoints(days);
  const backfilled = days.some((day) => day.backfilled);
  return (
    <figure className="flex flex-col gap-1.5" data-testid="keshbek-daily-chart">
      <svg viewBox={`0 0 ${W} ${H}`} role="img" aria-labelledby={titleId} className="h-44 w-full overflow-visible">
        <title id={titleId}>{t('finance_keshbekDailyChart', { count: days.length })}</title>
        <line x1={PAD.left} x2={W - PAD.right} y1={H - PAD.bottom} y2={H - PAD.bottom} className="stroke-line" strokeWidth={1} />
        {points.slice(1).map((point, index) => {
          const from = points[index]!;
          // Dashed too across a gap: days with no stored row between the two points
          const dashed = days[index]!.backfilled || days[index + 1]!.backfilled || nextDay(days[index]!.date) !== days[index + 1]!.date;
          return <polyline key={days[index + 1]!.date} data-dashed={dashed ? 'true' : undefined} points={`${from.x},${from.y} ${point.x},${point.y}`} fill="none" className="stroke-brand" strokeWidth={2} strokeDasharray={dashed ? '5 4' : undefined} strokeLinecap="round" />;
        })}
        {points.map((point, index) => {
          const day = days[index]!;
          return (
            <circle key={day.date} cx={point.x} cy={point.y} r={3.5} strokeWidth={2} data-backfilled={day.backfilled ? 'true' : undefined} className={cx('stroke-brand', day.backfilled ? 'fill-surface' : 'fill-brand')}>
              <title>{`${day.date}: ${uzs(day.liability)}${day.backfilled ? ` (${t('finance_keshbekDailyBackfilled')})` : ''}`}</title>
            </circle>
          );
        })}
      </svg>
      <figcaption className="flex flex-wrap items-center gap-x-4 gap-y-1 text-caption text-fg-muted">
        <span className="inline-flex items-center gap-1.5">
          <svg aria-hidden="true" width="16" height="8" viewBox="0 0 16 8"><circle cx="8" cy="4" r="3" className="fill-brand stroke-brand" strokeWidth={2} /></svg>
          {t('finance_keshbekDailyMeasured')}
        </span>
        {backfilled && (
          <span className="inline-flex items-center gap-1.5" data-testid="keshbek-daily-legend-backfilled">
            <svg aria-hidden="true" width="16" height="8" viewBox="0 0 16 8"><circle cx="8" cy="4" r="3" className="fill-surface stroke-brand" strokeWidth={2} /></svg>
            {t('finance_keshbekDailyBackfilled')}
          </span>
        )}
        <span>
          {days[0]!.date} — {days[days.length - 1]!.date}
        </span>
      </figcaption>
    </figure>
  );
}

function movements(day: KeshbekDay): string {
  const parts: Array<[string, string]> = [
    ['+', day.issued],
    ['−', day.clawed_back],
    ['+', day.legacy_store_paid],
    ['−', day.redeemed],
    ['+', day.returned],
    // What erased accounts took with them is subtracted; a negative one (debts written off) adds
    ...(day.erased === undefined ? [] : [(day.erased.startsWith('-') ? ['+', day.erased.slice(1)] : ['−', day.erased]) as [string, string]]),
  ];
  const shown = parts.filter(([, amount]) => !isZero(amount)).map(([sign, amount]) => `${sign}${uzs(amount)}`);
  return shown.length > 0 ? shown.join(' ') : uzs('0.00');
}

export function KeshbekDaily({ period, enabled }: { period: string; enabled: boolean }) {
  const t = useT();
  const range = monthRange(period);
  const daily = useKeshbekDaily(range?.from ?? '', range?.to ?? '', enabled && range !== null);
  const data = daily.data;

  return (
    <Card className="flex flex-col gap-3" data-testid="keshbek-daily">
      <div className="flex flex-col gap-0.5">
        <h4 className="text-headline font-bold text-fg">{t('finance_keshbekDailyTitle')}</h4>
        <p className="text-caption text-fg-muted">{t('finance_keshbekDailyHint')}</p>
      </div>
      {daily.isError ? (
        <InlineError title={t('finance_loadError')} message={errorText(daily.error, t)} retryLabel={t('retry')} retrying={daily.isFetching} onRetry={() => void daily.refetch()} />
      ) : !data ? (
        <CardSkeletons count={1} lines={3} label={t('loading')} />
      ) : data.days.length === 0 ? (
        <p className="text-footnote text-fg-muted">{t('finance_keshbekDailyEmpty')}</p>
      ) : (
        <>
          <LiabilityChart days={data.days} />
          {data.days.some((day) => day.backfilled) && <p className="text-caption text-fg-muted">{t('finance_keshbekDailyBackfillNote')}</p>}
          <DataTable caption={t('finance_keshbekDailyTable')}>
            <thead>
              <tr>
                <Th>{t('finance_keshbekColDate')}</Th>
                <Th numeric>{t('finance_keshbekColLiability')}</Th>
                <Th numeric>{t('finance_keshbekColMovements')}</Th>
                <Th numeric>{t('finance_keshbekColUnexplained')}</Th>
                <Th numeric>{t('finance_keshbekColHolders')}</Th>
              </tr>
            </thead>
            <tbody>
              {data.days.map((day) => {
                const bad = day.unexplained !== null && !isZero(day.unexplained);
                return (
                  <tr key={day.date} data-backfilled={day.backfilled ? 'true' : undefined}>
                    <Th row>
                      {day.date}
                      {day.backfilled && <span className="ml-1.5 text-caption font-normal text-fg-muted">({t('finance_keshbekDailyBackfilled')})</span>}
                    </Th>
                    <Td numeric>{uzs(day.liability)}</Td>
                    <Td numeric>{movements(day)}</Td>
                    <Td numeric tone={bad ? 'danger' : undefined}>
                      {day.unexplained === null ? (
                        <span title={t('finance_keshbekUnexplainedNull')}>—</span>
                      ) : bad ? (
                        <span title={t('finance_keshbekUnexplainedBad')} data-mismatch="true" className="inline-flex items-center gap-1 font-bold">
                          <TriangleAlert aria-hidden="true" className="size-3.5" />
                          <span className="sr-only">{t('finance_keshbekUnexplainedBad')}</span>
                          {uzs(day.unexplained)}
                        </span>
                      ) : (
                        uzs(day.unexplained)
                      )}
                    </Td>
                    <Td numeric>{day.holders === null ? <span title={t('finance_keshbekHoldersNull')}>—</span> : formatNumber(day.holders, 'uz')}</Td>
                  </tr>
                );
              })}
            </tbody>
          </DataTable>
        </>
      )}
    </Card>
  );
}
