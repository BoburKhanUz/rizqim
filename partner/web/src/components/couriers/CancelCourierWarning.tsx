'use client';

import { TriangleAlert } from 'lucide-react';
import { formatMoney } from '@rizqim/ui';
import { courierOnCancel, dispatchText, moneyOnCancel, moneyOnCancelText, useOrderDelivery, type StaffOrder } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

// Before an order with a courier is cancelled (Phase 7, K1): a courier has it, or holds the food, and what happens to the
// customer's money. It warns and never blocks: what the order itself says is shown at once, the delivery adds the name and
// the money when it is read (it needs orders.assign_courier) and may correct where the food is.
export function CancelCourierWarning({ order, permissions }: { order: StaffOrder; permissions: readonly string[] }) {
  const { language } = useI18n();
  const delivery = useOrderDelivery(order.uuid, { enabled: permissions.includes('orders.assign_courier') }).data ?? undefined;
  const where = courierOnCancel(order, delivery);
  const name = delivery?.courier?.name ?? order.courier?.name ?? dispatchText('someCourier', language);
  const contact = delivery?.last_contact_s ?? null;
  return (
    <div role="status" className="flex flex-col gap-2">
      {where !== null && (
        <p className="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
          <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          <span>
            {dispatchText(where === 'holds' ? 'cancelHolds' : 'cancelAsked', language, { name })}
            {contact !== null && ` ${dispatchText('lastContact', language, { n: Math.max(1, Math.round(contact / 60)) })}`}
          </span>
        </p>
      )}
      {delivery && (
        <div className="rounded-control bg-info-soft px-3 py-2.5 text-footnote text-info-soft-fg">
          <p className="font-bold">{dispatchText('moneyTitle', language)}</p>
          <p>{moneyOnCancelText(moneyOnCancel(delivery), language, (amount) => formatMoney(amount, language))}</p>
        </div>
      )}
    </div>
  );
}
