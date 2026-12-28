import { useId, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { boardKeys, DELIVERY_CODE_LENGTH, deliveryCodeProblem, staffKeys, useCompleteOrderWithCode, type DeliveryCodeProblem, type Order } from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { getApiErrorStatus, logApiError } from '../../lib/apiError';
import { formatOrderCode } from '../../lib/format';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { Button, Dialog, fieldClass } from '../ui';
import { DELIVERY_TEXT } from './deliveryText';

// The server looked at the order and will not close it from here, whatever code is typed
const FINAL_REFUSALS: readonly (number | undefined)[] = [403, 404, 409, 422];

// Phase 7 (K1): the store hands over by code. Opened when the server refused "I delivered it" for lack of the code, so a
// store that does not ask for one never sees it. The order stays on the way until the code is right.
export function DeliveryCodeDialog({ order, problem, onClose }: { order: Pick<Order, 'uuid' | 'short_code'> & { id?: number }; problem: DeliveryCodeProblem; onClose: () => void }) {
  const tx = useStaffText(DELIVERY_TEXT);
  const [code, setCode] = useState('');
  const [said, setSaid] = useState<string | null>(null);
  // Why no code helps any more: the field is gone, and it says where to turn
  const [closed, setClosed] = useState<'codeLocked' | 'codeRefused' | null>(problem.kind === 'locked' ? 'codeLocked' : null);
  const queryClient = useQueryClient();
  const fieldId = useId();
  const complete = useCompleteOrderWithCode({
    onSuccess: () => {
      notificationOccurred('success');
      // The mutation refreshes the courier's own list; the manager's list and the order screen are read separately
      void queryClient.invalidateQueries({ queryKey: boardKeys.all });
      onClose();
    },
    onError: (error) => {
      logApiError('Failed to hand the order over by code:', error);
      notificationOccurred('error');
      const now = deliveryCodeProblem(error);
      setCode('');
      if (now?.kind === 'locked' || (now?.kind === 'invalid' && now.attemptsLeft === 0)) return setClosed('codeLocked');
      if (now === null) {
        const status = getApiErrorStatus(error);
        if (!FINAL_REFUSALS.includes(status)) return setSaid(tx(status === 429 ? 'codeSlow' : 'codeFailed'));
        for (const queryKey of [staffKeys.orders, boardKeys.all]) void queryClient.invalidateQueries({ queryKey });
        return setClosed('codeRefused');
      }
      if (now.kind === 'invalid') setSaid(now.attemptsLeft === null ? tx('codeWrongPlain') : tx('codeWrong', { n: now.attemptsLeft }));
      else setSaid(tx('codeShort'));
    },
  });

  const submit = () => {
    if (code.length !== DELIVERY_CODE_LENGTH) {
      setSaid(tx('codeShort'));
      return;
    }
    setSaid(null);
    hapticFeedback('medium');
    complete.mutate({ uuid: order.uuid, code });
  };

  const title = tx('codeTitle', { code: formatOrderCode(order) });
  if (closed) {
    return (
      <Dialog open hideClose role="alertdialog" title={title} onClose={onClose} footer={<Button onClick={onClose}>{tx('close')}</Button>}>
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2.5 text-body font-medium text-danger-soft-fg">
          {tx(closed)}
        </p>
      </Dialog>
    );
  }
  return (
    <Dialog
      open
      hideClose
      busy={complete.isPending}
      title={title}
      description={tx('codeText')}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" disabled={complete.isPending} onClick={onClose}>
            {tx('back')}
          </Button>
          <Button variant="success" loading={complete.isPending} onClick={submit}>
            {tx('codeSubmit')}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-1.5">
        <label htmlFor={fieldId} className="text-footnote font-bold text-fg-muted">
          {tx('codeLabel')}
        </label>
        <input
          id={fieldId}
          data-autofocus
          type="text"
          inputMode="numeric"
          autoComplete="off"
          maxLength={DELIVERY_CODE_LENGTH}
          value={code}
          aria-invalid={said !== null}
          aria-describedby={said !== null ? `${fieldId}-said` : undefined}
          onChange={(event) => setCode(event.target.value.replace(/\D/g, ''))}
          onKeyDown={(event) => event.key === 'Enter' && submit()}
          className={`${fieldClass} text-center text-title font-bold tracking-[0.5em]`}
        />
        {said !== null && (
          <p id={`${fieldId}-said`} role="alert" className="text-footnote font-bold text-danger-soft-fg">
            {said}
          </p>
        )}
      </div>
      <p className="text-footnote text-fg-muted">{tx('codeNoApp')}</p>
    </Dialog>
  );
}
