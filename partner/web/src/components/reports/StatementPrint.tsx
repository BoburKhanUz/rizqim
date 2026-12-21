'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useSearchParams } from 'next/navigation';
import { Printer } from 'lucide-react';
import { Button } from '@rizqim/ui';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { StatementBody, StatementHeader } from './StatementTable';
import { statementHref, StatementProblem, StatementSkeleton, StoreWideNote, useStoreToday } from './StatementView';
import { statementPeriodProblem, useStatement } from './statementApi';

// Paper is white whatever the theme of the screen: on print the colour tokens go back to the light palette
// (packages/ts/ui/src/styles.css `:root`), so text is dark on white for a dark theme too. The three selectors are the
// ones the palettes are set by (light, an explicit dark theme, a dark system). Only this page carries the rule.
const PRINT_CSS = `@media print {
  @page { size: A4; margin: 14mm; }
  :root, :root[data-theme="dark"], :root:not([data-theme="light"]) {
    color-scheme: light !important;
    --rz-page: #ffffff !important;
    --rz-surface: #ffffff !important;
    --rz-surface-2: #f1f3f5 !important;
    --rz-line: rgba(15, 23, 42, 0.08) !important;
    --rz-fg: #0f172a !important;
    --rz-fg-muted: #5f6b7a !important;
    --rz-fg-subtle: #94a3b8 !important;
    --rz-brand: #c2410c !important;
    --rz-on-brand: #ffffff !important;
    --rz-brand-soft: #fff1e6 !important;
    --rz-brand-soft-fg: #9a3412 !important;
    --rz-accent: #f59e0b !important;
    --rz-success: #15803d !important;
    --rz-on-success: #ffffff !important;
    --rz-success-soft: #e8f6ee !important;
    --rz-success-soft-fg: #166534 !important;
    --rz-warning: #b45309 !important;
    --rz-on-warning: #ffffff !important;
    --rz-warning-soft: #fef3c7 !important;
    --rz-warning-soft-fg: #92400e !important;
    --rz-danger: #dc2626 !important;
    --rz-on-danger: #ffffff !important;
    --rz-danger-soft: #fdecec !important;
    --rz-danger-soft-fg: #991b1b !important;
    --rz-info: #2563eb !important;
    --rz-on-info: #ffffff !important;
    --rz-info-soft: #eaf1fe !important;
    --rz-info-soft-fg: #1e40af !important;
  }
  body { background: #fff !important; color: #0f172a !important; }
}`;

// The print page of Davr akti: the same JSON as the screen, laid out for paper. The sidebar and the top bar are
// `print:hidden` in the shell; the buttons here are too. Nothing is computed on the client.
export function StatementPrint() {
  const { t } = useI18n();
  const params = useSearchParams();
  // As on the screen: a branch-bound member is told the statement is store-wide and nothing is asked
  const branchBound = useAccess()?.branchScoped === true;
  const storeToday = useStoreToday(!branchBound);
  const from = params.get('from') ?? '';
  const to = params.get('to') ?? '';
  // Paper shows every line, zeros included, unless the person hides them
  const [showZero, setShowZero] = useState(true);
  const problem = statementPeriodProblem({ from, to }, storeToday);
  const statement = useStatement(problem || branchBound ? null : { from, to });
  // Only the last answer counts: a refused refetch (409/403) leaves nothing to print
  const data = statement.isSuccess && !statement.isError ? statement.data : undefined;

  if (branchBound) return <StoreWideNote />;

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6 print:max-w-none print:gap-4">
      <style>{PRINT_CSS}</style>
      <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <Link href={statementHref(problem === 'missing' ? null : { from, to })} className="text-body font-bold text-brand focus-visible:outline-2 focus-visible:outline-brand">
          {t('st_back')}
        </Link>
        <div className="flex flex-wrap items-center gap-4">
          <label className="flex min-h-11 cursor-pointer items-center gap-2 text-body text-fg">
            <input type="checkbox" checked={showZero} onChange={(event) => setShowZero(event.target.checked)} className="size-4 accent-brand" />
            {t('st_showZero')}
          </label>
          <Button icon={Printer} disabled={!data} onClick={() => window.print()}>
            {t('st_print')}
          </Button>
        </div>
      </div>
      {problem && <p role="alert" className="text-body text-fg-muted">{t('st_pickPeriod')}</p>}
      {!problem && statement.isPending && <StatementSkeleton />}
      {!problem && statement.isError && <StatementProblem error={statement.error} retrying={statement.isFetching} onRetry={() => void statement.refetch()} />}
      {data && (
        <article className="flex flex-col gap-6">
          <StatementHeader data={data} />
          <StatementBody data={data} showZero={showZero} />
        </article>
      )}
    </div>
  );
}
