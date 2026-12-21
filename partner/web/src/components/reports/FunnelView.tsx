'use client';

import { useId, useState } from 'react';
import { Card, Skeleton, cx, formatNumber } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { formatDay } from './format';
import { formatRate } from './insightFormat';
import { RangePicker, resolveRange, type RangeState } from './RangePicker';
import { useFunnelReport, useMenuConversion, type FunnelReport, type MenuConversionReport, type StatsQuery } from './statsApi';
import { CollectingOff, Maybe, StatsExport, StatsProblem, percentNumber } from './StatsParts';
import { DataTable, Td, Th } from './ui';

type Step = FunnelReport['steps'][number]['step'];
const STEP_KEY = {
  app_open: 'cs_fn_step_app_open',
  store_view: 'cs_fn_step_store_view',
  add_to_cart: 'cs_fn_step_add_to_cart',
  checkout_start: 'cs_fn_step_checkout_start',
  order_placed: 'cs_fn_step_order_placed',
  confirmed: 'cs_fn_step_confirmed',
  delivered: 'cs_fn_step_delivered',
} as const satisfies Partial<Record<Step, string>>;
type KnownStep = keyof typeof STEP_KEY;

const REASON_KEY = { not_finished: 'cs_fn_reason_not_finished', below_minimum: 'cs_fn_reason_below_minimum' } as const;

// "Voronka": the Mini App funnel of the restaurant by finished weeks with enough visitors, and the menu conversion.
// Weeks that are not shown are rows with the reason, never zeros.
export function FunnelView({ storeToday, branchId = null }: { storeToday: string | null; branchId?: number | null }) {
  const { t } = useI18n();
  const [state, setState] = useState<RangeState>({ preset: 'last30', custom: {} });
  const { range, problem } = resolveRange(state, storeToday);
  const query: StatsQuery | null = range ? { from: range.from, to: range.to } : null;
  const funnel = useFunnelReport(query);
  const menu = useMenuConversion(query);
  const report = funnel.data;

  return (
    <div className="flex flex-col gap-6">
      <RangePicker state={state} onChange={setState} problem={problem} storeToday={storeToday} />
      {funnel.isError && !report ? (
        <StatsProblem error={funnel.error} fetching={funnel.isFetching} onRetry={() => void funnel.refetch()} />
      ) : report ? (
        report.collecting === false ? (
          <CollectingOff />
        ) : (
          <div className={cx('flex flex-col gap-6', funnel.isFetching && 'opacity-60 transition-opacity')} aria-busy={funnel.isFetching || undefined}>
            <p className="text-body text-fg-muted">{t('cs_fn_intro', { min: report.min_group })}</p>
            {branchId !== null && (
              <p data-testid="whole-store" className="text-caption text-fg-muted">
                {t('cs_fn_wholeStore')}
              </p>
            )}
            <StepsBlock report={report} />
            <WeeksBlock report={report} />
            <StatsExport report="funnel" label={t('cs_exportFunnel')} query={query} />
            {menu.isError && !menu.data ? (
              <StatsProblem error={menu.error} fetching={menu.isFetching} onRetry={() => void menu.refetch()} />
            ) : menu.data ? (
              <>
                <MenuBlock report={menu.data} />
                <StatsExport report="menu_conversion" label={t('cs_exportMenu')} query={query} />
              </>
            ) : (
              <Skeleton className="h-40 w-full" />
            )}
          </div>
        )
      ) : query || storeToday === null ? (
        <Skeleton className="h-64 w-full" />
      ) : null}
    </div>
  );
}

function StepsBlock({ report }: { report: FunnelReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="funnel-steps">
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('cs_fn_steps')}
      </h2>
      {report.steps.length === 0 ? (
        <p role="status" className="text-body text-fg-muted">
          {t('cs_fn_noSteps', { min: report.min_group })}
        </p>
      ) : (
        <ol className="flex flex-col gap-3">
          {report.steps.map((row) => {
            const label = row.step in STEP_KEY ? t(STEP_KEY[row.step as KnownStep]) : row.step;
            const width = Math.min(100, percentNumber(row.of_first));
            const text = t('cs_fn_stepText', {
              sessions: formatNumber(row.sessions, language),
              first: row.of_first === null ? t('cs_dash') : formatRate(row.of_first),
              previous: row.of_previous === null ? t('cs_dash') : formatRate(row.of_previous),
            });
            return (
              <li key={row.step} className="flex flex-col gap-1" data-testid="funnel-step">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                  <span className="text-body font-bold text-fg">{label}</span>
                  <span className="text-footnote tabular-nums text-fg-muted">{text}</span>
                </div>
                <div className="h-4 rounded-[4px] bg-surface-2" role="img" aria-label={`${label}: ${text}`}>
                  <div className="h-full rounded-[4px] bg-brand" style={{ width: `${width}%` }} />
                </div>
              </li>
            );
          })}
        </ol>
      )}
      <p className="text-caption text-fg-muted">{t('cs_fn_stepsNote')}</p>
      {report.data_since && <p className="text-caption text-fg-muted">{t('cs_fn_dataSince', { day: formatDay(report.data_since, language) })}</p>}
      {report.suppressed_weeks > 0 && <p className="text-caption text-fg-muted">{t('cs_fn_suppressed', { n: report.suppressed_weeks })}</p>}
    </Card>
  );
}

function WeeksBlock({ report }: { report: FunnelReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  if (report.weeks.length === 0) return null;
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="funnel-weeks">
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('cs_fn_weeks')}
      </h2>
      <DataTable caption={t('cs_fn_weeks')}>
        <thead>
          <tr>
            <Th>{t('cs_fn_colWeek')}</Th>
            <Th numeric>{t('cs_fn_colSessions')}</Th>
            <Th numeric>{t('cs_fn_colCart')}</Th>
            <Th numeric>{t('cs_fn_colCheckout')}</Th>
            <Th numeric>{t('cs_fn_colOrder')}</Th>
            <Th numeric>{t('cs_fn_colConfirmed')}</Th>
            <Th numeric>{t('cs_fn_colDelivered')}</Th>
            <Th numeric>
              <span title={t('cs_fn_noSessionHint')}>{t('cs_fn_colNoSession')}</span>
            </Th>
          </tr>
        </thead>
        <tbody>
          {report.weeks.map((week) => {
            if (!week.shown) {
              const reason = week.reason && week.reason in REASON_KEY ? t(REASON_KEY[week.reason as keyof typeof REASON_KEY]) : t('cs_fn_reason_other');
              return (
                <tr key={week.week_start} data-testid="week-hidden">
                  <Td>{formatDay(week.week_start, language)}</Td>
                  <Td muted className="italic" colSpan={7}>
                    {reason}
                  </Td>
                </tr>
              );
            }
            const cell = (value: number | null) => (
              <Td numeric>
                <Maybe value={value}>{formatNumber(value ?? 0, language)}</Maybe>
              </Td>
            );
            return (
              <tr key={week.week_start} data-testid="week-shown">
                <Td>{formatDay(week.week_start, language)}</Td>
                {cell(week.sessions)}
                {cell(week.add_to_cart_sessions)}
                {cell(week.checkout_sessions)}
                {cell(week.order_sessions)}
                {cell(week.confirmed_sessions)}
                {cell(week.delivered_sessions)}
                {cell(week.orders_without_session)}
              </tr>
            );
          })}
        </tbody>
      </DataTable>
    </Card>
  );
}

function MenuBlock({ report }: { report: MenuConversionReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="menu-conversion">
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('cs_mc_title')}
      </h2>
      <p className="text-caption text-fg-muted">{t('cs_mc_text')}</p>
      {report.products.length === 0 ? (
        <p className="text-body text-fg-muted">{t('cs_mc_empty')}</p>
      ) : (
        <DataTable caption={t('cs_mc_title')}>
          <thead>
            <tr>
              <Th>{t('cs_mc_colProduct')}</Th>
              <Th numeric>{t('cs_mc_colViews')}</Th>
              <Th numeric>{t('cs_mc_colCart')}</Th>
              <Th numeric>{t('cs_mc_colQuantity')}</Th>
              <Th numeric>
                <span title={t('cs_mc_rateHint')}>{t('cs_mc_colRate')}</span>
              </Th>
            </tr>
          </thead>
          <tbody>
            {report.products.map((row) => (
              <tr key={row.product_id}>
                <Td>{row.name}</Td>
                <Td numeric>{formatNumber(row.view_sessions, language)}</Td>
                <Td numeric>{formatNumber(row.add_to_cart_sessions, language)}</Td>
                <Td numeric>{new Intl.NumberFormat(language === 'uz' ? 'uz-UZ' : language === 'ru' ? 'ru-RU' : 'en-US', { maximumFractionDigits: 3 }).format(row.ordered_quantity)}</Td>
                <Td numeric>
                  <Maybe value={row.cart_rate}>{formatRate(row.cart_rate)}</Maybe>
                </Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
    </Card>
  );
}
