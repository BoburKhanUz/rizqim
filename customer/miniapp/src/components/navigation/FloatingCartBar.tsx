import { cx } from '@rizqim/ui';
import { NavLink } from 'react-router-dom';
import { ChevronRight, ShoppingBag } from 'lucide-react';
import { useCartStore } from '../../store/cartStore';
import { useLanguageStore } from '../../store/languageStore';
import { formatMoney } from '../../lib/format';
import { hapticFeedback } from '../../lib/telegram';
import { useKeyboard } from '../../platform/hooks';
import { useBarAside } from './useBarAside';

// The "view cart" bar of the shop screens, in the bottom dock right above the navigation.
export function FloatingCartBar() {
  const { t, language } = useLanguageStore();
  // Select the computed values, not the getter functions: a getter's reference never changes, so the bar would not
  // re-render when items are added
  const totalItems = useCartStore((state) => state.getTotalItems());
  const totalAmount = useCartStore((state) => state.getSubtotal());

  const { open: typing } = useKeyboard();

  // The tabs keep the count of the cart in sight meanwhile
  const [aside, show] = useBarAside(`${totalItems}|${totalAmount}`);

  if (totalItems === 0 || typing) return null;

  return (
    // dock-ground: the page fades out behind the bar and never shows in the gap above the tabs. Aside, it keeps its room in
    // the dock (the end of the page is measured by it) and lets taps through to the dishes
    <div data-testid="cart-bar" className={cx('transition-[translate,opacity] duration-200 motion-reduce:transition-none', aside && 'pointer-events-none! translate-y-full opacity-0')}>
      <div className="dock-ground px-4 pb-3 animate-scale-up">
        <NavLink
          to="/cart"
          onClick={() => hapticFeedback('medium')}
          onFocus={show}
          className="flex min-h-13 w-full items-center justify-between gap-3 rounded-card bg-brand px-4 text-on-brand shadow-lg transition-transform motion-safe:active:scale-[0.98]"
        >
          <span className="flex min-w-0 items-center gap-2.5">
            <span className="flex items-center gap-1 rounded-control border border-on-brand/50 px-2 py-0.5 text-footnote font-bold">
              <ShoppingBag aria-hidden="true" className="size-4" />
              {totalItems}
            </span>
            <span className="truncate text-body font-bold">{t('viewCart')}</span>
          </span>
          <span className="flex shrink-0 items-center gap-1 whitespace-nowrap text-body font-bold">
            {formatMoney(totalAmount, language)}
            <ChevronRight aria-hidden="true" className="size-5" />
          </span>
        </NavLink>
      </div>
    </div>
  );
}
