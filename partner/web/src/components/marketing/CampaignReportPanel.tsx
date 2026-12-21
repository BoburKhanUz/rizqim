'use client';

import { useEffect, useId, useRef, useState } from 'react';
import { X } from 'lucide-react';
import { Button, Card, Skeleton, cx, formatMoney, formatNumber } from '@rizqim/ui';
import { getApiErrorStatus } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { formatDay } from '../reports/format';
import { DEFAULT_TIMEZONE, todayIn } from '../reports/period';
import { RangePicker, resolveRange, type RangeState } from '../reports/RangePicker';
import { useCampaignReport, type StatsQuery } from '../reports/statsApi';
import { CollectingOff, StatsProblem } from '../reports/StatsParts';
import { DataTable, Td, Th } from '../reports/ui';
import type { Campaign } from './marketingApi';

// The report of one campaign: a period, the totals and the days (visits by the Tashkent day, the rest by the store's own
// day). Counts and the revenue of this restaurant's own orders only; the server decides what is shown.
export function CampaignReportPanel({ campaign, onClose }: { campaign: Campaign; onClose: () => void }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const zone = useAccess()?.timezone || DEFAULT_TIMEZONE;
  const storeToday = todayIn(zone);
  const [state, setState] = useState<RangeState>({ preset: 'last30', custom: {} });
  const { range, problem } = resolveRange(state, storeToday);
  const query: StatsQuery | null = range ? { from: range.from, to: range.to } : null;
  const report = useCampaignReport(campaign.id, query);
  const data = report.data;
  const heading = useRef<HTMLHeadingElement>(null);
  // Opening the panel moves the focus to its heading, so a keyboard or screen-reader user lands on it
  useEffect(() => {
    heading.current?.focus();
  }, []);
  const max = data ? Math.max(0, ...data.series.map((row) => row.visits)) : 0;

  return (
    <Card className="flex flex-col gap-4 print:hidden" aria-labelledby={titleId} data-testid="campaign-report">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h3 id={titleId} ref={heading} tabIndex={-1} className="text-headline font-bold text-fg focus:outline-none">
          {t('cs_cr_title', { name: campaign.name })}
        </h3>
        <Button variant="secondary" icon={X} onClick={onClose}>
          {t('cs_cr_close')}
        </Button>
      </div>
      <RangePicker state={state} onChange={setState} problem={problem} storeToday={storeToday} />
      {report.isError && !data ? (
        getApiErrorStatus(report.error) === 404 ? (
          <p role="alert" className="text-body text-fg">
            {t('cs_cr_notFound')}
          </p>
        ) : (
          <StatsProblem error={report.error} fetching={report.isFetching} onRetry={() => void report.refetch()} />
        )
      ) : data ? (
        <div className={cx('flex flex-col gap-4', report.isFetching && 'opacity-60 transition-opacity')} aria-busy={report.isFetching || undefined}>
          {data.collecting === false ? (
            <CollectingOff />
          ) : (
            <>
          <dl className="grid grid-cols-2 gap-3 sm:grid-cols-5">
            {(
              [
                [t('cs_cr_visits'), formatNumber(data.totals.visits, language)],
                [t('cs_cr_signups'), formatNumber(data.totals.signups, language)],
                [t('cs_cr_ordered'), formatNumber(data.totals.customers_ordered, language)],
                [t('cs_cr_orders'), formatNumber(data.totals.orders, language)],
                [t('cs_cr_revenue'), formatMoney(data.totals.revenue, language)],
              ] as const
            ).map(([label, value]) => (
              <div key={label} className="rounded-control bg-surface-2 p-3">
                <dt className="text-caption text-fg-muted">{label}</dt>
                <dd className="text-body font-bold tabular-nums text-fg">{value}</dd>
              </div>
            ))}
          </dl>
          {data.series.length > 0 && (
            <>
              <h4 className="text-footnote font-bold text-fg-muted">{t('cs_cr_daily')}</h4>
              <div className="flex h-24 items-stretch gap-px border-b border-line" role="group" aria-label={t('cs_cr_visits')}>
                {data.series.map((row) => (
                  <div key={row.date} className="flex min-w-0 flex-1 items-end" data-testid="campaign-day-bar">
                    <span
                      role="img"
                      aria-label={t('cs_cr_barLabel', { day: formatDay(row.date, language), visits: formatNumber(row.visits, language) })}
                      title={t('cs_cr_barLabel', { day: formatDay(row.date, language), visits: formatNumber(row.visits, language) })}
                      style={{ height: `${max > 0 && row.visits > 0 ? Math.max((row.visits / max) * 100, 2) : 0}%` }}
                      className="w-full rounded-t-[3px] bg-brand"
                    />
                  </div>
                ))}
              </div>
              <DataTable caption={t('cs_cr_daily')}>
                <thead>
                  <tr>
                    <Th>{t('cs_cr_colDate')}</Th>
                    <Th numeric>{t('cs_cr_visits')}</Th>
                    <Th numeric>{t('cs_cr_signups')}</Th>
                    <Th numeric>{t('cs_cr_orders')}</Th>
                    <Th numeric>{t('cs_cr_revenue')}</Th>
                  </tr>
                </thead>
                <tbody>
                  {data.series.map((row) => (
                    <tr key={row.date}>
                      <Td>{formatDay(row.date, language)}</Td>
                      <Td numeric>{formatNumber(row.visits, language)}</Td>
                      <Td numeric>{formatNumber(row.signups, language)}</Td>
                      <Td numeric>{formatNumber(row.orders, language)}</Td>
                      <Td numeric>{formatMoney(row.revenue, language)}</Td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </>
          )}
          <p className="text-caption text-fg-muted">{t('cs_cr_visitsNote')}</p>
            </>
          )}
        </div>
      ) : query ? (
        <Skeleton className="h-40 w-full" />
      ) : null}
    </Card>
  );
}
