'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useSearchParams } from 'next/navigation';
import { Printer } from 'lucide-react';
import { Button, formatDateTime } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { StatementBody, StatementHeader } from './StatementTable';
import { StatementProblem, StatementSkeleton, useStoreToday } from './StatementView';
import { statementPeriodProblem, useStatement } from './statementApi';

// The print page of Davr akti: the same JSON as the screen, laid out for paper. The sidebar and the top bar are
// `print:hidden` in the shell; the buttons here are too. Nothing is computed on the client.
export function StatementPrint() {
  const { t, language } = useI18n();
  const params = useSearchParams();
  const storeToday = useStoreToday();
  const from = params.get('from') ?? '';
  const to = params.get('to') ?? '';
  const [showZero, setShowZero] = useState(false);
  const problem = statementPeriodProblem({ from, to }, storeToday);
  const statement = useStatement(problem ? null : { from, to });

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6 print:max-w-none print:gap-4">
      <style>{`@media print { @page { size: A4; margin: 14mm; } body { background: #fff !important; color: #000 !important; } }`}</style>
      <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <Link href="/finance" className="text-body font-bold text-brand focus-visible:outline-2 focus-visible:outline-brand">
          {t('st_back')}
        </Link>
        <div className="flex flex-wrap items-center gap-4">
          <label className="flex min-h-11 cursor-pointer items-center gap-2 text-body text-fg">
            <input type="checkbox" checked={showZero} onChange={(event) => setShowZero(event.target.checked)} className="size-4 accent-brand" />
            {t('st_showZero')}
          </label>
          <Button icon={Printer} disabled={!statement.data} onClick={() => window.print()}>
            {t('st_print')}
          </Button>
        </div>
      </div>
      {problem && <p role="alert" className="text-body text-fg-muted">{t('st_pickPeriod')}</p>}
      {!problem && statement.isPending && <StatementSkeleton />}
      {!problem && statement.isError && <StatementProblem error={statement.error} retrying={statement.isFetching} onRetry={() => void statement.refetch()} />}
      {statement.data && (
        <article className="flex flex-col gap-6">
          <StatementHeader data={statement.data} />
          <StatementBody data={statement.data} showZero={showZero} />
          <p className="text-caption text-fg-muted">{t('st_generated', { at: formatDateTime(statement.data.period.generated_at, language) })}</p>
        </article>
      )}
    </div>
  );
}
