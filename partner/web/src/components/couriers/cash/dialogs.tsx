'use client';

import { useState, type ReactNode } from 'react';
import { Button, Dialog, Field, fieldClass } from '@rizqim/ui';
import { cashMost, cashToHandOver, fetchStaffOrders, isUnansweredDecision, isWholeEnough, setCourierCashLimit, useCashMove, useDispatchSettings, useStaffApi, wholeSom, wholeSomText, type CashMove, type CourierCashAccount, type nonCashEntries, type StaffApi } from '@rizqim/staff';
import type { Language, MessageKey, Translate } from '@/i18n';
import { useI18n } from '../../I18nProvider';
import { hasTiyin, NumberField } from '../../management/fields';
import { useConfirmed } from './hooks';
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

// An order is typed by its code, the server wants its uuid. The search takes the start of a code: only the very order counts.
class OrderMissing extends Error {}
async function orderUuidOf(api: StaffApi, code: string): Promise<string> {
  const { orders } = await fetchStaffOrders(api, { q: code });
  const order = orders.find((one) => one.short_code === code);
  if (!order) throw new OrderMissing();
  return order.uuid;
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
  // Offered in the field: money that changes hands is mostly all of it; how much a decision is about the person says themselves
  offered?: (account: CourierCashAccount) => string;
  // What the amount does to the balance (above zero: the courier's debt)
  times: 1 | -1;
  move: (api: StaffApi, input: Confirmed) => CashMove | Promise<CashMove>;
  done: MessageKey;
  // Nothing changes hands: it is the store's decision, with a reason
  decision: boolean;
}
const ACTIONS: Record<AmountAction, Action> = {
  receive: { offered: (account) => wholeSom(cashToHandOver(account)), times: -1, move: (_, { amount, text }) => ({ kind: 'receive', amount, note: text }), done: 'cour_cash_received', decision: false },
  payout: { offered: (account) => wholeSom(account.max_payout), times: 1, move: (_, { amount, text }) => ({ kind: 'payout', amount, note: text }), done: 'cour_cash_paidOut', decision: false },
  shortage: { times: -1, move: (_, { amount, text }) => ({ kind: 'shortage', amount, reason: text }), done: 'cour_cash_writtenOff', decision: true },
  charge: {
    times: 1,
    move: async (api, { amount, text, order }) => ({ kind: 'charge', amount, reason: text, ...(order === '' ? {} : { orderUuid: await orderUuidOf(api, order) }) }),
    done: 'cour_cash_charged',
    decision: true,
  },
};

// What went wrong. A movement nobody knows the outcome of is said first; why it did not go through this time only when the server
// said so.
function moneyError(money: { lost: CashMove | null; error: Error | null; isPending: boolean }, t: Translate, language: Language): string | null {
  const { lost, error } = money;
  if (error instanceof OrderMissing) return t('cour_cash_orderMissing');
  const why = error && !(lost && isUnansweredDecision(error)) ? cashErrorText(error, t, language) : null;
  return lost ? [why, money.isPending ? null : t('cour_cash_again')].filter(Boolean).join(' ') || null : why;
}

// `mayFindOrder`: the person may search the store's orders, so a debt can name one
export function AmountDialog({ action, account, mayFindOrder, onClose, onDone }: { action: AmountAction; account: CourierCashAccount; mayFindOrder: boolean; onClose: () => void; onDone: (message: string) => void }) {
  const { t, language } = useI18n();
  const api = useStaffApi();
  const { offered, times, move, done, decision } = ACTIONS[action];
  const { id, name } = account.courier;
  // The largest sum possible as last read; undefined: no bound of its own
  const most = cashMost(action, account);
  const money = useCashMove(id, action);
  // Nobody knows whether it was booked: only the very same thing may be sent again, a changed amount would be a second booking
  const lost = money.lost !== null && money.lost.kind !== 'non_cash' ? money.lost : null;
  const locked = lost !== null || money.isPending;
  const [typed, setTyped] = useState(() => (offered && signOf(offered(account)) > 0 ? moneyToType(offered(account)) : ''));
  const [text, setText] = useState('');
  const [order, setOrder] = useState('');
  const [checked, setChecked] = useState(false);
  const amount = lost ? lost.amount : typedMoney(typed);
  const written = amount !== null && signOf(amount) > 0;
  // Tills and couriers take whole so'm; an unanswered movement goes again as it was
  const good = written && (lost !== null || isWholeEnough(action, amount, account.balance));

  const submit = () => {
    setChecked(true);
    if (!good || (!lost && decision && text.trim() === '')) return;
    money.mutate(async () => move(api, { amount, text: text.trim(), order: order.trim().replace(/^#/, '').toUpperCase() }), {
      onSuccess: (answer) => onDone(t(done, { name, amount: cashMoney('amount' in answer.move ? answer.move.amount : amount, language), balance: balanceText(answer.balance, t, language) })),
    });
  };

  return (
    <MoneyDialog
      title={t(`cour_cash_${action}Title`, { name })}
      text={t(`cour_cash_${action}Text`)}
      confirm={t(`cour_cash_${action}Confirm`)}
      danger={decision}
      pending={money.isPending}
      error={moneyError(money, t, language)}
      onConfirm={submit}
      onClose={onClose}
    >
      <NumberField
        label={t(`cour_cash_${action}Amount`)}
        value={lost ? moneyToType(lost.amount) : typed}
        suffix={t('cour_set_moneyUnit')}
        disabled={locked}
        hint={most === undefined ? undefined : t('cour_cash_upTo', { amount: cashMoney(most, language) })}
        error={checked && !good ? (written ? wholeSomText(action, account.balance, language) : t('cour_cash_amountWrong')) : undefined}
        onChange={setTyped}
      />
      <NoteField
        label={t(decision ? 'cour_cash_reason' : 'cour_cash_note')}
        value={lost ? (('reason' in lost ? lost.reason : lost.note) ?? '') : text}
        disabled={locked}
        error={!lost && decision && checked && text.trim() === '' ? t('cour_cash_reasonMissing') : undefined}
        onChange={setText}
      />
      {action === 'charge' && mayFindOrder && !(lost && order === '') && (
        <Field label={t('cour_cash_chargeOrder')} hint={t('cour_cash_chargeOrderHint')}>
          {(control) => <input {...control} type="text" autoComplete="off" maxLength={20} disabled={locked} className={fieldClass} value={order} onChange={(event) => setOrder(event.target.value)} />}
        </Field>
      )}
      {good && !lost && <p className="text-footnote text-fg">{t('cour_cash_after', { balance: balanceText(addMoney(account.balance, amount, times), t, language) })}</p>}
    </MoneyDialog>
  );
}

// --- A cash order that was paid by transfer ---------------------------------------------------------------------------

export type NonCashEntry = ReturnType<typeof nonCashEntries>[number];

export function NonCashDialog({ account, entry, onClose, onDone }: { account: CourierCashAccount; entry: NonCashEntry; onClose: () => void; onDone: (message: string) => void }) {
  const { t, language } = useI18n();
  const { id, name } = account.courier;
  const code = entry.order_code;
  const money = useCashMove(id, 'non_cash', entry.order_uuid);
  const lost = money.lost?.kind === 'non_cash' ? money.lost : null;
  const [note, setNote] = useState('');
  const [checked, setChecked] = useState(false);

  return (
    <MoneyDialog
      title={t('cour_cash_nonCashTitle', { code })}
      text={t('cour_cash_nonCashText', { amount: cashMoney(entry.amount, language) })}
      confirm={t('cour_cash_nonCashConfirm')}
      pending={money.isPending}
      error={moneyError(money, t, language)}
      onConfirm={() => {
        setChecked(true);
        if (!lost && note.trim() === '') return;
        money.mutate({ kind: 'non_cash', orderUuid: entry.order_uuid, note: note.trim() }, { onSuccess: (answer) => onDone(t('cour_cash_nonCashDone', { name, code, balance: balanceText(answer.balance, t, language) })) });
      }}
      onClose={onClose}
    >
      <NoteField label={t('cour_cash_nonCashNote')} value={lost ? lost.note : note} disabled={lost !== null || money.isPending} error={!lost && checked && note.trim() === '' ? t('cour_cash_reasonMissing') : undefined} onChange={setNote} />
    </MoneyDialog>
  );
}

// --- The limit of one courier ---------------------------------------------------------------------------------------

export function LimitDialog({ account, onClose, onDone }: { account: CourierCashAccount; onClose: () => void; onDone: (message: string) => void }) {
  const { t, language } = useI18n();
  const { id, name } = account.courier;
  const store = useDispatchSettings().data?.cash_limit ?? (account.limit_own ? null : account.limit);
  const save = useConfirmed('limit', [id, account.limit, account.limit_own], (api, limit: string | null, key) => setCourierCashLimit(api, id, limit, key));
  const [ownLimit, setOwnLimit] = useState(account.limit_own);
  const [typed, setTyped] = useState(moneyToType(account.limit));
  const [checked, setChecked] = useState(false);
  const limit = typedMoney(typed);
  // Their own old limit with tiyin may stay as it is
  const tiyin = limit !== null && hasTiyin(Number(limit), account.limit_own ? account.limit : null);

  return (
    <MoneyDialog
      title={t('cour_cash_limitTitle', { name })}
      text={t('cour_cash_limitText')}
      confirm={t('mgmt_save')}
      pending={save.pending}
      error={save.error && cashErrorText(save.error, t, language)}
      onConfirm={() => {
        setChecked(true);
        if (ownLimit && (limit === null || tiyin)) return;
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
          error={checked && (limit === null || tiyin) ? t(tiyin ? 'mgmt_wholeSom' : 'cour_cash_amountWrong') : undefined}
          onChange={setTyped}
        />
      )}
    </MoneyDialog>
  );
}
