import { CircleCheck, Wallet } from 'lucide-react';
import { cashMark, cashMarkText, dueBeyondDebt, type CourierCashAccount, type Delivery } from '@rizqim/staff';
import { useLanguageStore } from '../../store/languageStore';
import { cx } from '../ui';

const TONE = {
  owes: 'bg-warning-soft text-warning-soft-fg',
  paid: 'bg-success-soft text-success-soft-fg',
  paid_some: 'bg-warning-soft text-warning-soft-fg',
  within_limit: 'bg-surface-2 text-fg-muted',
} as const;

// "Kuryer to'lagan ✔ / to'lashi kerak: N" beside an order whose food is still at the store; nothing where nobody can say.
// `besideDebt`: the courier's debt stands on the same card, so the order names only what it asks for on top of it.
export function CashMarkPill({ account, delivery, besideDebt = false }: { account: CourierCashAccount | undefined; delivery: Delivery; besideDebt?: boolean }) {
  const language = useLanguageStore((state) => state.language);
  const found = cashMark(account, delivery);
  const mark = found?.kind === 'owes' && besideDebt && account ? { ...found, due: dueBeyondDebt(account, found.due) } : found;
  if (!mark || (mark.kind === 'owes' && Number(mark.due) === 0)) return null;
  const Icon = mark.kind === 'paid' ? CircleCheck : Wallet;
  // It may take two lines on a narrow phone, so not a Pill (one line)
  return (
    <p className={cx('flex items-start gap-1.5 rounded-control px-2.5 py-1.5 text-footnote font-bold', TONE[mark.kind])}>
      <Icon aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
      <span className="min-w-0 break-words">{cashMarkText(mark, language)}</span>
    </p>
  );
}
