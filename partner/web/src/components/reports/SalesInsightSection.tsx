'use client';

import { useState } from 'react';
import { ChartColumn } from 'lucide-react';
import { cx, EmptyState, InlineError, Skeleton } from '@rizqim/ui';
import { getApiErrorMessage } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { useBranchScope } from '../shell/BranchScope';
import { CompareBlock, HeatmapGrid, WeekdayChart } from './InsightCharts';
import { InsightExport } from './InsightExport';
import { BranchesTable, CancellationsBlock, QualityBlock } from './InsightTables';
import { RangePicker, resolveRange, type RangeState } from './RangePicker';
import { useBranchesReport, useCancellationsReport, useQualityReport, useSalesInsight, type CompareChoice, type InsightQuery } from './salesInsightApi';

const CHOICES: readonly CompareChoice[] = ['none', 'previous_period', 'previous_year'];
const CHOICE_LABEL = { none: 'si_cmp_none', previous_period: 'si_cmp_prev', previous_year: 'si_cmp_year' } as const;

function Block({ title, exportButtons, children }: { title: string; exportButtons?: React.ReactNode; children: React.ReactNode }) {
  return (
    <section aria-label={title} className="flex flex-col gap-2">
      {children}
      {exportButtons}
    </section>
  );
}

function Failed({ error, fetching, onRetry }: { error: unknown; fetching: boolean; onRetry: () => void }) {
  const { t } = useI18n();
  return <InlineError title={t('dr_loadError')} message={getApiErrorMessage(error) ?? t('dr_loadErrorText')} retryLabel={t('retry')} retrying={fetching} onRetry={onRetry} />;
}

// "Tahlil": when the restaurant sells (weekdays, hour heatmap), against an earlier period, the branches side by side,
// the cancellations and the service quality. Every figure is the server's; the basis of each block is written under it.
export function SalesInsightSection({ storeToday, branchId }: { storeToday: string | null; branchId: number | null }) {
  const { t } = useI18n();
  const [state, setState] = useState<RangeState>({ preset: 'last7', custom: {} });
  const [compare, setCompare] = useState<CompareChoice>('none');
  const { range, problem } = resolveRange(state, storeToday);
  const query: InsightQuery | null = range ? { from: range.from, to: range.to, ...(branchId ? { branch_id: branchId } : {}) } : null;
  // A branch-bound manager has no choice to make: the top bar's branch picker only lists what the person can use
  const { branches: scopeBranches } = useBranchScope();

  const sales = useSalesInsight(query, compare);
  const branches = useBranchesReport(query, compare);
  const cancellations = useCancellationsReport(query);
  const quality = useQualityReport(query);

  const showBranches = branches.data !== undefined && (branches.data.branches.length > 1 || scopeBranches.length > 1);
  const compareMode = compare === 'none' ? null : compare;

  return (
    <div className="flex flex-col gap-6">
      <RangePicker state={state} onChange={setState} problem={problem} storeToday={storeToday} />
      <div role="group" aria-label={t('si_compare')} className="flex flex-wrap items-center gap-2">
        <span className="text-footnote font-bold text-fg-muted">{t('si_compare')}</span>
        {CHOICES.map((choice) => (
          <button
            key={choice}
            type="button"
            aria-pressed={compare === choice}
            onClick={() => setCompare(choice)}
            className={cx(
              'min-h-11 cursor-pointer rounded-control border px-4 text-body font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
              compare === choice ? 'border-brand bg-brand-soft text-brand-soft-fg' : 'border-line bg-surface-2 text-fg hover:border-brand',
            )}
          >
            {t(CHOICE_LABEL[choice])}
          </button>
        ))}
      </div>

      {sales.isError && !sales.data ? (
        <Failed error={sales.error} fetching={sales.isFetching} onRetry={() => void sales.refetch()} />
      ) : sales.data ? (
        <div className={cx('flex flex-col gap-6', sales.isFetching && 'opacity-60 transition-opacity')} aria-busy={sales.isFetching || undefined}>
          {sales.data.summary.orders_count === 0 && !sales.data.previous ? (
            <EmptyState icon={ChartColumn} title={t('report_emptyTitle')} text={t('report_emptyText')} />
          ) : (
            <>
              {sales.data.previous && <CompareBlock report={sales.data} />}
              {sales.data.weekdays && (
                <Block title={t('si_weekdays')} exportButtons={<InsightExport report="weekdays" query={query} />}>
                  <WeekdayChart rows={sales.data.weekdays} basis={sales.data.period.basis} />
                </Block>
              )}
              {sales.data.heatmap && (
                <Block title={t('si_heatmap')} exportButtons={<InsightExport report="heatmap" query={query} />}>
                  <HeatmapGrid heatmap={sales.data.heatmap} weekdays={sales.data.weekdays ?? []} />
                </Block>
              )}
            </>
          )}
        </div>
      ) : query || storeToday === null ? (
        <Skeleton className="h-64 w-full" />
      ) : null}

      {branches.isError && !branches.data ? (
        <Failed error={branches.error} fetching={branches.isFetching} onRetry={() => void branches.refetch()} />
      ) : (
        showBranches &&
        branches.data && (
          <Block title={t('si_branches')} exportButtons={<InsightExport report="branches" query={query} compare={compareMode} />}>
            <BranchesTable report={branches.data} />
          </Block>
        )
      )}

      {cancellations.isError && !cancellations.data ? (
        <Failed error={cancellations.error} fetching={cancellations.isFetching} onRetry={() => void cancellations.refetch()} />
      ) : cancellations.data ? (
        <Block title={t('si_cancellations')} exportButtons={<InsightExport report="cancellations" query={query} />}>
          <CancellationsBlock report={cancellations.data} />
        </Block>
      ) : null}

      {quality.isError && !quality.data ? (
        <Failed error={quality.error} fetching={quality.isFetching} onRetry={() => void quality.refetch()} />
      ) : quality.data ? (
        <Block title={t('si_quality')} exportButtons={<InsightExport report="quality" query={query} />}>
          <QualityBlock report={quality.data} />
        </Block>
      ) : null}
    </div>
  );
}
