import { useState } from 'react';
import { cashMoveWords, cashText, dispatchErrorText, dispatchText, isUnansweredDecision, parseCashInput, useCashMove, type CashMove, type CashMoveAnswer, type CashMoveKind } from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { logApiError } from '../../lib/apiError';
import { formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import { Button, Dialog, Field, fieldClass } from '../ui';
import { CASH_TEXT } from './cashWords';

const REASON_MIN = 3;
const NOTE_MAX = 255;
const EXCEEDS = { receive: 'errExceedsDue', payout: 'errExceedsCredit', shortage: 'errExceedsBalance' } as const;

interface CashMoveDialogProps {
  kind: CashMoveKind;
  courier: { id: number; name: string };
  // The most the server would take now; undefined: not known here, the server says
  max?: string;
  // Offered in the field: what a refused pickup asked for
  suggested?: string;
  // `non_cash` is about an order's whole cash; `charge` may be about an order
  order?: { uuid: string; code: string; total: string };
  onClose: () => void;
  onDone: (answer: CashMoveAnswer) => void;
}

const plain = (amount: string) => amount.replace(/\.00$/, '');
const noteOf = (move: CashMove | null) => (move === null ? '' : 'reason' in move ? move.reason : (move.note ?? ''));

// One movement of a courier's cash in two steps: count and write it, then answer "did you take N from X?". A movement whose
// answer was lost is shown as it was and only it can be sent again: the server writes it once (useCashMove).
export function CashMoveDialog({ kind, courier, max, suggested, order, onClose, onDone }: CashMoveDialogProps) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const move = useCashMove(courier.id);
  const [open] = useState(() => move.unanswered(kind, order?.uuid));
  const [amount, setAmount] = useState(() => plain(open && 'amount' in open ? open.amount : (suggested ?? '')));
  const [note, setNote] = useState(() => noteOf(open));
  const [asked, setAsked] = useState<CashMove | null>(open);
  const [problem, setProblem] = useState<{ amount?: string; note?: string }>({});

  const words = cashMoveWords(kind, language);
  const money = (value: string) => formatMoney(toAmount(value), language);
  const noteNeeded = kind === 'shortage' || kind === 'charge' || kind === 'non_cash';
  // Nobody knows whether it was written
  const lost = move.error ? isUnansweredDecision(move.error) : open !== null && !move.isPending;

  const check = () => {
    const text = note.trim();
    const found: typeof problem = {};
    const value = kind === 'non_cash' ? null : parseCashInput(amount);
    if (kind !== 'non_cash') {
      if (value === null) found.amount = tx('badAmount');
      else if (max !== undefined && kind !== 'charge' && toAmount(value) > toAmount(max)) found.amount = dispatchText(EXCEEDS[kind], language, { amount: money(max) });
    }
    if (noteNeeded && text.length < REASON_MIN) found.note = tx('reasonShort');
    setProblem(found);
    if (found.amount || found.note) return;
    hapticFeedback('light');
    move.reset();
    if (kind === 'non_cash') setAsked({ kind, orderUuid: order!.uuid, note: text });
    else if (kind === 'shortage') setAsked({ kind, amount: value!, reason: text });
    else if (kind === 'charge') setAsked({ kind, amount: value!, reason: text, ...(order ? { orderUuid: order.uuid } : {}) });
    else setAsked({ kind, amount: value!, ...(text ? { note: text } : {}) });
  };

  const send = () => {
    if (!asked) return;
    hapticFeedback('medium');
    move.mutate(asked, {
      onSuccess: (answer) => {
        notificationOccurred('success');
        onDone(answer);
      },
      onError: (error) => {
        logApiError("Failed to write a courier's cash:", error);
        notificationOccurred('error');
      },
    });
  };

  if (asked) {
    return (
      <Dialog
        open
        hideClose
        role="alertdialog"
        busy={move.isPending}
        title={words.ask(asked.kind === 'non_cash' ? (order?.total ?? '0') : asked.amount, courier.name)}
        onClose={onClose}
        footer={
          <>
            <Button variant="secondary" disabled={move.isPending} onClick={() => (lost ? onClose() : setAsked(null))}>
              {tx(lost ? 'close' : 'back')}
            </Button>
            <Button loading={move.isPending} onClick={send}>
              {tx(lost ? 'again' : 'yes')}
            </Button>
          </>
        }
      >
        {noteOf(asked) && <p className="break-words text-footnote text-fg-muted">{noteOf(asked)}</p>}
        {lost ? (
          <p role="alert" className="rounded-control bg-warning-soft px-3 py-2 text-footnote font-bold text-warning-soft-fg">
            {cashText('unanswered', language)}
          </p>
        ) : (
          move.error && (
            <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
              {dispatchErrorText(move.error, language)}
            </p>
          )
        )}
      </Dialog>
    );
  }

  return (
    <Dialog
      open
      hideClose
      title={`${words.title}: ${order && kind === 'non_cash' ? order.code : courier.name}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            {tx('close')}
          </Button>
          <Button onClick={check}>{tx('next')}</Button>
        </>
      }
    >
      <div className="flex flex-col gap-2 text-footnote text-fg">
        {words.text.map((line) => (
          <p key={line}>{line}</p>
        ))}
      </div>
      {kind === 'non_cash' ? (
        <p className="text-headline font-bold text-fg">{money(order!.total)}</p>
      ) : (
        <div className="flex flex-col gap-2">
          <Field label={tx(kind === 'receive' ? 'counted' : 'amount')} hint={max !== undefined ? tx('atMost', { amount: money(max) }) : undefined} error={problem.amount}>
            {(control) => (
              <input {...control} data-autofocus type="text" inputMode="decimal" autoComplete="off" className={`${fieldClass} text-headline font-bold`} value={amount} onChange={(event) => setAmount(event.target.value)} />
            )}
          </Field>
          {max !== undefined && toAmount(max) > 0 && (
            <Button variant="secondary" fullWidth onClick={() => setAmount(plain(max))}>
              {tx('whole', { amount: money(max) })}
            </Button>
          )}
        </div>
      )}
      <Field label={tx(kind === 'non_cash' ? 'how' : noteNeeded ? 'reason' : 'noteOptional')} hint={kind === 'non_cash' ? tx('howHint') : undefined} error={problem.note}>
        {(control) => <textarea {...control} rows={2} maxLength={NOTE_MAX} className={`${fieldClass} text-body`} value={note} onChange={(event) => setNote(event.target.value)} />}
      </Field>
    </Dialog>
  );
}
