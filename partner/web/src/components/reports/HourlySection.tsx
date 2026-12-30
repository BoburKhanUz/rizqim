'use client';

import { useId, useState } from 'react';
import { Clock } from 'lucide-react';
import { Card, cx, EmptyState, formatMoney, formatNumber, InlineError, Skeleton, toAmount, type Language } from '@rizqim/ui';
import { getApiErrorMessage } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { useHourlyReport, type HourlyReport, type HourRow } from './dayApi';
import { formatDay } from './format';
import { InsightExport } from './InsightExport';
import { RangePicker, resolveRange, type RangeState } from './RangePicker';
import { DataTable, Td, Th } from './ui';

const hourLabel = (hour: number) => `${String(hour).padStart(2, '0')}:00`;
const hourRange = (hour: number) => ({ from: hourLabel(hour), to: hourLabel((hour + 1) % 24) });

// "Soatlik": sales by hour of the business day (the API's order: 05 ... 04), a day or the daily average of a period
export function HourlySection({ storeToday, branchId }: { storeToday: string | null; branchId: number | null }) {
  const { t, language } = useI18n();
  const [state, setState] = useState<RangeState>({ preset: 'last7', custom: {} });
  const { range, problem } = resolveRange(state, storeToday);
  const report = useHourlyReport(range ? { from: range.from, to: range.to, ...(branchId ? { branch_id: branchId } : {}) } : null);

  return (
    <div className="flex flex-col gap-6">
      <RangePicker state={state} onChange={setState} problem={problem} storeToday={storeToday} />
      <InsightExport report="hourly" query={range ? { from: range.from, to: range.to, ...(branchId ? { branch_id: branchId } : {}) } : null} />
      {report.isError && !report.data ? (
        <InlineError title={t('dr_loadError')} message={getApiErrorMessage(report.error) ?? t('dr_loadErrorText')} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
      ) : report.data && range ? (
        <HourlyBody report={report.data} language={language} dim={report.isFetching} />
      ) : range || storeToday === null ? (
        <Skeleton className="h-64 w-full" />
      ) : null}
    </div>
  );
}

function HourlyBody({ report, language, dim }: { report: HourlyReport; language: Language; dim: boolean }) {
  const { t } = useI18n();
  const [view, setView] = useState<'chart' | 'table'>('chart');
  const [active, setActive] = useState<number | null>(null);
  const titleId = useId();
  const { hours, peak } = report;

  const values = hours.map((row) => toAmount(row.average_per_day));
  const max = Math.max(0, ...values);
  const peakRow = peak ? hours.find((row) => row.hour === peak.hour) : undefined;
  const selected = active !== null ? hours[active] : undefined;
  const readout = (row: HourRow) =>
    t('dr_hr_readout', { hour: hourLabel(row.hour), average: formatMoney(row.average_per_day, language), revenue: formatMoney(row.revenue, language), bills: formatNumber(row.bills, language) });

  if (report.totals.bills === 0 && !peak) return <EmptyState icon={Clock} title={t('dr_hr_noPeak')} text={t('dr_hr_basis')} />;

  return (
    <Card className={cx('flex flex-col gap-3', dim && 'opacity-60 transition-opacity')} aria-labelledby={titleId} aria-busy={dim || undefined}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-col gap-0.5">
          <h2 id={titleId} className="text-headline font-bold text-fg">
            {t('dr_hr_title')}
          </h2>
          <p className="text-footnote text-fg-muted">{t('dr_hr_subtitle', { from: formatDay(report.period.from, language), to: formatDay(report.period.to, language), days: report.period.days })}</p>
        </div>
        <div role="group" aria-label={t('dr_hr_title')} className="flex flex-wrap gap-1 rounded-control bg-surface-2 p-1">
          {(['chart', 'table'] as const).map((mode) => (
            <button
              key={mode}
              type="button"
              aria-pressed={view === mode}
              onClick={() => setView(mode)}
              className={cx(
                'min-h-9 min-w-20 cursor-pointer rounded-control px-3 text-footnote font-bold focus-visible:outline-2 focus-visible:outline-brand',
                view === mode ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted',
              )}
            >
              {mode === 'chart' ? t('report_viewChart') : t('report_viewTable')}
            </button>
          ))}
        </div>
      </div>

      {peak && peakRow ? (
        <p className="rounded-control bg-brand-soft px-3 py-2.5 text-body font-bold text-brand-soft-fg" data-testid="hourly-peak">
          {t('dr_hr_peak', { ...hourRange(peak.hour), amount: formatMoney(peakRow.average_per_day, language) })}
        </p>
      ) : (
        <p className="text-body text-fg-muted">{t('dr_hr_noPeak')}</p>
      )}

      {view === 'table' ? (
        <DataTable caption={t('dr_hr_title')}>
          <thead>
            <tr>
              <Th>{t('dr_hr_colHour')}</Th>
              <Th numeric>{t('dr_hr_colAverage')}</Th>
              <Th numeric>{t('dr_hr_colRevenue')}</Th>
              <Th numeric>{t('dr_hr_colBills')}</Th>
              <Th numeric>{t('dr_hr_colOnline')}</Th>
            </tr>
          </thead>
          <tbody>
            {hours.map((row) => (
              <tr key={row.hour} data-peak={peak?.hour === row.hour || undefined} className={cx(peak?.hour === row.hour && 'bg-brand-soft')}>
                <Td className={peak?.hour === row.hour ? 'font-bold' : undefined}>{hourLabel(row.hour)}</Td>
                <Td numeric>{formatMoney(row.average_per_day, language)}</Td>
                <Td numeric>{formatMoney(row.revenue, language)}</Td>
                <Td numeric>{formatNumber(row.bills, language)}</Td>
                <Td numeric>{row.online_orders > 0 ? `${formatNumber(row.online_orders, language)} · ${formatMoney(row.online_revenue, language)}` : '—'}</Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      ) : (
        <>
          <p className="min-h-5 text-footnote text-fg-muted" aria-live="polite">
            {selected ? readout(selected) : t('dr_hr_hint')}
          </p>
          <div className="flex flex-col gap-1" role="group" aria-label={t('dr_hr_chartAria', { count: hours.length })}>
            <p className="text-caption text-fg-muted">{formatMoney(max, language)}</p>
            <div className="relative h-48 border-b border-line" onMouseLeave={() => setActive(null)}>
              <div aria-hidden="true" className="absolute inset-x-0 top-0 border-t border-dashed border-line" />
              <div aria-hidden="true" className="absolute inset-x-0 top-1/2 border-t border-dashed border-line" />
              <div className="relative flex h-full items-stretch gap-0.5 sm:gap-1">
                {hours.map((row, index) => {
                  const value = values[index] ?? 0;
                  const height = max > 0 && value > 0 ? Math.max((value / max) * 100, 1.5) : 0;
                  const isPeak = peak?.hour === row.hour;
                  return (
                    <button
                      key={row.hour}
                      type="button"
                      data-peak={isPeak || undefined}
                      aria-label={`${hourLabel(row.hour)}: ${formatMoney(row.average_per_day, language)}${isPeak ? ` (${t('dr_hr_peak', { ...hourRange(row.hour), amount: formatMoney(row.average_per_day, language) })})` : ''}`}
                      onMouseEnter={() => setActive(index)}
                      onFocus={() => setActive(index)}
                      onBlur={() => setActive(null)}
                      className="group flex min-w-0 flex-1 cursor-pointer items-end focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand"
                    >
                      <span
                        style={{ height: `${height}%` }}
                        className={cx('w-full rounded-t-[4px] transition-opacity', isPeak ? 'bg-warning' : 'bg-brand', !isPeak && 'opacity-70', active !== null && active !== index && 'opacity-40')}
                      />
                    </button>
                  );
                })}
              </div>
            </div>
            <div aria-hidden="true" className="flex gap-0.5 sm:gap-1">
              {hours.map((row, index) => (
                <span key={row.hour} className={cx('min-w-0 flex-1 text-center text-caption text-fg-muted', index % 3 !== 0 && 'max-sm:hidden', index % 2 !== 0 && 'sm:text-transparent', isPeakHour(peak, row.hour) && 'font-bold text-fg')}>
                  {String(row.hour).padStart(2, '0')}
                </span>
              ))}
            </div>
          </div>
        </>
      )}

      <p className="text-footnote text-fg-muted">
        {t('dr_hr_totals', { received: formatMoney(report.totals.received, language), refunded: formatMoney(report.totals.refunded, language), bills: formatNumber(report.totals.bills, language) })}
      </p>
      <p className="text-caption text-fg-muted">{t('dr_hr_basis')}</p>
    </Card>
  );
}

const isPeakHour = (peak: HourlyReport['peak'], hour: number) => peak?.hour === hour;
