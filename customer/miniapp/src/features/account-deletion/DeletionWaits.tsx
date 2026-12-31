import { useEffect, useRef, type ReactNode } from 'react';
import { Clock } from 'lucide-react';
import { FormError, formatDate } from '@rizqim/ui';
import { signinTexts, type SigninText } from '../../i18n/extra/signin';
import { withNodes } from '../../lib/withNodes';
import { useLanguageStore } from '../../store/languageStore';
import type { WaitingDeletion } from './state';

const HELD: Record<string, SigninText> = {
  refund_due: 'deletionHeldRefund',
  open_order: 'deletionHeldOrder',
  open_complaint: 'deletionHeldComplaint',
  new_date_pending: 'deletionHeldDate',
  // K2: a former courier's account with a store; only a debt may come with the day the deletion goes ahead anyway
  courier_credit: 'deletionHeldCourierCredit',
  courier_debt: 'deletionHeldCourierDebt',
};

interface DeletionWaitsProps {
  deletion: WaitingDeletion;
  /** Said under the reason. */
  note?: ReactNode;
  error: string | null;
  action: ReactNode;
  footer?: ReactNode;
}

/** What an account that waits to be deleted sees in place of the app, in both builds: until when, or what holds it. */
export function DeletionWaits({ deletion: { executeAfter, heldReason }, note, error, action, footer }: DeletionWaitsProps) {
  const t = signinTexts.use();
  const { language } = useLanguageStore();
  const heading = useRef<HTMLHeadingElement>(null);
  // It takes the place of another screen: a screen reader starts from its title
  useEffect(() => heading.current?.focus(), []);

  const held = heldReason ? HELD[heldReason] : undefined;
  const on = (key: SigninText, date: string) => withNodes(t(key), { date: <b className="text-fg">{formatDate(date, language)}</b> });
  const reason = heldReason === 'courier_debt' && executeAfter
    ? on('deletionHeldCourierDebtOn', executeAfter)
    : held ? t(held) : executeAfter ? on('deletionOn', executeAfter) : t('deletionNoDate');

  return (
    <main className="mx-auto flex min-h-dvh w-full max-w-md flex-col gap-3 p-inset-screen">
      <div className="flex flex-1 flex-col items-center justify-center gap-2.5 pb-6 text-center">
        <span aria-hidden="true" className="mb-6 flex size-[116px] items-center justify-center rounded-full bg-soft">
          <Clock className="size-12" />
        </span>
        <h1 ref={heading} tabIndex={-1} className="text-hero font-extrabold break-words outline-none">
          {t('deletionTitle')}
        </h1>
        <p className="text-item text-fg-muted">{reason}</p>
        <p className="text-item text-fg-muted">{t('deletionLocked')}</p>
        {note && <p className="text-item text-fg-muted">{note}</p>}
      </div>
      <FormError message={error} />
      {action}
      {footer}
    </main>
  );
}
