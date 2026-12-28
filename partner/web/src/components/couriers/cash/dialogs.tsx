'use client';

import { useState, type ReactNode } from 'react';
import { Button, Dialog, Field, fieldClass } from '@rizqim/ui';
import { useDispatchSettings, type StaffApi } from '@rizqim/staff';
import type { MessageKey } from '@/i18n';
import { useI18n } from '../../I18nProvider';
import { NumberField } from '../../management/fields';
import { chargeCourier, findOrderUuid, markNonCash, payOutCash, receiveCash, setCourierLimit, writeOffShortage, type CashAccount, type CashEntry } from './api';
import { isUnanswered, useConfirmed } from './hooks';
import { addMoney, cashMoney, moneyToType, signOf, typedMoney } from './money';
import { balanceText, cashErrorText, limitText } from './words';

const NOTE_MAX = 255;

// The frame of every money question: what happens, the fields, the refusal where the press was
function MoneyDialog({ title, text, confirm, danger, pending, error, onConfirm, onClose, children }: { title: string; text: string; confirm: string; danger?: boolean; pending: boolean; error: string | null; onConfirm: () => void; onClose: () => void; children: ReactNode }) {
  const { t } = useI18n();
  return (
    <Dialog
      open
      variant="center"
      role="alertdialog"
      busy={pending}
      title={title}
      description={text}
      closeLabel={t('cour_dec_close')}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" disabled={pending} onClick={onClose}>
            {t('cour_dec_back')}
          </Button>
          <Button variant={danger ? 'danger' : 'primary'} loading={pending} onClick={onConfirm}>
            {confirm}
          </Button>
        </>
      }
    >
      {children}
      {error && (
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
          {error}
        </p>
      )}
    </Dialog>
  );
}

function NoteField({ label, value, error, disabled, onChange }: { label: string; value: string; error?: string; disabled?: boolean; onChange: (value: string) => void }) {
  return (
    <Field label={label} error={error}>
      {(control) => <textarea {...control} rows={2} maxLength={NOTE_MAX} disabled={disabled} className={`${fieldClass} text-body`} value={value} onChange={(event) => onChange(event.target.value)} />}
    </Field>
  );
}

// An order is typed or shown by its code, the server wants its uuid
class OrderMissing extends Error {}
async function orderUuidOf(api: StaffApi, code: string): Promise<string> {
  const uuid = await findOrderUuid(api, code);
  if (uuid === null) throw new OrderMissing();
  return uuid;
}

// --- Take, pay back, write off, charge --------------------------------------------------------------------------------

export type AmountAction = 'receive' | 'payout' | 'shortage' | 'charge';

interface Confirmed {
  amount: string;
  text: string;
  // charge only: the code of the order it is about, '' for none
  order: string;
}
interface Action {
  // The largest sum possible as last read; null: no bound of its own
  max: (account: CashAccount) => string | null;
  // What the amount does to the balance (above zero: the courier's debt)
  times: 1 | -1;
  send: (api: StaffApi, courierId: number, input: Confirmed, key: string) => Promise<{ balance: string }>;
  done: MessageKey;
  // Nothing changes hands: it is the store's decision, with a reason
  decision: boolean;
}
const ACTIONS: Record<AmountAction, Action> = {
  receive: { max: (account) => account.max_receivable, times: -1, send: (api, id, { amount, text }, key) => receiveCash(api, id, amount, text, key), done: 'cour_cash_received', decision: false },
  payout: { max: (account) => account.max_payout, times: 1, send: (api, id, { amount, text }, key) => payOutCash(api, id, amount, text, key), done: 'cour_cash_paidOut', decision: false },
  shortage: { max: (account) => account.balance, times: -1, send: (api, id, { amount, text }, key) => writeOffShortage(api, id, amount, text, key), done: 'cour_cash_writtenOff', decision: true },
  charge: {
    max: () => null,
    times: 1,
    send: async (api, id, { amount, text, order }, key) => chargeCourier(api, id, { amount, reason: text, orderUuid: order === '' ? null : await orderUuidOf(api, order) }, key),
    done: 'cour_cash_charged',
    decision: true,
  },
};

export function AmountDialog({ action, account, onClose, onDone }: { action: AmountAction; account: CashAccount; onClose: () => void; onDone: (message: string) => void }) {
  const { t, language } = useI18n();
  const { max, times, send, done, decision } = ACTIONS[action];
  const { id, name } = account.courier;
  const most = max(account);
  // What the balance was: the same amount confirmed again on another one is another booking, with another key
  const seen = [id, account.balance, account.held, most, account.last_received_at];
  const money = useConfirmed(action, seen, (api, input: Confirmed, key) => send(api, id, input, key));
  // Money that changes hands is mostly all of it; how much a decision is about the person says themselves
  const [typed, setTyped] = useState(decision || most === null ? '' : moneyToType(most));
  const [text, setText] = useState('');
  const [order, setOrder] = useState('');
  const [checked, setChecked] = useState(false);
  const amount = typedMoney(typed);
  const good = amount !== null && signOf(amount) > 0;
  // Nobody knows whether it was booked: only the very same thing may be sent again, a changed amount would be a second booking
  const missing = money.error instanceof OrderMissing;
  const unanswered = money.error !== null && !missing && isUnanswered(money.error);

  const submit = () => {
    setChecked(true);
    if (!good || (decision && text.trim() === '')) return;
    money.confirm({ amount, text: text.trim(), order: order.trim().replace(/^#/, '').toUpperCase() }, (answer) => onDone(t(done, { name, amount: cashMoney(amount, language), balance: balanceText(answer.balance, t, language) })));
  };

  return (
    <MoneyDialog
      title={t(`cour_cash_${action}Title`, { name })}
      text={t(`cour_cash_${action}Text`)}
      confirm={t(`cour_cash_${action}Confirm`)}
      danger={decision}
      pending={money.pending}
      error={money.error && (missing ? t('cour_cash_orderMissing') : unanswered ? t('cour_cash_again') : cashErrorText(money.error, t, language))}
      onConfirm={submit}
      onClose={onClose}
    >
      <NumberField
        label={t(`cour_cash_${action}Amount`)}
        value={typed}
        suffix={t('cour_set_moneyUnit')}
        disabled={unanswered || money.pending}
        hint={most === null ? undefined : t('cour_cash_upTo', { amount: cashMoney(most, language) })}
        error={checked && !good ? t('cour_cash_amountWrong') : undefined}
        onChange={setTyped}
      />
      <NoteField
        label={t(decision ? 'cour_cash_reason' : 'cour_cash_note')}
        value={text}
        disabled={unanswered || money.pending}
        error={decision && checked && text.trim() === '' ? t('cour_cash_reasonMissing') : undefined}
        onChange={setText}
      />
      {action === 'charge' && (
        <Field label={t('cour_cash_chargeOrder')} hint={t('cour_cash_chargeOrderHint')}>
          {(control) => <input {...control} type="text" autoComplete="off" maxLength={20} disabled={unanswered || money.pending} className={fieldClass} value={order} onChange={(event) => setOrder(event.target.value)} />}
        </Field>
      )}
      {good && <p className="text-footnote text-fg">{t('cour_cash_after', { balance: balanceText(addMoney(account.balance, amount, times), t, language) })}</p>}
    </MoneyDialog>
  );
}

// --- A cash order that was paid by transfer ---------------------------------------------------------------------------

export function NonCashDialog({ account, entry, onClose, onDone }: { account: CashAccount; entry: CashEntry & { order_code: string }; onClose: () => void; onDone: (message: string) => void }) {
  const { t, language } = useI18n();
  const { id, name } = account.courier;
  const code = entry.order_code;
  // Relative to the entry itself: an order's cash is taken off once
  const money = useConfirmed('non-cash', [id, entry.uuid], async (api, note: string, key) => markNonCash(api, id, await orderUuidOf(api, code), note, key));
  const [note, setNote] = useState('');
  const [checked, setChecked] = useState(false);
  const missing = money.error instanceof OrderMissing;
  const unanswered = money.error !== null && !missing && isUnanswered(money.error);

  return (
    <MoneyDialog
      title={t('cour_cash_nonCashTitle', { code })}
      text={t('cour_cash_nonCashText', { amount: cashMoney(entry.amount, language) })}
      confirm={t('cour_cash_nonCashConfirm')}
      pending={money.pending}
      error={money.error && (missing ? t('cour_cash_orderMissing') : unanswered ? t('cour_cash_again') : cashErrorText(money.error, t, language))}
      onConfirm={() => {
        setChecked(true);
        if (note.trim() !== '') money.confirm(note.trim(), (answer) => onDone(t('cour_cash_nonCashDone', { name, code, balance: balanceText(answer.balance, t, language) })));
      }}
      onClose={onClose}
    >
      <NoteField label={t('cour_cash_nonCashNote')} value={note} disabled={unanswered || money.pending} error={checked && note.trim() === '' ? t('cour_cash_reasonMissing') : undefined} onChange={setNote} />
    </MoneyDialog>
  );
}

// --- The limit of one courier ---------------------------------------------------------------------------------------

export function LimitDialog({ account, onClose, onDone }: { account: CashAccount; onClose: () => void; onDone: (message: string) => void }) {
  const { t, language } = useI18n();
  const { id, name } = account.courier;
  const store = useDispatchSettings().data?.cash_limit ?? (account.limit_own ? null : account.limit);
  const save = useConfirmed('limit', [id, account.limit, account.limit_own], (api, limit: string | null, key) => setCourierLimit(api, id, limit, key));
  const [ownLimit, setOwnLimit] = useState(account.limit_own);
  const [typed, setTyped] = useState(moneyToType(account.limit));
  const [checked, setChecked] = useState(false);
  const limit = typedMoney(typed);

  return (
    <MoneyDialog
      title={t('cour_cash_limitTitle', { name })}
      text={t('cour_cash_limitText')}
      confirm={t('mgmt_save')}
      pending={save.pending}
      error={save.error && cashErrorText(save.error, t, language)}
      onConfirm={() => {
        setChecked(true);
        if (ownLimit && limit === null) return;
        save.confirm(ownLimit ? limit : null, () => onDone(t('cour_cash_limitSaved', { name })));
      }}
      onClose={onClose}
    >
      <fieldset className="flex flex-col gap-1">
        <legend className="sr-only">{t('cour_cash_limitLabel')}</legend>
        {[false, true].map((value) => (
          <label key={String(value)} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-control py-2">
            <input type="radio" name="cash_limit_own" checked={ownLimit === value} onChange={() => setOwnLimit(value)} className="mt-0.5 size-5 shrink-0 accent-[var(--rz-brand)]" />
            <span className="flex min-w-0 flex-col">
              <span className="text-body text-fg">{t(value ? 'cour_cash_limitOwnChoice' : 'cour_cash_limitStore')}</span>
              {!value && store !== null && <span className="text-footnote text-fg-muted">{limitText(store, t, language)}</span>}
            </span>
          </label>
        ))}
      </fieldset>
      {ownLimit && (
        <NumberField
          label={t('cour_cash_limitAmount')}
          value={typed}
          suffix={t('cour_set_moneyUnit')}
          hint={t('cour_cash_limitHint')}
          error={checked && limit === null ? t('cour_cash_amountWrong') : undefined}
          onChange={setTyped}
        />
      )}
    </MoneyDialog>
  );
}
