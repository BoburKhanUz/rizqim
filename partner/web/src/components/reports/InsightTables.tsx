'use client';

import { useId } from 'react';
import { Card, cx, formatDate, formatMoney, formatNumber } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { BasisNote, deltaText } from './InsightCharts';
import { labelFor } from './format';
import { formatRate, formatSeconds } from './insightFormat';
import type { BranchesReport, CancellationsReport, DeltaValue, QualityReport } from './salesInsightApi';
import { DataTable, Td, Th } from './ui';

// "Filiallar": the branches side by side. The caller shows it only when there is more than one row (or branch).
// The two prep times differ: here "start" (accepted → preparing), in the quality block "ready" (accepted → ready).
export function BranchesTable({ report }: { report: BranchesReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const compared = report.compare !== null && report.compare !== undefined;
  const rows = [...report.branches, ...(report.totals ? [{ ...report.totals, name: t('si_total'), delta: null }] : [])];
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="branches-block">
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('si_branches')}
      </h2>
      <DataTable caption={t('si_branches')}>
        <thead>
          <tr>
            <Th>{t('si_colBranch')}</Th>
            <Th numeric>{t('si_colOrders')}</Th>
            <Th numeric>{t('si_colRevenue')}</Th>
            <Th numeric>{t('si_m_average')}</Th>
            <Th numeric>{t('si_colCancelRate')}</Th>
            <Th numeric>{t('si_prepStart')}</Th>
            <Th numeric>{t('si_colDelivery')}</Th>
            {compared && <Th numeric>{t('si_colChange')}</Th>}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, index) => {
            const isTotal = index === report.branches.length;
            const delta = row.delta as { revenue?: DeltaValue } | null;
            return (
              <tr key={row.branch_id ?? `none-${index}`} className={cx(isTotal && 'bg-surface-2 font-bold')}>
                <Td>{row.name ?? t('report_noBranch')}</Td>
                <Td numeric>{formatNumber(row.orders_count, language)}</Td>
                <Td numeric>{formatMoney(row.revenue, language)}</Td>
                <Td numeric>{formatMoney(row.average_check, language)}</Td>
                <Td numeric>{formatRate(row.cancel_rate)}</Td>
                <Td numeric>{'average_prep_seconds' in row ? formatSeconds(row.average_prep_seconds, t) : '—'}</Td>
                <Td numeric>{'average_delivery_seconds' in row ? formatSeconds(row.average_delivery_seconds, t) : '—'}</Td>
                {compared && (
                  <Td numeric>
                    <span data-testid="branch-delta">{delta?.revenue ? deltaText(delta.revenue, true, language) : '—'}</span>
                  </Td>
                )}
              </tr>
            );
          })}
        </tbody>
      </DataTable>
      <p className="text-caption text-fg-muted">{t('si_prepNote')}</p>
      <BasisNote basis={report.period.basis} />
    </Card>
  );
}

// "Bekor qilishlar": the lost revenue, the reasons and who cancelled; the refunds have their own basis
export function CancellationsBlock({ report }: { report: CancellationsReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const { summary } = report;
  const reasons = report.by_reason.filter((row) => row.count > 0);
  const actors = report.by_actor.filter((row) => row.count > 0);
  // The refunded-orders count is by order date, the partial refunds by decision date: each names its own basis
  const refundedOrdersBasis = (report.refunds as { refunded_orders_basis?: string }).refunded_orders_basis ?? 'created_at';
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="cancellations-block">
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('si_cancellations')}
      </h2>
      <p className="text-body text-fg">
        {t('si_cancelSummary', { n: formatNumber(summary.canceled_count, language), rate: formatRate(summary.cancel_rate), lost: formatMoney(summary.lost_revenue, language) })}
      </p>
      {reasons.length === 0 ? (
        <p className="text-body text-fg-muted">{t('si_cancelNone')}</p>
      ) : (
        <DataTable caption={t('si_cancelReasons')}>
          <thead>
            <tr>
              <Th>{t('si_cancelReasons')}</Th>
              <Th numeric>{t('si_colCount')}</Th>
              <Th numeric>{t('si_colLost')}</Th>
            </tr>
          </thead>
          <tbody>
            {reasons.map((row) => (
              <tr key={row.reason}>
                <Td>{row.label}</Td>
                <Td numeric>{formatNumber(row.count, language)}</Td>
                <Td numeric>{formatMoney(row.lost_revenue, language)}</Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
      {actors.length > 0 && (
        <p className="text-footnote text-fg-muted">
          {t('si_cancelActors')}: {actors.map((row) => `${row.label} — ${formatNumber(row.count, language)}`).join(' · ')}
        </p>
      )}
      {report.unpaid_expired.count > 0 && (
        <p className="text-footnote text-fg-muted">{t('si_unpaidExpired', { n: formatNumber(report.unpaid_expired.count, language), lost: formatMoney(report.unpaid_expired.lost_revenue, language) })}</p>
      )}
      <p className="text-footnote text-fg-muted">
        {t('si_refunds', { n: formatNumber(report.refunds.partial_count, language), amount: formatMoney(report.refunds.partial_amount, language), basis: labelFor(t, 'si_basis_', report.refunds.basis) })}
      </p>
      <p className="text-footnote text-fg-muted">
        {t('si_refundedOrders', { orders: formatNumber(report.refunds.refunded_orders, language), basis: labelFor(t, 'si_basis_', refundedOrdersBasis) })}
      </p>
      <p className="text-caption text-fg-muted">{t('si_refundsNote')}</p>
      <BasisNote basis={report.period.basis} />
    </Card>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-baseline justify-between gap-3 border-t border-line py-2 first:border-t-0">
      <dt className="text-body text-fg-muted">{label}</dt>
      <dd className="text-body font-bold text-fg tabular-nums">{value}</dd>
    </div>
  );
}

// "Sifat": acceptance, speed and ratings of the Telegram and mobile orders. `closed_minutes` is null when the availability
// journal does not cover the period: "no data", not 0. `closed_minutes_by` splits it into the owner's and the platform's;
// `closed_minutes_from` is the day counting began when the period starts before the journal.
export function QualityBlock({ report }: { report: QualityReport }) {
  const { t, language } = useI18n();
  const titleId = useId();
  const { ratings } = report;
  // null: the availability journal does not cover the period (or does not exist yet): "no data", never a 0
  const closed = report.closed_minutes ?? null;
  const closedBy = report.closed_minutes_by ?? null;
  const closedFrom = report.closed_minutes_from ?? null;
  return (
    <Card className="flex flex-col gap-3" aria-labelledby={titleId} data-testid="quality-block">
      <h2 id={titleId} className="text-headline font-bold text-fg">
        {t('si_quality')}
      </h2>
      <dl className="flex flex-col">
        <Row label={t('si_q_orders')} value={formatNumber(report.orders, language)} />
        <Row label={t('si_q_accepted')} value={`${formatNumber(report.accepted, language)} · ${formatRate(report.acceptance_rate)}`} />
        <Row label={t('si_q_canceled')} value={`${formatNumber(report.canceled, language)} · ${formatRate(report.cancel_rate)}`} />
        <Row label={t('si_q_acceptTime')} value={formatSeconds(report.avg_accept_seconds, t)} />
        <Row label={t('si_prepReady')} value={formatSeconds(report.avg_prep_seconds, t)} />
        <Row label={t('si_q_rating')} value={ratings.count > 0 && ratings.average !== null ? t('si_q_ratingValue', { avg: ratings.average, n: formatNumber(ratings.count, language) }) : '—'} />
        <Row label={t('si_q_closed')} value={closed === null ? t('si_q_closedNone') : t('si_min', { n: formatNumber(closed, language) })} />
        {closed !== null && closedBy && (
          <>
            <Row label={t('si_q_closedOwner')} value={t('si_min', { n: formatNumber(closedBy.owner, language) })} />
            <Row label={t('si_q_closedPlatform')} value={t('si_min', { n: formatNumber(closedBy.platform, language) })} />
          </>
        )}
      </dl>
      {closed !== null && closedFrom && (
        <p className="text-footnote text-fg-muted" data-testid="closed-from-note">
          {t('si_q_closedFrom', { date: formatDate(new Date(`${closedFrom}T12:00:00`), language) })}
        </p>
      )}
      <p className="text-caption text-fg-muted">{t('si_qualityNote')}</p>
      <BasisNote basis={report.period.basis} />
    </Card>
  );
}
