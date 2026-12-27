import { useId, useState } from 'react';
import { DELIVERY_CODE_LENGTH, deliveryCodeProblem, useCompleteOrderWithCode, type DeliveryCodeProblem, type Order } from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { getApiErrorMessage, logApiError } from '../../lib/apiError';
import { formatOrderCode } from '../../lib/format';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { Button, Dialog, fieldClass } from '../ui';
import { DELIVERY_TEXT } from './deliveryText';

// Phase 7 (K1): the store hands over by code. Opened when the server refused "I delivered it" for lack of the code, so a
// store that does not ask for one never sees it. The order stays on the way until the code is right.
export function DeliveryCodeDialog({ order, problem, onClose }: { order: Pick<Order, 'uuid' | 'short_code' | 'id'>; problem: DeliveryCodeProblem; onClose: () => void }) {
  const tx = useStaffText(DELIVERY_TEXT);
  const [code, setCode] = useState('');
  const [said, setSaid] = useState<string | null>(null);
  const [locked, setLocked] = useState(problem.kind === 'locked');
  const fieldId = useId();
  const complete = useCompleteOrderWithCode({
    onSuccess: () => {
      notificationOccurred('success');
      onClose();
    },
    onError: (error) => {
      logApiError('Failed to hand the order over by code:', error);
      notificationOccurred('error');
      const now = deliveryCodeProblem(error);
      setCode('');
      setLocked(now?.kind === 'locked' || (now?.kind === 'invalid' && now.attemptsLeft === 0));
      if (now === null) setSaid(getApiErrorMessage(error) || tx('codeFailed'));
      else if (now.kind === 'invalid') setSaid(now.attemptsLeft === null ? tx('codeWrongPlain') : tx('codeWrong', { n: now.attemptsLeft }));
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
  if (locked) {
    return (
      <Dialog open hideClose role="alertdialog" title={title} onClose={onClose} footer={<Button onClick={onClose}>{tx('close')}</Button>}>
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2.5 text-body font-medium text-danger-soft-fg">
          {tx('codeLocked')}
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
    </Dialog>
  );
}
