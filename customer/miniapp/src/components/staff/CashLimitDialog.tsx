import { useState } from 'react';
import {
  CASH_PERMISSION,
  cashAmountText,
  cashLimitText,
  cashMoney,
  cashText,
  deliveryChangeTexts,
  DeliveryChangedError,
  dispatchErrorText,
  useDeliveryDecision,
  useOrderDelivery,
  type CashLimitRefusal,
  type StaffOrder,
} from '@rizqim/staff';
import { useStaffCash } from '../../hooks/useKeptCash';
import { useStaffText } from '../../hooks/useStaffText';
import { logApiError } from '../../lib/apiError';
import { toAmount } from '../../lib/money';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import { Button, cx, Dialog } from '../ui';
import { CashMoveDialog, type WrittenMove } from './CashMoveDialog';
import { CASH_TEXT } from './cashWords';

export interface CashLimitCase {
  order: Pick<StaffOrder, 'uuid' | 'courier'>;
  limit: CashLimitRefusal;
}

// 409 `cash_limit`: the courier pays in first. For somebody in charge of the couriers' cash: take the money here, or hand
// the food over unpaid, which is asked once more. `assign_first`: the order is not the courier's yet, so nothing can be
// taken for it (the server would refuse the money); the dialog says in which order to go.
export function CashLimitDialog({ order, limit, onClose, onDone }: CashLimitCase & { onClose: () => void; onDone: () => void }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const { permissions, asked } = useStaffCash();
  const [step, setStep] = useState<'choose' | 'receive' | 'override' | 'received'>('choose');
  // What the courier still has to pay in; null: an earlier payment was settled, and whether that is enough only the server knows
  const [due, setDue] = useState<string | null>(limit.due);
  const mayTake = !limit.assignFirst && permissions.includes(CASH_PERMISSION);
  const mayOverride = mayTake && permissions.includes('orders.assign_courier');
  const delivery = useOrderDelivery(order.uuid, { enabled: mayOverride });
  const decide = useDeliveryDecision();
  const courierId = limit.courierId ?? order.courier?.id ?? null;
  const courierName = order.courier?.name ?? '';

  const written = ({ move, earlier }: WrittenMove) => {
    setDue(earlier || due === null || move.kind !== 'receive' ? null : Math.max(0, toAmount(due) - toAmount(move.amount)).toFixed(2));
    setStep('received');
  };
  if (step === 'receive' && courierId !== null) {
    return <CashMoveDialog kind="receive" courier={{ id: courierId, name: courierName }} suggested={due ?? undefined} onClose={() => setStep('choose')} onDone={written} />;
  }
  if (step === 'received') {
    // Less than a so'm nobody can hand over: the server says whether the food may go
    const missing = due !== null && toAmount(due) >= 1 ? cashMoney(due, language) : null;
    const enough = due !== null && toAmount(due) === 0;
    return (
      <Dialog
        open
        hideClose
        title={tx('limitTitle')}
        onClose={onClose}
        footer={
          <>
            <Button variant={missing ? 'secondary' : 'primary'} onClick={onClose}>
              {tx('close')}
            </Button>
            {missing && <Button onClick={() => setStep('receive')}>{tx('takeDue', { amount: missing })}</Button>}
          </>
        }
      >
        <p role="status" className={cx('text-body font-bold', enough ? 'text-success-soft-fg' : 'text-fg')}>
          {missing ? tx('donePart', { amount: missing }) : tx(enough ? 'doneNow' : 'doneTry')}
        </p>
      </Dialog>
    );
  }

  const row = delivery.data ?? null;
  const override = () => {
    if (!row) return;
    hapticFeedback('medium');
    decide.mutate(
      { delivery: row, decision: { kind: 'pickup', overrideLimit: true } },
      {
        onSuccess: () => {
          notificationOccurred('success');
          onDone();
        },
        onError: (error) => {
          logApiError('Failed to hand an order over unpaid:', error);
          notificationOccurred('error');
        },
      },
    );
  };
  if (step === 'override') {
    const { error } = decide;
    return (
      <Dialog
        open
        hideClose
        role="alertdialog"
        busy={decide.isPending}
        title={tx('overrideTitle')}
        onClose={onClose}
        footer={
          <>
            <Button variant="secondary" disabled={decide.isPending} onClick={() => setStep('choose')}>
              {tx('back')}
            </Button>
            <Button variant="danger" loading={decide.isPending || (delivery.isFetching && !row)} disabled={!row} onClick={override}>
              {cashText('override', language)}
            </Button>
          </>
        }
      >
        <p className="text-body text-fg">{cashAmountText('overrideAsk', limit.due, language)}</p>
        {(error || (!row && !delivery.isFetching)) && (
          <div role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
            {error instanceof DeliveryChangedError ? (
              deliveryChangeTexts(error.changes, language).map((line) => <p key={line}>{line}</p>)
            ) : (
              <p>{error ? dispatchErrorText(error, language) : delivery.error ? dispatchErrorText(delivery.error, language) : tx('overrideGone')}</p>
            )}
          </div>
        )}
      </Dialog>
    );
  }

  return (
    <Dialog open hideClose title={tx('limitTitle')} onClose={onClose}>
      <p className="text-body text-fg">{cashLimitText(limit, language)}</p>
      {asked && !mayTake && !limit.assignFirst && <p className="text-footnote text-fg-muted">{tx('limitNoRight')}</p>}
      <div className="flex flex-col gap-2">
        {mayTake && courierId !== null && (
          <Button fullWidth onClick={() => setStep('receive')}>
            {tx('takeDue', { amount: cashMoney(limit.due, language) })}
          </Button>
        )}
        {mayOverride && (
          <Button variant="secondary" fullWidth onClick={() => setStep('override')}>
            {cashText('override', language)}
          </Button>
        )}
        <Button variant="ghost" fullWidth onClick={onClose}>
          {tx('close')}
        </Button>
      </div>
    </Dialog>
  );
}
