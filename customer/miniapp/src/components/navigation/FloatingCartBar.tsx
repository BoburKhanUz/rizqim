import { NavLink } from 'react-router-dom';
import { useCartStore } from '../../store/cartStore';
import { useLanguageStore } from '../../store/languageStore';
import { lookTexts } from '../../i18n/extra/look';
import { formatMoney } from '../../lib/format';
import { hapticFeedback } from '../../lib/telegram';
import { useKeyboard } from '../../platform/hooks';
import { shopButtonClasses } from '../look/classes';

// The way to the cart on a store's page, which has no tabs: at the bottom, always there while something is in the cart.
export function FloatingCartBar() {
  const { language } = useLanguageStore();
  const t = lookTexts.use();
  // Select the computed values, not the getter functions: a getter's reference never changes, so the bar would not
  // re-render when items are added
  const totalItems = useCartStore((state) => state.getTotalItems());
  const totalAmount = useCartStore((state) => state.getSubtotal());

  const { open: typing } = useKeyboard();
  if (totalItems === 0 || typing) return null;

  return (
    // The dock leaves the safe area under it: the ground goes down over it too
    <div
      data-testid="cart-bar"
      className="relative border-t border-line bg-page px-5 pt-3 pb-[max(12px,calc(22px-var(--rz-inset-bottom)))] after:absolute after:inset-x-0 after:top-full after:h-[var(--rz-inset-bottom)] after:bg-page"
    >
      <NavLink to="/cart" onClick={() => hapticFeedback('medium')} className={shopButtonClasses({ kind: 'main', fullWidth: true, className: 'px-5! justify-between!' })}>
        <span className="min-w-0 text-left">{t('cartTab', { count: totalItems })}</span>
        <span className="shrink-0 whitespace-nowrap">{formatMoney(totalAmount, language)}</span>
      </NavLink>
    </div>
  );
}
