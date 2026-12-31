import { useEffect, useRef } from 'react';
import { Ticket } from 'lucide-react';
import { PageHeader, cx } from '../ui';
import { BAND, ChoiceRow, ShopButton, softFieldClass } from '../look';
import type { CartOrderType, CartPaymentMethod } from '../../lib/checkout';
import { formatMoney } from '../../lib/format';
import { getPaymentMethodLabel } from '../../lib/paymentMethod';
import { selectionChanged } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import type { StoreSeller } from '../../types';
import { SellerInfo } from '../SellerInfo';
import { CartSums, type CartSumsProps } from './CartSums';
import { PAYMENT_ICONS, payWhenKey } from './payment';

interface PaymentStepProps {
  methods: CartPaymentMethod[];
  method: CartPaymentMethod | null;
  onMethod: (method: CartPaymentMethod) => void;
  orderType: CartOrderType | null;
  // The cashback; undefined: not known
  balance: number | undefined;
  cashbackCovers: boolean;
  promo: {
    active: { code: string; description?: string } | null;
    input: string;
    error: string;
    disabled: boolean;
    onInput: (code: string) => void;
    onApply: () => void;
    onRemove: () => void;
  };
  sums: CartSumsProps;
  seller: StoreSeller | null;
}

// "To'lov": how to pay, the promo code and what it all comes to. A step of the cart: its button leads back there.
export function PaymentStep({ methods, method, onMethod, orderType, balance, cashbackCovers, promo, sums, seller }: PaymentStepProps) {
  const { t } = useLanguageStore();
  // "Tayyor" at the bottom applies a typed code too: a refusal is said where it can be seen
  const refusal = useRef<HTMLParagraphElement>(null);
  useEffect(() => {
    if (promo.error) refusal.current?.scrollIntoView?.({ block: 'nearest' });
  }, [promo.error]);
  return (
    <div className="flex flex-col px-5 pb-6 animate-fade-in">
      <PageHeader back title={t('cartPayment')} />
      <div role="radiogroup" aria-label={t('paymentMethod')} className="divide-y divide-line pb-2">
        {methods.map((option) => {
          const Icon = PAYMENT_ICONS[option];
          const off = option === 'keshbek' && !cashbackCovers;
          const note = option !== 'keshbek' ? t(payWhenKey(option, orderType))
            : balance !== undefined ? `${t('cartBalance', { amount: formatMoney(balance) })}${off ? `, ${t('cartBalanceShort')}` : ''}` : undefined;
          return (
            <ChoiceRow
              key={option}
              type="radio"
              name="payment"
              controlAtEnd
              checked={method === option}
              disabled={off}
              icon={<Icon aria-hidden="true" className="size-6 shrink-0" />}
              title={getPaymentMethodLabel(option, t)}
              note={note}
              onChange={() => {
                selectionChanged();
                onMethod(option);
              }}
              className="min-h-[66px]! rounded-none!"
            />
          );
        })}
      </div>
      {method === null && (
        <p role="alert" className="pb-4 text-note text-danger-soft-fg">{t(methods.length === 0 ? 'cartNoPaymentNote' : 'cartKeshbekShortNote')}</p>
      )}

      <section aria-label={t('cartPromo')} className={cx(BAND, 'py-4')}>
        <h2 className="text-headline font-bold text-fg">{t('cartPromo')}</h2>
        {promo.active ? (
          <div className="mt-3 flex items-center gap-3 rounded-field bg-soft py-1 pr-2 pl-4">
            <Ticket aria-hidden="true" className="size-[22px] shrink-0" />
            <div className="min-w-0 flex-1 py-1.5">
              <p className="text-item font-bold break-words">{t('cartPromoActive', { code: promo.active.code })}</p>
              {promo.active.description && <p className="text-note break-words text-fg-muted">{promo.active.description}</p>}
            </div>
            <ShopButton kind="link" onClick={promo.onRemove} className="px-2">{t('cartCancel')}</ShopButton>
          </div>
        ) : (
          <div className="mt-3 flex flex-wrap gap-2.5">
            <input
              type="text"
              value={promo.input}
              onChange={(event) => promo.onInput(event.target.value.toUpperCase())}
              placeholder={t('cartPromoPlaceholder')}
              aria-label={t('cartPromo')}
              aria-invalid={promo.error !== '' || undefined}
              autoComplete="off"
              autoCapitalize="characters"
              autoCorrect="off"
              spellCheck={false}
              enterKeyHint="done"
              onKeyDown={(event) => {
                if (event.key !== 'Enter' || promo.disabled) return;
                event.currentTarget.blur(); // the keyboard goes away: the answer is under it
                promo.onApply();
              }}
              className={cx(softFieldClass, 'w-auto! flex-[1_1_9rem]')}
            />
            <ShopButton kind="soft" onClick={promo.onApply} disabled={promo.disabled} className="shrink-0 max-[340px]:flex-1">{t('cartApply')}</ShopButton>
          </div>
        )}
        {promo.error && <p ref={refusal} role="alert" className="mt-2 text-note text-danger-soft-fg">{promo.error}</p>}
      </section>

      <section aria-label={t('total')} className={cx(BAND, 'pt-3.5 pb-1')}>
        <CartSums {...sums} full />
      </section>
      {/* Who sells the food, before the order is placed (consumer law art. 28-1) */}
      <SellerInfo seller={seller} showOperator className="mt-4" />
    </div>
  );
}
