'use client';

import { useId, useState } from 'react';
import { Card, Skeleton, cx, formatMoney, formatNumber, fieldClass } from '@rizqim/ui';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { formatMoment } from '../marketing/marketingTime';
import { formatDay, formatMonth } from './format';
import { heatLevel, formatRate } from './insightFormat';
import { DEFAULT_TIMEZONE } from './period';
import { RangePicker, resolveRange, type RangeState } from './RangePicker';
import { useCohortsReport, useCustomersReport, type CohortsReport, type CustomersReport, type StatsQuery } from './statsApi';
import { CollectingOff, Maybe, StatsExport, StatsProblem, monthDay, percentNumber } from './StatsParts';
import { DataTable, Td, Th } from './ui';

type Buckets = CustomersReport['histogram'][number]['bucket'];
const BUCKET_KEY = { '1': 'cs_bucket_1', '2': 'cs_bucket_2', '3-4': 'cs_bucket_3-4', '5-9': 'cs_bucket_5-9', '10+': 'cs_bucket_10+' } as const satisfies Record<Buckets, string>;
const COHORT_MONTHS = [6, 12, 18, 24] as const;

// "Mijozlar": new and returning customers of a period, the months, how many orders customers placed, the cohort table and
// the store's regulars. Every figure is the server's; a null is "—" (not counted or not available), never 0.
export function CustomersView({ storeToday, branchId }: { storeToday: string | null; branchId: number | null }) {
  const { t } = useI18n();
  const access = useAccess();
  const zone = access?.timezone || DEFAULT_TIMEZONE;
  const branchBound = access?.branchScoped === true;
  const [state, setState] = useState<RangeState>({ preset: 'last30', custom: {} });
  const [months, setMonths] = useState<number>(12);
  const { range, problem } = resolveRange(state, storeToday);
  const query: StatsQuery | null = range ? { from: range.from, to: range.to, ...(branchId ? { branch_id: branchId } : {}) } : null;

  const customers = useCustomersReport(query);
  const cohorts = useCohortsReport(months);
  const report = customers.data;

  return (
    <div className="flex flex-col gap-6">
      <RangePicker state={state} onChange={setState} problem={problem} storeToday={storeToday} />

      {customers.isError && !report ? (
        <StatsProblem error={customers.error} fetching={customers.isFetching} onRetry={() => void customers.refetch()} />
      ) : report ? (
        report.collecting === false ? (
          <CollectingOff />
        ) : (
          <div className={cx('flex flex-col gap-6', customers.isFetching && 'opacity-60 transition-opacity')} aria-busy={customers.isFetching || undefined}>
            {report.computed_at === null ? (
              <p role="status" data-testid="not-computed" className="rounded-control bg-info-soft px-3 py-2.5 text-footnote font-bold text-info-soft-fg">
                {t('cs_notComputed')}
              </p>
            ) : (
              <p className="text-caption text-fg-muted">{t('cs_computedAt', { time: formatMoment(report.computed_at, zone) })}</p>
            )}
            {branchBound ? (
              <p data-testid="branch-bound-note" className="text-caption text-fg-muted">
                {t('cs_branchBoundNote')}
              </p>
            ) : (
              branchId !== null && (
                <p data-testid="branch-note" className="text-caption text-fg-muted">
                  {t('cs_branchNote')}
                </p>
              )
            )}
            <SummaryTiles report={report} />
            <MonthsBlock report={report} />
            <HistogramBlock report={report} />
            <StatsExport report="customers" label={t('cs_exportCustomers')} query={query} />
          </div>
        )
      ) : query || storeToday === null ? (
        <Skeleton className="h-64 w-full" />
      ) : null}

      {/* The cohorts are about the whole store and have their own period (months), so they answer on their own */}
      <section aria-label={t('cs_co_title')} className="flex flex-col gap-2">
        {cohorts.isError && !cohorts.data ? (
          <StatsProblem error={cohorts.error} fetching={cohorts.isFetching} onRetry={() => void cohorts.refetch()} />
        ) : cohorts.data ? (
          cohorts.data.collecting === false ? null : (
            <CohortBlock report={cohorts.data} months={months} onMonths={setMonths} />
          )
        ) : (
          <Skeleton className="h-48 w-full" />
        )}
      </section>

      {report && report.collecting !== false && report.top !== null && <TopBlock rows={report.top} />}
      {report && report.collecting !== false && cohorts.data && cohorts.data.collecting !== false && <StatsExport report="cohorts" label={t('cs_exportCohorts')} query={{ months }} />}
    </div>
  );
}

function Tile({ label, value, note }: { label: string; value: React.ReactNode; note?: string }) {
  return (
    <div className="rounded-control bg-surface-2 p-3">
      <dt className="text-caption text-fg-muted">{label}</dt>
      <dd className="text-headline font-bold tabular-nums text-fg">{value}</dd>
      {note && <p className="text-caption text-fg-muted">{note}</p>}
    </div>
  );
}

function SummaryTiles({ report }: { report: CustomersReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const { summary, anonymous } = report;
  const num = (value: number | null) => <Maybe value={value}>{formatNumber(value ?? 0, language)}</Maybe>;
  const money = (value: string | null) => <Maybe value={value}>{formatMoney(value ?? '0', language)}</Maybe>;
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId}>
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('cs_cu_summary')}
      </h2>
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
        <Tile label={t('cs_cu_active')} value={formatNumber(summary.active, language)} />
        <Tile label={t('cs_cu_new')} value={num(summary.new)} />
        <Tile label={t('cs_cu_returning')} value={num(summary.returning)} />
        <Tile label={t('cs_cu_repeatRate')} value={<Maybe value={summary.repeat_rate}>{formatRate(summary.repeat_rate)}</Maybe>} />
        <Tile label={t('cs_cu_frequency')} value={<Maybe value={summary.frequency}>{summary.frequency}</Maybe>} />
        <Tile label={t('cs_cu_orders')} value={formatNumber(summary.delivered_orders, language)} />
        <Tile label={t('cs_cu_revenue')} value={money(summary.revenue)} />
        <Tile label={t('cs_cu_newRevenue')} value={money(summary.new_revenue)} />
        <Tile label={t('cs_cu_returningRevenue')} value={money(summary.returning_revenue)} />
        <Tile label={t('cs_cu_refunded')} value={money(summary.partially_refunded)} />
      </dl>
      {anonymous.orders > 0 && <p className="text-caption text-fg-muted">{t('cs_cu_anonymous', { orders: formatNumber(anonymous.orders, language), revenue: formatMoney(anonymous.revenue, language) })}</p>}
    </Card>
  );
}

// Two bars per month (new, returning) in the revenue chart's style; a month with no count (null) has no bars and "—" in the table
function MonthsBlock({ report }: { report: CustomersReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const rows = report.months;
  if (rows.length === 0) return null;
  const max = Math.max(0, ...rows.flatMap((row) => [row.new ?? 0, row.returning ?? 0]));
  const height = (value: number | null) => (value === null || max <= 0 || value <= 0 ? 0 : Math.max((value / max) * 100, 2));
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId}>
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('cs_cu_months')}
      </h2>
      <div className="flex gap-4 text-caption text-fg-muted" aria-hidden="true">
        <span className="flex items-center gap-1.5">
          <span className="size-3 rounded-[3px] bg-brand" />
          {t('cs_cu_legendNew')}
        </span>
        <span className="flex items-center gap-1.5">
          <span className="size-3 rounded-[3px] bg-warning" />
          {t('cs_cu_legendReturning')}
        </span>
      </div>
      <div className="flex h-40 items-stretch gap-2 border-b border-line" role="group" aria-label={t('cs_cu_months')}>
        {rows.map((row) => {
          const label = formatMonth(monthDay(row.month), language);
          return (
            <div
              key={row.month}
              role="img"
              aria-label={t('cs_cu_barLabel', { month: label, new: row.new === null ? t('cs_dash') : row.new, returning: row.returning === null ? t('cs_dash') : row.returning })}
              data-testid="month-bars"
              className="flex min-w-0 flex-1 items-end justify-center gap-1"
            >
              <span style={{ height: `${height(row.new)}%` }} className="w-1/3 max-w-6 rounded-t-[4px] bg-brand" />
              <span style={{ height: `${height(row.returning)}%` }} className="w-1/3 max-w-6 rounded-t-[4px] bg-warning" />
            </div>
          );
        })}
      </div>
      <div className="flex gap-2" aria-hidden="true">
        {rows.map((row) => (
          <span key={row.month} className="min-w-0 flex-1 truncate text-center text-caption text-fg-muted">
            {formatMonth(monthDay(row.month), language)}
          </span>
        ))}
      </div>
      <DataTable caption={t('cs_cu_months')}>
        <thead>
          <tr>
            <Th>{t('cs_cu_colMonth')}</Th>
            <Th numeric>{t('cs_cu_colNew')}</Th>
            <Th numeric>{t('cs_cu_colReturning')}</Th>
            <Th numeric>{t('cs_cu_colActive')}</Th>
            <Th numeric>
              <span title={t('cs_cu_returned30Hint')}>{t('cs_cu_colReturned30')}</span>
            </Th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.month}>
              <Td>
                {formatMonth(monthDay(row.month), language)}
                {!row.complete && <span className="ml-2 text-caption text-fg-muted">({t('cs_cu_incomplete')})</span>}
              </Td>
              <Td numeric>
                <Maybe value={row.new}>{formatNumber(row.new ?? 0, language)}</Maybe>
              </Td>
              <Td numeric>
                <Maybe value={row.returning}>{formatNumber(row.returning ?? 0, language)}</Maybe>
              </Td>
              <Td numeric>{formatNumber(row.active, language)}</Td>
              <Td numeric>
                <Maybe value={row.returned_30d} hint={t('cs_cu_hint30')}>{formatRate(row.returned_30d)}</Maybe>
              </Td>
            </tr>
          ))}
        </tbody>
      </DataTable>
      <p className="text-caption text-fg-muted">{t('cs_cu_returned30Hint')}</p>
    </Card>
  );
}

function HistogramBlock({ report }: { report: CustomersReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const rows = report.histogram;
  const max = Math.max(0, ...rows.map((row) => row.customers));
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId}>
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('cs_cu_histogram')}
      </h2>
      <DataTable caption={t('cs_cu_histogram')}>
        <thead>
          <tr>
            <Th>{t('cs_cu_colBucket')}</Th>
            <Th>
              <span className="sr-only">{t('cs_cu_colBar')}</span>
            </Th>
            <Th numeric>{t('cs_cu_colCustomers')}</Th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.bucket}>
              <Td>{t(BUCKET_KEY[row.bucket])}</Td>
              <Td className="w-full min-w-40" muted>
                <span aria-hidden="true" className="block h-3 rounded-[4px] bg-brand" style={{ width: `${max > 0 ? (row.customers / max) * 100 : 0}%` }} />
              </Td>
              <Td numeric>{formatNumber(row.customers, language)}</Td>
            </tr>
          ))}
        </tbody>
      </DataTable>
    </Card>
  );
}

// Retention by month since the first order: the cell is shaded by its percent (the figure itself is always written)
function CohortBlock({ report, months, onMonths }: { report: CohortsReport; months: number; onMonths: (months: number) => void }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const offsets = Array.from({ length: report.months }, (_, index) => index);
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="cohorts">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id={titleId} className="text-headline font-bold text-fg">
          {t('cs_co_title')}
        </h2>
        <label className="flex items-center gap-2 text-footnote font-bold text-fg-muted">
          {t('cs_co_months')}
          <select className={cx(fieldClass, 'w-auto')} value={months} onChange={(event) => onMonths(Number(event.target.value))}>
            {COHORT_MONTHS.map((value) => (
              <option key={value} value={value}>
                {value}
              </option>
            ))}
          </select>
        </label>
      </div>
      <p className="text-caption text-fg-muted">{t('cs_co_text')}</p>
      <DataTable caption={t('cs_co_title')}>
        <thead>
          <tr>
            <Th>{t('cs_co_colCohort')}</Th>
            <Th numeric>{t('cs_co_colCustomers')}</Th>
            {offsets.map((n) => (
              <Th key={n} numeric>
                {n}
              </Th>
            ))}
          </tr>
        </thead>
        <tbody>
          {report.cohorts.map((row) => (
            <tr key={row.cohort}>
              <Td>{formatMonth(monthDay(row.cohort), language)}</Td>
              <Td numeric>{formatNumber(row.customers, language)}</Td>
              {offsets.map((n) => {
                const value = row.retention[n] ?? null;
                const level = value === null ? 0 : heatLevel(percentNumber(value), 100);
                const cohort = formatMonth(monthDay(row.cohort), language);
                const text = value === null ? (row.customers === 0 ? t('cs_co_empty') : t('cs_co_notStarted')) : t('cs_co_cell', { cohort, n, value });
                const ltv = row.ltv[n] ?? null;
                return (
                  <td key={n} title={ltv !== null && value !== null ? `${text}. ${t('cs_co_ltv', { value: formatMoney(ltv, language) })}` : text} data-level={level.toFixed(2)} className="relative min-w-12 border-t border-line p-0 text-center text-caption tabular-nums text-fg">
                    <span aria-hidden="true" className="absolute inset-0 bg-brand" style={{ opacity: level * 0.85 }} />
                    <span aria-hidden="true" className={cx('relative block px-1.5 py-2', level >= 0.45 && 'font-bold text-brand-fg')}>
                      {value === null ? t('cs_dash') : `${value}%`}
                    </span>
                    <span className="sr-only">{text}</span>
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </DataTable>
      <p className="text-caption text-fg-muted">{t('cs_co_note')}</p>
    </Card>
  );
}

// "Doimiy mijozlar": short name and a masked phone, nothing else of the person. The caller hides it when `top` is null.
function TopBlock({ rows }: { rows: NonNullable<CustomersReport['top']> }) {
  const { t, language } = useI18n();
  const titleId = useId();
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="top-customers">
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('cs_top_title')}
      </h2>
      <p className="text-caption text-fg-muted">{t('cs_top_text')}</p>
      {rows.length === 0 ? (
        <p className="text-body text-fg-muted">{t('cs_top_empty')}</p>
      ) : (
        <DataTable caption={t('cs_top_title')}>
          <thead>
            <tr>
              <Th>{t('cs_top_colName')}</Th>
              <Th>{t('cs_top_colPhone')}</Th>
              <Th numeric>{t('cs_top_colOrders')}</Th>
              <Th numeric>{t('cs_top_colRevenue')}</Th>
              <Th>{t('cs_top_colLast')}</Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.key}>
                <Td>{row.name}</Td>
                <Td muted>{row.phone ?? t('cs_dash')}</Td>
                <Td numeric>{formatNumber(row.orders, language)}</Td>
                <Td numeric>{formatMoney(row.revenue, language)}</Td>
                <Td>{formatDay(row.last_order_on, language)}</Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
    </Card>
  );
}
