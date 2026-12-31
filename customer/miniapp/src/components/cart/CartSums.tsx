import type { ReactNode } from 'react';
import { cx } from '../ui';
import { Money } from '../catalog/Money';
import { formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { useLanguageStore } from '../../store/languageStore';
import type { CheckoutPreview } from '../../types';

export interface CartSumsProps {
  subtotal: number;
  // The promo code, as it is named beside its discount ("10%"); null: none applied
  promo: string | null;
  // The server's figure (its cap applied); null until it has answered for this cart
  discount: number | null;
  // How the picked pickup time reads; null: as soon as possible, or a delivery
  pickupTime: string | null;
  // null: a pickup. `fee` null: not known (yet)
  delivery: { fee: number | null; minutes: number | null } | null;
  packaging: CheckoutPreview['packaging_lines'];
  // Only ever the server's
  total: number | null;
  // An answer is on its way for what is not known
  counting: boolean;
  countingDelivery: boolean;
}

// The label takes its words on as many lines as it needs; the amount goes below only when not even its longest word fits
function Row({ label, children, className, testId }: { label: ReactNode; children: ReactNode; className?: string; testId?: string }) {
  return (
    <div className={cx('flex flex-wrap justify-between gap-x-3', className)} data-testid={testId}>
      <dt className="min-w-0 flex-1 break-words text-fg-muted">{label}</dt>
      <dd className="ml-auto text-right font-semibold">{children}</dd>
    </div>
  );
}

// What the order is made of. In the cart the total is on the button; the payment (`full`) has it in the list too.
export function CartSums({ subtotal, promo, discount, pickupTime, delivery, packaging, total, counting, countingDelivery, full = false }: CartSumsProps & { full?: boolean }) {
  const { t } = useLanguageStore();
  return (
    <dl className="flex flex-col gap-1.5 text-body text-fg">
      <Row label={t(full ? 'cartItemsValue' : 'cartItemsShort')}>{formatMoney(subtotal)}</Row>
      {promo !== null && (
        <Row label={`${t('cartPromoDiscount')} (${promo})`} testId="checkout-discount" className="text-success-soft-fg [&>dt]:text-success-soft-fg">
          {discount !== null ? `- ${formatMoney(discount)}` : counting ? t('cartCalculating') : '—'}
        </Row>
      )}
      {pickupTime !== null && <Row label={t('pickupAtLabel')} testId="checkout-pickup-time">{pickupTime}</Row>}
      {delivery && (
        <Row label={delivery.minutes === null ? t('cartCourier') : t('cartCourierEta', { n: delivery.minutes })} testId="checkout-delivery">
          {delivery.fee === null ? (countingDelivery ? t('cartCalculating') : '—') : delivery.fee > 0 ? formatMoney(delivery.fee) : t('cartFree')}
        </Row>
      )}
      {/* The branch's packaging lines (a bag, a bowl per soup), part of what the order is charged */}
      {packaging.map((line, index) => (
        <Row key={`${line.name}-${index}`} label={`${t('packagingLabel')}: ${line.name}${line.quantity > 1 ? ` × ${line.quantity}` : ''}`} testId="checkout-packaging-line">
          {formatMoney(toAmount(line.amount))}
        </Row>
      ))}
      {full && (
        <div className="mt-1 flex flex-wrap items-baseline justify-between gap-x-3 text-main font-extrabold">
          <dt>{t('total')}</dt>
          <dd className="ml-auto text-right" data-testid="checkout-total">{total !== null ? <Money amount={total} /> : counting ? t('cartCalculating') : '—'}</dd>
        </div>
      )}
    </dl>
  );
}
