import { useState } from 'react';
import { TriangleAlert } from 'lucide-react';
import { allowedIssueDecisions, dispatchErrorText, isCashIssue, isKnownIssueDecision, issueDecisionText, issueReasonText, useCourierIssues, useResolveCourierIssue, type CourierIssue, type CourierIssueDecision } from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { logApiError } from '../../lib/apiError';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import { Button, Card, Dialog, Field, fieldClass, InlineError, Section } from '../ui';
import { CASH_TEXT } from './cashWords';

const NOTE_MAX = 255;

// Phase 7 (K2): what happened with a courier's cash that a person has to decide about (over the limit, cash that nobody
// settled, food called lost and then delivered). The other issues are on the panel's page, as in wave K1.
export function CashIssues({ permissions, refetchInterval }: { permissions: readonly string[]; refetchInterval: number }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const may = permissions.includes('orders.cancel');
  const issues = useCourierIssues(false, { enabled: may, refetchInterval });
  const [chosen, setChosen] = useState<{ issue: CourierIssue; decision: CourierIssueDecision } | null>(null);
  const [done, setDone] = useState('');
  if (!may) return null;
  if (!issues.data) {
    if (!issues.isError) return null;
    return <InlineError title={tx('loadError')} message={dispatchErrorText(issues.error, language)} retrying={issues.isFetching} onRetry={() => void issues.refetch()} />;
  }
  const shown = issues.data.pages.flatMap((page) => page.issues).filter(isCashIssue);
  return (
    <>
      <p role="status" className={done ? 'text-footnote font-bold text-success-soft-fg' : 'sr-only'}>
        {done}
      </p>
      {(shown.length > 0 || issues.hasNextPage) && (
        <Section title={tx('issues')}>
          <ul className="flex flex-col gap-3">
            {shown.map((issue) => {
              const { title, text } = issueReasonText(issue.reason, language);
              // A decision only a newer server knows is not offered: nobody here could say what it does to the money
              const unknown = issue.decisions.find((decision) => !isKnownIssueDecision(decision));
              return (
                <li key={issue.uuid}>
                  <Card className="flex flex-col gap-2">
                    <p className="flex items-start gap-2 text-body font-bold text-fg">
                      <TriangleAlert aria-hidden="true" className="mt-1 size-4 shrink-0 text-warning-soft-fg" />
                      <span className="min-w-0 break-words">{title}</span>
                    </p>
                    <p className="text-footnote text-fg-muted">{[issue.order_code, issue.courier?.name].filter(Boolean).join(' · ')}</p>
                    <p className="text-footnote text-fg">{text}</p>
                    {allowedIssueDecisions(issue, permissions, true).filter(isKnownIssueDecision).map((decision) => (
                      <Button
                        key={decision}
                        variant="secondary"
                        fullWidth
                        onClick={() => {
                          hapticFeedback('light');
                          setDone('');
                          setChosen({ issue, decision });
                        }}
                      >
                        {issueDecisionText(decision, language, issue.reason).label}
                      </Button>
                    ))}
                    {unknown && <p className="text-footnote text-fg-muted">{issueDecisionText(unknown, language).text}</p>}
                  </Card>
                </li>
              );
            })}
          </ul>
          {issues.hasNextPage && (
            <Button variant="secondary" fullWidth className="mt-3" loading={issues.isFetchingNextPage} onClick={() => void issues.fetchNextPage()}>
              {tx('more')}
            </Button>
          )}
        </Section>
      )}
      {chosen && (
        <IssueDialog
          {...chosen}
          onClose={() => setChosen(null)}
          onDone={() => {
            setChosen(null);
            setDone(tx('issueDone'));
          }}
        />
      )}
    </>
  );
}

function IssueDialog({ issue, decision, onClose, onDone }: { issue: CourierIssue; decision: CourierIssueDecision; onClose: () => void; onDone: () => void }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const resolve = useResolveCourierIssue();
  const [note, setNote] = useState('');
  const words = issueDecisionText(decision, language, issue.reason);
  const send = () => {
    hapticFeedback('medium');
    resolve.mutate(
      { issue, decision, ...(note.trim() ? { note: note.trim() } : {}) },
      {
        onSuccess: () => {
          notificationOccurred('success');
          onDone();
        },
        onError: (error) => {
          logApiError('Failed to resolve a courier issue:', error);
          notificationOccurred('error');
        },
      },
    );
  };
  return (
    <Dialog
      open
      hideClose
      role="alertdialog"
      busy={resolve.isPending}
      title={words.label}
      description={[issue.order_code, issue.courier?.name].filter(Boolean).join(' · ')}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" disabled={resolve.isPending} onClick={onClose}>
            {tx('back')}
          </Button>
          <Button loading={resolve.isPending} onClick={send}>
            {tx('yes')}
          </Button>
        </>
      }
    >
      <p className="text-body text-fg">{words.text}</p>
      <Field label={tx('noteOptional')}>{(control) => <textarea {...control} rows={2} maxLength={NOTE_MAX} className={`${fieldClass} text-body`} value={note} onChange={(event) => setNote(event.target.value)} />}</Field>
      {resolve.error && (
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
          {dispatchErrorText(resolve.error, language)}
        </p>
      )}
    </Dialog>
  );
}
