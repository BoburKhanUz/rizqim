import { TriangleAlert } from 'lucide-react';
import { dispatchText, orderCancelWarning, type Delivery, type StaffOrder } from '@rizqim/staff';
import { formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { useLanguageStore } from '../../store/languageStore';

// Before an order with a courier is cancelled, as in the panel (partner/web CancelCourierWarning): who has the food and what
// happens to the customer's money. It warns and never blocks.
export function CancelCourierWarning({ order, delivery }: { order: StaffOrder; delivery: Delivery | undefined }) {
  const language = useLanguageStore((state) => state.language);
  const { courier, money } = orderCancelWarning(order, delivery, language, (amount) => formatMoney(toAmount(amount), language));
  return (
    <div role="status" className="flex flex-col gap-2">
      {courier !== null && (
        <p className="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
          <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          <span>{courier}</span>
        </p>
      )}
      <div className="rounded-control bg-info-soft px-3 py-2.5 text-footnote text-info-soft-fg">
        <p className="font-bold">{dispatchText('moneyTitle', language)}</p>
        <p>{money}</p>
      </div>
    </div>
  );
}
