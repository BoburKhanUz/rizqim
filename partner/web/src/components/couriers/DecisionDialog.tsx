'use client';

import { useState } from 'react';
import { Button, Dialog, Field, fieldClass, formatMoney, InlineError, Spinner } from '@rizqim/ui';
import {
  cashLimitRefusal,
  courierNotOffered,
  deliveryChangeTexts,
  DeliveryChangedError,
  deliveryDecisionWords,
  dispatchErrorText,
  dispatchText,
  foodToReturn,
  isStaffApiError,
  moneyOnCancel,
  useDeliveryDecision,
  useLiveCouriers,
  type DeliveryDecision,
  type DeliveryDecisionKind,
  type DeliveryRow,
  type DeliveryState,
} from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { Check } from '../management/fields';
import { useFoodLost, usePickupOverLimit } from './cash/hooks';
import { courierErrorText, limitHandOverText } from './cash/words';

const REASON_MIN = 3;
const NOTE_MAX = 255;

// One decision about one delivery: what will happen, what happens to the customer's money, and what the server needs with it.
// `row` is the delivery as the person saw it when they pressed (its version goes with the decision); when it has changed since,
// nothing is done and the dialog says what is different now. `manageCash` (courier_cash.manage): they may also hand food over to a
// courier who has not paid in for it, and say that food is lost.
export function DecisionDialog({ row, kind, manageCash, onClose, onDone }: { row: DeliveryRow; kind: DeliveryDecisionKind; manageCash: boolean; onClose: () => void; onDone: (state: DeliveryState) => void }) {
  const { t, language } = useI18n();
  const decide = useDeliveryDecision();
  const overLimit = usePickupOverLimit(row);
  const lost = useFoodLost(row);
  const [text, setText] = useState('');
  const [courierId, setCourierId] = useState<number | null>(null);
  const [missing, setMissing] = useState(false);
  const [unpaid, setUnpaid] = useState(false);
  const [isLost, setIsLost] = useState(false);

  const words = deliveryDecisionWords(kind, row, language, { format: (amount) => formatMoney(amount, language), foodOut: foodToReturn(row), money: moneyOnCancel(row) });
  // The courier has to pay in first: asked for only after the server says so, it alone knows the account
  const limit = cashLimitRefusal(decide.error);
  // Food that is on the way already goes over to another courier only within that courier's limit: nothing passes it
  const limited = limit !== null && kind === 'pickup' && !row.flags.handover_pending;
  const { pending, error } = limited && unpaid && overLimit.error ? overLimit : isLost ? lost : { pending: decide.isPending || overLimit.pending, error: decide.error };
  const changed = error instanceof DeliveryChangedError ? error : null;

  // Without the sum: where the courier keeps the delivery fee the server charges less than the order costs
  const lostText = t(row.payment.method === 'cash' && !row.payment.paid ? 'cour_cash_foodLostCash' : 'cour_cash_foodLostPaid');

  const decision = (): DeliveryDecision | null => {
    if (kind === 'reassign') return courierId === null ? null : { kind, courierId };
    if (kind === 'confirm') return text.trim().length < REASON_MIN ? null : { kind, reason: text.trim() };
    if (kind === 'returned') return { kind, ...(text.trim() ? { note: text.trim() } : {}) };
    return { kind };
  };
  const submit = () => {
    const close = (answer: { state: DeliveryState }) => onDone(answer.state);
    if (limited && unpaid) return overLimit.confirm(null, close);
    if (isLost) {
      setMissing(text.trim() === '');
      if (text.trim() !== '') lost.confirm(text.trim(), close);
      return;
    }
    const chosen = decision();
    setMissing(chosen === null);
    if (chosen) decide.mutate({ delivery: row, decision: chosen }, { onSuccess: close });
  };

  if (changed) {
    return (
      <Dialog open variant="center" role="alertdialog" title={row.order_code} closeLabel={t('cour_dec_close')} onClose={onClose} footer={<Button data-autofocus onClick={onClose}>{t('cour_dec_close')}</Button>}>
        <div role="alert" className="flex flex-col gap-1 rounded-control bg-warning-soft px-3 py-2.5 text-footnote text-warning-soft-fg">
          <p className="font-bold">{dispatchText('changedTitle', language)}</p>
          {deliveryChangeTexts(changed.changes, language).map((line) => (
            <p key={line}>{line}</p>
          ))}
        </div>
      </Dialog>
    );
  }

  return (
    <Dialog
      open
      variant="center"
      role="alertdialog"
      busy={pending}
      title={words.title}
      closeLabel={t('cour_dec_close')}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" disabled={pending} onClick={onClose} data-autofocus={kind === 'cancel' ? '' : undefined}>
            {t('cour_dec_back')}
          </Button>
          <Button variant={kind === 'cancel' || isLost ? 'danger' : 'primary'} loading={pending} onClick={submit}>
            {isLost ? t('cour_cash_foodLostConfirm') : limited && unpaid ? t('cour_cash_override') : words.label}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-2 text-body text-fg">
        {(isLost ? [lostText] : words.text).map((line) => (
          <p key={line}>{line}</p>
        ))}
      </div>
      {words.money && (
        <div className="rounded-control bg-info-soft px-3 py-2.5 text-footnote text-info-soft-fg">
          <p className="font-bold">{dispatchText('moneyTitle', language)}</p>
          <p>{words.money}</p>
        </div>
      )}
      {kind === 'returned' && manageCash && row.held && (
        <fieldset className="flex flex-col gap-1">
          <legend className="mb-1 text-footnote font-bold text-fg-muted">{t('cour_cash_foodLegend')}</legend>
          {[false, true].map((value) => (
            <label key={String(value)} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control py-1 text-body text-fg">
              <input
                type="radio"
                name="food"
                checked={isLost === value}
                disabled={pending}
                onChange={() => {
                  setIsLost(value);
                  setMissing(false);
                }}
                className="size-5 shrink-0 accent-[var(--rz-brand)]"
              />
              {t(value ? 'cour_cash_foodLost' : 'cour_cash_foodBack')}
            </label>
          ))}
        </fieldset>
      )}
      {kind === 'reassign' && <CourierChoice except={courierNotOffered(row)} value={courierId} missing={missing} onChange={setCourierId} />}
      {(kind === 'confirm' || kind === 'returned') && (
        <Field
          label={kind === 'confirm' ? t('cour_dec_reason') : isLost ? t('cour_cash_foodLostNote') : t('cour_dec_note')}
          hint={kind === 'confirm' ? t('cour_dec_reasonHint') : undefined}
          error={missing ? t(isLost ? 'cour_cash_reasonMissing' : 'cour_dec_reasonShort') : undefined}
        >
          {(control) => <textarea {...control} rows={2} maxLength={NOTE_MAX} className={`${fieldClass} text-body`} value={text} onChange={(event) => setText(event.target.value)} />}
        </Field>
      )}
      {error && (
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
          {isLost && isStaffApiError(error) && error.reason === 'decision_not_allowed' ? t('cour_cash_foodLostNotNow') : limit && !limited ? limitHandOverText(limit, t, language) : courierErrorText(error, t, language)}
        </p>
      )}
      {limited && (manageCash ? <Check checked={unpaid} disabled={pending} onChange={setUnpaid} label={t('cour_cash_override')} hint={t('cour_cash_overrideText')} /> : <p className="text-footnote text-fg-muted">{t('cour_cash_overrideAsk')}</p>)}
    </Dialog>
  );
}

// Who can take it: the couriers of the store, those on shift first (as the server lists them)
function CourierChoice({ except, value, missing, onChange }: { except: number | null; value: number | null; missing: boolean; onChange: (courierId: number) => void }) {
  const { t, language } = useI18n();
  const couriers = useLiveCouriers();
  const others = (couriers.data ?? []).filter((one) => one.courier.id !== except);

  if (couriers.isError && !couriers.data) {
    return <InlineError title={t('cour_dec_courierLoadError')} message={dispatchErrorText(couriers.error, language)} retryLabel={t('retry')} retrying={couriers.isFetching} onRetry={() => void couriers.refetch()} className="py-4" />;
  }
  if (!couriers.data) {
    return (
      <div role="status" aria-label={t('loading')} className="flex justify-center py-4">
        <Spinner className="size-6" />
      </div>
    );
  }
  if (others.length === 0) return <p className="text-body text-fg-muted">{t('cour_dec_courierNone')}</p>;
  return (
    <fieldset className="flex flex-col gap-1">
      <legend className="mb-1 text-footnote font-bold text-fg-muted">{t('cour_dec_courier')}</legend>
      {others.map((one) => (
        <label key={one.courier.id} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control px-2 py-1 text-body text-fg hover:bg-surface-2">
          <input type="radio" name="courier" checked={value === one.courier.id} onChange={() => onChange(one.courier.id)} className="size-5 shrink-0 accent-[var(--rz-brand)]" />
          <span className="flex min-w-0 flex-col">
            <span className="break-words font-medium">{one.courier.name}</span>
            <span className="text-caption text-fg-muted">{one.on_shift && !one.needs_reassign ? t('cour_dec_onShift', { n: one.active_deliveries }) : t('cour_dec_offShift')}</span>
          </span>
        </label>
      ))}
      {missing && value === null && (
        <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
          {t('cour_dec_courierPick')}
        </p>
      )}
    </fieldset>
  );
}
