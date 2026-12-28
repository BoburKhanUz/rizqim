import { useState } from 'react';
import { cashAmountText, cashMoney, cashMoveWords, cashText, dispatchErrorText, dispatchText, isUnansweredDecision, isWholeEnough, parseCashInput, useCashMove, wholeSom, wholeSomText, type CashMove, type CashMoveAnswer, type CashMoveKind } from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { logApiError } from '../../lib/apiError';
import { toAmount } from '../../lib/money';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import { Button, Dialog, Field, fieldClass } from '../ui';
import { CASH_TEXT } from './cashWords';

const REASON_MIN = 3;
const NOTE_MAX = 255;
const EXCEEDS = { receive: 'errExceedsDue', payout: 'errExceedsCredit', shortage: 'errExceedsBalance' } as const;

// `move`: what was written; `earlier`: not what this dialog was asked for, but the unanswered movement it had to settle first
export interface WrittenMove extends CashMoveAnswer {
  move: CashMove;
  earlier: boolean;
}

interface CashMoveDialogProps {
  kind: CashMoveKind;
  courier: { id: number; name: string };
  // The most the server would take now; undefined: not known here, the server says
  max?: string;
  // The courier's balance, where it is known: a decision may close it to the tiyin
  balance?: string;
  // Offered beside the field; the person counts all the same
  offer?: string;
  // Offered in the field: what a refused pickup asked for
  suggested?: string;
  // `non_cash` is about an order's whole cash; `charge` may be about an order
  order?: { uuid: string; code: string; total: string };
  onClose: () => void;
  onDone: (answer: WrittenMove) => void;
}

const plain = (amount: string) => amount.replace(/\.00$/, '');
const noteOf = (move: CashMove | null) => (move === null ? '' : 'reason' in move ? move.reason : (move.note ?? ''));

// One movement of a courier's cash in two steps: count and write it, then answer "did you take N from X?". A movement whose
// answer was lost is shown as it was, also after a reload, and only it can be sent again: the server writes it once (useCashMove).
export function CashMoveDialog({ kind, courier, max, balance, offer, suggested, order, onClose, onDone }: CashMoveDialogProps) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const move = useCashMove(courier.id, kind, order?.uuid);
  const [amount, setAmount] = useState(() => (suggested === undefined ? '' : plain(wholeSom(suggested))));
  const [note, setNote] = useState('');
  const [wanted, setWanted] = useState<CashMove | null>(null);
  // Nobody knows whether `lost` was written: it is asked about before anything else
  const lost = move.lost !== null;
  const asked = move.lost ?? wanted;
  const [problem, setProblem] = useState<{ amount?: string; note?: string }>({});

  const words = cashMoveWords(kind, language);
  const money = (value: string) => cashMoney(value, language);
  const all = offer === undefined || kind === 'shortage' ? offer : wholeSom(offer);
  const noteNeeded = kind === 'shortage' || kind === 'charge' || kind === 'non_cash';

  const check = () => {
    const text = note.trim();
    const found: typeof problem = {};
    const value = kind === 'non_cash' ? null : parseCashInput(amount);
    if (kind !== 'non_cash') {
      if (value === null) found.amount = tx('badAmount');
      else if (!isWholeEnough(kind, value, balance)) found.amount = wholeSomText(kind, balance, language);
      else if (max !== undefined && kind !== 'charge' && toAmount(value) > toAmount(max)) found.amount = dispatchText(EXCEEDS[kind], language, { amount: money(max) });
    }
    if (noteNeeded && text.length < REASON_MIN) found.note = tx('reasonShort');
    setProblem(found);
    if (found.amount || found.note) return;
    hapticFeedback('light');
    move.reset();
    if (kind === 'non_cash') setWanted({ kind, orderUuid: order!.uuid, note: text });
    else if (kind === 'shortage') setWanted({ kind, amount: value!, reason: text });
    else if (kind === 'charge') setWanted({ kind, amount: value!, reason: text, ...(order ? { orderUuid: order.uuid } : {}) });
    else setWanted({ kind, amount: value!, ...(text ? { note: text } : {}) });
  };

  const send = () => {
    if (!asked) return;
    hapticFeedback('medium');
    move.mutate(asked, {
      onSuccess: (answer) => {
        notificationOccurred('success');
        onDone({ ...answer, earlier: wanted === null || ('amount' in answer.move && 'amount' in wanted && answer.move.amount !== wanted.amount) });
      },
      onError: (error) => {
        logApiError("Failed to write a courier's cash:", error);
        notificationOccurred('error');
      },
    });
  };

  // Also why an unanswered movement did not go through this time, when the server said so
  const refusal = move.error && !(lost && isUnansweredDecision(move.error)) && (
    <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
      {dispatchErrorText(move.error, language)}
    </p>
  );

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
            <Button variant="secondary" disabled={move.isPending} onClick={() => (lost ? onClose() : setWanted(null))}>
              {tx(lost ? 'close' : 'back')}
            </Button>
            <Button loading={move.isPending} onClick={send}>
              {tx(lost ? 'again' : 'yes')}
            </Button>
          </>
        }
      >
        {noteOf(asked) && <p className="break-words text-footnote text-fg-muted">{noteOf(asked)}</p>}
        {lost && !move.isPending && (
          <p role="alert" className="rounded-control bg-warning-soft px-3 py-2 text-footnote font-bold text-warning-soft-fg">
            {cashText('unanswered', language)}
          </p>
        )}
        {refusal}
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
          {all !== undefined && toAmount(all) > 0 && (
            <Button variant="secondary" fullWidth onClick={() => setAmount(plain(all))}>
              {kind === 'receive' ? cashAmountText('toHandOver', all, language) : tx('whole', { amount: money(all) })}
            </Button>
          )}
        </div>
      )}
      <Field label={tx(kind === 'non_cash' ? 'how' : noteNeeded ? 'reason' : 'noteOptional')} hint={kind === 'non_cash' ? tx('howHint') : undefined} error={problem.note}>
        {(control) => <textarea {...control} rows={2} maxLength={NOTE_MAX} className={`${fieldClass} text-body`} value={note} onChange={(event) => setNote(event.target.value)} />}
      </Field>
      {refusal}
    </Dialog>
  );
}
