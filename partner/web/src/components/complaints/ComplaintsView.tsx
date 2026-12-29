'use client';

import { useState, type FormEvent } from 'react';
import { MessageSquareWarning, Send } from 'lucide-react';
import { Button, Card, CardSkeletons, EmptyState, Field, fieldClass, formatDateTime, formatOrderCode, InlineError, PageHeader } from '@rizqim/ui';
import { getApiErrorMessage } from '@rizqim/staff';
import type { MessageKey } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { useCan } from '../management/access';
import { useAnswerComplaint, useComplaints, type StoreComplaint } from './api';

const TYPES: Record<string, MessageKey> = {
  WRONG_ITEM: 'cmpl_type_WRONG_ITEM',
  ORDER_NOT_RECEIVED: 'cmpl_type_ORDER_NOT_RECEIVED',
  QUALITY_ISSUE: 'cmpl_type_QUALITY_ISSUE',
  COURIER_ISSUE: 'cmpl_type_COURIER_ISSUE',
  PAYMENT_ISSUE: 'cmpl_type_PAYMENT_ISSUE',
  OTHER: 'cmpl_type_OTHER',
};
const STATUSES: Record<string, MessageKey> = {
  pending: 'cmpl_status_pending',
  owner_replied: 'cmpl_status_owner_replied',
  in_review: 'cmpl_status_in_review',
  closed: 'cmpl_status_closed',
};

// "Shikoyatlar": what customers complained of and the store's answers, the waiting ones first (as the server lists them,
// newest first, within each). The owner and the managers; the same list and the same answer as the Mini App's.
export function ComplaintsView() {
  const { t } = useI18n();
  const query = useComplaints();
  const canAnswer = useCan().can('orders.manage');
  const all = query.data ?? [];
  const waiting = all.filter((complaint) => complaint.status === 'pending');
  const rest = all.filter((complaint) => complaint.status !== 'pending');

  return (
    <>
      <PageHeader title={t('cmpl_title')} subtitle={t('cmpl_subtitle')} />
      {query.isPending ? (
        <CardSkeletons count={3} lines={3} label={t('loading')} />
      ) : query.isError && all.length === 0 ? (
        <InlineError title={t('loadErrorTitle')} message={getApiErrorMessage(query.error) || t('loadErrorText')} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : all.length === 0 ? (
        <EmptyState icon={MessageSquareWarning} title={t('cmpl_empty')} />
      ) : (
        <ul className="flex max-w-3xl flex-col gap-3" aria-label={t('cmpl_title')}>
          {[...waiting, ...rest].map((complaint) => (
            <li key={complaint.id}>
              <ComplaintItem complaint={complaint} canAnswer={canAnswer} />
            </li>
          ))}
        </ul>
      )}
    </>
  );
}

function ComplaintItem({ complaint, canAnswer }: { complaint: StoreComplaint; canAnswer: boolean }) {
  const { t, language } = useI18n();
  const type = TYPES[complaint.type];
  const status = STATUSES[complaint.status];
  const about = [complaint.order ? formatOrderCode(complaint.order) : null, complaint.user?.name, formatDateTime(complaint.created_at, language)].filter(Boolean).join(' · ');
  return (
    <Card className="flex flex-col gap-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <h2 className="text-headline font-bold text-fg">{type ? t(type) : complaint.type}</h2>
          <p className="text-footnote text-fg-muted">{about}</p>
        </div>
        <span className={complaint.status === 'pending' ? 'rounded-full bg-warning-soft px-2.5 py-1 text-caption font-bold text-warning-soft-fg' : 'rounded-full bg-surface-2 px-2.5 py-1 text-caption font-bold text-fg-muted'}>
          {status ? t(status) : complaint.status}
        </span>
      </div>
      <p className="whitespace-pre-line break-words text-body text-fg">{complaint.description}</p>
      {complaint.reply && <Words title={t('cmpl_yourReply')} text={complaint.reply} />}
      {complaint.resolution_comment && <Words title={t('cmpl_resolution')} text={complaint.resolution_comment} />}
      {complaint.status === 'pending' && canAnswer && <AnswerForm id={complaint.id} />}
    </Card>
  );
}

function Words({ title, text }: { title: string; text: string }) {
  return (
    <div className="rounded-control bg-surface-2 px-3 py-2">
      <p className="text-caption font-bold text-fg-muted">{title}</p>
      <p className="whitespace-pre-line break-words text-body text-fg">{text}</p>
    </div>
  );
}

function AnswerForm({ id }: { id: number }) {
  const { t } = useI18n();
  const answer = useAnswerComplaint(id);
  const [text, setText] = useState('');
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (text.trim() !== '' && !answer.isPending) answer.mutate(text.trim());
  };
  return (
    <form onSubmit={submit} className="flex flex-col gap-2 border-t border-line pt-3">
      <Field label={t('cmpl_reply')} hint={t('cmpl_replyHint')} error={answer.isError ? getApiErrorMessage(answer.error) || t('networkError') : undefined}>
        {(control) => <textarea {...control} rows={3} maxLength={1000} className={fieldClass} value={text} onChange={(event) => setText(event.target.value)} />}
      </Field>
      <Button type="submit" icon={Send} className="self-end" loading={answer.isPending} disabled={text.trim() === ''}>
        {t('cmpl_send')}
      </Button>
    </form>
  );
}
