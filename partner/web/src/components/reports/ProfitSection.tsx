'use client';

import { useState } from 'react';
import { ChartColumn } from 'lucide-react';
import { Card, CardSkeletons, cx, EmptyState, Field, fieldClass, InlineError, PageHeader } from '@rizqim/ui';
import {
  formatQuantityNumber,
  getApiErrorMessage,
  readLateRefundItems,
  useOwnerAnalytics,
  useProfitReport,
  type ProfitBasis,
  type ProfitGroupBy,
  type ProfitReport,
} from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { useBranchScope } from '../shell/BranchScope';
import { DASH, isNegative, isZero, money, percent } from '../costing/menu/format';
import { CostsForbidden, Stat, useCostsAccess } from '../costing/menu/shared';
import { formatDay, lateRefundLabel } from './format';
import { DEFAULT_TIMEZONE, todayIn } from './period';
import { RangePicker, resolveRange, type RangeState } from './RangePicker';
import { DataTable, Td, Th } from './ui';

const GROUPS: readonly ProfitGroupBy[] = ['dish', 'category', 'day'];
const BASES: readonly ProfitBasis[] = ['recorded', 'current'];

// /costing/profit (costs.view): revenue, cost and profit of a period, as the server computed them. The branch is the
// one of the top bar.
export function ProfitSection() {
  const { t } = useI18n();
  const access = useCostsAccess();
  if (access.ready && !access.allowed) return <CostsForbidden title={t('cr_profitTitle')} />;
  if (!access.ready) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  return <ProfitBody />;
}

function ProfitBody() {
  const { t, language } = useI18n();
  const [state, setState] = useState<RangeState>({ preset: 'thisMonth', custom: {} });
  const [groupBy, setGroupBy] = useState<ProfitGroupBy>('dish');
  const [basis, setBasis] = useState<ProfitBasis>('recorded');
  const { branchId, branchName } = useBranchScope();

  // The store's own "today" (a person without reports.view is refused it: the store's zone then gives the day)
  const today = useOwnerAnalytics('today');
  const storeZone = useAccess()?.timezone ?? null;
  const storeToday = today.data?.period.from ?? (today.isError ? todayIn(storeZone ?? DEFAULT_TIMEZONE) : null);
  const { range, problem } = resolveRange(state, storeToday);
  const report = useProfitReport(range ? { from: range.from, to: range.to, ...(branchId ? { branch_id: branchId } : {}), group_by: groupBy, basis } : null);

  const subtitle = [
    range && t('report_range', { from: formatDay(range.from, language), to: formatDay(range.to, language) }),
    branchId ? `${t('report_branch')}: ${branchName(branchId) ?? `#${branchId}`}` : t('branchAll'),
  ]
    .filter(Boolean)
    .join(' · ');

  return (
    <>
      <PageHeader title={t('cr_profitTitle')} subtitle={subtitle} />
      <div className="flex flex-col gap-6">
        <RangePicker state={state} onChange={setState} problem={problem} storeToday={storeToday} />
        <div className="flex flex-wrap items-end gap-4">
          <div role="group" aria-label={t('cr_basis')} className="flex flex-wrap gap-2">
            {BASES.map((id) => (
              <button
                key={id}
                type="button"
                aria-pressed={basis === id}
                onClick={() => setBasis(id)}
                className={cx(
                  'min-h-11 cursor-pointer rounded-control border px-4 text-body font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                  basis === id ? 'border-brand bg-brand-soft text-brand-soft-fg' : 'border-line bg-surface-2 text-fg',
                )}
              >
                {t(id === 'recorded' ? 'cr_basisRecorded' : 'cr_basisCurrent')}
              </button>
            ))}
          </div>
          <Field label={t('cr_groupBy')}>
            {(props) => (
              <select {...props} className={cx(fieldClass, 'w-auto')} value={groupBy} onChange={(event) => setGroupBy(event.target.value as ProfitGroupBy)}>
                {GROUPS.map((id) => (
                  <option key={id} value={id}>
                    {t(`cr_group_${id}` as const)}
                  </option>
                ))}
              </select>
            )}
          </Field>
        </div>
        <p className={cx('rounded-control px-3 py-2.5 text-footnote', basis === 'current' ? 'bg-warning-soft font-bold text-warning-soft-fg' : 'bg-surface-2 text-fg-muted')}>
          {t(basis === 'current' ? 'cr_basisCurrentNote' : 'cr_basisRecordedNote')}
        </p>
        {report.isError ? (
          <InlineError title={t('loadErrorTitle')} message={getApiErrorMessage(report.error) ?? t('loadErrorText')} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
        ) : report.data ? (
          <ProfitFigures report={report.data} groupBy={groupBy} />
        ) : range || storeToday === null ? (
          <CardSkeletons count={2} lines={3} label={t('loading')} />
        ) : null}
      </div>
    </>
  );
}

function ProfitFigures({ report, groupBy }: { report: ProfitReport; groupBy: ProfitGroupBy }) {
  const { t, language } = useI18n();
  const { totals, rows } = report;
  // A2: the share of the cost priced from the stock's average purchase price; absent on an older server, and meaningless
  // for "today's prices", which always come from the price journal
  const actualShare = report.basis === 'current' ? null : (totals.cost_sources?.ledger_average.share ?? null);

  // Review L (LH 4): absent on an older server
  const { refunds } = report as ProfitReport & { refunds?: { count: number; amount: string; earlier: { count: number; amount: string } } };

  if (rows.length === 0 && !refunds?.count) return <EmptyState icon={ChartColumn} title={t('cr_noSales')} text={t('cr_noSalesText')} />;

  return (
    <>
      {!report.has_recipes && (
        <p role="status" className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
          {t('cr_noRecipes')}
        </p>
      )}
      <Card className="flex flex-wrap items-center gap-x-6 gap-y-2 border-brand">
        <div>
          <p className="text-footnote font-bold text-fg-muted">{t('cr_coverage')}</p>
          <p data-testid="coverage" className="text-display font-extrabold text-brand">
            {percent(totals.coverage_percent, language)}
          </p>
        </div>
        <div className="min-w-0 flex-1">
          <p className="text-footnote text-fg-muted">{t('cr_coverageText')}</p>
          {actualShare !== null && <p className="text-body font-bold text-fg">{t('rcpt_priceSource', { percent: percent(actualShare, language) })}</p>}
          <p className="text-body font-bold text-fg">{t('cr_uncosted', { amount: money(totals.uncosted_revenue, language) })}</p>
          <p className="text-footnote text-fg-muted">
            {t('cr_uncostedParts', { noRecipe: money(totals.uncosted.no_recipe, language), priceMissing: money(totals.uncosted.price_missing, language), pending: money(totals.uncosted.pending, language) })}
          </p>
          <p className="text-footnote text-fg-muted">{t('cr_discount', { amount: money(totals.discount, language) })}</p>
          <p className="text-footnote text-fg-muted">{t('cr_costedDiscount', { amount: money(totals.costed_discount, language), profit: money(totals.profit_after_discount, language) })}</p>
        </div>
      </Card>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label={t('cr_revenue')} value={money(totals.revenue, language)} />
        <Stat label={t('cr_cost')} value={money(totals.cost, language)} />
        <Stat label={t('cr_profit')} value={money(totals.profit, language)} tone={isNegative(totals.profit) ? 'danger' : undefined} />
        <Stat label={t('cr_foodCost')} value={percent(totals.food_cost_percent, language)} />
      </div>

      <Card>
        <DataTable caption={t('cr_profitTitle')}>
          <thead>
            <tr>
              <Th>{t(`cr_group_${groupBy}` as const)}</Th>
              {groupBy === 'dish' && <Th numeric>{t('cr_quantity')}</Th>}
              <Th numeric>{t('cr_revenue')}</Th>
              <Th numeric>{t('cr_cost')}</Th>
              <Th numeric>{t('cr_profit')}</Th>
              <Th numeric>{t('cr_foodCost')}</Th>
              <Th numeric>{t('cr_coverage')}</Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => {
              // Nothing of the row has a cost: 0 so'm of cost and profit would read as figures
              const none = isZero(row.costed_revenue);
              return (
                <tr key={row.key} className={cx(isNegative(row.profit) && 'bg-danger-soft')}>
                  <Td>{row.date ? formatDay(row.date, language) : row.variant_name ? `${row.name} (${row.variant_name})` : row.name}</Td>
                  {groupBy === 'dish' && <Td numeric>{row.quantity === null ? DASH : formatQuantityNumber(Number(row.quantity), language)}</Td>}
                  <Td numeric>{money(row.revenue, language)}</Td>
                  <Td numeric>{none ? DASH : money(row.cost, language)}</Td>
                  <Td numeric>{none ? DASH : money(row.profit, language)}</Td>
                  <Td numeric>{percent(row.food_cost_percent, language)}</Td>
                  <Td numeric>{percent(row.coverage_percent, language)}</Td>
                </tr>
              );
            })}
          </tbody>
        </DataTable>
      </Card>

      {refunds && refunds.count > 0 && (
        <div className="text-body text-fg">
          <p>{t('cr_refunds', { count: refunds.count, amount: money(refunds.amount, language) })}</p>
          {refunds.earlier.count > 0 && (
            <>
              <p className="font-bold">{t('cr_refundsEarlier', { count: refunds.earlier.count, amount: money(refunds.earlier.amount, language) })}</p>
              <ul className="list-disc pl-5 text-footnote text-fg-muted">
                {readLateRefundItems(refunds.earlier).map((item, index) => (
                  <li key={index}>{`${lateRefundLabel(item, language)}: ${money(item.amount, language)}`}</li>
                ))}
              </ul>
            </>
          )}
        </div>
      )}

      {report.limits.length > 0 && (
        <div className="text-footnote text-fg-muted">
          <p className="font-bold">{t('cr_limits')}</p>
          <ul className="list-disc pl-5">
            {report.limits.map((limit) => (
              <li key={limit}>{limit}</li>
            ))}
          </ul>
        </div>
      )}
    </>
  );
}
