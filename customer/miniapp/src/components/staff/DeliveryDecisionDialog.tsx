import { useState } from 'react';
import {
  cashLimitRefusal,
  courierNotOffered,
  deliveryChangeTexts,
  DeliveryChangedError,
  deliveryDecisionWords,
  dispatchErrorText,
  dispatchText,
  foodToReturn,
  moneyOnCancel,
  useDeliveryDecision,
  useLiveCouriers,
  type CashLimitRefusal,
  type DeliveryDecision,
  type DeliveryDecisionKind,
  type DeliveryRow,
  type DeliveryState,
} from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { logApiError } from '../../lib/apiError';
import { formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import { Button, Dialog, Field, fieldClass, InlineError, Spinner } from '../ui';
import { DELIVERY_TEXT } from './deliveryText';

const REASON_MIN = 3;
const NOTE_MAX = 255;

// One decision about a delivery, as in the panel (partner/web DecisionDialog): what will happen and what happens to the
// customer's money before the press; when the delivery has changed since, nothing is done and it says what is different.
// `onCashLimit` (K2): the courier has to pay in before the food goes.
export function DeliveryDecisionDialog({
  row,
  kind,
  onClose,
  onDone,
  onCashLimit,
}: {
  row: DeliveryRow;
  kind: DeliveryDecisionKind;
  onClose: () => void;
  onDone: (state: DeliveryState) => void;
  onCashLimit: (limit: CashLimitRefusal) => void;
}) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(DELIVERY_TEXT);
  const decide = useDeliveryDecision();
  const [text, setText] = useState('');
  const [courierId, setCourierId] = useState<number | null>(null);
  const [missing, setMissing] = useState(false);

  const words = deliveryDecisionWords(kind, row, language, { format: (amount) => formatMoney(toAmount(amount), language), foodOut: foodToReturn(row), money: moneyOnCancel(row) });

  const decision = (): DeliveryDecision | null => {
    if (kind === 'reassign') return courierId === null ? null : { kind, courierId };
    if (kind === 'confirm') return text.trim().length < REASON_MIN ? null : { kind, reason: text.trim() };
    if (kind === 'lost') return text.trim().length < REASON_MIN ? null : { kind, note: text.trim() };
    if (kind === 'returned') return { kind, ...(text.trim() ? { note: text.trim() } : {}) };
    return { kind };
  };
  const submit = () => {
    const chosen = decision();
    setMissing(chosen === null);
    if (!chosen) return;
    hapticFeedback('medium');
    decide.mutate(
      { delivery: row, decision: chosen },
      {
        onSuccess: (answer) => {
          notificationOccurred('success');
          onDone(answer.state);
        },
        onError: (error) => {
          logApiError('Failed to decide about a delivery:', error);
          notificationOccurred('error');
          const limit = cashLimitRefusal(error);
          if (limit) onCashLimit(limit);
        },
      },
    );
  };

  if (decide.error instanceof DeliveryChangedError) {
    return (
      <Dialog open role="alertdialog" title={row.order_code} onClose={onClose} footer={<Button onClick={onClose}>{tx('close')}</Button>}>
        <div role="alert" className="flex flex-col gap-1 rounded-control bg-warning-soft px-3 py-2.5 text-footnote text-warning-soft-fg">
          <p className="font-bold">{dispatchText('changedTitle', language)}</p>
          {deliveryChangeTexts(decide.error.changes, language).map((line) => (
            <p key={line}>{line}</p>
          ))}
        </div>
      </Dialog>
    );
  }

  return (
    <Dialog
      open
      hideClose
      role="alertdialog"
      busy={decide.isPending}
      title={words.title}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" disabled={decide.isPending} onClick={onClose}>
            {tx('back')}
          </Button>
          <Button variant={kind === 'cancel' || kind === 'lost' ? 'danger' : 'primary'} loading={decide.isPending} onClick={submit}>
            {words.label}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-2 text-body text-fg">
        {words.text.map((line) => (
          <p key={line}>{line}</p>
        ))}
      </div>
      {words.money && (
        <div className="rounded-control bg-info-soft px-3 py-2.5 text-footnote text-info-soft-fg">
          {kind !== 'lost' && <p className="font-bold">{dispatchText('moneyTitle', language)}</p>}
          <p>{words.money}</p>
        </div>
      )}
      {kind === 'reassign' && <CourierChoice except={courierNotOffered(row)} value={courierId} missing={missing} onChange={setCourierId} />}
      {(kind === 'confirm' || kind === 'returned' || kind === 'lost') && (
        <Field label={tx(kind === 'returned' ? 'note' : 'reason')} hint={kind !== 'returned' ? tx('reasonHint') : undefined} error={missing ? tx('reasonShort') : undefined}>
          {(control) => <textarea {...control} rows={2} maxLength={NOTE_MAX} className={`${fieldClass} text-body`} value={text} onChange={(event) => setText(event.target.value)} />}
        </Field>
      )}
      {decide.error && (
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
          {dispatchErrorText(decide.error, language)}
        </p>
      )}
    </Dialog>
  );
}

// Who can take it: the couriers of the store, those on shift first (as the server lists them)
function CourierChoice({ except, value, missing, onChange }: { except: number | null; value: number | null; missing: boolean; onChange: (courierId: number) => void }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(DELIVERY_TEXT);
  const couriers = useLiveCouriers();
  const others = (couriers.data ?? []).filter((one) => one.courier.id !== except);

  if (couriers.isError && !couriers.data) {
    return <InlineError title={tx('couriersError')} message={dispatchErrorText(couriers.error, language)} retrying={couriers.isFetching} onRetry={() => void couriers.refetch()} className="py-4" />;
  }
  if (!couriers.data) {
    return (
      <div role="status" aria-label={tx('loading')} className="flex justify-center py-4">
        <Spinner className="size-6" />
      </div>
    );
  }
  if (others.length === 0) return <p className="text-body text-fg-muted">{tx('couriersNone')}</p>;
  return (
    <fieldset className="flex flex-col gap-1">
      <legend className="mb-1 text-footnote font-bold text-fg-muted">{tx('couriers')}</legend>
      {others.map((one) => (
        <label key={one.courier.id} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control py-1 text-body text-fg">
          <input type="radio" name="courier" checked={value === one.courier.id} onChange={() => onChange(one.courier.id)} className="size-5 shrink-0 accent-[var(--rz-brand)]" />
          <span className="flex min-w-0 flex-col">
            <span className="break-words font-medium">{one.courier.name}</span>
            <span className="text-caption text-fg-muted">{one.on_shift && !one.needs_reassign ? tx('onShift', { n: one.active_deliveries }) : tx('offShift')}</span>
          </span>
        </label>
      ))}
      {missing && value === null && (
        <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
          {tx('couriersPick')}
        </p>
      )}
    </fieldset>
  );
}
