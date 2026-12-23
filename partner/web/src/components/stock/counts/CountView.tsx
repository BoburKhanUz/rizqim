'use client';

import Link from 'next/link';
import { useState } from 'react';
import { CardSkeletons, Button, ConfirmDialog, formatDateTime, PageHeader } from '@rizqim/ui';
import { isOwnCountError, useStockCount, useStockCountAction, type StockCountDetail } from '@rizqim/staff';
import { getSession } from '@/lib/session/client';
import { useAccess } from '../../AuthProvider';
import { useI18n } from '../../I18nProvider';
import { ErrorText } from '../../costing/ingredients/shared';
import { describeError } from '../../menu/serverError';
import { LoadError } from '../balances/shared';
import { CountEntry } from './CountEntry';
import { CountedLines, CountReview } from './CountLines';
import { CountVariance } from './CountVariance';
import { ReasonDialog } from './ReasonDialog';
import { CountGate, StatusPill } from './shared';

// /stock/counts/[uuid]: entry of a draft, review of a submitted count, the variance of a posted one
export function CountView({ uuid }: { uuid: string }) {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('cnt_title')} />
      <CountGate>{({ canAdjust, isOwner }) => <Count uuid={uuid} canAdjust={canAdjust} isOwner={isOwner} />}</CountGate>
    </>
  );
}

function Count({ uuid, canAdjust, isOwner }: { uuid: string; canAdjust: boolean; isOwner: boolean }) {
  const { t } = useI18n();
  const query = useStockCount(uuid);
  return (
    <div className="flex flex-col gap-4">
      <Link className="inline-flex min-h-11 items-center self-start text-footnote font-bold underline print:hidden" href="/stock/counts">
        {t('cnt_back')}
      </Link>
      {query.isPending ? (
        <CardSkeletons count={2} lines={3} label={t('loading')} />
      ) : !query.data ? (
        <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : (
        <Loaded uuid={uuid} detail={query.data} canAdjust={canAdjust} isOwner={isOwner} />
      )}
    </div>
  );
}

type Open = 'post' | 'reopen' | 'cancel' | null;

function Loaded({ uuid, detail, canAdjust, isOwner }: { uuid: string; detail: StockCountDetail; canAdjust: boolean; isOwner: boolean }) {
  const { t, language } = useI18n();
  const userId = useAccess()?.userId ?? getSession()?.user?.id ?? null;
  const [open, setOpen] = useState<Open>(null);
  const action = useStockCountAction(uuid, () => setOpen(null));
  const { count } = detail;
  const counter = count.submitted_by ?? count.created_by;
  const own = userId !== null && count.created_by?.id === userId;
  const canCancel = (count.status === 'draft' && (canAdjust || own)) || (count.status === 'submitted' && canAdjust);
  const error = action.isError ? (isOwnCountError(action.error) ? t('cnt_ownCount') : describeError(action.error, t).message) : null;
  const ask = (next: Open) => {
    action.reset();
    setOpen(next);
  };

  return (
    <>
      <div className="flex flex-wrap items-center gap-3 text-footnote text-fg-muted">
        <StatusPill status={count.status} />
        {count.branch_name && <span>{count.branch_name}</span>}
        <span>{t('cnt_countedAt', { at: formatDateTime(count.counted_at ?? count.created_at, language) })}</span>
        {counter?.name && <span>{t('cnt_countedBy', { name: counter.name })}</span>}
        {count.posted_by?.name && <span>{t('cnt_approvedBy', { name: count.posted_by.name })}</span>}
        {count.note && <span>{count.note}</span>}
        {count.cancel_reason && <span>{t('cnt_cancelReason', { reason: count.cancel_reason })}</span>}
      </div>

      {count.status === 'draft' && count.reopen_reason && (
        <p role="status" className="text-body font-bold text-warning-soft-fg">
          {t('cnt_reopened', { reason: count.reopen_reason })}
        </p>
      )}
      {/* Only whoever opened the draft, or the owner, types in it: an approver sends a submitted count back instead */}
      {count.status === 'draft' &&
        (own || isOwner ? (
          <CountEntry uuid={uuid} detail={detail} />
        ) : (
          <>
            <p className="text-footnote text-fg-muted">{t('cnt_readOnly')}</p>
            <CountedLines detail={detail} />
          </>
        ))}
      {count.status === 'submitted' &&
        (canAdjust ? (
          <CountReview uuid={uuid} />
        ) : (
          <>
            <p role="status" className="text-body font-bold text-warning-soft-fg">
              {t('cnt_waiting')}
            </p>
            <CountedLines detail={detail} />
          </>
        ))}
      {count.status === 'posted' && (canAdjust ? <CountVariance uuid={uuid} /> : <CountedLines detail={detail} />)}
      {count.status === 'cancelled' && <CountedLines detail={detail} />}

      {/* Outside the dialog too: the refusal stays readable after it is closed */}
      <ErrorText message={open === null ? error : null} />
      <div className="flex flex-wrap gap-2 print:hidden">
        {count.status === 'submitted' && canAdjust && (
          <>
            <Button onClick={() => ask('post')}>{t('cnt_approve')}</Button>
            <Button variant="secondary" onClick={() => ask('reopen')}>
              {t('cnt_reopen')}
            </Button>
          </>
        )}
        {canCancel && (
          <Button variant="ghost" onClick={() => ask('cancel')}>
            {t('cnt_cancelCount')}
          </Button>
        )}
      </div>

      {open === 'post' && (
        <ConfirmDialog
          title={t('cnt_approveTitle')}
          text={t('cnt_approveText')}
          error={error}
          confirmLabel={t('cnt_approve')}
          cancelLabel={t('cnt_dialogBack')}
          closeLabel={t('cnt_close')}
          tone="primary"
          busy={action.isPending}
          onConfirm={() => action.mutate({ action: 'post' })}
          onClose={() => setOpen(null)}
        />
      )}
      {(open === 'reopen' || open === 'cancel') && (
        <ReasonDialog
          title={t(open === 'reopen' ? 'cnt_reopenTitle' : 'cnt_cancelTitle')}
          confirmLabel={t(open === 'reopen' ? 'cnt_reopen' : 'cnt_cancelCount')}
          busy={action.isPending}
          error={error}
          onConfirm={(reason) => action.mutate({ action: open, reason })}
          onClose={() => setOpen(null)}
        />
      )}
    </>
  );
}
