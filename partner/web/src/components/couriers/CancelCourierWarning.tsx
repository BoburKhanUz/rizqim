'use client';

import { TriangleAlert } from 'lucide-react';
import { formatMoney } from '@rizqim/ui';
import { dispatchText, orderCancelWarning, useOrderDelivery, type StaffOrder } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

// Before an order with a courier is cancelled (Phase 7, K1): a courier has it, or holds the food, and what happens to the
// customer's money. It warns and never blocks: all of it comes from the order itself, so it is there at once and for
// everybody; the delivery, when it is read (it needs orders.assign_courier), may correct where the food is.
export function CancelCourierWarning({ order, permissions }: { order: StaffOrder; permissions: readonly string[] }) {
  const { language } = useI18n();
  const delivery = useOrderDelivery(order.uuid, { enabled: permissions.includes('orders.assign_courier') }).data ?? undefined;
  const { courier, money } = orderCancelWarning(order, delivery, language, (amount) => formatMoney(amount, language));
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
