import { Bike } from 'lucide-react';
import { cx } from '@rizqim/ui';
import { orderCourierTexts } from '../i18n/extra/orderCourier';
import type { Order } from '../types';

// Phase 7 (K1): "your courier" with the code the customer tells at the door. Drawn only when the server sends the code: it
// does while the order is on its way in a store that hands over by code, and never otherwise. `titled`: false where the
// tracking (OrderTracking.tsx) already says where the courier is, and holds it in its own box.
export function OrderCourier({ order, titled = true }: { order: Pick<Order, 'delivery_code'>; titled?: boolean }) {
  const t = orderCourierTexts.use();
  if (!order.delivery_code) return null;
  return (
    <div className={cx('flex flex-col gap-2 rounded-control bg-brand-soft p-3 text-brand-soft-fg', titled && 'mt-3')} data-testid="order-courier">
      {titled && (
        <p className="flex items-center gap-2 text-body font-bold">
          <Bike aria-hidden="true" className="size-5 shrink-0" />
          {t('title')}
        </p>
      )}
      <p className="flex flex-wrap items-baseline justify-between gap-x-3 text-footnote font-medium">
        <span>{t('code')}</span>{' '}
        <span aria-hidden="true" className="select-text text-title font-bold tracking-[0.25em]">
          {order.delivery_code}
        </span>
        {/* A screen reader would say "four thousand eight hundred twenty-one"; the courier needs the digits */}
        <span className="sr-only">{[...order.delivery_code].join(' ')}</span>
      </p>
      <p className="text-footnote">{t('codeHint')}</p>
    </div>
  );
}
