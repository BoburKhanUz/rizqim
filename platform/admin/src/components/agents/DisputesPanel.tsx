'use client';

import { useState, type FormEvent } from 'react';
import { ChevronRight, MessageSquareText } from 'lucide-react';
import { Button, Card, Dialog, EmptyState, Field, fieldClass, FormError, Pill, Section } from '@rizqim/ui';
import { useAnswerDispute, type AgentDispute, type useAgentDisputes } from '@/lib/api/agents';
import { errorText, fieldError } from '@/lib/errors';
import { dayMonth, monthName, when } from '@/lib/format';
import { LoadState } from '../delivery/LoadState';
import { Row } from '../finance/ReasonDialog';
import { useT } from '../I18nProvider';
import { signed } from './agentsModel';
import { CorrectionDialog } from './CorrectionDialog';

function DisputeState({ dispute }: { dispute: AgentDispute }) {
  const t = useT();
  if (dispute.state === 'answered') return <Pill tone="neutral">{t('agents_dispute_answered')}</Pill>;
  return dispute.late ? <Pill tone="danger">{t('agents_dispute_late')}</Pill> : <Pill tone="warning">{t('agents_dispute_open')}</Pill>;
}

// E'tirozlar: what the agents say is wrong in their pay, the open ones first. Each is answered once; a sum is put right by a correction
export function DisputesPanel({ disputes, canManage, canPay, onDone }: { disputes: ReturnType<typeof useAgentDisputes>; canManage: boolean; canPay: boolean; onDone: (message: string) => void }) {
  const t = useT();
  const [open, setOpen] = useState<string | null>(null);
  const rows = disputes.data?.pages.flatMap((page) => page.disputes) ?? [];
  const shown = rows.find((row) => row.uuid === open);
  return (
    <Section title={t('agents_disputes')}>
      {!disputes.data ? (
        <LoadState query={disputes} />
      ) : rows.length === 0 ? (
        <EmptyState icon={MessageSquareText} title={t('agents_disputesEmpty')} text={t('agents_disputesEmptyText')} />
      ) : (
        <Card padded={false} className="overflow-hidden">
          <ul aria-label={t('agents_disputes')} className="divide-y divide-line">
            {rows.map((row) => (
              <li key={row.uuid}>
                <button type="button" onClick={() => setOpen(row.uuid)} className="flex min-h-14 w-full items-center gap-3 px-4 py-3 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand">
                  <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="text-body font-bold text-fg [overflow-wrap:anywhere]">{row.agent.name}</span>
                    <span className="text-footnote text-fg [overflow-wrap:anywhere]">{[row.kind_label, row.place?.name].filter(Boolean).join(', ')}</span>
                    <span className="text-footnote text-fg-muted">{t('agents_disputeMonth', { month: monthName(row.month) })}</span>
                  </span>
                  <DisputeState dispute={row} />
                  <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
                </button>
              </li>
            ))}
          </ul>
        </Card>
      )}
      {disputes.hasNextPage && (
        <Button variant="secondary" loading={disputes.isFetchingNextPage} onClick={() => void disputes.fetchNextPage()}>
          {t('agents_listMore')}
        </Button>
      )}
      {shown && (
        <DisputeDialog
          key={shown.uuid}
          dispute={shown}
          canManage={canManage}
          canPay={canPay}
          onClose={() => setOpen(null)}
          onDone={(message) => {
            setOpen(null);
            onDone(message);
          }}
        />
      )}
    </Section>
  );
}

function DisputeDialog({ dispute, canManage, canPay, onClose, onDone }: { dispute: AgentDispute; canManage: boolean; canPay: boolean; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const send = useAnswerDispute(dispute.uuid);
  const [answer, setAnswer] = useState('');
  const [correcting, setCorrecting] = useState(false);
  const problem = fieldError(send.error, 'answer');
  const waits = dispute.state === 'open';
  // The answer is still to be given: back to it, with the sum among its lines
  if (correcting) return <CorrectionDialog agent={dispute.agent} dispute={dispute} onClose={() => setCorrecting(false)} onDone={() => setCorrecting(false)} />;
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!send.isPending && answer.trim().length >= 3) send.mutate({ answer: answer.trim() }, { onSuccess: ({ message }) => onDone(message) });
  };
  return (
    <Dialog open title={dispute.agent.name} description={dispute.kind_label} busy={send.isPending} closeLabel={t('close')} onClose={onClose}>
      <div className="flex flex-col gap-4">
        {dispute.text && <p className="break-words rounded-control bg-surface-2 p-3 text-body text-fg">{dispute.text}</p>}
        <dl className="divide-y divide-line">
          {dispute.place && <Row label={t('agents_correctPlace')} value={dispute.place.name} />}
          <Row label={t('agents_month')} value={monthName(dispute.month)} />
          <Row label={t('agents_disputeSent')} value={when(dispute.created_at)} />
          {waits && dispute.due_on && <Row label={t('agents_disputeDue')} value={dispute.late ? <span className="font-bold text-danger-soft-fg">{`${dayMonth(dispute.due_on)}, ${t('agents_dispute_late').toLowerCase()}`}</span> : dayMonth(dispute.due_on)} />}
          {dispute.corrected !== null && <Row label={t('agents_disputeCorrected')} value={signed(dispute.corrected)} strong />}
          {!waits && <Row label={t('agents_disputeBy')} value={`${dispute.answered_by?.name ?? '—'}, ${when(dispute.answered_at)}`} />}
        </dl>
        {!waits && dispute.answer && <p className="break-words text-body text-fg">{dispute.answer}</p>}
        {waits && canManage && (
          <form onSubmit={submit} className="flex flex-col gap-4">
            <Field label={t('agents_disputeAnswer')} hint={t('agents_disputeAnswerHint')} error={problem}>
              {(control) => <textarea {...control} required minLength={3} maxLength={1000} rows={3} className={fieldClass} value={answer} onChange={(event) => setAnswer(event.target.value)} />}
            </Field>
            <FormError message={send.error && !problem ? errorText(send.error, t) : null} />
            <div className="flex gap-2 [&>*]:flex-1">
              {canPay && (
                <Button variant="secondary" disabled={send.isPending} onClick={() => setCorrecting(true)}>
                  {t('agents_correct')}
                </Button>
              )}
              <Button type="submit" loading={send.isPending} disabled={answer.trim().length < 3}>
                {t('agents_disputeSend')}
              </Button>
            </div>
          </form>
        )}
      </div>
    </Dialog>
  );
}
