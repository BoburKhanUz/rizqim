'use client';

import { useState } from 'react';
import Link from 'next/link';
import { ArrowLeft, CircleCheck, Monitor, ShieldAlert } from 'lucide-react';
import { buttonClasses, Card, EmptyState, InlineError, PageHeader, Pill, Skeleton, formatDateTime, formatMoney } from '@rizqim/ui';
import { useTillSyncErrors, type TillSyncError, type TillSyncPayment } from '@rizqim/staff';
import { isMessageKey, type Translate } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { useCan } from '../management/access';
import { errorText } from '../management/errors';
import { useBranchScope } from '../shell/BranchScope';
import { labelFor } from '../reports/format';
import { Pager } from '../reports/ui';

// The words for a reason or an operation kind the panel knows, else null
function known(t: Translate, prefix: 'syncerr_r_' | 'syncerr_t_', code: string | null): string | null {
  const key = `${prefix}${(code ?? '').replace(/[^a-z_]/g, '_')}`;
  return isMessageKey(key) ? t(key) : null;
}

// /shifts/sync-errors (orders.view): what the tills took offline and the server rejected or applied with a difference,
// not settled yet. Read only, on purpose: nothing here moves money or closes an error; that is done at the till. The
// branch comes from the top bar.
export function SyncErrorsView() {
  const { t } = useI18n();
  const access = useCan();
  const { branchId } = useBranchScope();
  const allowed = access.ready && access.can('orders.view');
  // The page belongs to a branch: another branch starts from the first one
  const [paging, setPaging] = useState({ branchId, page: 1 });
  const page = paging.branchId === branchId ? paging.page : 1;
  const errors = useTillSyncErrors({ ...(branchId ? { branch_id: branchId } : {}), page }, { enabled: allowed });

  if (access.ready && !allowed) {
    return (
      <>
        <PageHeader title={t('syncerr_title')} />
        <EmptyState icon={ShieldAlert} title={t('mgmt_forbidden')} text={t('syncerr_noAccess')} />
      </>
    );
  }

  return (
    <>
      <PageHeader
        title={t('syncerr_title')}
        subtitle={t('syncerr_subtitle')}
        action={
          <Link href="/shifts" className={buttonClasses({ variant: 'secondary' })}>
            <ArrowLeft aria-hidden="true" className="size-5" />
            {t('syncerr_back')}
          </Link>
        }
      />
      {errors.isError && !errors.data ? (
        <InlineError title={t('loadErrorTitle')} message={errorText(errors.error, t)} retryLabel={t('retry')} retrying={errors.isFetching} onRetry={() => void errors.refetch()} />
      ) : !errors.data ? (
        <div role="status" aria-busy="true" className="flex flex-col gap-3">
          {[0, 1, 2].map((n) => (
            <Skeleton key={n} className="h-40 w-full" />
          ))}
        </div>
      ) : errors.data.meta.total === 0 ? (
        <EmptyState icon={CircleCheck} title={t('syncerr_empty')} text={t('syncerr_emptyText')} />
      ) : (
        <div aria-busy={errors.isPlaceholderData || undefined} className={errors.isPlaceholderData ? 'opacity-60 transition-opacity' : undefined}>
          <ul aria-label={t('syncerr_title')} className="flex flex-col gap-3">
            {errors.data.errors.map((error) => (
              <SyncErrorItem key={error.op_id} error={error} />
            ))}
          </ul>
          <Pager page={errors.data.meta.current_page} lastPage={errors.data.meta.last_page} total={errors.data.meta.total} busy={errors.isFetching} onPage={(next) => setPaging({ branchId, page: next })} />
        </div>
      )}
    </>
  );
}

function SyncErrorItem({ error }: { error: TillSyncError }) {
  const { t, language } = useI18n();
  const at = error.occurred_at ?? error.received_at;
  const order = error.order;
  const number = order?.local_number ?? order?.short_code ?? null;
  const reason = known(t, 'syncerr_r_', error.reason);
  // The server's own words (Uzbek) say the particulars; without them and an unknown code, the code itself
  const detail = error.message ?? (reason ? null : error.reason);

  return (
    <li>
      <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <Pill tone={error.status === 'rejected' ? 'danger' : 'warning'}>{error.status === 'rejected' ? t('syncerr_rejected') : t('syncerr_conflict')}</Pill>
          {at && (
            <time dateTime={at} className="text-footnote text-fg-muted">
              {formatDateTime(at, language)}
            </time>
          )}
        </div>
        <dl className="grid grid-cols-1 gap-3 text-body sm:grid-cols-3">
          <Fact label={t('syncerr_kind')}>{known(t, 'syncerr_t_', error.type) ?? error.type_label}</Fact>
          <Fact label={t('syncerr_order')}>
            {number ?? '—'}
            {order?.table_ref && <span className="block text-footnote text-fg-muted">{t('syncerr_table', { table: order.table_ref })}</span>}
          </Fact>
          <Fact label={t('syncerr_till')}>{error.device?.name ?? '—'}</Fact>
        </dl>
        <div>
          <p className="text-caption font-bold text-fg-muted">{t('syncerr_reason')}</p>
          {reason && <p className="text-body font-bold text-fg">{reason}</p>}
          {detail && <p className="break-words text-footnote text-fg-muted">{detail}</p>}
        </div>
        {error.unallocated_payments.length > 0 && (
          <div>
            <p className="text-caption font-bold text-fg-muted">{t('syncerr_payments')}</p>
            <ul aria-label={t('syncerr_payments')} className="mt-1 flex flex-col gap-1">
              {error.unallocated_payments.map((payment) => (
                <PaymentLine key={payment.uuid} payment={payment} />
              ))}
            </ul>
          </div>
        )}
        <p className="flex items-center gap-2 border-t border-line pt-3 text-footnote font-bold text-fg-muted">
          <Monitor aria-hidden="true" className="size-4" />
          {t('syncerr_atTill')}
        </p>
      </Card>
    </li>
  );
}

function PaymentLine({ payment }: { payment: TillSyncPayment }) {
  const { t, language } = useI18n();
  const refunded = payment.status === 'refunded';
  return (
    <li className="flex flex-wrap items-center justify-between gap-2 rounded-card bg-surface-2 px-3 py-2">
      <span className="text-body text-fg">
        {labelFor(t, 'shift_tender_', payment.tender)} · <span className="font-bold tabular-nums">{formatMoney(payment.amount, language)}</span>
      </span>
      <span className="flex flex-wrap gap-1">
        {payment.remainder && <Pill>{t('syncerr_payRemainder')}</Pill>}
        {payment.late_sync && <Pill tone="info" className="whitespace-normal!">{t('syncerr_payLate')}</Pill>}
        <Pill className="whitespace-normal!" tone={refunded || payment.allocated ? 'neutral' : 'warning'}>{t(refunded ? 'syncerr_payRefunded' : payment.allocated ? 'syncerr_payAttached' : 'syncerr_payOpen')}</Pill>
      </span>
    </li>
  );
}

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-caption font-bold text-fg-muted">{label}</dt>
      <dd className="break-words text-fg">{children}</dd>
    </div>
  );
}
