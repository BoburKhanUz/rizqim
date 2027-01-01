'use client';

import { Minus, Plus } from 'lucide-react';
import { Button, Dialog, IconButton } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import type { WaiterFailure } from './useWaiterAction';

// What went wrong with the last action, in Uzbek; a lost answer offers to send the very same request again
export function ActionNotice({ failure, busy }: { failure: WaiterFailure | null; busy: boolean }) {
  const t = useT();
  if (!failure) return null;
  return (
    <div role="alert" className="flex flex-col gap-2 rounded-card bg-danger-soft p-3 text-footnote font-bold text-danger-soft-fg">
      <p>{failure.message}</p>
      {failure.retry && (
        <>
          <p className="font-normal">{t('waiter_lockedHint')}</p>
          <Button variant="secondary" loading={busy} onClick={failure.retry} fullWidth>
            {t('waiter_retry')}
          </Button>
        </>
      )}
    </div>
  );
}

export function Stepper({
  label,
  value,
  onDown,
  onUp,
  downDisabled,
  upDisabled,
}: {
  label: string;
  value: string;
  onDown: () => void;
  onUp: () => void;
  downDisabled?: boolean;
  upDisabled?: boolean;
}) {
  const t = useT();
  return (
    <div role="group" aria-label={label} className="flex items-center gap-2">
      <IconButton icon={Minus} label={`${t('waiter_fewer')}: ${label}`} onClick={onDown} disabled={downDisabled} />
      <output className="min-w-12 text-center text-headline font-bold text-fg">{value}</output>
      <IconButton icon={Plus} label={`${t('waiter_more')}: ${label}`} onClick={onUp} disabled={upDisabled} />
    </div>
  );
}

// A question before an action; the action's outcome shows on the screen behind
export function AskDialog({
  title,
  text,
  confirmLabel,
  cancelLabel,
  onConfirm,
  onClose,
}: {
  title: string;
  text: string;
  confirmLabel: string;
  cancelLabel: string;
  onConfirm: () => void;
  onClose: () => void;
}) {
  const t = useT();
  return (
    <Dialog
      open
      variant="center"
      role="alertdialog"
      title={title}
      description={text}
      closeLabel={t('waiter_close')}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} data-autofocus>
            {cancelLabel}
          </Button>
          <Button onClick={onConfirm}>{confirmLabel}</Button>
        </>
      }
    />
  );
}

// The kitchen's paper and the bill carry the day's number: it comes before the code
export function untabledName(t: ReturnType<typeof useT>, number: number | null | undefined, code: string | null): string {
  return [number != null && t('waiter_numberN', { n: number }), code].filter(Boolean).join(' · ') || t('waiter_order');
}
