'use client';

import { useState } from 'react';
import { CircleCheck } from 'lucide-react';
import { Button, Card, CardSkeletons, cx, Dialog, EmptyState, Field, fieldClass, formatDateTime, InlineError } from '@rizqim/ui';
import { dispatchErrorText, issueReasonText, useCourierIssues, useResolveCourierIssue, type CourierIssue, type CourierIssueDecision } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { useLiveOrders } from '../shell/LiveOrders';
import { courierErrorText, decisionsFor, decisionWords } from './cash/words';
import { Part, StaleNote } from './parts';

// What a courier's phone reported that did not fit the order: a person decides, once. The oldest open one first.
export function IssuesPanel({ manageCash, onDone }: { manageCash: boolean; onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const { courierPollInterval } = useLiveOrders();
  const [resolved, setResolved] = useState(false);
  const [asking, setAsking] = useState<{ issue: CourierIssue; decision: CourierIssueDecision } | null>(null);
  const list = useCourierIssues(resolved, { refetchInterval: courierPollInterval });
  const issues = list.data?.pages.flatMap((page) => page.issues) ?? [];
  const codeOf = (issue: CourierIssue) => issue.order_code || t('cour_iss_noOrder');

  return (
    <Part
      title={t('cour_tab_issues')}
      action={
        <div role="group" aria-label={t('cour_iss_view')} className="flex flex-wrap gap-1 rounded-control border border-line bg-surface p-1">
          {[false, true].map((value) => (
            <button
              key={String(value)}
              type="button"
              aria-pressed={resolved === value}
              onClick={() => setResolved(value)}
              className={cx('min-h-11 rounded-control px-4 text-body font-bold focus-visible:outline-2 focus-visible:outline-brand', resolved === value ? 'bg-brand-soft text-brand-soft-fg' : 'text-fg-muted hover:bg-surface-2')}
            >
              {value ? t('cour_iss_resolved') : t('cour_iss_open')}
            </button>
          ))}
        </div>
      }
    >
      <StaleNote show={list.isError && list.data !== undefined} />
      {list.isError && !list.data ? (
        <InlineError title={t('loadErrorTitle')} message={dispatchErrorText(list.error, language)} retryLabel={t('retry')} retrying={list.isFetching} onRetry={() => void list.refetch()} />
      ) : !list.data ? (
        <CardSkeletons count={2} lines={3} label={t('loading')} />
      ) : issues.length === 0 ? (
        <Card>
          <EmptyState icon={CircleCheck} title={resolved ? t('cour_iss_emptyResolved') : t('cour_iss_empty')} text={resolved ? undefined : t('cour_iss_emptyText')} className="py-8" />
        </Card>
      ) : (
        <ul aria-label={resolved ? t('cour_iss_resolved') : t('cour_iss_open')} className="flex flex-col gap-3">
          {issues.map((issue) => {
            const words = issueReasonText(issue.reason, language);
            const offered = decisionsFor(issue, manageCash);
            return (
              <li key={issue.uuid}>
                <Card className="flex flex-col gap-2">
                  <h3 className="text-body font-bold text-fg">{words.title}</h3>
                  <p className="text-footnote text-fg">{issue.order_code ? t('cour_iss_order', { code: issue.order_code }) : t('cour_iss_noOrder')}</p>
                  <p className="text-footnote text-fg-muted">{t('cour_iss_who', { courier: issue.courier.name, time: formatDateTime(issue.created_at, language) })}</p>
                  {issue.resolved_at === null ? (
                    <>
                      <p className="text-footnote text-fg">{words.text}</p>
                      {offered.notTheirs && <p className="text-footnote text-fg-muted">{t('cour_iss_cashNotYours')}</p>}
                      {offered.unknown && <p className="text-footnote text-fg-muted">{t('cour_iss_otherDecisions')}</p>}
                      <div role="group" aria-label={t('cour_iss_actions', { code: codeOf(issue) })} className="flex flex-wrap gap-2 empty:hidden">
                        {offered.decisions.map((decision, index) => (
                          <Button
                            key={decision}
                            variant={index === 0 ? 'primary' : 'secondary'}
                            onClick={() => {
                              onDone(null);
                              setAsking({ issue, decision });
                            }}
                          >
                            {decisionWords(decision, language, issue.reason)?.label}
                          </Button>
                        ))}
                      </div>
                    </>
                  ) : (
                    <p className="text-footnote text-fg">
                      {t('cour_iss_by', { decision: issue.decision ? (decisionWords(issue.decision, language, issue.reason)?.label ?? t('cour_iss_otherDecision')) : '—', name: issue.resolved_by?.name ?? '—', time: formatDateTime(issue.resolved_at, language) })}
                      {issue.note && <span className="block text-fg-muted">{issue.note}</span>}
                    </p>
                  )}
                </Card>
              </li>
            );
          })}
        </ul>
      )}
      {list.hasNextPage && (
        <Button variant="secondary" className="self-start" loading={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
          {t('cour_del_more')}
        </Button>
      )}
      {asking && (
        <IssueDialog
          {...asking}
          code={codeOf(asking.issue)}
          onClose={() => setAsking(null)}
          onDone={() => {
            onDone(t('cour_iss_done', { code: codeOf(asking.issue) }));
            setAsking(null);
          }}
        />
      )}
    </Part>
  );
}

function IssueDialog({ issue, decision, code, onClose, onDone }: { issue: CourierIssue; decision: CourierIssueDecision; code: string; onClose: () => void; onDone: () => void }) {
  const { t, language } = useI18n();
  const resolve = useResolveCourierIssue();
  const [note, setNote] = useState('');
  // Only a decision with words is offered (decisionsFor)
  const words = decisionWords(decision, language, issue.reason) ?? { label: t('cour_iss_otherDecision'), text: '' };
  return (
    <Dialog
      open
      variant="center"
      role="alertdialog"
      busy={resolve.isPending}
      title={t('cour_iss_title', { code, decision: words.label })}
      description={words.text}
      closeLabel={t('cour_dec_close')}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" disabled={resolve.isPending} onClick={onClose}>
            {t('cour_dec_back')}
          </Button>
          <Button loading={resolve.isPending} onClick={() => resolve.mutate({ issue, decision, note: note.trim() || undefined }, { onSuccess: onDone })}>
            {words.label}
          </Button>
        </>
      }
    >
      <Field label={t('cour_dec_note')}>{(control) => <textarea {...control} rows={2} maxLength={255} className={`${fieldClass} text-body`} value={note} onChange={(event) => setNote(event.target.value)} />}</Field>
      {resolve.error && (
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
          {courierErrorText(resolve.error, t, language)}
        </p>
      )}
    </Dialog>
  );
}
