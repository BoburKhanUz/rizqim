'use client';

import { useId, useState } from 'react';
import { Card, cx, formatMoney, formatNumber, toAmount, type Language } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { formatCountDelta, formatDeltaPercent, formatMoneyDelta, heatLevel } from './insightFormat';
import type { DeltaValue, Heatmap, PreviousSales, SalesInsight, WeekdayRow } from './salesInsightApi';
import { labelFor } from './format';
import { DataTable, Td, Th } from './ui';

const hourLabel = (hour: number) => `${String(hour).padStart(2, '0')}:00`;

// The note under a block: which date the figures are counted by, so two bases are never compared as one
export function BasisNote({ basis }: { basis: string }) {
  const { t } = useI18n();
  return <p className="text-caption text-fg-muted">{t('si_basisLabel', { basis: labelFor(t, 'si_basis_', basis) })}</p>;
}

// Revenue by weekday (Monday first, as the server sends it): a bar per day, the figures in each bar's label
export function WeekdayChart({ rows, basis }: { rows: readonly WeekdayRow[]; basis: string }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const values = rows.map((row) => toAmount(row.revenue));
  const max = Math.max(0, ...values);
  const bestIndex = max > 0 ? values.indexOf(max) : -1;
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId}>
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('si_weekdays')}
      </h2>
      <div className="flex h-40 items-stretch gap-1 border-b border-line sm:gap-2" role="group" aria-label={t('si_weekdays')}>
        {rows.map((row, index) => {
          const value = values[index] ?? 0;
          const height = max > 0 && value > 0 ? Math.max((value / max) * 100, 1.5) : 0;
          return (
            <div key={row.weekday} className="flex min-w-0 flex-1 items-end" data-testid="weekday-bar" data-best={index === bestIndex || undefined}>
              <span
                role="img"
                aria-label={t('si_weekdayLabel', { day: row.label, revenue: formatMoney(row.revenue, language), orders: formatNumber(row.orders, language) })}
                title={`${row.label}: ${formatMoney(row.revenue, language)}`}
                style={{ height: `${height}%` }}
                className={cx('w-full rounded-t-[4px]', index === bestIndex ? 'bg-warning' : 'bg-brand opacity-70')}
              />
            </div>
          );
        })}
      </div>
      <div className="flex gap-1 sm:gap-2" aria-hidden="true">
        {rows.map((row) => (
          <span key={row.weekday} className="min-w-0 flex-1 truncate text-center text-caption text-fg-muted">
            {row.label}
          </span>
        ))}
      </div>
      <DataTable caption={t('si_weekdays')}>
        <thead>
          <tr>
            <Th>{t('si_colDay')}</Th>
            <Th numeric>{t('si_colDays')}</Th>
            <Th numeric>{t('si_colOrders')}</Th>
            <Th numeric>{t('si_colRevenue')}</Th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.weekday}>
              <Td>{row.label}</Td>
              <Td numeric muted>
                {formatNumber(row.days, language)}
              </Td>
              <Td numeric>{formatNumber(row.orders, language)}</Td>
              <Td numeric>{formatMoney(row.revenue, language)}</Td>
            </tr>
          ))}
        </tbody>
      </DataTable>
      <BasisNote basis={basis} />
    </Card>
  );
}

// Weekday × hour: the number of orders placed in each hour (the store's timezone). A grid of cells; the intensity backs
// the number up, which is in every cell's text and label.
export function HeatmapGrid({ heatmap, weekdays }: { heatmap: Heatmap; weekdays: readonly WeekdayRow[] }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const [active, setActive] = useState<string | null>(null);
  const dayLabel = (weekday: number) => weekdays.find((row) => row.weekday === weekday)?.label ?? String(weekday);
  const hours = Array.from({ length: 24 }, (_, hour) => hour);
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId}>
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('si_heatmap')}
      </h2>
      <p className="min-h-5 text-footnote text-fg-muted" aria-live="polite">
        {active ?? t('si_heatmapHint', { total: formatNumber(heatmap.total, language) })}
      </p>
      <div className="overflow-x-auto">
        <div role="grid" aria-label={t('si_heatmap')} className="grid min-w-[44rem] gap-px" style={{ gridTemplateColumns: 'minmax(2.5rem, auto) repeat(24, minmax(0, 1fr))' }}>
          <div role="row" className="contents">
            <span role="columnheader" className="sr-only">
              {t('si_colDay')}
            </span>
            {hours.map((hour) => (
              <span key={hour} role="columnheader" className="text-center text-caption text-fg-muted">
                {String(hour).padStart(2, '0')}
              </span>
            ))}
          </div>
          {heatmap.rows.map((row) => (
            <div key={row.weekday} role="row" className="contents">
              <span role="rowheader" className="pr-2 text-footnote font-bold text-fg">
                {dayLabel(row.weekday)}
              </span>
              {hours.map((hour) => {
                const value = row.hours[hour] ?? 0;
                const level = heatLevel(value, heatmap.max);
                const text = t('si_heatCell', { day: dayLabel(row.weekday), hour: hourLabel(hour), n: formatNumber(value, language) });
                return (
                  <span
                    key={hour}
                    role="gridcell"
                    tabIndex={0}
                    aria-label={text}
                    title={text}
                    data-level={level.toFixed(2)}
                    onMouseEnter={() => setActive(text)}
                    onFocus={() => setActive(text)}
                    onMouseLeave={() => setActive(null)}
                    onBlur={() => setActive(null)}
                    className="relative flex h-8 items-center justify-center overflow-hidden rounded-[3px] bg-surface-2 text-caption text-fg focus-visible:outline-2 focus-visible:outline-brand"
                  >
                    <span aria-hidden="true" className="absolute inset-0 bg-brand" style={{ opacity: level * 0.85 }} />
                    <span aria-hidden="true" className={cx('relative', level > 0.6 && 'font-bold text-brand-fg')}>
                      {value > 0 ? formatNumber(value, language) : ''}
                    </span>
                  </span>
                );
              })}
            </div>
          ))}
        </div>
      </div>
      <p className="text-caption text-fg-muted">{t('si_heatmapNote')}</p>
      <BasisNote basis={heatmap.basis} />
    </Card>
  );
}

type Metric = { key: string; label: 'si_m_revenue' | 'si_m_orders' | 'si_m_delivered' | 'si_m_average' | 'si_m_canceled'; money: boolean; current: (s: SalesInsight['summary']) => string | number; previous: (s: NonNullable<PreviousSales['summary']>) => string | number };

const METRICS: readonly Metric[] = [
  { key: 'revenue', label: 'si_m_revenue', money: true, current: (s) => s.revenue, previous: (s) => s.revenue },
  { key: 'orders_count', label: 'si_m_orders', money: false, current: (s) => s.orders_count, previous: (s) => s.orders_count },
  { key: 'delivered_count', label: 'si_m_delivered', money: false, current: (s) => s.delivered_count, previous: (s) => s.delivered_count },
  { key: 'average_check', label: 'si_m_average', money: true, current: (s) => s.average_check, previous: (s) => s.average_check },
  { key: 'canceled_count', label: 'si_m_canceled', money: false, current: (s) => s.canceled_count, previous: (s) => s.canceled_count },
];

const show = (value: string | number, money: boolean, language: Language) => (money ? formatMoney(value, language) : formatNumber(Number(value), language));

// One delta as text: the difference and the percent ("+150 000 so'm · +12%"; the percent is "—" when the earlier period was 0)
export function deltaText(delta: DeltaValue | undefined, money: boolean, language: Language): string {
  if (!delta) return '—';
  const absolute = money ? formatMoneyDelta(delta.absolute, language) : formatCountDelta(delta.absolute, language);
  return `${absolute} · ${formatDeltaPercent(delta.percent)}`;
}

// Current period against the earlier one, with the difference and the percent
export function CompareBlock({ report }: { report: SalesInsight }) {
  const { t, language } = useI18n();
  const previous = report.previous as PreviousSales | undefined;
  const delta = report.delta as Record<string, DeltaValue> | undefined;
  if (!previous?.summary || !delta) return null;
  const previousSummary = previous.summary;
  return (
    <Card className="flex flex-col gap-3" data-testid="compare-block">
      <h2 className="text-headline font-bold text-fg">{t(report.compare === 'previous_year' ? 'si_compareYear' : 'si_comparePrev')}</h2>
      <DataTable caption={t('si_compareTitle')}>
        <thead>
          <tr>
            <Th>{t('si_colMetric')}</Th>
            <Th numeric>{t('si_colCurrent')}</Th>
            <Th numeric>{t('si_colPrevious')}</Th>
            <Th numeric>{t('si_colChange')}</Th>
          </tr>
        </thead>
        <tbody>
          {METRICS.map((metric) => (
            <tr key={metric.key}>
              <Td>{t(metric.label)}</Td>
              <Td numeric>{show(metric.current(report.summary), metric.money, language)}</Td>
              <Td numeric muted>
                {show(metric.previous(previousSummary), metric.money, language)}
              </Td>
              <Td numeric className="font-bold">
                <span data-testid={`delta-${metric.key}`}>{deltaText(delta[metric.key], metric.money, language)}</span>
              </Td>
            </tr>
          ))}
        </tbody>
      </DataTable>
      <BasisNote basis={report.period.basis} />
    </Card>
  );
}
