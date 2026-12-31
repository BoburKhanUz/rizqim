import { orderCourierTexts } from '../i18n/extra/orderCourier';
import type { Order } from '../types';

// Phase 7 (K1): the code the customer tells the courier at the door. Drawn only when the server sends it: it does while the
// order is on its way in a store that hands over by code, and never otherwise.
export function OrderCourier({ order }: { order: Pick<Order, 'delivery_code'> }) {
  const t = orderCourierTexts.use();
  if (!order.delivery_code) return null;
  return (
    <section aria-label={t('code')} className="rounded-photo bg-surface p-[18px] shadow-float dark:ring-1 dark:ring-outline dark:ring-inset" data-testid="order-courier">
      <h3 className="mb-3 text-headline font-bold break-words text-fg">{t('code')}</h3>
      <p>
        <span aria-hidden="true" className="flex select-text justify-between gap-2">
          {[...order.delivery_code].map((digit, index) => (
            <span key={index} className="flex min-h-16 max-w-[58px] min-w-0 flex-1 items-center justify-center rounded-field bg-soft text-[32px] font-extrabold text-fg">
              {digit}
            </span>
          ))}
        </span>
        {/* A screen reader would say "four thousand eight hundred twenty-one"; the courier needs the digits */}
        <span className="sr-only">{[...order.delivery_code].join(' ')}</span>
      </p>
      <p className="mt-3 text-note break-words text-fg-muted">{t('codeHint')}</p>
    </section>
  );
}
