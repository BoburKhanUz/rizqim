'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useRef, useState } from 'react';
import { ClipboardList, Lock, Plus } from 'lucide-react';
import { Button, buttonClasses, Card, CardSkeletons, EmptyState, Field, fieldClass, formatDateTime, InlineError, PageHeader } from '@rizqim/ui';
import { getOpenCountUuid, isUnknownOutcome, useCreateStockCount, useStockCounts, type StockCount } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { ErrorText } from '../../costing/ingredients/shared';
import { BranchSelect, useBranchChoice } from '../../menu/BranchChoice';
import { describeError } from '../../menu/serverError';
import { DataTable, Td, Th } from '../../reports/ui';
import { newReceiptKey } from '../receipts/amounts';
import { LoadError } from '../balances/shared';
import { CountGate, StatusPill } from './shared';

// /stock/counts "Sanoq": the counts of one branch, newest first
export function CountsView() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('cnt_title')} subtitle={t('cnt_subtitle')} />
      <CountGate>{({ canAdjust, ownBranch }) => <Branch canAdjust={canAdjust} ownBranch={ownBranch} />}</CountGate>
    </>
  );
}

function Branch({ canAdjust, ownBranch }: { canAdjust: boolean; ownBranch: number | null }) {
  const { t } = useI18n();
  const choice = useBranchChoice();
  const branchId = choice.branchId ?? ownBranch;
  if (branchId === null) {
    if (choice.isPending) return <CardSkeletons count={2} lines={2} label={t('loading')} />;
    if (choice.isError) return <InlineError title={t('loadErrorTitle')} message={t('networkError')} retryLabel={t('retry')} retrying={choice.isFetching} onRetry={choice.refetch} />;
    return <EmptyState icon={Lock} title={t('cnt_empty')} />;
  }
  return (
    <div className="flex flex-col gap-4">
      {!choice.followsScope && choice.branches.length > 0 && <BranchSelect branches={choice.branches} value={branchId} onChange={choice.choose} className="max-w-sm" />}
      <Counts key={branchId} branchId={branchId} branchName={choice.branches.find((branch) => branch.id === branchId)?.name ?? null} canAdjust={canAdjust} />
    </div>
  );
}

function Counts({ branchId, branchName, canAdjust }: { branchId: number; branchName: string | null; canAdjust: boolean }) {
  const { t, language } = useI18n();
  const query = useStockCounts(branchId);
  const counts = query.data?.pages.flatMap((page) => page.counts) ?? [];
  const open = counts.find((count) => count.status === 'draft' || count.status === 'submitted');

  if (query.isPending) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  if (query.isError && !query.data) return <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />;

  return (
    <div className="flex flex-col gap-4">
      {open ? (
        <div>
          <Link className={buttonClasses()} href={`/stock/counts/${open.uuid}`}>
            {t('cnt_continue')}
          </Link>
        </div>
      ) : (
        <NewCount branchId={branchId} />
      )}
      {counts.length === 0 ? (
        <EmptyState icon={ClipboardList} title={t('cnt_empty')} />
      ) : (
        <Card>
          <DataTable caption={t('cnt_title')}>
            <thead>
              <tr>
                <Th>{t('cnt_colDate')}</Th>
                <Th>{t('cnt_colBranch')}</Th>
                <Th>{t('cnt_colStatus')}</Th>
                <Th>{t('cnt_colCounter')}</Th>
                <Th>{t('cnt_colApprover')}</Th>
                <Th numeric>{t('cnt_colLines')}</Th>
                {canAdjust && <Th numeric>{t('cnt_colDiffering')}</Th>}
              </tr>
            </thead>
            <tbody>
              {counts.map((count: StockCount) => {
                const date = formatDateTime(count.counted_at ?? count.created_at, language);
                return (
                  <tr key={count.uuid}>
                    <Td>
                      <Link className="font-bold underline underline-offset-2" href={`/stock/counts/${count.uuid}`} aria-label={t('cnt_open', { date })}>
                        {date}
                      </Link>
                    </Td>
                    <Td muted>{count.branch_name ?? branchName ?? '—'}</Td>
                    <Td>
                      <StatusPill status={count.status} />
                    </Td>
                    <Td>{(count.submitted_by ?? count.created_by)?.name ?? '—'}</Td>
                    <Td>{count.posted_by?.name ?? '—'}</Td>
                    <Td numeric>{count.lines_count}</Td>
                    {canAdjust && <Td numeric>{count.differing_lines ?? '—'}</Td>}
                  </tr>
                );
              })}
            </tbody>
          </DataTable>
          {query.hasNextPage && (
            <div className="pt-3">
              <Button variant="secondary" loading={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>
                {t('cnt_loadMore')}
              </Button>
            </div>
          )}
        </Card>
      )}
    </div>
  );
}

// One key per count the person starts: kept while the outcome is unknown, replaced after a definite refusal
function NewCount({ branchId }: { branchId: number }) {
  const { t } = useI18n();
  const router = useRouter();
  const key = useRef<string | null>(null);
  const [note, setNote] = useState('');
  const create = useCreateStockCount((count) => router.push(`/stock/counts/${count.uuid}`));

  const submit = () => {
    key.current ??= newReceiptKey();
    create.mutate(
      { branch_id: branchId, note: note.trim() || null, idempotency_key: key.current },
      {
        onSuccess: () => {
          key.current = null;
        },
        onError: (error) => {
          if (!isUnknownOutcome(error)) key.current = null;
          const uuid = getOpenCountUuid(error);
          if (uuid) router.push(`/stock/counts/${uuid}`);
        },
      },
    );
  };
  const unknown = create.isError && isUnknownOutcome(create.error);

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap items-end gap-3">
        <Field label={t('cnt_note')} className="min-w-[min(100%,16rem)]">
          {(control) => <input {...control} className={fieldClass} value={note} maxLength={255} onChange={(event) => setNote(event.target.value)} />}
        </Field>
        <Button icon={Plus} loading={create.isPending} onClick={submit}>
          {t('cnt_new')}
        </Button>
      </div>
      <ErrorText message={create.isError && !unknown ? describeError(create.error, t).message : null} />
      {unknown && (
        <p role="alert" className="text-footnote font-bold text-warning-soft-fg">
          {t('cnt_createUnknown')}
        </p>
      )}
    </div>
  );
}
